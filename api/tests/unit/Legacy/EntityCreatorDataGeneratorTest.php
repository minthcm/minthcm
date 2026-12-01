<?php

namespace MintHCM\Tests\Unit\Legacy;

use PHPUnit\Framework\TestCase;

/**
 * Regression coverage for flex-relate (polymorphic) relationships whose discriminated foreign key
 * lives on an entity's own table (no join_table). Such a relationship becomes a Doctrine association
 * only when both modules declare a link field for it (#193031, e.g. Kudos.reactions) and both keys
 * hold values of the same kind (#192348: an integer-id target corrupts the shared GUID column during
 * hydration). Role-restricted many-to-many relationships (join_table present) and plain relationships
 * (no relationship_role_column) keep generating associations exactly as before.
 *
 * EntityCreatorDataGenerator is a legacy, non-PSR-4 global class with runtime dependencies on
 * EntityCreator / CustomEntityCreator / EntityCreatorManager (entity-file generation, Doctrine
 * metadata dictionary). This test stubs those three collaborators so the generator can be
 * exercised in isolation, without writing any files or requiring a full Sugar bootstrap.
 */
final class EntityCreatorDataGeneratorTest extends TestCase
{
    private const GENERATOR_FILE = __DIR__ . '/../../../../legacy/include/EntityCreator/EntityCreatorDataGenerator.php';

    public static function setUpBeforeClass(): void
    {
        if (!class_exists(\EntityCreatorManager::class, false)) {
            require __DIR__ . '/fixtures/entity-creator-stubs.php';
        }
        require_once self::GENERATOR_FILE;
    }

    protected function setUp(): void
    {
        \EntityCreator::$ranFor = [];
        \EntityCreatorManager::$dictionary = [];
        $GLOBALS['entityCreator'] = ['CreatingEntities' => []];
    }

    /**
     * @return array{0: array, 1: array} [vardefs for 'TestModule', full dictionary]
     */
    private function buildFixture(): array
    {
        $vardefs = [
            'table' => 'test_module',
            'fields' => [
                'flex_link' => ['name' => 'flex_link', 'type' => 'link', 'relationship' => 'test_flex', 'source' => 'non-db'],
                'm2m_link' => ['name' => 'm2m_link', 'type' => 'link', 'relationship' => 'test_m2m', 'source' => 'non-db'],
                'plain_link' => ['name' => 'plain_link', 'type' => 'link', 'relationship' => 'test_plain', 'source' => 'non-db'],
            ],
            'relationships' => [
                // Flex-relate / polymorphic (mirrors Meetings <-> Notes and the fork's
                // ev_RedmineProject <-> Meetings "Activities" relationship): the discriminated
                // foreign key ('parent_id') lives on TestModule's own table, no join_table.
                'test_flex' => [
                    'lhs_module' => 'TestFlexTarget', 'lhs_table' => 'test_flex_target', 'lhs_key' => 'id',
                    'rhs_module' => 'TestModule', 'rhs_table' => 'test_module', 'rhs_key' => 'parent_id',
                    'relationship_type' => 'one-to-many',
                    'relationship_role_column' => 'parent_type',
                    'relationship_role_column_value' => 'TestFlexTarget',
                ],
                // Role-restricted many-to-many (mirrors {module}_email_addresses_primary /
                // securitygroups_{module}): also carries relationship_role_column, but the
                // discriminated key lives in the join table, not on either entity's own table.
                'test_m2m' => [
                    'lhs_module' => 'TestModule', 'lhs_table' => 'test_module', 'lhs_key' => 'id',
                    'rhs_module' => 'TestM2MTarget', 'rhs_table' => 'test_m2m_target', 'rhs_key' => 'id',
                    'relationship_type' => 'many-to-many',
                    'join_table' => 'test_m2m_join',
                    'join_key_lhs' => 'test_module_id',
                    'join_key_rhs' => 'test_m2m_target_id',
                    'relationship_role_column' => 'bean_module',
                    'relationship_role_column_value' => 'TestModule',
                ],
                // Plain one-to-many, no role column at all (mirrors notes_modified_user).
                'test_plain' => [
                    'lhs_module' => 'TestPlainTarget', 'lhs_table' => 'test_plain_target', 'lhs_key' => 'id',
                    'rhs_module' => 'TestModule', 'rhs_table' => 'test_module', 'rhs_key' => 'plain_owner_id',
                    'relationship_type' => 'one-to-many',
                ],
            ],
        ];

        $dictionary = [
            'TestModule' => $vardefs,
            'TestFlexTarget' => ['table' => 'test_flex_target', 'fields' => []],
            'TestM2MTarget' => ['table' => 'test_m2m_target', 'fields' => []],
            'TestPlainTarget' => ['table' => 'test_plain_target', 'fields' => []],
        ];
        // EntityCreatorManager::loadDictionary() also indexes the dictionary by relationship
        // name (used by the fallback path in getRelationship()) — replicate that here.
        foreach ($vardefs['relationships'] as $relName => $relDef) {
            $dictionary[$relName] = ['relationships' => [$relName => $relDef]];
        }

        return [$vardefs, $dictionary];
    }

    public function testFlexRelateWithoutJoinTableGeneratesNoAssociation(): void
    {
        [$vardefs, $dictionary] = $this->buildFixture();
        \EntityCreatorManager::$dictionary = $dictionary;

        $data = (new \EntityCreatorDataGenerator('TestModule', $vardefs))->getData();

        $names = array_column($data['relationshipFields'], 'name');
        self::assertNotContains('flex_link', $names, 'flex-relate relationship without a reverse link field must not become a Doctrine association');
    }

    public function testFlexRelateWithoutJoinTableStillGeneratesTargetEntity(): void
    {
        [$vardefs, $dictionary] = $this->buildFixture();
        \EntityCreatorManager::$dictionary = $dictionary;

        (new \EntityCreatorDataGenerator('TestModule', $vardefs))->getData();

        self::assertContains(
            'TestFlexTarget',
            \EntityCreator::$ranFor,
            'skipping the association mapping must not skip generating the target module entity'
        );
    }

    public function testRoleColumnManyToManyWithJoinTableStillGeneratesAssociation(): void
    {
        [$vardefs, $dictionary] = $this->buildFixture();
        \EntityCreatorManager::$dictionary = $dictionary;

        $data = (new \EntityCreatorDataGenerator('TestModule', $vardefs))->getData();

        $field = $this->findRelationshipField($data, 'm2m_link');
        self::assertNotNull($field, 'role-restricted many-to-many relationships (join_table present) must keep generating an association');
        self::assertStringContainsString('@ORM\\ManyToMany', implode(' ', $field['attributes']));
    }

    public function testPlainRelationshipWithoutRoleColumnIsUnchanged(): void
    {
        [$vardefs, $dictionary] = $this->buildFixture();
        \EntityCreatorManager::$dictionary = $dictionary;

        $data = (new \EntityCreatorDataGenerator('TestModule', $vardefs))->getData();

        $field = $this->findRelationshipField($data, 'plain_link');
        self::assertNotNull($field, 'a plain relationship with no relationship_role_column must keep generating an association');
        self::assertStringContainsString('@ORM\\ManyToOne', implode(' ', $field['attributes']));
    }

    /**
     * @return array{0: array, 1: array} [vardefs for 'TestModule', full dictionary] for a flex-relate
     *                                    relationship declared with a link field on both sides
     */
    private function buildLinkedFlexFixture(string $targetIdType): array
    {
        $relationship = [
            'lhs_module' => 'TestFlexTarget', 'lhs_table' => 'test_flex_target', 'lhs_key' => 'id',
            'rhs_module' => 'TestModule', 'rhs_table' => 'test_module', 'rhs_key' => 'parent_id',
            'relationship_type' => 'one-to-many',
            'relationship_role_column' => 'parent_type',
            'relationship_role_column_value' => 'TestFlexTarget',
        ];
        $vardefs = [
            'table' => 'test_module',
            'fields' => [
                'parent_id' => ['name' => 'parent_id', 'type' => 'id'],
                'flex_link' => ['name' => 'flex_link', 'type' => 'link', 'relationship' => 'test_flex', 'source' => 'non-db'],
            ],
            'relationships' => ['test_flex' => $relationship],
        ];
        $dictionary = [
            'TestModule' => $vardefs,
            'TestFlexTarget' => [
                'table' => 'test_flex_target',
                'fields' => [
                    'id' => ['name' => 'id', 'type' => $targetIdType],
                    'test_module_link' => ['name' => 'test_module_link', 'type' => 'link', 'relationship' => 'test_flex', 'source' => 'non-db'],
                ],
            ],
            'test_flex' => ['relationships' => ['test_flex' => $relationship]],
        ];

        return [$vardefs, $dictionary];
    }

    public function testFlexRelateLinkedOnBothSidesWithGuidKeysGeneratesAssociation(): void
    {
        [$vardefs, $dictionary] = $this->buildLinkedFlexFixture('id');
        \EntityCreatorManager::$dictionary = $dictionary;

        $data = (new \EntityCreatorDataGenerator('TestModule', $vardefs))->getData();

        $field = $this->findRelationshipField($data, 'flex_link');
        self::assertNotNull($field, 'a flex-relate relationship linked on both sides with GUID keys must stay mapped (#193031)');
        self::assertStringContainsString('@ORM\ManyToOne', implode(' ', $field['attributes']));
    }

    public function testFlexRelateLinkedOnBothSidesWithIntegerTargetIdGeneratesNoAssociation(): void
    {
        [$vardefs, $dictionary] = $this->buildLinkedFlexFixture('int');
        \EntityCreatorManager::$dictionary = $dictionary;

        $data = (new \EntityCreatorDataGenerator('TestModule', $vardefs))->getData();

        self::assertNull(
            $this->findRelationshipField($data, 'flex_link'),
            'a flex-relate relationship to an integer-id module must not be mapped on the shared GUID column (#192348)'
        );
        self::assertContains('TestFlexTarget', \EntityCreator::$ranFor);
    }

    private function findRelationshipField(array $data, string $name): ?array
    {
        foreach ($data['relationshipFields'] as $field) {
            if ($field['name'] === $name) {
                return $field;
            }
        }
        return null;
    }

    // #201048: integer primary keys are mapped with the string "id" type
    public function testIntegerPrimaryKeyIsMappedAsStringId(): void
    {
        $field = $this->getFieldData('id', ['name' => 'id', 'type' => 'int']);

        self::assertSame('type="id"', $field['columnAttributes']);
        self::assertTrue($field['isId']);
        self::assertArrayNotHasKey('CustomIdGenerator', $field);
    }

    public function testUuidPrimaryKeyKeepsUuidGenerator(): void
    {
        $field = $this->getFieldData('id', ['name' => 'id', 'type' => 'id']);

        self::assertSame('type="id", length="36"', $field['columnAttributes']);
        self::assertTrue($field['isId']);
        self::assertSame('class=UuidGenerator::class', $field['CustomIdGenerator']);
    }

    public function testIntegerFieldOtherThanPrimaryKeyStaysInteger(): void
    {
        $field = $this->getFieldData('redmine_id', ['name' => 'redmine_id', 'type' => 'int']);

        self::assertSame('type="integer"', $field['columnAttributes']);
        self::assertFalse($field['isId']);
    }

    private function getFieldData(string $fieldName, array $fieldDef): array
    {
        $reflection = new \ReflectionClass(\EntityCreatorDataGenerator::class);
        // the constructor builds the whole entity from the dictionary; only the field mapping is tested here
        $generator = $reflection->newInstanceWithoutConstructor();
        $method = $reflection->getMethod('getFieldData');
        $method->setAccessible(true);

        return $method->invoke($generator, $fieldName, $fieldDef);
    }
}
