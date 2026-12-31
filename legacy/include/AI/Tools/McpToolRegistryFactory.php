<?php

namespace MintHCM\AI\Tools;

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

use MintHCM\AI\Tools\Registration\AiToolsLoader;

/**
 * Builds the tool registry for MintHCM's own MCP server — the one product the
 * core itself ships and therefore the only consumer identifier it knows about.
 *
 * There is no hardcoded catalog: every tool, built-in or third-party, is
 * loaded by `Registration\AiToolsLoader` — see that class and
 * include/AI/README.md.
 */
final class McpToolRegistryFactory
{
    /**
     * The only 'used_by' identifier the core product knows about — its own
     * MCP server. Any other identifier belongs to a product installed on top
     * of MintHCM, not to the core.
     */
    public const TARGET = 'mcp';

    /**
     * @param string|null $instance_root Passed straight to the loader; see AiToolsLoader::load().
     */
    public static function create(?string $instance_root = null): ToolRegistry
    {
        $registry = new ToolRegistry();

        foreach (AiToolsLoader::load(self::TARGET, $instance_root) as $tool) {
            $registry->register($tool);
        }

        return $registry;
    }
}
