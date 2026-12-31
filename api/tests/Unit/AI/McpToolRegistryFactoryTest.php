<?php

namespace MintHCM\Tests\Unit\AI;

use MintHCM\AI\Tools\McpToolRegistryFactory;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/LegacyAiToolsTestSupport.php';

final class McpToolRegistryFactoryTest extends TestCase
{
    use LegacyAiToolsTestSupport;

    protected function setUp(): void
    {
        $this->createInstanceRoot();
    }

    protected function tearDown(): void
    {
        $this->removeInstanceRoot();
    }

    public function testTheBuiltInsAreRegisteredEvenWithoutAnyCompiledPackageFile(): void
    {
        $registry = McpToolRegistryFactory::create($this->instance_root);

        self::assertTrue($registry->has('search_records'));
        self::assertTrue($registry->has('count_records'));
        self::assertCount(16, $registry->getAll());
    }

    public function testItAsksTheLoaderForItsOwnTargetOnly(): void
    {
        $this->compilePackages(
            $this->contribution('agents_only', 'agents_only', "['*' => false, 'agents' => true]")
            . $this->contribution('mcp_only', 'mcp_only', "['*' => false, 'mcp' => true]")
        );

        $registry = McpToolRegistryFactory::create($this->instance_root);

        self::assertTrue($registry->has('mcp_only'));
        self::assertFalse($registry->has('agents_only'));
    }

    public function testAPackageContributionCanNarrowABuiltInToExcludeMcp(): void
    {
        $this->compilePackages("\$mint_ai_tools['search_records']['used_by']['mcp'] = false;\n");

        $registry = McpToolRegistryFactory::create($this->instance_root);

        self::assertFalse($registry->has('search_records'));
    }

    public function testRegistersTheToolUnderTheNameTheToolItselfReports(): void
    {
        $this->compilePackages($this->contribution('whatever_the_key_says', 'the_name_the_tool_reports'));

        $registry = McpToolRegistryFactory::create($this->instance_root);

        self::assertTrue($registry->has('the_name_the_tool_reports'));
        self::assertFalse($registry->has('whatever_the_key_says'));
    }
}
