<?php

namespace MintMCP\Server\Tool;

use MintMCP\Capabilities\Resources\SearchRecordsResource;

/**
 * MCP-only presentation metadata for a tool: which MCP app renders its result, and where
 * that app may show up.
 *
 * This deliberately does not live in `ToolSchema`. `getSchema()` describes what the tool is
 * and what it accepts, which is the same for an agent and for MCP; binding a tool to an MCP
 * app is a fact about this protocol and means nothing outside it.
 */
final class McpToolMetadata
{
    /**
     * @return array<string, array<string, mixed>>
     */
    private static function map(): array
    {
        return [
            'search_records' => [
                'ui' => [
                    'resourceUri' => SearchRecordsResource::URI,
                    'visibility' => ['model', 'app'],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null null for every tool that has no MCP app bound to it,
     *                                   which today is all of them but one
     */
    public static function for(string $tool_name): ?array
    {
        return self::map()[$tool_name] ?? null;
    }
}
