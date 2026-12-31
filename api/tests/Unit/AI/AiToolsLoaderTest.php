<?php

namespace MintHCM\Tests\Unit\AI;

use MintHCM\AI\Tools\Registration\AiToolsLoader;
use MintHCM\AI\Tools\ToolInterface;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/LegacyAiToolsTestSupport.php';

final class AiToolsLoaderTest extends TestCase
{
    use LegacyAiToolsTestSupport;

    /** The sixteen built-ins living in legacy/include/AI/Tools/Contributions/, alphabetically —
     *  the order glob() returns them in. */
    private const BUILT_INS = [
        'browse_documentation',
        'count_records',
        'create_record',
        'create_relationship',
        'delete_record',
        'delete_relationship',
        'execute_report',
        'get_documentation_entry',
        'get_module_fields',
        'get_module_names',
        'get_report_details',
        'list_relationships',
        'list_reports',
        'search_records',
        'sum_records',
        'update_record',
    ];

    protected function setUp(): void
    {
        $this->createInstanceRoot();
    }

    protected function tearDown(): void
    {
        $this->removeInstanceRoot();
    }

    public function testBuiltInsArePresentEvenWithoutACompiledPackageFile(): void
    {
        self::assertSame(self::BUILT_INS, $this->namesOf(AiToolsLoader::load(null, $this->instance_root)));
        self::assertSame([], $this->logMessages());
    }

    public function testABrokenPackageContributionDoesNotTakeTheBuiltInsWithIt(): void
    {
        $this->compilePackages('<?php throw new \RuntimeException("contribution blew up");');

        self::assertSame(self::BUILT_INS, $this->namesOf(AiToolsLoader::load(null, $this->instance_root)));
        self::assertCount(1, $this->logMessages());
        self::assertStringContainsString('could not be loaded and were skipped', $this->logMessages()[0]);
        self::assertStringContainsString('contribution blew up', $this->logMessages()[0]);
    }

    public function testSkipsAndLogsAContributionThatIsNotAToolInterface(): void
    {
        $this->compilePackages($this->contribution('ok_tool', 'ok_tool') . $this->foreignContribution('foreign'));

        self::assertSame(
            [...self::BUILT_INS, 'ok_tool'],
            $this->namesOf(AiToolsLoader::load(null, $this->instance_root))
        );
        self::assertCount(1, $this->logMessages());
        self::assertStringContainsString('does not implement', $this->logMessages()[0]);
        self::assertStringContainsString('stdClass', $this->logMessages()[0]);
    }

    public function testAContributionWithoutUsedByServesEveryConsumer(): void
    {
        $this->compilePackages($this->contribution('both_tool', 'both_tool'));

        self::assertContains('both_tool', $this->namesOf(AiToolsLoader::load('agents', $this->instance_root)));
        self::assertContains('both_tool', $this->namesOf(AiToolsLoader::load('mcp', $this->instance_root)));
        self::assertContains('both_tool', $this->namesOf(AiToolsLoader::load('anything', $this->instance_root)));
    }

    public function testAnEmptyUsedByMapServesEveryConsumer(): void
    {
        $this->compilePackages($this->contribution('empty_tool', 'empty_tool', '[]'));

        self::assertContains('empty_tool', $this->namesOf(AiToolsLoader::load('agents', $this->instance_root)));
        self::assertContains('empty_tool', $this->namesOf(AiToolsLoader::load('mcp', $this->instance_root)));
    }

    public function testUsedByMapDeniesASpecificConsumerAndDefaultsEveryoneElseToTrue(): void
    {
        $this->compilePackages($this->contribution('agents_denied', 'agents_denied', "['agents' => false]"));

        self::assertNotContains(
            'agents_denied',
            $this->namesOf(AiToolsLoader::load('agents', $this->instance_root))
        );
        self::assertContains('agents_denied', $this->namesOf(AiToolsLoader::load('mcp', $this->instance_root)));
        self::assertContains('agents_denied', $this->namesOf(AiToolsLoader::load('anything', $this->instance_root)));
    }

    public function testUsedByStarSetsTheDefaultForUnlistedConsumers(): void
    {
        $this->compilePackages($this->contribution('closed_list', 'closed_list', "['*' => false, 'mcp' => true]"));

        self::assertContains('closed_list', $this->namesOf(AiToolsLoader::load('mcp', $this->instance_root)));
        self::assertNotContains(
            'closed_list',
            $this->namesOf(AiToolsLoader::load('agents', $this->instance_root))
        );
        self::assertNotContains(
            'closed_list',
            $this->namesOf(AiToolsLoader::load('anything_else', $this->instance_root))
        );
    }

    public function testUsedByAsAListIsRejectedWithAFatalLogWhenATargetIsGiven(): void
    {
        $this->compilePackages($this->contribution('list_used_by', 'list_used_by', "['mcp']"));

        self::assertNotContains('list_used_by', $this->namesOf(AiToolsLoader::load('mcp', $this->instance_root)));
        self::assertCount(1, $this->logMessages());
        self::assertStringContainsString('not a list', $this->logMessages()[0]);
    }

    public function testLoadWithNullTargetReturnsEverythingUnfilteredEvenAnInvalidUsedByList(): void
    {
        $this->compilePackages(
            $this->contribution('list_used_by', 'list_used_by', "['mcp']")
            . $this->contribution('agents_only_map', 'agents_only_map', "['*' => false, 'agents' => true]")
        );

        self::assertSame(
            [...self::BUILT_INS, 'list_used_by', 'agents_only_map'],
            $this->namesOf(AiToolsLoader::load(null, $this->instance_root))
        );
        self::assertSame([], $this->logMessages(), 'load(null) skips the used_by step entirely');
    }

    public function testABareInstanceWithoutTheWrappingArrayServesEveryConsumer(): void
    {
        $this->compilePackages($this->bareContribution('bare', 'bare_tool'));

        self::assertContains('bare_tool', $this->namesOf(AiToolsLoader::load('agents', $this->instance_root)));
        self::assertContains('bare_tool', $this->namesOf(AiToolsLoader::load('mcp', $this->instance_root)));
    }

    public function testEntriesContributedToThePackageChannelAreInvisibleHere(): void
    {
        $this->compilePackages(
            $this->contribution('extra_tool', 'extra_tool')
            . $this->packageChannelContribution('package', 'package_tool')
        );

        $names = $this->namesOf(AiToolsLoader::load(null, $this->instance_root));

        self::assertContains('extra_tool', $names);
        self::assertNotContains('package_tool', $names);
    }

    public function testAContributionKeyMismatchLogsAWarningButKeepsTheEntry(): void
    {
        $this->compilePackages("\$mint_ai_tools['wrong_key'] = ['object' => new " . FakeAiTool::class . "('actual_name')];\n");

        self::assertContains('actual_name', $this->namesOf(AiToolsLoader::load(null, $this->instance_root)));
        self::assertCount(1, $this->logMessages());
        self::assertStringContainsString("'wrong_key'", $this->logMessages()[0]);
        self::assertStringContainsString("'actual_name'", $this->logMessages()[0]);
    }

    public function testAPackageContributionCanNarrowABuiltInsUsedBy(): void
    {
        $this->compilePackages("\$mint_ai_tools['search_records']['used_by']['agents'] = false;\n");

        self::assertNotContains(
            'search_records',
            $this->namesOf(AiToolsLoader::load('agents', $this->instance_root))
        );
        self::assertContains('search_records', $this->namesOf(AiToolsLoader::load('mcp', $this->instance_root)));
    }

    public function testAPackageContributionCanOverwriteABuiltInsObject(): void
    {
        $this->compilePackages(
            "\$mint_ai_tools['search_records']['object'] = new " . FakeAiTool::class . "('search_records');\n"
        );

        $tools = AiToolsLoader::load(null, $this->instance_root);
        $replaced = array_values(array_filter($tools, static fn(ToolInterface $t) => $t->getName() === 'search_records'));

        self::assertCount(1, $replaced);
        self::assertInstanceOf(FakeAiTool::class, $replaced[0]);
    }

    public function testAPackageContributionCanRemoveABuiltInTool(): void
    {
        $this->compilePackages("unset(\$mint_ai_tools['search_records']);\n");

        self::assertNotContains('search_records', $this->namesOf(AiToolsLoader::load(null, $this->instance_root)));
    }

    public function testTheProjectLayerWinsOverThePackageLayer(): void
    {
        $this->compilePackages("\$mint_ai_tools['search_records']['used_by']['agents'] = false;\n");
        $this->compileProject("\$mint_ai_tools['search_records']['used_by']['agents'] = true;\n");

        self::assertContains(
            'search_records',
            $this->namesOf(AiToolsLoader::load('agents', $this->instance_root))
        );
    }

    public function testTheProjectLayerCanRemoveAProductToolForEveryConsumer(): void
    {
        $this->compileProject("unset(\$mint_ai_tools['execute_report']);\n");

        self::assertNotContains('execute_report', $this->namesOf(AiToolsLoader::load('agents', $this->instance_root)));
        self::assertNotContains('execute_report', $this->namesOf(AiToolsLoader::load('mcp', $this->instance_root)));
    }

    public function testTheProjectLayerCanRemoveAToolAPackageContributed(): void
    {
        $this->compilePackages($this->contribution('package_tool', 'package_tool'));
        $this->compileProject("unset(\$mint_ai_tools['package_tool']);\n");

        self::assertNotContains('package_tool', $this->namesOf(AiToolsLoader::load(null, $this->instance_root)));
    }

    public function testTheProjectLayerCanDenyOneConsumerWithoutAffectingTheOther(): void
    {
        $this->compileProject("\$mint_ai_tools['delete_record']['used_by']['agents'] = false;\n");

        self::assertNotContains('delete_record', $this->namesOf(AiToolsLoader::load('agents', $this->instance_root)));
        self::assertContains('delete_record', $this->namesOf(AiToolsLoader::load('mcp', $this->instance_root)));
    }

    public function testABrokenProjectFileKeepsThePackageAndProductLayers(): void
    {
        $this->compilePackages($this->contribution('package_tool', 'package_tool'));
        $this->compileProject('<?php throw new \RuntimeException("deployment file blew up");');

        $names = $this->namesOf(AiToolsLoader::load(null, $this->instance_root));

        self::assertSame([...self::BUILT_INS, 'package_tool'], $names);
        self::assertCount(1, $this->logMessages());
        self::assertStringContainsString('custom_mintaitools.ext.php', $this->logMessages()[0]);
        self::assertStringContainsString('deployment file blew up', $this->logMessages()[0]);
    }

    public function testABrokenPackageFileStillLetsTheProjectLayerRun(): void
    {
        $this->compilePackages('<?php throw new \RuntimeException("package file blew up");');
        $this->compileProject("unset(\$mint_ai_tools['sum_records']);\n");

        $names = $this->namesOf(AiToolsLoader::load(null, $this->instance_root));

        self::assertNotContains('sum_records', $names);
        self::assertContains('search_records', $names);
        self::assertCount(1, $this->logMessages());
        self::assertStringContainsString('mintaitools.ext.php', $this->logMessages()[0]);
    }

    /**
     * @param list<ToolInterface> $tools
     * @return list<string>
     */
    private function namesOf(array $tools): array
    {
        return array_map(static fn(ToolInterface $tool): string => $tool->getName(), $tools);
    }
}
