<?php

namespace MintHCM\Tests\Unit\Lib\Audit;

use MintHCM\Lib\Audit\AuditQuery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AuditQueryTest extends TestCase
{
    public function testDefaults(): void
    {
        $query = AuditQuery::fromParams([]);

        self::assertSame(1, $query->page);
        self::assertSame(AuditQuery::DEFAULT_PAGINATE_BY, $query->paginateBy);
        self::assertSame('date_created', $query->sortBy);
        self::assertSame('desc', $query->sortOrder);
        self::assertSame(0, $query->getOffset());
        self::assertSame('a.date_created', $query->getSortColumn());
    }

    public function testUsesConfiguredDefaultPageSize(): void
    {
        $query = AuditQuery::fromParams([], 20);

        self::assertSame(20, $query->paginateBy);
    }

    public function testParsesPageAndPageSizeAndComputesOffset(): void
    {
        $query = AuditQuery::fromParams(['page' => '3', 'paginate_by' => '25']);

        self::assertSame(3, $query->page);
        self::assertSame(25, $query->paginateBy);
        self::assertSame(50, $query->getOffset());
    }

    #[DataProvider('invalidNumbers')]
    public function testInvalidPageAndPageSizeFallBackToDefaults(mixed $value): void
    {
        $query = AuditQuery::fromParams(['page' => $value, 'paginate_by' => $value], 15);

        self::assertSame(1, $query->page);
        self::assertSame(15, $query->paginateBy);
    }

    public static function invalidNumbers(): array
    {
        return [
            'zero' => ['0'],
            'negative' => ['-5'],
            'text' => ['abc'],
            'float' => ['1.5'],
            'sql' => ['1; DROP TABLE users'],
            'null' => [null],
            'array' => [['1']],
        ];
    }

    public function testPageSizeIsCapped(): void
    {
        $query = AuditQuery::fromParams(['paginate_by' => '100000']);

        self::assertSame(AuditQuery::MAX_PAGINATE_BY, $query->paginateBy);
    }

    public function testSortWhitelistMapsToColumns(): void
    {
        self::assertSame('a.field_name', AuditQuery::fromParams(['sort_by' => 'field_name'])->getSortColumn());
        self::assertSame('u.user_name', AuditQuery::fromParams(['sort_by' => 'created_by'])->getSortColumn());
    }

    public function testUnknownSortColumnFallsBackToDefault(): void
    {
        $query = AuditQuery::fromParams(['sort_by' => 'a.id; DROP TABLE x', 'sort_order' => 'sideways']);

        self::assertSame('date_created', $query->sortBy);
        self::assertSame('desc', $query->sortOrder);
    }

    public function testSortOrderIsCaseInsensitive(): void
    {
        self::assertSame('asc', AuditQuery::fromParams(['sort_order' => 'ASC'])->sortOrder);
    }
}
