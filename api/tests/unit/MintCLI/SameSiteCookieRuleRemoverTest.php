<?php

namespace MintHCM\Tests\Unit\MintCLI;

require_once __DIR__ . '/../../../../legacy/MintCLI/vendor/autoload.php';

use MintHCM\MintCLI\Htaccess\SameSiteCookieRuleRemover;
use PHPUnit\Framework\TestCase;

final class SameSiteCookieRuleRemoverTest extends TestCase
{
    private const RULE = 'Header always edit Set-Cookie ^(.*)$ $1;HttpOnly;Secure;SameSite=None;';

    private SameSiteCookieRuleRemover $remover;

    protected function setUp(): void
    {
        $this->remover = new SameSiteCookieRuleRemover();
    }

    /** Regression #197655: the installers glued the END marker to the next rule, turning the .log block into a comment. */
    public function testRemovesGluedBlockAndRestoresTheLogRuleAsSeparateLine(): void
    {
        $before = "\n# BEGIN SUGARCRM RESTRICTIONS\n# MINTHCM #110405 START\n" . self::RULE . "\n"
            . "# MINTHCM #110405 ENDRedirectMatch 403 .*\\.log$\nRedirectMatch 403 /+upload\n";

        $after = $this->remover->removeRule($before);

        self::assertSame(
            "\n# BEGIN SUGARCRM RESTRICTIONS\nRedirectMatch 403 .*\\.log$\nRedirectMatch 403 /+upload\n",
            $after
        );
        self::assertStringNotContainsString('SameSite', $after);
    }

    public function testRemovesWellFormedBlockFromUpgradeAccessTemplate(): void
    {
        $before = "# BEGIN SUGARCRM RESTRICTIONS\n# MINTHCM #110405 START\n" . self::RULE . "\n"
            . "# MINTHCM #110405 END\nRedirectMatch 403 (?i).*\\.log$\n";

        self::assertSame(
            "# BEGIN SUGARCRM RESTRICTIONS\nRedirectMatch 403 (?i).*\\.log$\n",
            $this->remover->removeRule($before)
        );
    }

    public function testPreservesCrLfLineEndingsAndOtherDirectives(): void
    {
        $before = "Header unset ETag\r\n# MINTHCM #110405 START\r\n" . self::RULE . "\r\n# MINTHCM #110405 END\r\n"
            . "Header set Cache-Control \"max-age=1\"\r\n";

        self::assertSame(
            "Header unset ETag\r\nHeader set Cache-Control \"max-age=1\"\r\n",
            $this->remover->removeRule($before)
        );
    }

    public function testIsIdempotent(): void
    {
        $before = "# MINTHCM #110405 START\n" . self::RULE . "\n# MINTHCM #110405 END\nOptions -Indexes\n";

        $once = $this->remover->removeRule($before);

        self::assertSame("Options -Indexes\n", $once);
        self::assertSame($once, $this->remover->removeRule($once));
    }

    public function testLeavesFileWithoutTheRuleUntouched(): void
    {
        $content = "RewriteEngine On\nRedirectMatch 404 /\\.(?!well-known(/|\$))\nHeader set X-Test 1";

        self::assertSame($content, $this->remover->removeRule($content));
    }

    public function testDoesNotRemoveHandEditedVariantButDetectsIt(): void
    {
        $edited = "Header always edit Set-Cookie ^(.*)\$ \$1;SameSite=None\n";

        self::assertSame($edited, $this->remover->removeRule($edited));
        self::assertTrue($this->remover->hasForcedSameSiteNone($edited));
    }

    public function testHasForcedSameSiteNoneIsFalseAfterRemovalAndForUnrelatedLines(): void
    {
        $before = "# MINTHCM #110405 START\n" . self::RULE . "\n# MINTHCM #110405 END\n";

        self::assertTrue($this->remover->hasForcedSameSiteNone($before));
        self::assertFalse($this->remover->hasForcedSameSiteNone($this->remover->removeRule($before)));
        self::assertFalse($this->remover->hasForcedSameSiteNone("# Header edit Set-Cookie SameSite=None\nHeader set X-A 1\n"));
    }
}
