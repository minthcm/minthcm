<?php

/**
 * MintHCM MCP entry-point
 * ──────────────────────
 */

if (!defined('sugarEntry')) {
    define('sugarEntry', true);
}
// MCP responses must stay valid JSON: PHP errors go to the logs, never to the output.
// Set before entryPoint.php, so warnings raised while it loads are covered too.
ini_set('display_errors', '0');
define('MINT_ERRORS_LOG_ONLY', true);
chdir('../legacy/');
require_once 'include/entryPoint.php';
require_once 'include/AI/bootstrap.php';
chdir('../mcp/');
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/../api/vendor/autoload.php';

require_once __DIR__ . '/MCPApp.php';
(new \MintMCP\MCPApp())->run();