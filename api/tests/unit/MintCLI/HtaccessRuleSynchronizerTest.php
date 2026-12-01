<?php

namespace MintHCM\Tests\Unit\MintCLI;

require_once __DIR__ . '/../../../../legacy/MintCLI/vendor/autoload.php';

use MintHCM\MintCLI\Htaccess\HtaccessRuleSynchronizer;
use MintHCM\MintCLI\Htaccess\HtaccessSecurityRules;
use MintHCM\MintCLI\Services\HtaccessService;
use PHPUnit\Framework\TestCase;

final class HtaccessRuleSynchronizerTest extends TestCase
{
    private const BLOCKED_PATHS = [
        '/.git/config', '/.git/HEAD', '/.gitlab-ci.yml', '/.gitattributes', '/.claude/settings.json', '/.ai/tasks/1/plan.md',
        '/docker/.env', '/vue/.env', '/vue/src/main.ts', '/vue/package.json', '/tests/.mcp.json', '/scripts/updateMint4.sh',
        '/upgrade/', '/upgrade/4.3.7/post_upgrade/x.php', '/kanban/package.json', '/releaseNotes/ReleaseNote-4.3.md',
        '/MintCLI', '/install/index.php/api/install/init', '/install/assets/status.json', '/mcp/composer.lock',
        '/mcp/vendor/composer/installed.json', '/mcp/Auth/OAuth2Server.php', '/mcp/apps/package.json',
        '/mcp/apps/search-records/x.ts', '/package-lock.json', '/sonar-project.properties', '/legacy/minthcm.log',
        '/legacy/composer.json', '/legacy/vendor/composer/installed.json', '/legacy/upload/abc', '/legacy/custom/blowfish/x.php',
        '/legacy/cache/diagnostic/x', '/upgrade.state.json', '/legacy/config.ini', '/dump.sql',
        '//docker/.env', '/vue//src/main.ts', '//MintCLI', '/AGENTS.md', '/CLAUDE.md', '/mcp/SKILL.md', '/legacy/README.MD',
    ];

    private const PUBLIC_PATHS = [
        '/', '/index.php', '/assets/index-abc.js', '/vue/dist/index.html', '/vue/dist/assets/index-abc.css', '/bg.jpg',
        '/favicon.ico', '/api/init', '/legacy/index.php', '/legacy/index.php?module=Users&action=Login',
        '/legacy/include/javascript/jquery/jquery-min.js', '/legacy/cache/jsLanguage/en_us.js',
        '/legacy/themes/SuiteP/css/style.css', '/legacy/Api/V8/meta', '/legacy/service/v4_1/rest.php', '/mcp', '/mcp/index.php',
        '/mcp/oauth/jwks', '/mcp/internal/session-token', '/mcp/apps/dist/search-records.html',
        '/mcp/.well-known/oauth-protected-resource', '/.well-known/oauth-protected-resource/mcp',
        '/.well-known/oauth-authorization-server/mcp', '/employees', '/modules/Candidates',
        '/vue//dist/index.html', '/mcp/apps//dist/search-records.html',
    ];

    private const EXISTING_HTACCESS = "DirectoryIndex vue/dist/index.html\n"
        . "<IfModule mod_rewrite.c>\n"
        . "    RewriteEngine On\n"
        . "    RewriteBase /minthcm\n"
        . "    # admin rule\n"
        . "    RewriteRule ^custom-page$ legacy/index.php [L]\n"
        . "</IfModule>\n";

    private HtaccessRuleSynchronizer $synchronizer;
    private HtaccessSecurityRules $rules;
    private string $previousDir;
    private string $workDir;

    protected function setUp(): void
    {
        $this->synchronizer = new HtaccessRuleSynchronizer();
        $this->rules = new HtaccessSecurityRules();
        $this->previousDir = getcwd();
        $this->workDir = sys_get_temp_dir() . '/htaccess-sync-' . uniqid();
        mkdir($this->workDir);
    }

    protected function tearDown(): void
    {
        chdir($this->previousDir);
        array_map('unlink', array_filter(glob($this->workDir . '/{,.}*', GLOB_BRACE) ?: [], 'is_file'));
        @rmdir($this->workDir);
    }

    public function testDetectsBasePathFromRewriteBase(): void
    {
        $this->assertSame('/minthcm', $this->synchronizer->detectBasePath(self::EXISTING_HTACCESS));
        $this->assertNull($this->synchronizer->detectBasePath("RewriteEngine On\n"));
    }

    public function testAllRulesAreMissingFromFileWithoutThem(): void
    {
        $rules = $this->rules->getRootRules('/minthcm');
        $this->assertSame($rules, $this->synchronizer->missingRules(self::EXISTING_HTACCESS, $rules));
    }

    public function testRuleWithDifferentIndentationCountsAsPresent(): void
    {
        $rules = $this->rules->getRootRules('/minthcm');
        $content = self::EXISTING_HTACCESS . '   ' . $rules[0] . "  \n";
        $this->assertNotContains($rules[0], $this->synchronizer->missingRules($content, $rules));
    }

    public function testAppendKeepsExistingContentAndAddsRulesAtTheEnd(): void
    {
        $rules = $this->rules->getRootRules('/minthcm');
        $result = $this->synchronizer->appendRules(self::EXISTING_HTACCESS, $rules);

        $this->assertStringStartsWith(self::EXISTING_HTACCESS, $result);
        $this->assertStringEndsWith(implode("\n", $rules) . "\n", $result);
        $this->assertStringContainsString(HtaccessSecurityRules::BLOCK_COMMENT, $result);
    }

    public function testAppendHandlesFileWithoutTrailingNewline(): void
    {
        $result = $this->synchronizer->appendRules('RewriteBase /', ['RedirectMatch 404 /x$']);
        $this->assertSame("RewriteBase /\n\n" . HtaccessSecurityRules::BLOCK_COMMENT . "\nRedirectMatch 404 /x$\n", $result);
    }

    public function testSecondSyncChangesNothing(): void
    {
        $rules = $this->rules->getRootRules('/minthcm');
        $synced = $this->synchronizer->appendRules(self::EXISTING_HTACCESS, $rules);

        $missing = $this->synchronizer->missingRules($synced, $rules);
        $this->assertSame([], $missing);
        $this->assertSame($synced, $this->synchronizer->appendRules($synced, $missing));
    }

    public function testDirectoryRulesAreAnchoredWithBasePath(): void
    {
        $rules = implode("\n", $this->rules->getRootRules('/minthcm/'));
        $this->assertStringContainsString('RedirectMatch 404 ^/+minthcm/+MintCLI$', $rules);

        $root_rules = implode("\n", $this->rules->getRootRules('/'));
        $this->assertStringContainsString('RedirectMatch 404 ^/+MintCLI$', $root_rules);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function blockedPaths(): array
    {
        return array_combine(self::BLOCKED_PATHS, array_map(fn($path) => [$path], self::BLOCKED_PATHS));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function publicPaths(): array
    {
        return array_combine(self::PUBLIC_PATHS, array_map(fn($path) => [$path], self::PUBLIC_PATHS));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('blockedPaths')]
    public function testNonPublicPathIsBlocked(string $path): void
    {
        $this->assertNotNull($this->matchingRule('/minthcm' . $path), "{$path} is not blocked");
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('publicPaths')]
    public function testPublicPathIsNotBlocked(string $path): void
    {
        $rule = $this->matchingRule('/minthcm' . $path);
        $this->assertNull($rule, "{$path} is blocked by: {$rule}");
    }

    /**
     * Apache evaluates RedirectMatch patterns with PCRE against the URL path, like preg_match().
     */
    private function matchingRule(string $url_path): ?string
    {
        foreach ($this->rules->getRootRules('/minthcm') as $rule) {
            if (!str_starts_with($rule, 'RedirectMatch 404 ')) {
                continue;
            }
            $pattern = substr($rule, strlen('RedirectMatch 404 '));
            if (preg_match('~' . str_replace('~', '\~', $pattern) . '~', $url_path)) {
                return $rule;
            }
        }
        return null;
    }

    public function testPreInstallRulesKeepInstallerReachable(): void
    {
        $this->assertStringNotContainsString('install', implode("\n", $this->rules->getPreInstallRewriteRules()));
    }

    public function testTemplateContainsSecurityRulesPlaceholder(): void
    {
        $template = file_get_contents(__DIR__ . '/../../../../legacy/MintCLI/src/Assets/.htaccess');
        $this->assertStringContainsString(HtaccessService::SECURITY_RULES_PLACEHOLDER, $template);
    }

    public function testServiceAppendsMissingRulesOnceAndCreatesBackup(): void
    {
        chdir($this->workDir);
        file_put_contents('.htaccess', self::EXISTING_HTACCESS);
        $service = new HtaccessService();

        $first = $service->syncSecurityRules();
        $this->assertSame(HtaccessService::SYNC_ADDED, $first['status']);
        $this->assertSame($this->rules->getRootRules('/minthcm'), $first['added']);
        $this->assertFileExists($first['backup']);
        $this->assertSame(self::EXISTING_HTACCESS, file_get_contents($first['backup']));
        $this->assertStringStartsWith(self::EXISTING_HTACCESS, file_get_contents('.htaccess'));

        $synced = file_get_contents('.htaccess');
        $second = $service->syncSecurityRules();
        $this->assertSame(HtaccessService::SYNC_UP_TO_DATE, $second['status']);
        $this->assertSame($synced, file_get_contents('.htaccess'));
    }

    public function testServiceAddsMarkdownRuleToHtaccessSyncedWithoutIt(): void
    {
        chdir($this->workDir);
        $markdown_rule = 'RedirectMatch 404 (?i)\.md$';
        $previous_rules = array_values(array_diff($this->rules->getRootRules('/minthcm'), [$markdown_rule]));
        $content = $this->synchronizer->appendRules(self::EXISTING_HTACCESS, $previous_rules);
        file_put_contents('.htaccess', $content);

        $result = (new HtaccessService())->syncSecurityRules();

        $this->assertSame(HtaccessService::SYNC_ADDED, $result['status']);
        $this->assertSame([$markdown_rule], $result['added']);
        $this->assertStringStartsWith($content, file_get_contents('.htaccess'));
    }

    public function testServiceSkipsWithoutHtaccess(): void
    {
        chdir($this->workDir);
        $this->assertSame(HtaccessService::SYNC_SKIPPED, (new HtaccessService())->syncSecurityRules()['status']);
        $this->assertFileDoesNotExist('.htaccess');
    }

    public function testServiceSkipsWithoutRewriteBase(): void
    {
        chdir($this->workDir);
        file_put_contents('.htaccess', "RewriteEngine On\n");
        $this->assertSame(HtaccessService::SYNC_SKIPPED, (new HtaccessService())->syncSecurityRules()['status']);
        $this->assertSame("RewriteEngine On\n", file_get_contents('.htaccess'));
    }
}
