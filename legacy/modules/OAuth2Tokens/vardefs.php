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

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$dictionary['OAuth2Tokens'] = [
    'table' => 'oauth2tokens',
    'audited' => false,
    'comment' => 'Provides tokens for security services',
    'fields' => [
        'id' => [
            'name' => 'id',
            'vname' => 'LBL_ID',
            'type' => 'id',
            'required' => true,
            'reportable' => false,
            'api-visible' => false,
            'inline_edit' => false,
            'comment' => 'Record unique identifier',
        ],
        'token_is_revoked' => [
            'name' => 'token_is_revoked',
            'vname' => 'LBL_TOKEN_IS_REVOKED',
            'type' => 'bool',
            'required' => true,
            'reportable' => false,
            'api-visible' => false,
            'comment' => 'Flag indicating whether the access token has been revoked',
        ],
        'token_type' => [
            'name' => 'token_type',
            'vname' => 'LBL_ACCESS_TOKEN_TYPE',
            'type' => 'varchar',
            'required' => true,
            'reportable' => false,
            'api-visible' => false,
            'inline_edit' => false,
            'comment' => 'The type of the access token, typically Bearer',
        ],
        'access_token_expires' => [
            'name' => 'access_token_expires',
            'vname' => 'LBL_ACCESS_TOKEN_EXPIRES',
            'type' => 'datetime',
            'required' => true,
            'reportable' => false,
            'api-visible' => false,
            'inline_edit' => false,
            'comment' => 'The date and time when the access token expires',
        ],
        'access_token' => [
            'name' => 'access_token',
            'vname' => 'LBL_ACCESS_TOKEN',
            'type' => 'varchar',
            'required' => true,
            'reportable' => false,
            'sensitive' => true,
            'api-visible' => false,
            'len' => '4000',
            'inline_edit' => false,
            'comment' => 'The value of the OAuth2 access token',
        ],
        'refresh_token' => [
            'name' => 'refresh_token',
            'vname' => 'LBL_REFRESH_TOKEN',
            'type' => 'varchar',
            'required' => false,
            'reportable' => false,
            'sensitive' => true,
            'api-visible' => false,
            'len' => '4000',
            'inline_edit' => false,
            'comment' => 'The value of the OAuth2 refresh token used to obtain a new access token',
        ],
        'refresh_token_expires' => [
            'name' => 'refresh_token_expires',
            'vname' => 'LBL_REFRESH_TOKEN_EXPIRES',
            'type' => 'datetime',
            'required' => false,
            'reportable' => false,
            'api-visible' => false,
            'inline_edit' => false,
            'comment' => 'The date and time when the refresh token expires',
        ],
        'grant_type' => [
            'name' => 'grant_type',
            'vname' => 'LBL_GRANT_TYPE',
            'type' => 'enum',
            'options' => 'oauth2_grant_type_dom',
            'default' => '',
            'required' => true,
            'reportable' => false,
            'api-visible' => false,
            'inline_edit' => false,
            'comment' => 'The OAuth2 grant type used to issue this token',
        ],
        'scope' => [
            'name' => 'scope',
            'vname' => 'LBL_SCOPE',
            'type' => 'varchar',
            'required' => true,
            'reportable' => false,
            'api-visible' => false,
            'len' => '1024',
            'inline_edit' => false,
            'comment' => 'The space-separated list of OAuth2 permission scopes granted to this token',
        ],
        'state' => [
            'name' => 'state',
            'vname' => 'LBL_STATE',
            'type' => 'varchar',
            'required' => false,
            'reportable' => false,
            'api-visible' => false,
            'len' => '1024',
            'inline_edit' => false,
            'comment' => 'The opaque state value passed by the client to prevent cross-site request forgery',
        ],
        'oauth2client_name' => [
            'required' => false,
            'name' => 'oauth2client_name',
            'rname' => 'name',
            'id_name' => 'client',
            'vname' => 'LBL_CLIENT',
            'type' => 'relate',
            'link' => 'oauth2clients',
            'table' => 'oauth2clients',
            'isnull' => 'true',
            'module' => 'OAuth2Clients',
            'dbType' => 'varchar',
            'len' => 255,
            'source' => 'non-db',
            'unified_search' => true,
            'quicksearch' => 'enabled',
            'reportable' => true,
            'inline_edit' => false,
            'comment' => 'The name of the OAuth2 client this token belongs to',
        ],
        'oauth2clients' => [
            'name' => 'oauth2clients',
            'vname' => 'LBL_CLIENT',
            'type' => 'link',
            'relationship' => 'oauth2clients_oauth2tokens',
            'module' => 'OAuth2Clients',
            'bean_name' => 'OAuth2Clients',
            'source' => 'non-db',
            'inline_edit' => false,
        ],
        'client' => [
            'name' => 'client',
            'type' => 'relate',
            'dbType' => 'id',
            'rname' => 'id',
            'module' => 'OAuth2Clients',
            'id_name' => 'client',
            'reportable' => false,
            'vname' => 'LBL_CLIENT_ID',
            'massupdate' => false,
            'inline_edit' => false,
            'comment' => 'The unique identifier of the OAuth2 client this token belongs to',
        ],
        'assigned_user_id' => [
            'name' => 'assigned_user_id',
            'rname' => 'user_name',
            'id_name' => 'assigned_user_id',
            'vname' => 'LBL_USER',
            'group' => 'assigned_user_name',
            'type' => 'relate',
            'table' => 'users',
            'module' => 'Users',
            'reportable' => true,
            'isnull' => 'false',
            'dbType' => 'id',
            'audited' => true,
            'comment' => 'The unique identifier of the user assigned to the record',
            'duplicate_merge' => 'disabled',
            'inline_edit' => false,
        ],
        'assigned_user_name' => [
            'name' => 'assigned_user_name',
            'link' => 'assigned_user_link',
            'vname' => 'LBL_USER',
            'rname' => 'user_name',
            'type' => 'relate',
            'reportable' => false,
            'source' => 'non-db',
            'table' => 'users',
            'id_name' => 'assigned_user_id',
            'module' => 'Users',
            'duplicate_merge' => 'disabled',
            'inline_edit' => false,
            'comment' => 'The name of the user assigned to the record',
        ],
        'assigned_user_link' => [
            'name' => 'assigned_user_link',
            'type' => 'link',
            'relationship' => 'oauth2tokens_assigned_user',
            'vname' => 'LBL_USER',
            'link_type' => 'one',
            'module' => 'Users',
            'bean_name' => 'User',
            'source' => 'non-db',
            'duplicate_merge' => 'enabled',
            'rname' => 'user_name',
            'id_name' => 'assigned_user_id',
            'table' => 'users',
            'inline_edit' => false,
        ],
    ],
    'optimistic_locking' => true,
    'relationships' => [
        'oauth2tokens_assigned_user' => [
            'lhs_module' => 'Users',
            'lhs_table' => 'users',
            'lhs_key' => 'id',
            'rhs_module' => 'OAuth2Tokens',
            'rhs_table' => 'oauth2tokens',
            'rhs_key' => 'assigned_user_id',
            'relationship_type' => 'one-to-many'
        ]
    ],
];
if (!class_exists('VardefManager')) {
    require_once('include/SugarObjects/VardefManager.php');
}

VardefManager::createVardef(
    'OAuth2Tokens',
    'OAuth2Tokens',
    [
        'default',

    ]
);

