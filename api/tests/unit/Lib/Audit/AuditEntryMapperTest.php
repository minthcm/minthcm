<?php

namespace MintHCM\Tests\Unit\Lib\Audit;

use MintHCM\Lib\Audit\AuditEntryMapper;
use PHPUnit\Framework\TestCase;

final class AuditEntryMapperTest extends TestCase
{
    private AuditEntryMapper $mapper;

    protected function setUp(): void
    {
        $this->mapper = new AuditEntryMapper();
    }

    private function row(array $overrides = []): array
    {
        return array_merge([
            'id' => 'a1',
            'parent_id' => 'r1',
            'date_created' => '2026-11-10 10:00:00',
            'created_by' => 'u1',
            'created_by_name' => 'jan.kowalski',
            'field_name' => 'last_name',
            'data_type' => 'varchar',
            'before_value_string' => 'Old',
            'after_value_string' => 'New',
            'before_value_text' => null,
            'after_value_text' => null,
        ], $overrides);
    }

    private function label(): callable
    {
        return static fn(string $field, array $def): string => 'Label of ' . $field;
    }

    public function testMapsStringValuesAndMeta(): void
    {
        $item = $this->mapper->map($this->row(), ['last_name' => ['vname' => 'LBL_LAST_NAME']], $this->label());

        self::assertSame('a1', $item['id']);
        self::assertSame('last_name', $item['field_name']);
        self::assertSame('Label of last_name', $item['field_label']);
        self::assertSame('Old', $item['before']);
        self::assertSame('New', $item['after']);
        self::assertNull($item['before_display']);
        self::assertSame('jan.kowalski', $item['created_by_name']);
        self::assertSame('2026-11-10 10:00:00', $item['date_created']);
    }

    public function testTextTypesReadTextColumns(): void
    {
        $row = $this->row([
            'data_type' => 'text',
            'before_value_string' => null,
            'after_value_string' => null,
            'before_value_text' => 'Long old',
            'after_value_text' => 'Long new',
        ]);

        $item = $this->mapper->map($row, ['last_name' => ['vname' => 'X']], $this->label());

        self::assertSame('Long old', $item['before']);
        self::assertSame('Long new', $item['after']);
    }

    public function testFallsBackToOtherColumnWhenPreferredIsEmpty(): void
    {
        $row = $this->row(['data_type' => 'varchar', 'before_value_string' => '', 'before_value_text' => 'from text']);

        $item = $this->mapper->map($row, [], $this->label());

        self::assertSame('from text', $item['before']);
    }

    public function testEmptyValuesBecomeNull(): void
    {
        $item = $this->mapper->map($this->row(['before_value_string' => '', 'after_value_string' => null]), [], $this->label());

        self::assertNull($item['before']);
        self::assertNull($item['after']);
    }

    public function testFieldWithoutVardefKeepsTechnicalName(): void
    {
        $item = $this->mapper->map($this->row(['field_name' => 'removed_field']), [], $this->label());

        self::assertSame('removed_field', $item['field_label']);
    }

    public function testTrailingColonIsStrippedFromLabel(): void
    {
        $item = $this->mapper->map($this->row(), ['last_name' => []], static fn() => 'Last name:');

        self::assertSame('Last name', $item['field_label']);
    }

    public function testEmptyTranslationKeepsTechnicalName(): void
    {
        $item = $this->mapper->map($this->row(), ['last_name' => []], static fn() => '');

        self::assertSame('last_name', $item['field_label']);
    }

    public function testUnknownUserGetsFallbackLabel(): void
    {
        $item = $this->mapper->map($this->row(['created_by_name' => null]), [], $this->label(), 'Unknown');

        self::assertSame('Unknown', $item['created_by_name']);
    }

    public function testFieldNamesAreOrderedByDisplayedLabelNotByName(): void
    {
        $labels = ['date_end' => 'End Date:', 'date_start' => 'Start Date:', 'location' => 'Location:', 'name' => 'Subject:', 'status' => 'Status:'];
        $defs = array_map(static fn(string $l): array => ['vname' => $l], $labels);

        $order = $this->mapper->getFieldNamesOrderedByLabel($defs, static fn(string $f, array $d): string => $d['vname']);

        self::assertSame(['date_end', 'location', 'date_start', 'status', 'name'], $order);
    }

    public function testLabelOrderIsCaseInsensitiveAndFallsBackToFieldName(): void
    {
        $defs = ['b_field' => ['vname' => 'banana'], 'a_field' => ['vname' => 'Apple'], 'unlabelled' => [], 'broken' => 'not-an-array'];

        $order = $this->mapper->getFieldNamesOrderedByLabel(
            $defs,
            static fn(string $f, array $d): string => $d['vname'] ?? ''
        );

        self::assertSame(['a_field', 'b_field', 'unlabelled'], $order);
    }

    public function testRelatedModuleMapUsesRelateVardefsAndGenericFields(): void
    {
        $map = $this->mapper->getRelatedModuleMap([
            'reports_to_name' => ['type' => 'relate', 'id_name' => 'reports_to_id', 'module' => 'Employees'],
            'name' => ['type' => 'varchar'],
            'broken' => ['type' => 'relate', 'id_name' => 'x_id'],
        ]);

        self::assertSame('Employees', $map['reports_to_id']);
        self::assertSame('Users', $map['assigned_user_id']);
        self::assertArrayNotHasKey('x_id', $map);
        self::assertArrayNotHasKey('name', $map);
    }

    public function testVardefRelateWinsOverGenericMap(): void
    {
        $map = $this->mapper->getRelatedModuleMap([
            'assigned_user_name' => ['type' => 'relate', 'id_name' => 'assigned_user_id', 'module' => 'Employees'],
        ]);

        self::assertSame('Employees', $map['assigned_user_id']);
    }

    public function testCollectsUniqueLookupsOnlyForRelatedFields(): void
    {
        $map = ['reports_to_id' => 'Employees'];
        $items = [
            ['field_name' => 'reports_to_id', 'before' => 'e1', 'after' => 'e2'],
            ['field_name' => 'reports_to_id', 'before' => 'e2', 'after' => null],
            ['field_name' => 'last_name', 'before' => 'A', 'after' => 'B'],
        ];

        $lookups = $this->mapper->collectLookups($items, $map);

        self::assertSame(['Employees' => ['e1', 'e2']], $lookups);
    }

    public function testAppliesNamesAndLeavesUnresolvedIdsWithoutDisplay(): void
    {
        $map = ['reports_to_id' => 'Employees'];
        $items = [
            ['field_name' => 'reports_to_id', 'before' => 'e1', 'after' => 'gone', 'before_display' => null, 'after_display' => null],
            ['field_name' => 'last_name', 'before' => 'A', 'after' => 'B', 'before_display' => null, 'after_display' => null],
        ];

        $result = $this->mapper->applyNames($items, $map, ['Employees' => ['e1' => 'Jan Kowalski']]);

        self::assertSame('Jan Kowalski', $result[0]['before_display']);
        self::assertNull($result[0]['after_display']);
        self::assertNull($result[1]['before_display']);
    }
}
