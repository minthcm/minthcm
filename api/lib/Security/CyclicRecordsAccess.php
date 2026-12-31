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
 * Access rules of the cyclic-records mechanism (repeating Meetings, Calls, WorkSchedules).
 * Legacy BeanFactory and save() do not check ACL, so every record a request points at has to
 * be checked here: it must belong to the series of the parent record and be editable.
 *
 * Obtain it via CustomLoader::getObject().
 */
class CyclicRecordsAccess
{
    /**
     * A module supports cyclic records when it defines the series link field.
     */
    public function supportsCyclicRecords($bean): bool
    {
        return is_object($bean) && !empty($bean->field_defs['repeat_parent_id']);
    }

    /**
     * Splits the requested ids into beans the current user may update and denied ids.
     * An id is denied when the record does not exist, is the parent itself, is not a child of
     * the parent (repeat_parent_id) or the user has no edit access to it. The caller must
     * reject the whole batch when anything is denied.
     *
     * @param array<mixed> $ids untrusted values from the request body, not necessarily strings
     * @return array{children: array, denied: string[]}
     */
    public function filterUpdatableChildren($parent, array $ids): array
    {
        $children = [];
        $denied = [];
        foreach ($ids as $id) {
            if (!is_string($id) || '' === $id || $id === $parent->id) {
                $denied[] = is_scalar($id) ? (string) $id : '';
                continue;
            }
            $child = $this->loadBean((string) $parent->module_name, $id);
            if (
                empty($child->id)
                || (string) $child->repeat_parent_id !== (string) $parent->id
                || true !== $child->ACLAccess('edit')
            ) {
                $denied[] = $id;
                continue;
            }
            $children[$child->id] = $child;
        }
        return ['children' => array_values($children), 'denied' => $denied];
    }

    protected function loadBean(string $module, string $id)
    {
        return BeanFactory::getBean($module, $id);
    }
}
