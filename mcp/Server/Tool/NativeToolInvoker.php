<?php

namespace MintMCP\Server\Tool;

use Mcp\Schema\Content\TextContent;
use Mcp\Schema\Request\CallToolRequest;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Server\RequestContext;
use MintHCM\AI\Tools\ToolInterface;
use MintHCM\AI\Tools\ToolResult;

/**
 * Runs one native MintHCM tool on behalf of the MCP server.
 *
 * What a tool is, what it is called and what it accepts lives in
 * `MintHCM\AI\Tools\ToolInterface` and nowhere else. This class is what is genuinely
 * MCP's own business and used to be spread across sixteen wrapper classes: switching
 * the working directory into the legacy context, and turning a `ToolResult` into a
 * `CallToolResult`.
 *
 * ## Why the handler takes a RequestContext instead of the tool's parameters
 *
 * `ReferenceHandler::prepareArguments()` binds a handler's arguments by PHP parameter
 * name, through reflection — which is exactly the mechanism that forced every tool to
 * restate its parameters as a typed method signature. A generic `array $params` handler
 * would simply not be given the call arguments.
 *
 * `RequestContext` is the one parameter the SDK injects outside that binding, and the
 * request it carries holds the full argument map. So the handler takes the context and
 * reads the arguments off it.
 *
 * ## Why it is registered as a first-class callable
 *
 * `HandlerResolver::resolve()` rejects `[$object, 'method']` — it requires a class-string
 * in the first position. A `Closure` it accepts, and reflects over directly, so each tool
 * is registered as `$invoker(...)`.
 */
final class NativeToolInvoker
{
    public function __construct(
        private readonly ToolInterface $tool,
    ) {
    }

    public function __invoke(RequestContext $context): CallToolResult
    {
        $request = $context->getRequest();
        $arguments = $request instanceof CallToolRequest ? $request->arguments : [];

        return self::inLegacyContext(fn(): CallToolResult => $this->adapt($this->tool->execute($arguments)));
    }

    private function adapt(ToolResult $result): CallToolResult
    {
        if (!$result->success) {
            return new CallToolResult(
                content: [new TextContent($result->error ?? $result->output)],
                isError: true,
            );
        }

        return new CallToolResult(
            content: [new TextContent($result->output)],
            isError: false,
            structuredContent: $result->structured_content,
        );
    }

    /**
     * Executes the callback with the working directory set to the legacy instance, which
     * every tool implementation assumes, and always switches back.
     *
     * Public and static because the server needs it too: building the tool list calls
     * `getSchema()`, and `browse_documentation` builds its description and its category
     * enum from the database.
     *
     * @template T
     *
     * @param callable():T $callback
     *
     * @return T
     */
    public static function inLegacyContext(callable $callback): mixed
    {
        if (!chdir('../legacy')) {
            throw new \RuntimeException('Failed to change directory to legacy context.');
        }

        try {
            return $callback();
        } finally {
            if (!chdir('../mcp')) {
                throw new \RuntimeException('Failed to restore MCP working directory.');
            }
        }
    }
}
