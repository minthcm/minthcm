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
global $dictionary;
if (empty($dictionary['User'])) {
    include 'modules/Users/vardefs.php';
}
$dictionary['Employee'] = $dictionary['User'];
// Override doctrineEntity for Employees (to avoid using the UsersRepository for Employees)
$dictionary['Employee']['doctrineEntity'] = array(
        'traits' => array('Person'),
);
//users of employees modules are not allowed to change the employee/user status.
$dictionary['Employee']['fields']['status']['massupdate'] = false;
$dictionary['Employee']['fields']['is_admin']['massupdate'] = false;
//begin bug 48033
$dictionary['Employee']['fields']['UserType']['massupdate'] = false;
$dictionary['Employee']['fields']['messenger_type']['massupdate'] = false;
$dictionary['Employee']['fields']['email_link_type']['massupdate'] = false;
//end bug 48033
$dictionary['Employee']['fields']['email1']['required'] = false;
$dictionary['Employee']['fields']['email_addresses']['required'] = false;
$dictionary['Employee']['fields']['email_addresses_primary']['required'] = false;
// bugs 47553 & 49716
$dictionary['Employee']['fields']['status']['studio'] = false;
$dictionary['Employee']['fields']['status']['required'] = false;

$dictionary["Employee"]["fields"]["employeecertificates"] = array(
    'name' => 'employeecertificates',
    'type' => 'link',
    'relationship' => 'employeecertificates_employee',
    'source' => 'non-db',
    'side' => 'right',
    'vname' => 'LBL_EMPLOYEECERTIFICATES',
);
$dictionary["Employee"]["fields"]["spenttime"] = array(
    'name' => 'spenttime',
    'type' => 'link',
    'relationship' => 'spenttime_employees',
    'source' => 'non-db',
    'side' => 'right',
    'vname' => 'LBL_USERS_SPENT_TIME_TITLE',
);
$dictionary["Employee"]["fields"]["contracts"] = array(
    'name' => 'contracts',
    'type' => 'link',
    'relationship' => 'contracts_employee',
    'source' => 'non-db',
    'side' => 'right',
    'vname' => 'LBL_CONTRACTS',
);
$dictionary["Employee"]["fields"]["resources"] = array(
    'name' => 'resources',
    'type' => 'link',
    'relationship' => 'resources_employee',
    'source' => 'non-db',
    'side' => 'right',
    'vname' => 'LBL_RESOURCES',
);
$dictionary["Employee"]["fields"]["reservations"] = array(
    'name' => 'reservations',
    'type' => 'link',
    'relationship' => 'reservations_employee',
    'source' => 'non-db',
    'side' => 'right',
    'vname' => 'LBL_RESERVATIONS',
);
$dictionary["Employee"]["fields"]["periodsofemployment"] = array(
    'name' => 'periodsofemployment',
    'type' => 'link',
    'relationship' => 'periodsofemployment_employee',
    'source' => 'non-db',
    'side' => 'right',
    'vname' => 'LBL_PERIODSOFEMPLOYMENT',
);

$dictionary["Employee"]["fields"]["goals"] = array(
    'name' => 'goals',
    'type' => 'link',
    'relationship' => 'goals_employee',
    'source' => 'non-db',
    'side' => 'right',
    'vname' => 'LBL_GOALS',
);
$dictionary["Employee"]["fields"]["kudos"] = array(
    'name' => 'kudos',
    'type' => 'link',
    'relationship' => 'kudos_employee',
    'module' => 'Kudos',
    'bean_name' => 'Kudos',
    'source' => 'non-db',
    'side' => 'right',
    'vname' => 'LBL_KUDOS',
);
$dictionary["Employee"]["fields"]["appraisals"] = array(
    'name' => 'appraisals',
    'type' => 'link',
    'relationship' => 'appraisals_employee',
    'source' => 'non-db',
    'side' => 'right',
    'vname' => 'LBL_APPRAISALS',
);
$dictionary["Employee"]["fields"]["evaluations"] = array(
    'name' => 'evaluations',
    'type' => 'link',
    'relationship' => 'appraisals_employees_evaluations',
    'source' => 'non-db',
    'side' => 'right',
    'vname' => 'LBL_EVALUATIONS',
);
$dictionary["Employee"]["fields"]["roles"] = array(
    'name' => 'roles',
    'type' => 'link',
    'relationship' => 'roles_employees',
    'source' => 'non-db',
    'module' => 'EmployeeRoles',
    'bean_name' => 'EmployeeRoles',
    'vname' => 'LBL_ROLES',
);
$dictionary["Employee"]["fields"]["benefits"] = array(
    'name' => 'benefits',
    'type' => 'link',
    'relationship' => 'benefits_employees',
    'source' => 'non-db',
    'module' => 'Benefits',
    'bean_name' => 'Benefits',
    'vname' => 'LBL_RESPONSIBILITIES',
);
$dictionary["Employee"]["fields"]["onboardings"] = array(
    'name' => 'onboardings',
    'type' => 'link',
    'relationship' => 'onboardings_employee',
    'source' => 'non-db',
    'side' => 'right',
    'vname' => 'LBL_ONBOARDINGS',
);
$dictionary["Employee"]["fields"]["offboardings"] = array(
    'name' => 'offboardings',
    'type' => 'link',
    'relationship' => 'offboardings_employee',
    'source' => 'non-db',
    'side' => 'right',
    'vname' => 'LBL_OFFBOARDINGS',
);
$dictionary["Employee"]["fields"]["competencyratings"] = array(
    'name' => 'competencyratings',
    'type' => 'link',
    'relationship' => 'competencyratings_employee',
    'module' => 'CompetencyRatings',
    'bean_name' => 'CompetencyRatings',
    'source' => 'non-db',
    'vname' => 'LBL_COMPETENCYRATINGS',
);
$dictionary["Employee"]["fields"]["securitygroups_managers"] = array(
    'name' => 'securitygroups_managers',
    'type' => 'link',
    'relationship' => 'employees_securitygroups',
    'source' => 'non-db',
    'module' => 'SecurityGroups',
    'bean_name' => 'SecurityGroup',
    'vname' => 'LBL_SECURITYGROUPS_MANAGERS',
    'side' => 'right',
    'api-related-acl' => true,
);

$dictionary["Employee"]["fields"]["securitygroups_employees"] = array(
    'name' => 'securitygroups_employees',
    'type' => 'link',
    'relationship' => 'securitygroups_employees',
    'source' => 'non-db',
    'module' => 'SecurityGroups',
    'bean_name' => 'SecurityGroup',
    'vname' => 'LBL_SECURITYGROUPS_EMPLOYEES',
    'id_name' => 'securitygroup_id',
    'api-related-acl' => true,
);
$dictionary["Employee"]["fields"]["securitygroup_name"] = array(
    'name' => 'securitygroup_name',
    'type' => 'relate',
    'source' => 'non-db',
    'vname' => 'LBL_SECURITYGROUP_NAME',
    'save' => true,
    'id_name' => 'securitygroup_id',
    'link' => 'securitygroups_employees',
    'module' => 'SecurityGroups',
    'table' => 'securitygroups',
    'rname' => 'name',
);
$dictionary["Employee"]["fields"]["securitygroup_id"] = array(
    'name' => 'securitygroup_id',
    'relationship' => 'securitygroups_employees',
    'type' => 'link',
    'vname' => 'LBL_SECURITYGROUP_ID',
    'dbType' => 'id',
    'join_name' => 'securitygroups_employees',
    'api-related-acl' => true,
);
$dictionary["Employee"]["fields"]["certificates"] = array(
    'name' => 'certificates',
    'type' => 'link',
    'relationship' => 'certificates_employee',
    'source' => 'non-db',
    'side' => 'right',
    'vname' => 'LBL_CERTIFICATES',
);
$dictionary["Employee"]["fields"]["applications"] = array(
    'name' => 'applications',
    'type' => 'link',
    'relationship' => 'applications_employee',
    'source' => 'non-db',
    'side' => 'right',
    'vname' => 'LBL_APPLICATIONS_SUBPANEL',
);

$dictionary["Employee"]["fields"]["prospect_lists"] = array(
    'name' => 'prospect_lists',
    'type' => 'link',
    'relationship' => 'prospect_list_employees',
    'module' => 'ProspectLists',
    'source' => 'non-db',
    'vname' => 'LBL_PROSPECT_LIST',
);
$dictionary["Employee"]["fields"]["allocations_employees"] = array(
    'name' => "allocations_employees",
    'type' => 'link',
    'relationship' => "allocations_employees",
    'source' => 'non-db',
    'module' => 'Allocations',
    'bean_name' => 'Allocations',
    'vname' => 'LBL_LINKED_ALLOCATIONS_TITLE',
);
$dictionary["Employee"]["fields"]["trainings"] = array(
    'name' => 'trainings',
    'type' => 'link',
    'relationship' => 'trainings_assigned_user',
    'source' => 'non-db',
    'module' => 'Trainings',
    'bean_name' => 'Trainings',
    'vname' => 'LBL_TRAININGS',
);
$dictionary["Employee"]["fields"]["tasks"] = array(
    'name' => 'tasks',
    'type' => 'link',
    'relationship' => 'tasks_assigned_user',
    'source' => 'non-db',
    'module' => 'Tasks',
    'bean_name' => 'Tasks',
    'vname' => 'LBL_TASKS',
);
$dictionary['Employee']['fields']['candidatures'] = array(
    'name' => 'candidatures',
    'type' => 'link',
    'relationship' => 'candidatures_employee',
    'source' => 'non-db',
    'module' => 'Candidatures',
    'bean_name' => 'Candidatures',
    'vname' => 'LBL_CANDIDATURES',
    'label' => 'LBL_CANDIDATURES',
);
$dictionary['Employee']['fields']['deputy'] = array(
    'name' => 'deputy',
    'type' => 'link',
    'relationship' => 'deputy_workschedules',
    'source' => 'non-db',
    'side' => 'left',
    'vname' => 'LBL_DEPUTY',
);


$dictionary["Employee"]["audited"] = true;
$dictionary["Employee"]["fields"]["employee_status"]["audited"] = true;
$dictionary["Employee"]["fields"]["first_name"]["audited"] = true;
$dictionary["Employee"]["fields"]["last_name"]["audited"] = true;
$dictionary["Employee"]["fields"]["position_name"]["audited"] = true;
$dictionary["Employee"]["fields"]["position_name"]["required"] = true;
$dictionary["Employee"]["fields"]["phone_work"]["audited"] = true;
$dictionary["Employee"]["fields"]["phone_mobile"]["audited"] = true;
$dictionary["Employee"]["fields"]["phone_home"]["audited"] = true;
$dictionary["Employee"]["fields"]["phone_fax"]["audited"] = true;
$dictionary["Employee"]["fields"]["phone_other"]["audited"] = true;
$dictionary["Employee"]["fields"]["securitygroup_name"]["audited"] = true;
$dictionary["Employee"]["fields"]["reports_to_name"]["audited"] = true;
$dictionary["Employee"]["fields"]["messenger_type"]["audited"] = true;
$dictionary["Employee"]["fields"]["messenger_id"]["audited"] = true;
$dictionary["Employee"]["fields"]["primary_address_street"]["audited"] = true;
$dictionary["Employee"]["fields"]["primary_address_city"]["audited"] = true;
$dictionary["Employee"]["fields"]["primary_address_state"]["audited"] = true;
$dictionary["Employee"]["fields"]["primary_address_country"]["audited"] = true;
$dictionary["Employee"]["fields"]["primary_address_postalcode"]["audited"] = true;
$dictionary["Employee"]["fields"]["business_role"]["audited"] = false;
$dictionary["Employee"]["fields"]["candidate_id"]["audited"] = false;

$dictionary['Employee']['fields']['birthdate'] = [
    'name' => 'birthdate',
    'label' => 'LBL_BIRTHDATE',
    'vname' => 'LBL_BIRTHDATE',
    'type' => 'date',
    'required' => false,
    'audited' => true,
    'mass_update' => false,
    'duplicate_merge' => '1',
    'reportable' => true,
    'importable' => true,
    'options' => 'date_range_search_dom',
    'enable_range_search' => '1',
    'comment' => 'The employee\'s date of birth',
];

$dictionary['Employee']['fields']['files'] = [
    'name' => 'files',
    'type' => 'link',
    'relationship' => 'employees_files',
    'source' => 'non-db',
    'module' => 'Files',
    'bean_name' => 'Files',
    'vname' => 'LBL_FILES',
    'label' => 'LBL_FILES',
];

$dictionary['Employee']['elasticsearch']['nested']['security_groups'] = [
    'link' => 'SecurityGroups',
    'fields' => array('id', 'name'),
];

$dictionary["Employee"]["fields"]["SecurityGroups"] = array(
    'name' => 'SecurityGroups',
    'type' => 'link',
    'relationship' => 'securitygroups_users_employees',
    'source' => 'non-db',
    'module' => 'SecurityGroups',
    'bean_name' => 'SecurityGroup',
    'vname' => 'LBL_SECURITYGROUPS',
    'api-related-acl' => true,
);
$dictionary["Employee"]['full_text_search_meta_field'] = 'position_name';
$dictionary["Employee"]['search_boost'] = 1.5;

$dictionary['Employee']['fields']['id']['comment'] = 'Record unique identifier';
$dictionary['Employee']['fields']['user_name']['comment'] = 'Name of the user associated with this record';
$dictionary['Employee']['fields']['user_hash']['comment'] = 'A hashed value used for user authentication and security purposes';
$dictionary['Employee']['fields']['system_generated_password']['comment'] = 'A flag indicating whether the employee\'s password was generated by the system';
$dictionary['Employee']['fields']['pwd_last_changed']['comment'] = 'The date when the employee last changed their password';
$dictionary['Employee']['fields']['authenticate_id']['comment'] = 'An identifier used for authentication purposes, possibly for external systems';
$dictionary['Employee']['fields']['sugar_login']['comment'] = 'The login timestamp for the SugarCRM/MintHCM system';
$dictionary['Employee']['fields']['first_name']['comment'] = 'The user\'s given or first name';
$dictionary['Employee']['fields']['last_name']['comment'] = 'The user\'s family or surname';
$dictionary['Employee']['fields']['date_indexed']['comment'] = 'The date when the record was indexed for search purposes';
$dictionary['Employee']['fields']['full_name']['comment'] = 'The complete name of the user, typically combining first and last names for display purposes';
$dictionary['Employee']['fields']['name']['comment'] = 'The name or title of the record';
$dictionary['Employee']['fields']['is_admin']['comment'] = 'A flag indicating whether the employee has administrative privileges in the system';
$dictionary['Employee']['fields']['external_auth_only']['comment'] = 'A flag indicating whether the employee can only authenticate using external authentication methods';
$dictionary['Employee']['fields']['receive_notifications']['comment'] = 'A flag indicating whether the employee should receive system notifications';
$dictionary['Employee']['fields']['description']['comment'] = 'A detailed description of the record';
$dictionary['Employee']['fields']['date_entered']['comment'] = 'The date when the record was created';
$dictionary['Employee']['fields']['date_modified']['comment'] = 'The date when the record was last modified';
$dictionary['Employee']['fields']['modified_user_id']['comment'] = 'The unique identifier of the user who last modified the record';
$dictionary['Employee']['fields']['modified_by_name']['comment'] = 'The name of the user who last modified the record';
$dictionary['Employee']['fields']['created_by']['comment'] = 'The unique identifier of the user who created the record';
$dictionary['Employee']['fields']['created_by_name']['comment'] = 'The name of the user who created the record';
$dictionary['Employee']['fields']['title']['comment'] = 'The job title or professional designation of the user within the organization';
$dictionary['Employee']['fields']['photo']['comment'] = 'A profile image or photograph of the user for identification and personalization';
$dictionary['Employee']['fields']['department']['comment'] = 'The organizational department or division where the user is assigned';
$dictionary['Employee']['fields']['phone_home']['comment'] = 'The user\'s home telephone number for personal contact';
$dictionary['Employee']['fields']['phone_mobile']['comment'] = 'The user\'s mobile or cellular phone number for immediate contact';
$dictionary['Employee']['fields']['phone_work']['comment'] = 'The user\'s work or office telephone number for business communications';
$dictionary['Employee']['fields']['phone_other']['comment'] = 'An additional or alternative telephone number for the user';
$dictionary['Employee']['fields']['phone_fax']['comment'] = 'The user\'s fax number for document transmission';
$dictionary['Employee']['fields']['status']['comment'] = 'The current employment status of the employee (e.g., Active, Inactive, Terminated)';
$dictionary['Employee']['fields']['primary_address_street']['comment'] = 'The street address of the user\'s primary residence or mailing address';
$dictionary['Employee']['fields']['primary_address_city']['comment'] = 'The city component of the user\'s primary address';
$dictionary['Employee']['fields']['primary_address_state']['comment'] = 'The state or province component of the user\'s primary address';
$dictionary['Employee']['fields']['primary_address_country']['comment'] = 'The country component of the user\'s primary address';
$dictionary['Employee']['fields']['primary_address_postalcode']['comment'] = 'The postal or ZIP code component of the user\'s primary address';
$dictionary['Employee']['fields']['UserType']['comment'] = 'The type of user account associated with this employee record';
$dictionary['Employee']['fields']['deleted']['comment'] = 'A flag indicating whether the record has been deleted';
$dictionary['Employee']['fields']['portal_only']['comment'] = 'A flag indicating whether the employee has access only to the customer portal';
$dictionary['Employee']['fields']['show_on_employees']['comment'] = 'A flag indicating whether this employee should be displayed in employee lists';
$dictionary['Employee']['fields']['employee_status']['comment'] = 'The specific status of the employee within the HR context';
$dictionary['Employee']['fields']['messenger_id']['comment'] = 'The employee\'s instant messaging identifier';
$dictionary['Employee']['fields']['messenger_type']['comment'] = 'The type of instant messaging service used by the employee';
$dictionary['Employee']['fields']['reports_to_id']['comment'] = 'The unique identifier of the employee\'s direct supervisor or manager';
$dictionary['Employee']['fields']['reports_to_name']['comment'] = 'The name of the employee\'s direct supervisor or manager';
$dictionary['Employee']['fields']['email1']['comment'] = 'The primary email address of the user';
$dictionary['Employee']['fields']['email_link_type']['comment'] = 'The type of email link or connection associated with the employee';
$dictionary['Employee']['fields']['editor_type']['comment'] = 'The preferred text editor type for the employee in the system';
$dictionary['Employee']['fields']['business_role']['comment'] = 'The business role or function of the employee within the organization';
$dictionary['Employee']['fields']['is_group']['comment'] = 'A flag indicating whether this record represents a group rather than an individual employee';
$dictionary['Employee']['fields']['c_accept_status_fields']['comment'] = 'Custom fields related to acceptance status for candidates';
$dictionary['Employee']['fields']['m_accept_status_fields']['comment'] = 'Meeting-related fields for acceptance status';
$dictionary['Employee']['fields']['accept_status_id']['comment'] = 'The unique identifier for the acceptance status';
$dictionary['Employee']['fields']['accept_status_name']['comment'] = 'The name or description of the acceptance status';
$dictionary['Employee']['fields']['securitygroup_noninher_fields']['comment'] = 'Security group fields that are not inherited by child records';
$dictionary['Employee']['fields']['securitygroup_noninherit_id']['comment'] = 'The unique identifier for non-inherited security group settings';
$dictionary['Employee']['fields']['securitygroup_noninheritable']['comment'] = 'A flag indicating whether the security group settings can be inherited';
$dictionary['Employee']['fields']['securitygroup_primary_group']['comment'] = 'The primary security group to which the employee belongs';
$dictionary['Employee']['fields']['factor_auth']['comment'] = 'Two-factor authentication settings for the employee';
$dictionary['Employee']['fields']['factor_auth_interface']['comment'] = 'The interface or method used for two-factor authentication';
$dictionary['Employee']['fields']['position_name']['comment'] = 'The name of the employee\'s position or job role';
$dictionary['Employee']['fields']['position_id']['comment'] = 'The unique identifier of the employee\'s position';
$dictionary['Employee']['fields']['candidate_name']['comment'] = 'The name of the candidate associated with this employee record';
$dictionary['Employee']['fields']['securitygroup_name']['comment'] = 'The name of the security group assigned to the employee';
$dictionary['Employee']['fields']['forced_tabs_dashboard_name']['comment'] = 'The name of the dashboard with forced tabs for this employee';
$dictionary['Employee']['fields']['forced_tabs_dashboard_id']['comment'] = 'The unique identifier of the dashboard with forced tabs';
$dictionary['Employee']['fields']['locked_dashboard_name']['comment'] = 'The name of the locked dashboard assigned to the employee';
$dictionary['Employee']['fields']['locked_dashboard_id']['comment'] = 'The unique identifier of the locked dashboard';
$dictionary['Employee']['fields']['users_one_time_default_dashboards_name']['comment'] = 'The name of the one-time default dashboard for new users';
$dictionary['Employee']['fields']['one_time_default_dashboard_id']['comment'] = 'The unique identifier of the one-time default dashboard';
$dictionary['Employee']['fields']['app_tokens']['comment'] = 'Application tokens for API access or authentication';
$dictionary['Employee']['fields']['workschedule_type']['comment'] = 'The type of work schedule assigned to the employee';
