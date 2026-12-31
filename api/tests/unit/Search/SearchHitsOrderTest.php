<?php

namespace MintHCM\Tests\Unit\Search;

use MintHCM\Lib\Search\SearchHitsOrder;
use PHPUnit\Framework\TestCase;

final class SearchHitsOrderTest extends TestCase
{
    private SearchHitsOrder $order;

    protected function setUp(): void
    {
        $this->order = new SearchHitsOrder();
    }

    public function testRowsFollowHitOrder(): void
    {
        $rows = [$this->row('a'), $this->row('b'), $this->row('c')];
        $hits = [$this->hit('c'), $this->hit('a'), $this->hit('b')];

        self::assertSame(['c', 'a', 'b'], $this->ids($this->order->sort($rows, $hits)));
    }

    public function testHitWithoutRowDoesNotBreakOrder(): void
    {
        $rows = [$this->row('a'), $this->row('c')];
        $hits = [$this->hit('c'), $this->hit('b'), $this->hit('a')];

        self::assertSame(['c', 'a'], $this->ids($this->order->sort($rows, $hits)));
    }

    public function testRowsNotInHitsAreAppendedInOriginalOrder(): void
    {
        $rows = [$this->row('x'), $this->row('a'), $this->row('y'), $this->row('b')];
        $hits = [$this->hit('b'), $this->hit('a')];

        self::assertSame(['b', 'a', 'x', 'y'], $this->ids($this->order->sort($rows, $hits)));
    }

    public function testEmptyHitsReturnRowsUnchanged(): void
    {
        $rows = [$this->row('b'), $this->row('a')];

        self::assertSame($rows, $this->order->sort($rows, []));
    }

    public function testEmptyRowsReturnEmptyArray(): void
    {
        self::assertSame([], $this->order->sort([], [$this->hit('a')]));
    }

    public function testMixedModulesAreOrderedByIdOnly(): void
    {
        $rows = [
            $this->row('emp', 'Employees'),
            $this->row('cand', 'Candidates'),
            $this->row('res', 'Resources'),
        ];
        $hits = [
            $this->hit('res', 'Resources'),
            $this->hit('emp', 'Users'),
            $this->hit('cand', 'Candidates'),
        ];

        $sorted = $this->order->sort($rows, $hits);

        self::assertSame(['res', 'emp', 'cand'], $this->ids($sorted));
        self::assertSame('Employees', $sorted[1]['module']);
    }

    private function row(string $id, string $module = 'Employees'): array
    {
        return ['id' => $id, 'module' => $module, 'meta' => ['name' => $id]];
    }

    private function hit(string $id, string $module = 'Employees'): array
    {
        return ['id' => $id, 'module' => $module];
    }

    private function ids(array $rows): array
    {
        return array_column($rows, 'id');
    }
}
