<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}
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

$dictionary['EmailMan'] =
array( 'table' => 'emailman', 'comment' => 'Email campaign queue', 'fields' => array(
    'date_entered' => array(
        'name' => 'date_entered',
        'vname' => 'LBL_DATE_ENTERED',
        'type' => 'datetime',
        'comment' => 'The date when the record was created',
        'enable_range_search' => true,
        'options' => 'date_range_search_dom',
    ),
    'date_modified' => array(
        'name' => 'date_modified',
        'vname' => 'LBL_DATE_MODIFIED',
        'type' => 'datetime',
        'comment' => 'The date when the record was last modified',
        'enable_range_search' => true,
        'options' => 'date_range_search_dom',
    ),
    'user_id' => array(
        'name' => 'user_id',
        'vname' => 'LBL_USER_ID',
        'type' => 'id','len' => '36',
        'reportable' =>false,
        'comment' => 'The unique identifier of the user associated with this record',
    ),
    'id' =>
    array(
        'name' => 'id',
        'vname' => 'LBL_ID',
        'type' => 'int',
        'len' => '11',
        'auto_increment'=>true,
        'comment' => 'Record unique identifier',
    ),
    'campaign_id' => array(
        'name' => 'campaign_id',
        'vname' => 'LBL_CAMPAIGN_ID',
        'type' => 'id',
        'reportable' =>false,
        'comment' => 'The unique identifier of the campaign associated with this record',
    ),
    'marketing_id' => array(
        'name' => 'marketing_id',
        'vname' => 'LBL_MARKETING_ID',
        'type' => 'id',
        'reportable' =>false,
        'comment' => 'The unique identifier of the marketing campaign associated with this record',
    ),
    'list_id' => array(
        'name' => 'list_id',
        'vname' => 'LBL_LIST_ID',
        'type' => 'id',
        'reportable' =>false,
        'len' => '36',
        'comment' => 'The unique identifier of the list associated with this record',
    ),
    'send_date_time' => array(
        'name' => 'send_date_time' ,
        'vname' => 'LBL_SEND_DATE_TIME',
        'type' => 'datetime',
        'comment' => 'The date and time when the email was sent',
    ),
    'modified_user_id' => array(
        'name' => 'modified_user_id',
        'vname' => 'LBL_MODIFIED_USER_ID',
        'type' => 'id',
        'reportable' =>false,
        'len' => '36',
        'comment' => 'The unique identifier of the user who last modified the record',
    ),
    'in_queue' => array(
        'name' => 'in_queue',
        'vname' => 'LBL_IN_QUEUE',
        'type' => 'bool',
        'default' => '0',
        'comment' => 'A flag indicating whether the email is in the sending queue',
    ),
    'in_queue_date' => array(
        'name' => 'in_queue_date',
        'vname' => 'LBL_IN_QUEUE_DATE',
        'type' => 'datetime',
        'comment' => 'The date when the email was added to the sending queue',
    ),
    'send_attempts' => array(
        'name' => 'send_attempts',
        'vname' => 'LBL_SEND_ATTEMPTS',
        'type' => 'int',
        'default' => '0',
        'comment' => 'The number of attempts made to send the email',
    ),
    'deleted' => array(
        'name' => 'deleted',
        'vname' => 'LBL_DELETED',
        'type' => 'bool',
        'reportable' =>false,
        'comment' => 'A flag indicating whether the record has been deleted',
                'default' => '0',
        'massupdate' => false,
        'readonly' => true,
        'importable' => false,
    ),
    'related_id' => array(
        'name' => 'related_id',
        'vname' => 'LBL_RELATED_ID',
        'type' => 'id',
        'reportable' =>false,
        'comment' => 'The unique identifier of the related record',
    ),
    'related_type' => array(
        'name' => 'related_type' ,
        'vname' => 'LBL_RELATED_TYPE',
        'type' => 'varchar',
        'len' => '100',
        'comment' => 'The type of the related record',
    ),

                'related_confirm_opt_in' => array(
                    'name' => 'related_confirm_opt_in',
                    'vname' => 'LBL_RELATED_CONFIRM_OPT_IN',
                    'type' => 'bool',
                    'default' => 0,
                    'reportable' => false,
                    'comment' => 'A flag indicating whether the related record has confirmed opt-in',
                ),

                'recipient_name' => array(
        'name' => 'recipient_name',
        'type' => 'varchar',
        'len' => '255',
        'source'=>'non-db',
        'comment' => 'The name of the email recipient',
    ),
    'recipient_email' => array(
        'name' => 'recipient_email',
        'type' => 'varchar',
        'len' => '255',
        'source'=>'non-db',
        'comment' => 'The email address of the recipient',
    ),
    'message_name' => array(
        'name' => 'message_name',
        'type' => 'varchar',
        'len' => '255',
        'source'=>'non-db',
        'comment' => 'The name of the email message',
    ),
    'campaign_name' => array(
        'name' => 'campaign_name',
        'vname' => 'LBL_LIST_CAMPAIGN',
        'type' => 'varchar',
        'len' => '50',
        'source'=>'non-db',
        'comment' => 'The name of the campaign associated with this record',
    ),

), 'indices' => array(
                    array('name' => 'emailmanpk', 'type' => 'primary', 'fields' => array('id')),
                    array('name' => 'idx_eman_list', 'type' => 'index', 'fields' => array('list_id','user_id','deleted')),
                    array('name' => 'idx_eman_campaign_id', 'type' => 'index', 'fields' => array('campaign_id')),
                    array('name' => 'idx_eman_relid_reltype_id', 'type' => 'index', 'fields'=> array('related_id', 'related_type', 'campaign_id')),
                    )
);

