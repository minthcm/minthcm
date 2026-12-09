<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

/**
 * Layer 1 of the tool registry: the tools MintHCM itself ships.
 *
 * This is product code, so it loads before — and independently of — the
 * compiled package and deployment layers, which means a missing Quick Repair
 * and Rebuild never leaves the instance without the product's own tools.
 * AiToolsLoader reads this file first; see legacy/include/AI/README.md for the
 * layer order, the entry shape and how a later layer overrides an entry here.
 *
 * Implementations are autoloaded (MintHCM\AI\ prefix, include/AI/bootstrap.php).
 */

$mint_ai_tools['browse_documentation'] = [
    'object' => new \MintHCM\AI\Tools\Implementations\BrowseDocumentationTool(),
];

$mint_ai_tools['count_records'] = [
    'object' => new \MintHCM\AI\Tools\Implementations\CountRecordsTool(),
];

$mint_ai_tools['create_record'] = [
    'object' => new \MintHCM\AI\Tools\Implementations\CreateRecordTool(),
];

$mint_ai_tools['create_relationship'] = [
    'object' => new \MintHCM\AI\Tools\Implementations\CreateRelationshipTool(),
];

$mint_ai_tools['delete_record'] = [
    'object' => new \MintHCM\AI\Tools\Implementations\DeleteRecordTool(),
];

$mint_ai_tools['delete_relationship'] = [
    'object' => new \MintHCM\AI\Tools\Implementations\DeleteRelationshipTool(),
];

$mint_ai_tools['execute_report'] = [
    'object' => new \MintHCM\AI\Tools\Implementations\ExecuteKReportTool(),
];

$mint_ai_tools['get_documentation_entry'] = [
    'object' => new \MintHCM\AI\Tools\Implementations\GetDocumentationEntryTool(),
];

$mint_ai_tools['get_module_fields'] = [
    'object' => new \MintHCM\AI\Tools\Implementations\GetModuleFieldsTool(),
];

$mint_ai_tools['get_module_names'] = [
    'object' => new \MintHCM\AI\Tools\Implementations\GetModuleNamesTool(),
];

$mint_ai_tools['get_report_details'] = [
    'object' => new \MintHCM\AI\Tools\Implementations\GetKReportDetailsTool(),
];

$mint_ai_tools['list_relationships'] = [
    'object' => new \MintHCM\AI\Tools\Implementations\ListRelationshipsTool(),
];

$mint_ai_tools['list_reports'] = [
    'object' => new \MintHCM\AI\Tools\Implementations\ListKReportsTool(),
];

$mint_ai_tools['search_records'] = [
    'object' => new \MintHCM\AI\Tools\Implementations\SearchRecordsTool(),
];

$mint_ai_tools['sum_records'] = [
    'object' => new \MintHCM\AI\Tools\Implementations\SumRecordsTool(),
];

$mint_ai_tools['update_record'] = [
    'object' => new \MintHCM\AI\Tools\Implementations\UpdateRecordTool(),
];
