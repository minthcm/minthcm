<?php

namespace MintHCM\Lib\Audit;

use MintHCM\Utils\LegacyConnector;

/**
 * Resolves related record IDs to display names. Mirrors legacy audit, which
 * shows names of related records without a per-record ACL check.
 */
class AuditRelatedNameResolver
{
    /**
     * @param array<string, array<int, string>> $lookups Module => IDs
     * @return array<string, array<string, string>> Module => id => name (missing/deleted records are skipped)
     */
    public function resolve(array $lookups): array
    {
        $names = [];
        if (empty($lookups)) {
            return $names;
        }

        chdir('../legacy');
        try {
            foreach ($lookups as $module => $ids) {
                foreach ($ids as $id) {
                    $bean = LegacyConnector::callFunction('BeanFactory::getBean', $module, $id);
                    if (empty($bean) || empty($bean->id)) {
                        continue;
                    }
                    $name = trim((string) $bean->get_summary_text());
                    if ($name !== '') {
                        $names[$module][$id] = $name;
                    }
                }
            }
        } finally {
            chdir('../api');
        }

        return $names;
    }
}
