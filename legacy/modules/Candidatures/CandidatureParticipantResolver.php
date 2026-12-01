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

/**
 * Resolves the participant (Candidate or employee) of a meeting/call created from a Candidature.
 */
class CandidatureParticipantResolver
{
    const CANDIDATURES_MODULE = 'Candidatures';
    const MODULE_CANDIDATES = 'Candidates';
    const MODULE_EMPLOYEES = 'Employees';

    /**
     * @return array{module: string, id: string}|null module: 'Candidates' or 'Users'
     */
    public static function resolve(?string $candidatureId): ?array
    {
        if (empty($candidatureId)) {
            return null;
        }
        $candidature = BeanFactory::getBean(self::CANDIDATURES_MODULE, $candidatureId);
        if (empty($candidature) || empty($candidature->id) || empty($candidature->parent_id) || !$candidature->ACLAccess('view')) {
            return null;
        }
        switch ($candidature->parent_type) {
            case self::MODULE_CANDIDATES:
                return ['module' => self::MODULE_CANDIDATES, 'id' => $candidature->parent_id];
            case self::MODULE_EMPLOYEES:
                return ['module' => 'Users', 'id' => $candidature->parent_id];
            default:
                return null;
        }
    }

    /**
     * Adds the Candidature's participant to the invitee arrays (without duplicates).
     */
    public static function addToInvitees(?string $candidatureId, array &$usersArr, array &$candidatesArr): void
    {
        $participant = self::resolve($candidatureId);
        if ($participant === null) {
            return;
        }
        if ($participant['module'] === self::MODULE_CANDIDATES) {
            if (!in_array($participant['id'], $candidatesArr, true)) {
                $candidatesArr[] = $participant['id'];
            }
        } elseif (!in_array($participant['id'], $usersArr, true)) {
            $usersArr[] = $participant['id'];
        }
    }
}
