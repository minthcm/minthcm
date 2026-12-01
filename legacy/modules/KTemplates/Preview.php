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

if ( !defined('sugarEntry') || !sugarEntry )
   die('Not A Valid Entry Point');

if ( !isset($_REQUEST['template']) || $_REQUEST['template'] == '' ) {
   echo "No templated id provided!";
   exit;
}
if ( !isset($_REQUEST['module_name']) || $_REQUEST['module_name'] == '' ) {
   echo "No module name provided!";
   exit;
}
// Mint start #201176
// Both values come straight from the request and are used to build a path / load a record:
// accept plain strings only (template[]=... would otherwise raise warnings on concatenation).
if ( !is_string($_REQUEST['template']) || !is_string($_REQUEST['module_name']) ) {
   die('Invalid request');
}
// Mint end #201176

require_once('include/utils/db_utils.php');
// Mint start #201176
// include/tcpdf/gen_preview.php was removed with the SuiteCRM 7.13.4 upgrade (#121268) and nothing here uses it:
// TemplateEngine::getPDFHeader() loads TCPDF itself. Requiring the missing file made every preview fail.
// require_once('include/tcpdf/gen_preview.php');
// Mint end #201176

global $beanList, $beanFiles, $focus, $pdftemplate, $app_strings, $timedate, $app_list_strings, $sugar_config;
require_once 'modules/KReports/Plugins/Integration/kpdfexport/templates_engine.php';
// Mint start #201176
// The preview is a KTemplates action: require the same view access as the KTemplates detail view.
if ( !ACLController::checkAccess('KTemplates', 'view', true) ) {
   sugar_die($app_strings['ERROR_NO_RECORD']);
}
// Mint end #201176
$templateDir = 'modules/KReports/Plugins/Integration/kpdfexport/templates/';
$templatePath = $templateDir . $_REQUEST['template'] . '.html';
// Confine the request-controlled template name to the templates directory,
// mirroring the realpath guard already used by the KReports exporter.
$resolvedTemplate = realpath($templatePath);
$resolvedDir = realpath($templateDir);
if ($resolvedTemplate === false || $resolvedDir === false
   || strpos($resolvedTemplate, $resolvedDir . DIRECTORY_SEPARATOR) !== 0) {
   die('Invalid template');
}
$file = file_get_contents($resolvedTemplate);
$tempEngine = new TemplateEngine($file);
$focus = new KReport();
$focus = $focus->retrieve($_REQUEST['module_name']);
// Mint start #201176
// module_name is the id of the KReport the template is bound to (KTemplates.relatedmodule):
// the report has to exist and the user has to be allowed to view it.
if ( empty($focus->id) || !$focus->ACLAccess('view') ) {
   sugar_die($app_strings['ERROR_NO_RECORD']);
}
$field_array = $tempEngine->getFieldArray($focus);
// HTML preview of the template source (KTemplates detail view, "Switch to HTML"). It used to load the
// template file directly over HTTP, which bypassed the access checks above; direct access is now denied.
if ( isset($_REQUEST['format']) && 'html' === $_REQUEST['format'] ) {
   header('Content-Type: text/html; charset=UTF-8');
   echo $file;
   sugar_cleanup(true);
}
// Mint end #201176

$pdf = $tempEngine->getPDFHeader();
$html = $tempEngine->getPreview($field_array['fieldArray']);
$pdf->AddPage('P', 'A4');
$pdf->writeHTML($html, true, false, true, false, '');
$pdf->Output();

// Mint start #201176
// check_record() removed: it was never called and could not work (no `global $current_user, $app_strings`).
// Access is enforced above with ACLController::checkAccess() and $focus->ACLAccess().
// Mint end #201176

?>