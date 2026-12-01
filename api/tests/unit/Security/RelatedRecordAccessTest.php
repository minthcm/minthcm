<?php

namespace MintHCM\Tests\Unit\Security;

use MintHCM\Lib\Security\RelatedRecordAccess;
use PHPUnit\Framework\TestCase;

final class RelatedRecordAccessTest extends TestCase
{
    private const ID_FIELDS = ['securitygroup_id' => 'SecurityGroups'];

    /**
     * The frontend re-sends the current group on every save — it must neither be checked
     * (a user without edit on their own group would get a false 'denied') nor re-linked.
     */
    public function testDropsUnchangedValueWithoutAclCheck(): void
    {
        $access = $this->accessAllowing([]);

        $result = $access->filterRelatedAclIdChanges(
            self::ID_FIELDS,
            ['securitygroup_id' => 'group-a', 'first_name' => 'John'],
            ['securitygroup_id' => 'group-a']
        );

        $this->assertSame(['first_name' => 'John'], $result['allowed']);
        $this->assertSame([], $result['denied']);
        $this->assertSame([], $access->checked);
    }

    public function testTreatsNullAndEmptyStringAsTheSameValue(): void
    {
        $result = $this->accessAllowing([])->filterRelatedAclIdChanges(self::ID_FIELDS, ['securitygroup_id' => ''], ['securitygroup_id' => null]);

        $this->assertSame([], $result['allowed']);
        $this->assertSame([], $result['denied']);
    }

    public function testDropsAssignmentToGroupUserCannotEdit(): void
    {
        $result = $this->accessAllowing([])->filterRelatedAclIdChanges(
            self::ID_FIELDS,
            ['securitygroup_id' => 'private-group', 'first_name' => 'John'],
            ['securitygroup_id' => null]
        );

        $this->assertSame(['first_name' => 'John'], $result['allowed']);
        $this->assertSame(['securitygroup_id'], $result['denied']);
    }

    public function testAllowsAssignmentToEditableGroup(): void
    {
        $result = $this->accessAllowing(['group-a'])->filterRelatedAclIdChanges(
            self::ID_FIELDS,
            ['securitygroup_id' => 'group-a'],
            ['securitygroup_id' => '']
        );

        $this->assertSame(['securitygroup_id' => 'group-a'], $result['allowed']);
    }

    /**
     * Clearing must stay in the data — legacy save removes the relationship only when it
     * sees the id emptied.
     */
    public function testAllowsClearingWhenPreviousGroupIsEditable(): void
    {
        $result = $this->accessAllowing(['group-a'])->filterRelatedAclIdChanges(
            self::ID_FIELDS,
            ['securitygroup_id' => ''],
            ['securitygroup_id' => 'group-a']
        );

        $this->assertSame(['securitygroup_id' => ''], $result['allowed']);
        $this->assertSame([], $result['denied']);
    }

    public function testDropsClearingWhenPreviousGroupIsNotEditable(): void
    {
        $result = $this->accessAllowing([])->filterRelatedAclIdChanges(
            self::ID_FIELDS,
            ['securitygroup_id' => ''],
            ['securitygroup_id' => 'group-a']
        );

        $this->assertSame([], $result['allowed']);
        $this->assertSame(['securitygroup_id'], $result['denied']);
    }

    public function testDeniesChangeWhenPreviousGroupIsNotEditableEvenIfNewIsEditable(): void
    {
        $result = $this->accessAllowing(['group-b'])->filterRelatedAclIdChanges(
            self::ID_FIELDS,
            ['securitygroup_id' => 'group-b'],
            ['securitygroup_id' => 'group-a']
        );

        $this->assertSame(['securitygroup_id'], $result['denied']);
    }

    public function testDeniesChangeWhenNewGroupIsNotEditableEvenIfPreviousIsEditable(): void
    {
        $result = $this->accessAllowing(['group-a'])->filterRelatedAclIdChanges(
            self::ID_FIELDS,
            ['securitygroup_id' => 'group-b'],
            ['securitygroup_id' => 'group-a']
        );

        $this->assertSame(['securitygroup_id'], $result['denied']);
    }

    public function testIgnoresFieldsAbsentFromRecordData(): void
    {
        $access = $this->accessAllowing([]);

        $result = $access->filterRelatedAclIdChanges(self::ID_FIELDS, ['first_name' => 'John'], ['securitygroup_id' => 'group-a']);

        $this->assertSame(['first_name' => 'John'], $result['allowed']);
        $this->assertSame([], $access->checked);
    }

    public function testReturnsDeniedIdsAsStrings(): void
    {
        $this->assertSame(['123'], $this->accessAllowing(['abc'])->getDeniedIds('SecurityGroups', [123, 'abc']));
    }

    private function accessAllowing(array $editable_ids): RelatedRecordAccess
    {
        return new class($editable_ids) extends RelatedRecordAccess {
            public array $checked = [];

            public function __construct(private array $editable_ids)
            {
            }

            public function canEdit(string $module, string $id): bool
            {
                $this->checked[] = $id;
                return in_array($id, $this->editable_ids, true);
            }
        };
    }
}
