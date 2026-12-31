<?php

namespace MintHCM\Tests\Unit\AI;

use MintHCM\AI\Tools\ToolInterface;
use MintHCM\AI\Tools\ToolResult;
use MintHCM\AI\Tools\ToolSchema;

/**
 * Bootstraps the legacy AI tool classes for the unit tests.
 *
 * Two things stand in the way of testing them the usual way. `api/tests/bootstrap.php`
 * only loads the API's Composer autoloader, which knows nothing about `legacy/include/`,
 * and every class under `MintHCM\AI\` refuses to load unless `sugarEntry` is defined.
 * So the entry point is declared and the legacy autoloader is registered here, once,
 * before any test touches those classes.
 */
if (!defined('sugarEntry')) {
    define('sugarEntry', true);
}

require_once __DIR__ . '/../../../../legacy/include/AI/bootstrap.php';

/**
 * A tool that exists only to be contributed, loaded and counted. `getSchema()` and
 * `execute()` are never reached: the loader looks at the interface and at `getName()`,
 * and nothing else.
 */
final class FakeAiTool implements ToolInterface
{
    public function __construct(private readonly string $tool_name)
    {
    }

    public function getName(): string
    {
        return $this->tool_name;
    }

    public function getSchema(): ToolSchema
    {
        return new ToolSchema($this->tool_name, 'Fake tool.', ['type' => 'object', 'properties' => []]);
    }

    public function execute(array $params): ToolResult
    {
        return ToolResult::ok('');
    }
}

/**
 * Stands in for `$GLOBALS['log']`, which the loader writes to and which the tests read
 * back — the log is the only place a skipped contribution shows up.
 */
final class CollectingLogger
{
    /** @var list<string> */
    public array $messages = [];

    public function fatal(string $message): void
    {
        $this->messages[] = $message;
    }

    public function warning(string $message): void
    {
        $this->messages[] = $message;
    }
}

/**
 * Writes contribution files into a throwaway instance tree and hands the loader its
 * root, instead of writing into the real `legacy/custom/application/Ext/MintAITools/`
 * — which on a developer machine holds the compiled file of a working instance.
 */
trait LegacyAiToolsTestSupport
{
    private string $instance_root;

    private CollectingLogger $logger;

    private function createInstanceRoot(): void
    {
        $this->instance_root = sys_get_temp_dir() . '/mint_ai_tools_' . uniqid();
        mkdir($this->instance_root . '/custom/application/Ext/MintAITools', 0777, true);
        mkdir($this->instance_root . '/custom/application/Ext/CustomMintAITools', 0777, true);

        $this->logger = new CollectingLogger();
        $GLOBALS['log'] = $this->logger;
    }

    /** @return list<string> */
    private function logMessages(): array
    {
        return $this->logger->messages;
    }

    private function removeInstanceRoot(): void
    {
        unset($GLOBALS['log']);
        $this->removeDirectory($this->instance_root);
    }

    /** Stands in for Quick Repair and Rebuild on the package layer (MintAITools). */
    private function compilePackages(string $body): void
    {
        $this->writeCompiled('MintAITools/mintaitools.ext.php', $body);
    }

    /** Stands in for Quick Repair and Rebuild on the deployment layer (CustomMintAITools). */
    private function compileProject(string $body): void
    {
        $this->writeCompiled('CustomMintAITools/custom_mintaitools.ext.php', $body);
    }

    /** The body is everything after `<?php`, unless it opens with one itself. */
    private function writeCompiled(string $relative_path, string $body): void
    {
        $contents = str_starts_with(ltrim($body), '<?php') ? $body : "<?php\n" . $body;

        file_put_contents(
            $this->instance_root . '/custom/application/Ext/' . $relative_path,
            $contents
        );
    }

    /** One contribution in the shape the mechanism documents. */
    private function contribution(string $key, string $tool_name, ?string $used_by = null): string
    {
        $entry = "['object' => new " . FakeAiTool::class . "('$tool_name')"
            . ($used_by === null ? '' : ", 'used_by' => $used_by")
            . ']';

        return "\$mint_ai_tools['$key'] = $entry;\n";
    }

    /** A contribution with no wrapping array at all — accepted, and available to both products. */
    private function bareContribution(string $key, string $tool_name): string
    {
        return "\$mint_ai_tools['$key'] = new " . FakeAiTool::class . "('$tool_name');\n";
    }

    /** Something that is not a tool at all, compiled into our load path by a broken package. */
    private function foreignContribution(string $key): string
    {
        return "\$mint_ai_tools['$key'] = ['object' => new \\stdClass()];\n";
    }

    private function packageChannelContribution(string $key, string $tool_name): string
    {
        return "\$ai_tools['$key'] = ['object' => new " . FakeAiTool::class . "('$tool_name')];\n";
    }

    private function removeDirectory(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        foreach (scandir($path) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $full = $path . '/' . $entry;
            is_dir($full) ? $this->removeDirectory($full) : unlink($full);
        }

        rmdir($path);
    }
}
