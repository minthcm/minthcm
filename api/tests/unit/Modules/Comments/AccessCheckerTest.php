<?php

namespace MintHCM\Tests\Unit\Modules\Comments;

use MintHCM\Modules\Comments\AccessChecker\AccessChecker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AccessCheckerTest extends TestCase
{
    public static function viewAccessProvider(): array
    {
        return [
            'parent viewable' => [true],
            'parent not viewable' => [false],
        ];
    }

    #[DataProvider('viewAccessProvider')]
    public function testAddAccessFollowsViewAccessToParent(bool $can_view): void
    {
        $parent = new class ($can_view) {
            public array $requested_views = [];

            public function __construct(private bool $can_view)
            {
            }

            public function ACLAccess(string $view): bool
            {
                $this->requested_views[] = $view;
                return $this->can_view;
            }
        };

        $has_add_access = new \ReflectionMethod(AccessChecker::class, 'hasAddAccess');

        self::assertSame($can_view, $has_add_access->invoke(new AccessChecker($parent)));
        self::assertSame(['view'], $parent->requested_views);
    }
}
