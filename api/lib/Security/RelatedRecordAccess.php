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

use MintHCM\Data\BeanFactory;

/**
 * Checks edit access to the record on the other side of a relationship flagged
 * 'api-related-acl' (e.g. an ACL role or a security group). Edit access to the record being
 * changed is not enough to change such a relationship — the same rule legacy applies when the
 * change is made from the other side.
 *
 * Obtain it via CustomLoader::getObject().
 */
class RelatedRecordAccess
{
    public function canEdit(string $module, string $id): bool
    {
        if ('' === $module || '' === $id) {
            return false;
        }
        $bean = BeanFactory::getBean($module, $id);
        return !empty($bean->id) && true === $bean->ACLAccess('edit');
    }

    /**
     * @return string[] ids of related records the current user may not link / unlink
     */
    public function getDeniedIds(string $module, array $ids): array
    {
        $denied_ids = [];
        foreach ($ids as $id) {
            $id = (string) $id;
            if (!$this->canEdit($module, $id)) {
                $denied_ids[] = $id;
            }
        }
        return $denied_ids;
    }

    /**
     * Drops changes of related-ACL id fields (ApiFieldAccessPolicy::getRelatedAclIdFields()) the
     * current user may not make. A change requires edit access to the previous related record
     * (unless it was empty) and to the new one (unless it is cleared). An unchanged value is
     * dropped too — there is nothing to write, and the frontend re-sends it on every save.
     *
     * @param array<string, string> $related_acl_id_fields id field name => related module
     * @param array<string, mixed> $current_values id field name => value currently stored
     * @return array{allowed: array, denied: string[]}
     */
    public function filterRelatedAclIdChanges(array $related_acl_id_fields, array $record_data, array $current_values): array
    {
        $denied = [];
        foreach ($related_acl_id_fields as $id_field => $related_module) {
            if (!array_key_exists($id_field, $record_data)) {
                continue;
            }
            $new_id = (string) ($record_data[$id_field] ?? '');
            $old_id = (string) ($current_values[$id_field] ?? '');
            if ($new_id === $old_id) {
                unset($record_data[$id_field]);
                continue;
            }
            foreach (array_filter([$old_id, $new_id], fn(string $id): bool => '' !== $id) as $id) {
                if (!$this->canEdit($related_module, $id)) {
                    $denied[] = $id_field;
                    unset($record_data[$id_field]);
                    break;
                }
            }
        }
        return ['allowed' => $record_data, 'denied' => $denied];
    }
}
