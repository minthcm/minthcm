<?php

namespace MintHCM\Tests\Unit\Security;

use MintHCM\Lib\Security\ApiFieldAccessPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ApiFieldAccessPolicyTest extends TestCase
{
    private ApiFieldAccessPolicy $policy;

    protected function setUp(): void
    {
        $this->policy = new ApiFieldAccessPolicy();
    }

    /**
     * Regression for AUTHZ-01 (#193550): a regular user sent {"record_data":{"is_admin":1}}
     * to Users/Update on their own record and became an administrator.
     */
    public function testDropsProtectedUserFieldsFromRecordData(): void
    {
        $result = $this->policy->filterWritableRecordData($this->usersFieldDefs(), [
            'first_name' => 'John',
            'is_admin' => 1,
            'user_hash' => 'hash',
            'status' => 'Active',
        ]);

        $this->assertSame(['first_name' => 'John'], $result['allowed']);
        $this->assertSame(['is_admin', 'user_hash', 'status'], $result['protected']);
        $this->assertSame([], $result['unknown']);
    }

    public function testDropsKeysWithoutFieldDefinition(): void
    {
        $result = $this->policy->filterWritableRecordData($this->usersFieldDefs(), [
            'first_name' => 'John',
            'not_a_field' => 'x',
        ]);

        $this->assertSame(['first_name' => 'John'], $result['allowed']);
        $this->assertSame(['not_a_field'], $result['unknown']);
    }

    /**
     * securitygroup_id is a link-type field and at the same time the id_name of the
     * securitygroup_name relate field — dropping it would break assigning the group from
     * RecordView. Relationship changes are guarded by requiresRelatedAcl() instead.
     */
    public function testKeepsLinkTypeFieldUsedAsRelateIdName(): void
    {
        $result = $this->policy->filterWritableRecordData($this->usersFieldDefs(), [
            'securitygroup_id' => 'group-id',
        ]);

        $this->assertSame(['securitygroup_id' => 'group-id'], $result['allowed']);
    }

    #[DataProvider('hiddenFieldDefProvider')]
    public function testFieldIsNotExposed(array $field_def): void
    {
        $this->assertFalse($this->policy->isFieldExposed($field_def));
    }

    public static function hiddenFieldDefProvider(): array
    {
        return [
            'api-visible false' => [['api-visible' => false]],
            'api-visible string false' => [['api-visible' => 'false']],
            'api-visible 0' => [['api-visible' => 0]],
            'api-visible string 0' => [['api-visible' => '0']],
            'sensitive true' => [['sensitive' => true]],
            'sensitive string true' => [['sensitive' => 'true']],
            'sensitive 1' => [['sensitive' => 1]],
            'sensitive string 1' => [['sensitive' => '1']],
            'sensitive wins over api-visible true' => [['sensitive' => true, 'api-visible' => true]],
        ];
    }

    #[DataProvider('exposedFieldDefProvider')]
    public function testFieldIsExposed(array $field_def): void
    {
        $this->assertTrue($this->policy->isFieldExposed($field_def));
    }

    public static function exposedFieldDefProvider(): array
    {
        return [
            'no flags' => [['name' => 'first_name']],
            'api-visible true' => [['api-visible' => true]],
            'sensitive false' => [['sensitive' => false]],
            'empty string flags' => [['sensitive' => '', 'api-visible' => '']],
        ];
    }

    /**
     * Mass update accepts only fields the list view offers — 'id' / 'deleted' would redirect
     * save() to another record.
     */
    public function testMassUpdateKeepsOnlyMassUpdatableFields(): void
    {
        $field_defs = [
            'id' => ['name' => 'id', 'type' => 'id'],
            'deleted' => ['name' => 'deleted', 'type' => 'bool'],
            'description' => ['name' => 'description', 'type' => 'text'],
            'show_on_employees' => ['name' => 'show_on_employees', 'type' => 'bool', 'massupdate' => true],
            'business_role' => ['name' => 'business_role', 'type' => 'enum', 'massupdate' => false],
        ];

        $fields = $this->policy->filterMassUpdatableFields($field_defs, [
            'id' => 'other-record',
            'deleted' => 1,
            'description' => 'x',
            'show_on_employees' => 0,
            'business_role' => 'admin',
            'undefined_key' => 'y',
        ]);

        $this->assertSame(['show_on_employees' => 0], $fields);
    }

    /**
     * The list view sends a mass-updatable parent field as parent_type + parent_id.
     */
    public function testMassUpdateKeepsTypeAndIdOfParentField(): void
    {
        $field_defs = [
            'parent_type' => ['name' => 'parent_type', 'type' => 'parent_type'],
            'parent_id' => ['name' => 'parent_id', 'type' => 'id'],
            'parent_name' => ['name' => 'parent_name', 'type' => 'parent', 'type_name' => 'parent_type', 'id_name' => 'parent_id', 'massupdate' => true],
            'custom_parent' => ['name' => 'custom_parent', 'type' => 'parent', 'type_name' => 'deleted', 'id_name' => 'id', 'massupdate' => true],
        ];

        $fields = $this->policy->filterMassUpdatableFields($field_defs, [
            'parent_type' => 'Candidates',
            'parent_id' => 'candidate-id',
            'id' => 'other-record',
            'deleted' => 1,
        ]);

        $this->assertSame(['parent_type' => 'Candidates', 'parent_id' => 'candidate-id'], $fields);
    }

    #[DataProvider('relatedAclLinkProvider')]
    public function testRequiresRelatedAcl(array $link_def, bool $expected): void
    {
        $this->assertSame($expected, $this->policy->requiresRelatedAcl($link_def));
    }

    public static function relatedAclLinkProvider(): array
    {
        return [
            'flag true' => [['type' => 'link', 'api-related-acl' => true], true],
            'flag string true' => [['type' => 'link', 'api-related-acl' => 'true'], true],
            'flag 1' => [['type' => 'link', 'api-related-acl' => 1], true],
            'flag false' => [['type' => 'link', 'api-related-acl' => false], false],
            'no flag' => [['type' => 'link'], false],
            'empty definition' => [[], false],
        ];
    }

    /**
     * Legacy save links the id of a 'save' relate field on its own, so a change of such an id
     * on a related-ACL link must be checked as a relationship change.
     */
    public function testReturnsIdFieldsOfRelatedAclRelateFields(): void
    {
        $field_defs = $this->usersFieldDefs() + [
            'securitygroups_employees_link' => ['name' => 'securitygroups_employees_link', 'type' => 'link', 'api-related-acl' => true],
            'securitygroup_name' => ['name' => 'securitygroup_name', 'type' => 'relate', 'save' => true, 'id_name' => 'securitygroup_id', 'link' => 'securitygroups_employees_link', 'module' => 'SecurityGroups'],
            'reports_to_link' => ['name' => 'reports_to_link', 'type' => 'link'],
            'reports_to_name' => ['name' => 'reports_to_name', 'type' => 'relate', 'save' => true, 'id_name' => 'reports_to_id', 'link' => 'reports_to_link', 'module' => 'Users'],
            'position_name' => ['name' => 'position_name', 'type' => 'relate', 'id_name' => 'position_id', 'link' => 'securitygroups_employees_link', 'module' => 'Positions'],
        ];

        $this->assertSame(['securitygroup_id' => 'SecurityGroups'], $this->policy->getRelatedAclIdFields($field_defs));
    }

    public function testRelatedAclIdFieldDetectedByFlagOnIdField(): void
    {
        $field_defs = [
            'securitygroup_id' => ['name' => 'securitygroup_id', 'type' => 'link', 'api-related-acl' => true],
            'securitygroup_name' => ['name' => 'securitygroup_name', 'type' => 'relate', 'save' => true, 'id_name' => 'securitygroup_id', 'link' => 'unflagged_link', 'module' => 'SecurityGroups'],
        ];

        $this->assertSame(['securitygroup_id' => 'SecurityGroups'], $this->policy->getRelatedAclIdFields($field_defs));
    }

    public function testReturnsOnlySaveRelateFieldsKeyedByIdName(): void
    {
        $field_defs = [
            'securitygroup_name' => ['name' => 'securitygroup_name', 'type' => 'relate', 'save' => true, 'id_name' => 'securitygroup_id', 'link' => 'securitygroups_employees_link'],
            'position_name' => ['name' => 'position_name', 'type' => 'relate', 'id_name' => 'position_id', 'link' => 'position'],
            'reports_to_name' => ['name' => 'reports_to_name', 'type' => 'relate', 'save' => true, 'id_name' => 'reports_to_id'],
            'first_name' => ['name' => 'first_name', 'type' => 'varchar'],
        ];

        $this->assertSame(['securitygroup_id'], array_keys($this->policy->getSaveRelateFields($field_defs)));
    }

    public function testRemovesHiddenAttributesOnRead(): void
    {
        $attributes = $this->policy->filterReadableAttributes($this->usersFieldDefs(), [
            'first_name' => 'John',
            'user_hash' => 'hash',
            'app_tokens' => 'tokens',
            'is_admin' => '1',
            'email1' => 'john@example.com',
        ], false);

        $this->assertSame(['first_name' => 'John', 'email1' => 'john@example.com'], $attributes);
    }

    /**
     * Administrators see permission fields ('api-visible' => false only), never 'sensitive' ones.
     */
    public function testAdministratorReadsApiHiddenButNotSensitiveAttributes(): void
    {
        $attributes = $this->policy->filterReadableAttributes($this->usersFieldDefs(), [
            'first_name' => 'John',
            'user_hash' => 'hash',
            'app_tokens' => 'tokens',
            'is_admin' => '1',
            'status' => 'Active',
        ], true);

        $this->assertSame(['first_name' => 'John', 'is_admin' => '1', 'status' => 'Active'], $attributes);
    }

    /**
     * Read access for administrators does not open writing — permission fields are written only
     * through the admin-gated legacy Users view.
     */
    public function testApiHiddenFieldIsNotWritableEvenThoughAdministratorCanReadIt(): void
    {
        $field_defs = $this->usersFieldDefs();

        $this->assertTrue($this->policy->isFieldReadable($field_defs['is_admin'], true));
        $this->assertFalse($this->policy->isFieldReadable($field_defs['is_admin'], false));
        $this->assertFalse($this->policy->isFieldReadable($field_defs['user_hash'], true));
        $this->assertSame(['is_admin'], $this->policy->filterWritableRecordData($field_defs, ['is_admin' => 1])['protected']);
    }

    private function usersFieldDefs(): array
    {
        return [
            'first_name' => ['name' => 'first_name', 'type' => 'varchar'],
            'is_admin' => ['name' => 'is_admin', 'type' => 'bool', 'api-visible' => false],
            'user_hash' => ['name' => 'user_hash', 'type' => 'varchar', 'sensitive' => true, 'api-visible' => false],
            'status' => ['name' => 'status', 'type' => 'enum', 'api-visible' => false],
            'app_tokens' => ['name' => 'app_tokens', 'type' => 'text', 'sensitive' => true, 'api-visible' => false],
            'securitygroup_id' => ['name' => 'securitygroup_id', 'type' => 'link', 'relationship' => 'securitygroups_employees'],
        ];
    }
}
