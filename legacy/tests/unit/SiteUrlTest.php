<?php

use PHPUnit\Framework\TestCase;
use SuiteCRM\Utility\SiteUrl;

class SiteUrlTest extends TestCase
{
    public function testBaseStripsTrailingSlashes(): void
    {
        $this->assertSame('https://mint.example.com', SiteUrl::base('https://mint.example.com//'));
        $this->assertSame('', SiteUrl::base(''));
    }

    public function testBuildJoinsWithExactlyOneSlash(): void
    {
        $this->assertSame('https://mint.example.com/index.php', SiteUrl::build('index.php', 'https://mint.example.com/'));
        $this->assertSame('https://mint.example.com/index.php', SiteUrl::build('/index.php', 'https://mint.example.com'));
    }

    public function testBuildWithoutPathReturnsBaseWithSingleTrailingSlash(): void
    {
        $this->assertSame('https://mint.example.com/', SiteUrl::build('', 'https://mint.example.com//'));
    }
}
