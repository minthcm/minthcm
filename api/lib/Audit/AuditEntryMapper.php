<?php

namespace MintHCM\Lib\Audit;

/**
 * Pure mapping of raw audit rows to the DTO consumed by the frontend,
 * plus the bookkeeping needed to replace related record IDs with names.
 */
class AuditEntryMapper
{
    /** Data types whose values are stored in the *_value_text columns. */
    public const TEXT_DATA_TYPES = ['text', 'multienum'];

    /**
     * ID fields that legacy resolves even without a `relate` vardef
     * (legacy/modules/Audit/field_assoc.php): id field => related module.
     */
    public const GENERIC_RELATED_MODULES = [
        'assigned_user_id' => 'Users',
        'contact_id' => 'Contacts',
        'fixed_in_release' => 'Releases',
        'found_in_release' => 'Releases',
    ];

    /**
     * @param array<string, mixed> $row Raw audit row (+ created_by_name from the users join)
     * @param array<string, mixed> $fieldDefs Bean field definitions
     * @param callable(string, array<string, mixed>): string $translateLabel Receives field name and its vardef
     * @return array<string, mixed>
     */
    public function map(array $row, array $fieldDefs, callable $translateLabel, string $unknownUserLabel = ''): array
    {
        $fieldName = (string) ($row['field_name'] ?? '');
        $dataType = (string) ($row['data_type'] ?? '');
        $useText = in_array($dataType, self::TEXT_DATA_TYPES, true);

        $before = $this->pickValue($row, 'before', $useText);
        $after = $this->pickValue($row, 'after', $useText);

        $label = $fieldName;
        if (isset($fieldDefs[$fieldName])) {
            $translated = $this->cleanLabel($translateLabel($fieldName, $fieldDefs[$fieldName]));
            if ($translated !== '') {
                $label = $translated;
            }
        }

        $createdByName = $row['created_by_name'] ?? null;

        return [
            'id' => $row['id'] ?? null,
            'field_name' => $fieldName,
            'field_label' => $label,
            'data_type' => $dataType,
            'before' => $before,
            'after' => $after,
            'before_display' => null,
            'after_display' => null,
            'created_by' => $row['created_by'] ?? null,
            'created_by_name' => ($createdByName !== null && $createdByName !== '') ? $createdByName : $unknownUserLabel,
            'date_created' => $row['date_created'] ?? null,
        ];
    }

    /**
     * Field names ordered by the label the user sees in the "Field" column (case-insensitive), so
     * sorting by that column looks sorted. Fields without a label are ordered by their name.
     *
     * @param array<string, mixed> $fieldDefs
     * @param callable(string, array<string, mixed>): string $translateLabel
     * @return array<int, string>
     */
    public function getFieldNamesOrderedByLabel(array $fieldDefs, callable $translateLabel): array
    {
        $labels = [];
        foreach ($fieldDefs as $fieldName => $def) {
            if (!is_array($def)) {
                continue;
            }
            $label = $this->cleanLabel($translateLabel((string) $fieldName, $def));
            $labels[(string) $fieldName] = mb_strtolower($label !== '' ? $label : (string) $fieldName);
        }
        // Stable: equal labels keep the vardef order.
        uasort($labels, static fn(string $a, string $b): int => strcmp($a, $b));
        return array_keys($labels);
    }

    /**
     * ID field name => related module, built from `relate` vardefs (id_name)
     * and the generic legacy map.
     *
     * @param array<string, mixed> $fieldDefs
     * @return array<string, string>
     */
    public function getRelatedModuleMap(array $fieldDefs): array
    {
        $map = [];
        foreach ($fieldDefs as $def) {
            if (!is_array($def) || ($def['type'] ?? '') !== 'relate') {
                continue;
            }
            if (!empty($def['id_name']) && !empty($def['module'])) {
                $map[$def['id_name']] = $def['module'];
            }
        }
        foreach (self::GENERIC_RELATED_MODULES as $idField => $module) {
            $map[$idField] ??= $module;
        }
        return $map;
    }

    /**
     * Module => unique IDs that have to be resolved to names.
     *
     * @param array<int, array<string, mixed>> $items Mapped entries
     * @param array<string, string> $relatedModuleMap
     * @return array<string, array<int, string>>
     */
    public function collectLookups(array $items, array $relatedModuleMap): array
    {
        $lookups = [];
        foreach ($items as $item) {
            $module = $relatedModuleMap[$item['field_name']] ?? null;
            if ($module === null) {
                continue;
            }
            foreach (['before', 'after'] as $key) {
                $value = $item[$key];
                if (is_string($value) && $value !== '') {
                    $lookups[$module][$value] = $value;
                }
            }
        }
        return array_map('array_values', $lookups);
    }

    /**
     * @param array<int, array<string, mixed>> $items Mapped entries
     * @param array<string, string> $relatedModuleMap
     * @param array<string, array<string, string>> $names Module => id => name
     * @return array<int, array<string, mixed>>
     */
    public function applyNames(array $items, array $relatedModuleMap, array $names): array
    {
        foreach ($items as &$item) {
            $module = $relatedModuleMap[$item['field_name']] ?? null;
            if ($module === null) {
                continue;
            }
            foreach (['before', 'after'] as $key) {
                $value = $item[$key];
                if (is_string($value) && isset($names[$module][$value])) {
                    $item[$key . '_display'] = $names[$module][$value];
                }
            }
        }
        unset($item);
        return $items;
    }

    /** Legacy labels carry a trailing colon ("Last name:") - the record view shows them without it. */
    private function cleanLabel(string $label): string
    {
        return rtrim(trim($label), ': ');
    }

    private function pickValue(array $row, string $prefix, bool $preferText): ?string
    {
        $string = $row[$prefix . '_value_string'] ?? null;
        $text = $row[$prefix . '_value_text'] ?? null;

        $primary = $preferText ? $text : $string;
        $fallback = $preferText ? $string : $text;

        if ($primary !== null && $primary !== '') {
            return (string) $primary;
        }
        if ($fallback !== null && $fallback !== '') {
            return (string) $fallback;
        }
        return null;
    }
}
