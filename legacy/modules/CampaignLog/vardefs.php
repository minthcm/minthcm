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

$dictionary['CampaignLog'] = array('audited'=>false,
    'comment' => 'Tracks items of interest that occurred after you send an email campaign',
    'table' => 'campaign_log',

    'fields' => array(
        'id' => array(
            'name' => 'id',
            'vname' => 'LBL_ID',
            'type' => 'id',
            'required' => true,
            'reportable'=>true,
            'comment' => 'Record unique identifier'
            ),
        'campaign_id' => array(
            'name' => 'campaign_id',
            'vname' => 'LBL_CAMPAIGN_ID',
            'type' => 'id',
            'comment' => 'The unique identifier of the campaign associated with this log entry',
            'reportable' => false,
            ),
        'target_tracker_key' => array(
            'name' => 'target_tracker_key',
            'vname' => 'LBL_TARGET_TRACKER_KEY',
            'type' => 'varchar',
            'len' => '36',
            'comment' => 'The key used to track the target in campaign activities',
            'reportable' => false,
            ),
        'target_id' => array(
            'name' => 'target_id',
            'vname' => 'LBL_TARGET_ID',
            'type' => 'varchar',
            'len' => '36',
            'comment' => 'The unique identifier of the target recipient in the campaign',
            'reportable' => false,
            ),
        'target_type' => array(
            'name' => 'target_type',
            'vname' => 'LBL_TARGET_TYPE',
            'type' => 'varchar',
            'len' => 100,
            'comment' => 'The type of target being tracked in the campaign log'
            ),
        'activity_type' => array(
            'name' => 'activity_type',
            'vname' => 'LBL_ACTIVITY_TYPE',
            'type' => 'enum',
            'options'=>'campainglog_activity_type_dom',
            'len' => 100,
            'comment' => 'The type of activity performed in the campaign'
            ),
        'activity_date' => array(
            'name' => 'activity_date',
            'vname' => 'LBL_ACTIVITY_DATE',
            'type' => 'datetime',
            'comment' => 'The date when the campaign activity occurred'
            ),
        'related_id' => array(
            'name' => 'related_id',
            'vname' => 'LBL_RELATED_ID',
            'type' => 'varchar',
            'len' => '36',
            'reportable' => false,
            'comment' => 'The unique identifier of the related record in the campaign',
            ),
        'related_type' => array(
            'name' => 'related_type',
            'vname' => 'LBL_RELATED_TYPE',
            'type' => 'varchar',
            'len' => 100,
            'comment' => 'The type of related record in the campaign',
            ),
        'archived' => array(
            'name' => 'archived',
            'vname' => 'LBL_ARCHIVED',
            'type' => 'bool',
            'reportable'=>false,
            'default'=>'0',
            'comment' => 'A flag indicating whether the campaign log entry has been archived'
        ),
        'hits' => array(
            'name' => 'hits',
            'vname' => 'LBL_HITS',
            'type' => 'int',
            'default'=>'0',
            'reportable'=>true,
            'comment' => 'The number of times the campaign target was accessed or viewed'
        ),
        'list_id' => array(
            'name' => 'list_id',
            'vname' => 'LBL_LIST_ID',
            'type' => 'id',
            'reportable' =>false,
            'len' => '36',
            'comment' => 'The unique identifier of the list containing the campaign targets'
        ),
        'deleted' => array(
            'name' => 'deleted',
            'vname' => 'LBL_DELETED',
            'type' => 'bool',
            'reportable'=>false,
            'comment' => 'A flag indicating whether the record has been deleted',
            'massupdate' => false,
            'readonly' => true,
            'importable' => false,
        ),
        'recipient_name' => array(
            'name' => 'recipient_name',
            'type' => 'varchar',
            'len' => '255',
            'source'=>'non-db',
            'comment' => 'The name of the recipient who received the campaign communication',
        ),
        'recipient_email' => array(
            'name' => 'recipient_email',
            'type' => 'varchar',
            'len' => '255',
            'source'=>'non-db',
            'comment' => 'The email address of the recipient who received the campaign communication',
        ),
        'marketing_name' => array(
            'name' => 'marketing_name',
            'type' => 'varchar',
            'len' => '255',
            'source'=>'non-db',
            'comment' => 'The name of the marketing campaign associated with this log entry',
        ),
          'campaign_name1' => array(
            'name' => 'campaign_name1',
            'rname' => 'name',
            'id_name' => 'campaign_id',
            'vname' => 'LBL_CAMPAIGN_NAME',
            'type' => 'relate',
            'table' => 'campaigns',
            'isnull' => 'true',
            'module' => 'Campaigns',
            'dbType' => 'varchar',
            'link'=>'campaign',
            'len' => '255',
            'source'=>'non-db',
            'comment' => 'An alternative name for the campaign in the log entry',
        ),
        'campaign_name' => array(
            'name' => 'campaign_name',
            'type' => 'varchar',
            'len' => '255',
            'source'=>'non-db',
            'comment' => 'The name of the campaign associated with this log entry',
        ),
        'campaign_objective' => array(
            'name' => 'campaign_objective',
            'type' => 'varchar',
            'len' => '255',
            'source'=>'non-db',
            'comment' => 'The objective or goal of the campaign',
        ),
        'campaign_content' => array(
            'name' => 'campaign_content',
            'type' => 'varchar',
            'len' => '255',
            'source'=>'non-db',
            'comment' => 'The content or message delivered in the campaign',
        ),
        'campaign'=> array(
            'name' => 'campaign',
            'type' => 'link',
            'module' => 'Campaigns',
            'relationship' => 'campaign_campaignlog',
            'source'=>'non-db',
            'vname'=> 'LBL_CAMPAIGNS',
        ),
        'related_name'=>array(
            'source'=>'function',
            'function_name'=>'get_related_name',
            'function_class'=>'CampaignLog',
            'function_params'=> array('related_id', 'related_type'),
            'function_params_source'=>'this',  //valid values are 'parent' or 'this' default is parent.
            'type'=>'function',
            'vname'=>'LBL_RELATED_NAME',
            'name'=>'related_name',
            'reportable'=>false,
            'comment' => 'The name of the related record in the campaign',
        ),
        'date_modified' => array(
            'name' => 'date_modified',
            'vname' => 'LBL_DATE_MODIFIED',
            'type' => 'datetime',
            'comment' => 'The date when the record was last modified',
        ),
        'more_information'=> array(
            'name'=>'more_information',
            'vname'=>'LBL_MORE_INFO',
            'type'=>'varchar',
            'len'=>'100',
            'comment' => 'Additional information recorded for this campaign log entry',
        ),
        'marketing_id' => array(
            'name' => 'marketing_id',
            'vname' => 'LBL_MARKETING_ID',
            'type' => 'id',
            'reportable' =>false,
            'comment' => 'The unique identifier of the marketing campaign associated with this log entry',
        ),
        'created_contact'=> array(
            'name' => 'created_contact',
            'vname' => 'LBL_CREATED_CONTACT',
            'type' => 'link',
            'relationship' => 'campaignlog_contact',
            'module' => 'Contacts',
            'source'=>'non-db',
        ),
        'targeted_user' => array(
            'name'         => 'targeted_user',
            'vname'        => 'LBL_TARGETED_USER',
            'type'         => 'link',
            'module'       => 'Users',
            'relationship' => 'campaignlog_targeted_users',
            'source'       => 'non-db',
        ),
        'sent_email'    => array(
            'name'         => 'sent_email',
            'vname'        => 'LBL_SENT_EMAIL',
            'type'         => 'link',
            'module'       => 'Emails',
            'relationship' => 'campaignlog_sent_emails',
            'source'       => 'non-db',
        ),
    ),
    'indices' => array(
        array(
            'name' =>'campaign_log_pk',

            'type' =>'primary',
            'fields'=>array('id')
        ),
        array(
            'name' =>'idx_camp_tracker',

            'type' =>'index',
            'fields'=>array('target_tracker_key')
        ),

        array(
            'name' =>'idx_camp_campaign_id',

            'type' =>'index',
            'fields'=>array('campaign_id')
        ),

        array(
            'name' =>'idx_camp_more_info',

            'type' =>'index',
            'fields'=>array('more_information')
        ),
        array(
            'name' =>'idx_target_id',

            'type' =>'index',
            'fields'=>array('target_id')
        ),
        array(
            'name' =>'idx_target_id_deleted',

            'type' =>'index',
            'fields'=>array('target_id','deleted')
        ),


    ),
    'relationships' => array(
        'campaignlog_contact' => array( 'lhs_module'=> 'CampaignLog',
                                        'lhs_table'=> 'campaign_log',
                                        'lhs_key' => 'related_id',
                                        'rhs_module'=> 'Contacts',
                                        'rhs_table'=> 'contacts',
                                        'rhs_key' => 'id',
                                        'relationship_type'=>'one-to-many'),
        'campaignlog_targeted_users' => array(
            'lhs_module'=> 'CampaignLog',
            'lhs_table'=> 'campaign_log',
            'lhs_key' => 'target_id',
            'rhs_module'=> 'Users',
            'rhs_table'=> 'users',
            'rhs_key' => 'id',
            'relationship_type'=>'one-to-many'
        ),
        'campaignlog_sent_emails' => array(
            'lhs_module'=> 'CampaignLog',
            'lhs_table'=> 'campaign_log',
            'lhs_key' => 'related_id',
            'rhs_module'=> 'Emails',
            'rhs_table'=> 'emails',
            'rhs_key' => 'id',
            'relationship_type'=>'one-to-many'
        ),
    )
);

