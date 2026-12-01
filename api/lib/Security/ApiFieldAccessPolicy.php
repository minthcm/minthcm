<?php

/**
 *
 * SugarCRM Community Edition is a customer relationship management program developed by
 * SugarCRM, Inc. Copyright (C) 2004-2013 SugarCRM Inc.
 *
 * SuiteCRM is an extension to SugarCRM Community Edition developed by SalesAgility Ltd.
 * Copyright (C) 2011 - 2018 SalesAgility Ltd.
 *
 * MintHCM is a Human Capital Management software based on SuiteCRM developed by MintHCM,
 * Copyright (C) 2018-2024 MintHCM
 *
 * This program is free software; you can redistribute it and/or modify it under
 * the terms of the GNU Affero General Public License version 3 as published by the
 * Free Software Foundation with the addition of the following permission added
 * to Section 15 as permitted in Section 7(a): FOR ANY PART OF THE COVERED WORK
 * IN WHICH THE COPYRIGHT IS OWNED BY SUGARCRM, SUGARCRM DISCLAIMS THE WARRANTY
 * OF NON INFRINGEMENT OF THIRD PARTY RIGHTS.
 *
 * This program is distributed in the hope that it will be useful, but WITHOUT
 * ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS
 * FOR A PARTICULAR PURPOSE. See the GNU Affero General Public License for more
 * details.
 *
 * You should have received a copy of the GNU Affero General Public License along with
 * this program; if not, see http://www.gnu.org/licenses or write to the Free
 * Software Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA
 * 02110-1301 USA.
 *
 * You can contact SugarCRM, Inc. headquarters at 10050 North Wolfe Road,
 * SW2-130, Cupertino, CA 95014, USA. or at email address contact@sugarcrm.com.
 *
 * The interactive user interfaces in modified source and object code versions
 * of this program must display Appropriate Legal Notices, as required under
 * Section 5 of the GNU Affero General Public License version 3.
 *
 * In accordance with Section 7(b) of the GNU Affero General Public License version 3,
 * these Appropriate Legal Notices must retain the display of the "Powered by SugarCRM"
 * logo and "Supercharged by SuiteCRM" logo and "Reinvented by MintHCM" logo.
 * If the display of the logos is not reasonably feasible for technical reasons, the
 * Appropriate Legal Notices must display the words "Powered by SugarCRM" and
 * "Supercharged by SuiteCRM" and "Reinvented by MintHCM".
 */

namespace MintHCM\Lib\Security;

/**
 * Field- and link-level access rules of the API, driven by vardefs flags:
 * - 'sensitive' => true — never returned, never written (e.g. user_hash, app_tokens),
 * - 'api-visible' => false — returned to administrators only, never written (e.g. is_admin, status);
 *   isFieldExposed() is the write / non-administrator rule, isFieldReadable() the read rule,
 * - 'api-related-acl' => true on a link — changing the relationship additionally requires
 *   edit access to the related record (e.g. ACL role, security group).
 *
 * Works on plain field_defs arrays (no legacy bootstrap); only isCurrentUserAdmin() reads global state.
 * Obtain it via CustomLoader::getObject() so deployments can override it in api/custom/.
 */
class ApiFieldAccessPolicy
{
    public const FLAG_SENSITIVE = 'sensitive';
    public const FLAG_API_VISIBLE = 'api-visible';
    public const FLAG_RELATED_ACL = 'api-related-acl';

    public function isFieldExposed(array $field_def): bool
    {
        if ($this->isTrue($field_def[self::FLAG_SENSITIVE] ?? false)) {
            return false;
        }
        return !$this->isFalse($field_def[self::FLAG_API_VISIBLE] ?? true);
    }

    /**
     * Splits record_data into keys the API may write and keys it must drop.
     *
     * @return array{allowed: array, protected: string[], unknown: string[]}
     *   protected — fields hidden from the API by vardefs flags,
     *   unknown — keys without a field definition.
     */
    public function filterWritableRecordData(array $field_defs, array $record_data): array
    {
        $result = ['allowed' => [], 'protected' => [], 'unknown' => []];
        foreach ($record_data as $field_name => $value) {
            if (!isset($field_defs[$field_name])) {
                $result['unknown'][] = $field_name;
                continue;
            }
            if (!$this->isFieldExposed($field_defs[$field_name])) {
                $result['protected'][] = $field_name;
                continue;
            }
            $result['allowed'][$field_name] = $value;
        }
        return $result;
    }

    /**
     * Read rule: 'sensitive' fields (e.g. user_hash, app_tokens) are never returned; fields with
     * only 'api-visible' => false (e.g. is_admin, status, user_name) are returned to administrators only.
     * Writing either kind is never allowed through the API — see filterWritableRecordData().
     */
    public function isFieldReadable(array $field_def, bool $is_admin): bool
    {
        if ($this->isTrue($field_def[self::FLAG_SENSITIVE] ?? false)) {
            return false;
        }
        return $is_admin || $this->isFieldExposed($field_def);
    }

    /**
     * Removes attributes the reader may not see (isFieldReadable()). Attributes without a field
     * definition are kept — serializers add computed keys (e.g. email1) that are not an access concern.
     */
    public function filterReadableAttributes(array $field_defs, array $attributes, bool $is_admin): array
    {
        foreach (array_keys($attributes) as $field_name) {
            if (isset($field_defs[$field_name]) && !$this->isFieldReadable($field_defs[$field_name], $is_admin)) {
                unset($attributes[$field_name]);
            }
        }
        return $attributes;
    }

    /**
     * The only method that reads global state — kept here so every reader applies the same rule.
     */
    public function isCurrentUserAdmin(): bool
    {
        $current_user = $GLOBALS['current_user'] ?? null;
        return !empty($current_user) && $current_user->isAdmin();
    }

    /**
     * Keeps only fields flagged 'massupdate' in vardefs — the same test the list view uses to offer
     * a field for mass update (ListInitController::prepareMassUpdateDefs()). A mass-updatable
     * 'parent' field is sent as its type_name / id_name pair (parent_type, parent_id), so those are
     * kept too. The primary key and 'deleted' are never kept — they would redirect save() to
     * another record or delete it.
     */
    public function filterMassUpdatableFields(array $field_defs, array $fields): array
    {
        $mass_updatable = [];
        foreach ($field_defs as $field_name => $field_def) {
            if (empty($field_def['massupdate'])) {
                continue;
            }
            $mass_updatable[$field_name] = true;
            if (($field_def['type'] ?? '') === 'parent') {
                foreach (['type_name', 'id_name'] as $key) {
                    if (!empty($field_def[$key])) {
                        $mass_updatable[$field_def[$key]] = true;
                    }
                }
            }
        }
        unset($mass_updatable['id'], $mass_updatable['deleted']);

        return array_intersect_key($fields, $mass_updatable);
    }

    public function requiresRelatedAcl(array $link_def): bool
    {
        return $this->isTrue($link_def[self::FLAG_RELATED_ACL] ?? false);
    }

    /**
     * Relate fields with 'save' => true, keyed by their id field. Legacy SugarBean::save()
     * (handle_remaining_relate_fields) turns the id value into a relationship on its own.
     *
     * @return array<string, array> id field name => relate field definition
     */
    public function getSaveRelateFields(array $field_defs): array
    {
        $relate_fields = [];
        foreach ($field_defs as $field_def) {
            if (($field_def['type'] ?? '') === 'relate'
                && !empty($field_def['save'])
                && !empty($field_def['id_name'])
                && !empty($field_def['link'])
            ) {
                $relate_fields[$field_def['id_name']] = $field_def;
            }
        }
        return $relate_fields;
    }

    /**
     * Id fields of 'save' relate fields whose link requires related-record ACL (e.g. securitygroup_id).
     * Changing such a value changes a relationship, so it is allowed only with edit access to the
     * previous and the new related record — see RelatedRecordAccess::filterRelatedAclIdChanges().
     *
     * @return array<string, string> id field name => related module
     */
    public function getRelatedAclIdFields(array $field_defs): array
    {
        $id_fields = [];
        foreach ($this->getSaveRelateFields($field_defs) as $id_name => $field_def) {
            if ($this->requiresRelatedAcl($field_defs[$field_def['link']] ?? [])
                || $this->requiresRelatedAcl($field_defs[$id_name] ?? [])
            ) {
                $id_fields[$id_name] = (string) ($field_def['module'] ?? '');
            }
        }
        return $id_fields;
    }

    /**
     * Same accepted representations as legacy isTrue() / isFalse() (include/utils.php).
     */
    protected function isTrue($value): bool
    {
        return true === $value || 'true' === $value || 1 === $value || '1' === $value || 'on' === $value;
    }

    protected function isFalse($value): bool
    {
        return false === $value || 'false' === $value || 0 === $value || '0' === $value;
    }
}
