<?php

namespace MintHCM\Tests\Unit\Security;

use MintHCM\Lib\Security\CyclicRecordsAccess;
use MintHCM\Lib\Security\CyclicRecordsAccessDeniedException;
use PHPUnit\Framework\TestCase;

final class CyclicRecordsAccessTest extends TestCase
{
    /**
     * Regression: a record from another series (or a standalone one) must not be updatable
     * through the batch of a parent the user can edit.
     */
    public function testDeniesRecordFromAnotherSeries(): void
    {
        $access = $this->accessWith([
            'victim' => $this->bean('victim', 'someone-else-parent', true),
        ]);

        $result = $access->filterUpdatableChildren($this->parent(), ['victim']);

        $this->assertSame([], $result['children']);
        $this->assertSame(['victim'], $result['denied']);
    }

    public function testDeniesStandaloneRecordWithoutParent(): void
    {
        $access = $this->accessWith(['solo' => $this->bean('solo', '', true)]);

        $result = $access->filterUpdatableChildren($this->parent(), ['solo']);

        $this->assertSame(['solo'], $result['denied']);
    }

    public function testDeniesChildOfTheSeriesWithoutEditAccess(): void
    {
        $access = $this->accessWith(['child-1' => $this->bean('child-1', 'parent-1', false)]);

        $result = $access->filterUpdatableChildren($this->parent(), ['child-1']);

        $this->assertSame([], $result['children']);
        $this->assertSame(['child-1'], $result['denied']);
    }

    public function testDeniesMissingRecord(): void
    {
        $result = $this->accessWith([])->filterUpdatableChildren($this->parent(), ['ghost']);

        $this->assertSame(['ghost'], $result['denied']);
    }

    public function testDeniesParentItself(): void
    {
        $access = $this->accessWith(['parent-1' => $this->bean('parent-1', '', true)]);

        $result = $access->filterUpdatableChildren($this->parent(), ['parent-1']);

        $this->assertSame(['parent-1'], $result['denied']);
        $this->assertSame([], $access->loaded);
    }

    public function testDeniesEmptyAndNonStringIds(): void
    {
        $access = $this->accessWith([]);

        $result = $access->filterUpdatableChildren($this->parent(), ['', null, ['x'], 123]);

        $this->assertCount(4, $result['denied']);
        $this->assertSame([], $result['children']);
        $this->assertSame([], $access->loaded);
    }

    public function testAllowsEditableChildrenOfTheSeriesInOrder(): void
    {
        $access = $this->accessWith([
            'child-1' => $this->bean('child-1', 'parent-1', true),
            'child-2' => $this->bean('child-2', 'parent-1', true),
        ]);

        $result = $access->filterUpdatableChildren($this->parent(), ['child-2', 'child-1']);

        $this->assertSame([], $result['denied']);
        $this->assertSame(['child-2', 'child-1'], array_map(fn($b) => $b->id, $result['children']));
    }

    public function testDuplicatedIdIsReturnedOnce(): void
    {
        $access = $this->accessWith(['child-1' => $this->bean('child-1', 'parent-1', true)]);

        $result = $access->filterUpdatableChildren($this->parent(), ['child-1', 'child-1']);

        $this->assertCount(1, $result['children']);
        $this->assertSame([], $result['denied']);
    }

    /**
     * The caller rejects the whole batch when anything is denied — one bad id among valid
     * ones must show up in 'denied'.
     */
    public function testMixedBatchReportsOnlyTheBadId(): void
    {
        $access = $this->accessWith([
            'child-1' => $this->bean('child-1', 'parent-1', true),
            'victim' => $this->bean('victim', 'someone-else-parent', true),
        ]);

        $result = $access->filterUpdatableChildren($this->parent(), ['child-1', 'victim']);

        $this->assertSame(['victim'], $result['denied']);
        $this->assertCount(1, $result['children']);
    }

    public function testLoadsBeansFromTheParentModule(): void
    {
        $access = $this->accessWith(['child-1' => $this->bean('child-1', 'parent-1', true)]);

        $access->filterUpdatableChildren($this->parent(), ['child-1']);

        $this->assertSame([['Meetings', 'child-1']], $access->loaded);
    }

    public function testSupportsCyclicRecordsOnlyWithRepeatParentField(): void
    {
        $access = new CyclicRecordsAccess();

        $this->assertTrue($access->supportsCyclicRecords((object) ['field_defs' => ['repeat_parent_id' => ['type' => 'id']]]));
        $this->assertFalse($access->supportsCyclicRecords((object) ['field_defs' => ['name' => ['type' => 'name']]]));
        $this->assertFalse($access->supportsCyclicRecords((object) ['field_defs' => []]));
        $this->assertFalse($access->supportsCyclicRecords(null));
    }

    public function testDeniedExceptionCarriesIdsAsStrings(): void
    {
        $exception = new CyclicRecordsAccessDeniedException(['a', 7]);

        $this->assertSame(['a', '7'], $exception->getDeniedIds());
    }

    private function parent(): object
    {
        return (object) ['id' => 'parent-1', 'module_name' => 'Meetings'];
    }

    private function bean(string $id, string $repeat_parent_id, bool $can_edit): object
    {
        return new class($id, $repeat_parent_id, $can_edit) {
            public function __construct(public string $id, public string $repeat_parent_id, private bool $can_edit)
            {
            }

            public function ACLAccess(string $view): bool
            {
                return 'edit' === $view && $this->can_edit;
            }
        };
    }

    private function accessWith(array $beans): CyclicRecordsAccess
    {
        return new class($beans) extends CyclicRecordsAccess {
            public array $loaded = [];

            public function __construct(private array $beans)
            {
            }

            protected function loadBean(string $module, string $id)
            {
                $this->loaded[] = [$module, $id];
                return $this->beans[$id] ?? (object) ['id' => ''];
            }
        };
    }
}
