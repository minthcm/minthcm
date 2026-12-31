<?php

namespace MintMCP;

use JsonException;
use Mcp\Server;
use Mcp\Server\Builder;
use MintHCM\AI\Tools\McpToolRegistryFactory;
use MintHCM\AI\Tools\ToolInterface;
use MintMCP\Auth\AuthManager;
use MintMCP\Auth\OAuth2Server;
use MintMCP\Server\DatabaseSessionStore;
use MintMCP\Server\Tool\McpToolMetadata;
use MintMCP\Server\Tool\NativeToolInvoker;

final class MCPApp
{
    public function run(): void
    {
        require_once __DIR__.'/bootstrap.php';
        chdir(__DIR__);
        $this->handleCors();
        $this->handleNonMcpRequests();

        logger()->info('Starting MintHCM MCP Server...');
        $headers = getallheaders();
        $authManager = $this->authenticate($headers);
        if (!$authManager->validate()) {
            $oauth2Server = OAuth2Server::getInstance();
            $oauth2Server->sendOAuthChallenge();
            exit(1);
        }

        # Fixme: Migrate from custom oauth2 server to use oauth Middleware when mcp-sdk will be updated to support it (https://github.com/modelcontextprotocol/php-sdk/milestone/5)
        $builder = Server::builder()
            ->setServerInfo('MintHCM MCP Server', '1.0.0', 'MintHCM MCP Server');

        $this->registerTools($builder);

        $server = $builder
            ->setInstructions(
                "This MCP server provides tools to search, create, update, and delete records across MintHCM modules.\n\n" .
                "## Documentation-first workflow\n" .
                "Before your first create, update or delete in a module during a conversation, check the built-in documentation:\n" .
                "1. Call browse_documentation for each category to see the entry titles.\n" .
                "2. Call get_documentation_entry only for entries about that module or the task at hand.\n" .
                "3. If an entry describes a process for the task, follow it step by step, including the decisions it asks you to confirm with the user.\n" .
                "Reuse what you have already read in the conversation instead of checking again."
            )
            ->setContainer(container())
            ->setSession(new DatabaseSessionStore())
            ->setLogger(logger())
            // Tools no longer come from discovery — see registerTools(). Resources still do:
            // SearchRecordsResource is registered this way and nothing else scans for it.
            ->setDiscovery(__DIR__, ['Capabilities/Resources'], ['vendor', 'sessions'])
            ->build();

        try {
            $result = $server->run(transport());
        } catch (JsonException $e) {
            logger()->warning('Invalid JSON received by MCP transport.', ['message' => $e->getMessage()]);
            http_response_code(400);
            header('Content-Type: application/json');
            echo json_encode([
                'jsonrpc' => '2.0',
                'id' => null,
                'error' => ['code' => -32700, 'message' => 'Parse error'],
            ]);
            exit(0);
        }

        logger()->info('Server listener stopped gracefully.', ['result' => $result]);

        shutdown($result);
    }

    /**
     * Registers every tool MintHCM declares for this product.
     *
     * The list is built at runtime from the "MintAITools" contributions — see
     * `MintHCM\AI\Tools\Registration\AiToolsLoader` and legacy/include/AI/README.md — and
     * `getSchema()` is the single source of truth for a tool's name, description and
     * parameters. There is nothing left for the server to restate.
     *
     * Two things are not obvious:
     *
     *  - the list is built inside the legacy context, because `browse_documentation` reads
     *    its categories from the database while producing its schema;
     *  - the schema goes in via `toArray()`, not raw: PHP serialises an empty `properties`
     *    as `[]`, and the SDK's JSON Schema validator rejects that with "properties must be
     *    an object". `ToolSchema::toArray()` is where that normalisation already lives.
     */
    private function registerTools(Builder $builder): void
    {
        /** @var list<array{tool: ToolInterface, schema: array<string, mixed>}> $registrations */
        $registrations = NativeToolInvoker::inLegacyContext(static function (): array {
            $registrations = [];

            foreach (McpToolRegistryFactory::create()->getAll() as $tool) {
                $registrations[] = ['tool' => $tool, 'schema' => $tool->getSchema()->toArray()];
            }

            return $registrations;
        });

        foreach ($registrations as $registration) {
            $invoker = new NativeToolInvoker($registration['tool']);
            $schema = $registration['schema'];

            $builder->addTool(
                $invoker(...),
                $schema['name'],
                $schema['description'],
                null,
                $schema['parameters'],
                meta: McpToolMetadata::for($schema['name']),
            );
        }
    }

    private function handleCors(): void
    {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Allow-Headers: Authorization, Content-Type, Accept');

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
            http_response_code(200);
            exit(0);
        }
    }

    private function handleNonMcpRequests(): void
    {
        if ('cli' === \PHP_SAPI) {
            return;
        }

        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if ($method === 'GET') {
            $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
            if (str_contains($accept, 'text/event-stream')) {
                return;
            }
            header('Content-Type: application/json');
            echo json_encode(['status' => 'online', 'version' => '1.1.0']);
            exit(0);
        }

        if ($method !== 'POST') {
            http_response_code(405);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'method not allowed']);
            exit(0);
        }
    }

    private function authenticate(array $headers): AuthManager
    {
        $auth = $headers['Authorization'] ?? $headers['authorization'] ?? null;
        if (!$auth || !preg_match('/Bearer\s+(\S+)/', $auth, $matches)) {
            $oauth2Server = OAuth2Server::getInstance();
            $oauth2Server->sendOAuthChallenge();
            exit(1);
        }

        $token = $matches[1];
        return AuthManager::getInstance($token);
    }

}