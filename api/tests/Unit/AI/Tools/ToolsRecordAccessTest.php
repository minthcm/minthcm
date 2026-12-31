<?php

namespace MintHCM\Tests\Unit\AI\Tools;

use MintHCM\AI\Tools\Implementations\CreateRecordTool;
use MintHCM\AI\Tools\Implementations\CreateRelationshipTool;
use MintHCM\AI\Tools\Implementations\DeleteRecordTool;
use MintHCM\AI\Tools\Implementations\DeleteRelationshipTool;
use MintHCM\AI\Tools\Implementations\ExecuteKReportTool;
use MintHCM\AI\Tools\Implementations\GetKReportDetailsTool;
use MintHCM\AI\Tools\Implementations\ListRelationshipsTool;
use MintHCM\AI\Tools\Implementations\UpdateRecordTool;
use MintHCM\AI\Tools\ToolResult;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/LegacyStubs.php';

/**
 * Record-level ACL in the AI tools (#195471): a role with Owner / Group access passes the
 * module-level gate for any record, so every tool working on a concrete record must also ask
 * the record itself (SugarBean::ACLAccess) before it reads, writes or links it.
 */
final class ToolsRecordAccessTest extends TestCase
{
    private const RECORD_ID = '45c498f3-68c7-4130-9dc2-e1869507ede4';
    private const RELATED_ID = '7a1d1c0e-3b8f-4b52-9f0e-2d6c1f2b9a11';

    private const FIELD_DEFS = [
        'id' => ['name' => 'id', 'type' => 'id'],
        'name' => ['name' => 'name', 'type' => 'varchar'],
        'users' => ['name' => 'users', 'type' => 'link', 'source' => 'non-db', 'relationship' => 'meetings_users'],
    ];

    protected function setUp(): void
    {
        LegacyStubs::reset();
    }

    public function testUpdateRecordIsRefusedWithoutRecordEditAccess(): void
    {
        \BeanFactory::$field_defs['Meetings'] = self::FIELD_DEFS;
        $record = LegacyStubs::record('Meetings', self::RECORD_ID, ['edit'], self::FIELD_DEFS);
        $record->name = 'Original';

        $result = (new UpdateRecordTool())->updateRecord('Meetings', self::RECORD_ID, ['name' => 'Changed']);

        $this->assertDenied($result, "'edit' on record " . self::RECORD_ID);
        self::assertSame(0, $record->save_calls);
        self::assertSame('Original', $record->name);
    }

    public function testUpdateRecordSavesWithRecordEditAccess(): void
    {
        \BeanFactory::$field_defs['Meetings'] = self::FIELD_DEFS;
        $record = LegacyStubs::record('Meetings', self::RECORD_ID, [], self::FIELD_DEFS);
        $record->name = 'Original';

        $result = (new UpdateRecordTool())->updateRecord('Meetings', self::RECORD_ID, ['name' => 'Changed']);

        self::assertTrue($result->success, (string) $result->error);
        self::assertSame(['edit'], $record->checked_actions);
        self::assertSame(1, $record->save_calls);
    }

    public function testDeleteRecordIsRefusedWithoutRecordDeleteAccess(): void
    {
        $record = LegacyStubs::record('Meetings', self::RECORD_ID, ['delete']);

        $result = (new DeleteRecordTool())->deleteRecord('Meetings', self::RECORD_ID);

        $this->assertDenied($result, "'delete' on record " . self::RECORD_ID);
        self::assertNull($record->deleted_id);
    }

    public function testDeleteRecordDeletesWithRecordDeleteAccess(): void
    {
        $record = LegacyStubs::record('Meetings', self::RECORD_ID);

        $result = (new DeleteRecordTool())->deleteRecord('Meetings', self::RECORD_ID);

        self::assertTrue($result->success, (string) $result->error);
        self::assertSame(self::RECORD_ID, $record->deleted_id);
    }

    /**
     * Beans such as Onboardings refuse 'save' on a new record through their ACLAccess() override.
     */
    public function testCreateRecordIsRefusedWhenNewBeanRefusesSave(): void
    {
        \BeanFactory::$field_defs['Onboardings'] = self::FIELD_DEFS;
        \BeanFactory::$new_bean_denied_actions['Onboardings'] = ['save'];

        $result = (new CreateRecordTool())->createRecord('Onboardings', ['name' => 'New']);

        $this->assertDenied($result, 'create a record in module: Onboardings');
        self::assertSame(0, \BeanFactory::$beans['Onboardings']['__new__']->save_calls);
    }

    public function testCreateRecordIsSavedWhenNewBeanAllowsSave(): void
    {
        \BeanFactory::$field_defs['Meetings'] = self::FIELD_DEFS;

        $result = (new CreateRecordTool())->createRecord('Meetings', ['name' => 'New']);

        self::assertTrue($result->success, (string) $result->error);
        $bean = \BeanFactory::$beans['Meetings']['__new__'];
        self::assertSame(['save'], $bean->checked_actions);
        self::assertSame(1, $bean->save_calls);
    }

    public function testCreateRelationshipIsRefusedWithoutEditOnSourceRecord(): void
    {
        [, $link] = $this->linkedRecord(['edit']);
        LegacyStubs::record('Users', self::RELATED_ID);

        $result = (new CreateRelationshipTool())->createRelationship('Meetings', self::RECORD_ID, 'users', self::RELATED_ID);

        $this->assertDenied($result, "'edit' on record " . self::RECORD_ID);
        self::assertSame([], $link->added);
    }

    public function testCreateRelationshipIsRefusedWithoutViewOnRelatedRecord(): void
    {
        [, $link] = $this->linkedRecord();
        LegacyStubs::record('Users', self::RELATED_ID, ['view']);

        $result = (new CreateRelationshipTool())->createRelationship('Meetings', self::RECORD_ID, 'users', self::RELATED_ID);

        $this->assertDenied($result, "'view' on record " . self::RELATED_ID);
        self::assertSame([], $link->added);
    }

    /**
     * One-to-many with the focus on the LHS stores the link on the related record,
     * so linking it rewrites that record and needs 'edit' on it.
     */
    public function testCreateRelationshipNeedsEditOnRelatedRecordWhenLinkIsStoredOnIt(): void
    {
        [, $link] = $this->linkedRecord([], new \One2MBeanRelationship(['rhs_key' => 'parent_id']), REL_LHS);
        LegacyStubs::record('Users', self::RELATED_ID, ['edit']);

        $result = (new CreateRelationshipTool())->createRelationship('Meetings', self::RECORD_ID, 'users', self::RELATED_ID);

        $this->assertDenied($result, "'edit' on record " . self::RELATED_ID);
        self::assertSame([], $link->added);
    }

    public function testCreateRelationshipIsRefusedWhenRelatedModuleIsNotViewable(): void
    {
        [, $link] = $this->linkedRecord();
        LegacyStubs::record('Users', self::RELATED_ID);
        \ACLController::$denied = ['Users:view'];

        $result = (new CreateRelationshipTool())->createRelationship('Meetings', self::RECORD_ID, 'users', self::RELATED_ID);

        $this->assertDenied($result, 'Insufficient permissions for module: Users');
        self::assertSame([], $link->added);
    }

    public function testCreateRelationshipRejectsAdditionalValuesForKeyColumns(): void
    {
        [, $link] = $this->linkedRecord();
        LegacyStubs::record('Users', self::RELATED_ID);

        $result = (new CreateRelationshipTool())->createRelationship(
            'Meetings',
            self::RECORD_ID,
            'users',
            self::RELATED_ID,
            ['user_id' => 'someone-else', 'deleted' => 1]
        );

        self::assertFalse($result->success);
        self::assertStringContainsString('not allowed', (string) $result->error);
        self::assertStringContainsString('user_id', (string) $result->error);
        self::assertStringContainsString('deleted', (string) $result->error);
        self::assertSame([], $link->added);
    }

    /**
     * SugarRelationship::addRow()/updateRow() put the values into SQL verbatim.
     */
    public function testCreateRelationshipEscapesAdditionalValuesForJoinTable(): void
    {
        [, $link] = $this->linkedRecord();
        LegacyStubs::record('Users', self::RELATED_ID);
        $payload = "x', (SELECT 1)) -- ";

        $result = (new CreateRelationshipTool())->createRelationship(
            'Meetings',
            self::RECORD_ID,
            'users',
            self::RELATED_ID,
            ['accept_status' => $payload]
        );

        self::assertTrue($result->success, (string) $result->error);
        self::assertSame([[self::RELATED_ID, ['accept_status' => addslashes($payload)]]], $link->added);
    }

    public function testCreateRelationshipRejectsNonScalarAdditionalValues(): void
    {
        [, $link] = $this->linkedRecord();
        LegacyStubs::record('Users', self::RELATED_ID);

        $result = (new CreateRelationshipTool())->createRelationship(
            'Meetings',
            self::RECORD_ID,
            'users',
            self::RELATED_ID,
            ['accept_status' => ['accept']]
        );

        self::assertFalse($result->success);
        self::assertStringContainsString('additional_values.accept_status must be a scalar value', (string) $result->error);
        self::assertSame([], $link->added);
    }

    /**
     * Bean relationships store additional values through SugarBean::save(), which escapes them itself.
     */
    public function testCreateRelationshipKeepsAdditionalValuesRawForBeanRelationship(): void
    {
        $relationship = new \One2MBeanRelationship([
            'rhs_key' => 'parent_id',
            'fields' => [['name' => 'parent_id'], ['name' => 'description']],
        ]);
        [, $link] = $this->linkedRecord([], $relationship);
        LegacyStubs::record('Users', self::RELATED_ID);

        $result = (new CreateRelationshipTool())->createRelationship(
            'Meetings',
            self::RECORD_ID,
            'users',
            self::RELATED_ID,
            ['description' => "O'Brien"]
        );

        self::assertTrue($result->success, (string) $result->error);
        self::assertSame([[self::RELATED_ID, ['description' => "O'Brien"]]], $link->added);
    }

    public function testDeleteRelationshipIsRefusedWithoutViewOnRelatedRecord(): void
    {
        [, $link] = $this->linkedRecord([], null, REL_RHS, [self::RELATED_ID]);
        LegacyStubs::record('Users', self::RELATED_ID, ['view']);

        $result = (new DeleteRelationshipTool())->deleteRelationship('Meetings', self::RECORD_ID, 'users', self::RELATED_ID);

        $this->assertDenied($result, "'view' on record " . self::RELATED_ID);
        self::assertSame([], $link->removed);
    }

    public function testDeleteRelationshipIsRefusedWithoutEditOnSourceRecord(): void
    {
        [, $link] = $this->linkedRecord(['edit'], null, REL_RHS, [self::RELATED_ID]);
        LegacyStubs::record('Users', self::RELATED_ID);

        $result = (new DeleteRelationshipTool())->deleteRelationship('Meetings', self::RECORD_ID, 'users', self::RELATED_ID);

        $this->assertDenied($result, "'edit' on record " . self::RECORD_ID);
        self::assertSame([], $link->removed);
    }

    public function testDeleteRelationshipFailsClosedWhenRelatedRecordIsMissing(): void
    {
        [, $link] = $this->linkedRecord([], null, REL_RHS, [self::RELATED_ID]);

        $result = (new DeleteRelationshipTool())->deleteRelationship('Meetings', self::RECORD_ID, 'users', self::RELATED_ID);

        self::assertFalse($result->success);
        self::assertStringContainsString('not found in module Users', (string) $result->error);
        self::assertSame([], $link->removed);
    }

    public function testDeleteRelationshipRemovesLinkWithAccess(): void
    {
        [, $link] = $this->linkedRecord([], null, REL_RHS, [self::RELATED_ID]);
        LegacyStubs::record('Users', self::RELATED_ID);

        $result = (new DeleteRelationshipTool())->deleteRelationship('Meetings', self::RECORD_ID, 'users', self::RELATED_ID);

        self::assertTrue($result->success, (string) $result->error);
        self::assertSame([self::RELATED_ID], $link->removed);
    }

    public function testListRelationshipsIsRefusedWithoutViewOnRecord(): void
    {
        $this->linkedRecord(['view'], null, REL_RHS, [self::RELATED_ID]);

        $result = (new ListRelationshipsTool())->listRelationships('Meetings', self::RECORD_ID);

        $this->assertDenied($result, "'view' on record " . self::RECORD_ID);
    }

    public function testListRelationshipsSkipsModulesWithoutViewAccess(): void
    {
        $this->linkedRecord([], null, REL_RHS, [self::RELATED_ID]);
        \ACLController::$denied = ['Users:view'];

        $result = (new ListRelationshipsTool())->listRelationships('Meetings', self::RECORD_ID);

        self::assertTrue($result->success, (string) $result->error);
        self::assertSame([], $result->structured_content['connections']);
        self::assertStringNotContainsString(self::RELATED_ID, $result->output);
    }

    public function testListRelationshipsReturnsLinksOfViewableModules(): void
    {
        $this->linkedRecord([], null, REL_RHS, [self::RELATED_ID]);

        $result = (new ListRelationshipsTool())->listRelationships('Meetings', self::RECORD_ID);

        self::assertTrue($result->success, (string) $result->error);
        self::assertSame([self::RELATED_ID], $result->structured_content['connections'][0]['linked_record_ids']);
    }

    public function testExecuteReportIsRefusedWithoutViewOnReport(): void
    {
        LegacyStubs::record('KReports', self::RECORD_ID, ['view']);

        $result = (new ExecuteKReportTool())->executeReport(self::RECORD_ID);

        $this->assertDenied($result, "'view' on record " . self::RECORD_ID);
    }

    public function testReportDetailsAreRefusedWithoutViewOnReport(): void
    {
        LegacyStubs::record('KReports', self::RECORD_ID, ['view']);

        $result = (new GetKReportDetailsTool())->getReportDetails(self::RECORD_ID);

        $this->assertDenied($result, "'view' on record " . self::RECORD_ID);
    }

    /**
     * Source Meetings record with a `users` link to the Users module.
     *
     * @param list<string> $denied_actions
     * @param list<string> $linked_ids
     *
     * @return array{\SugarBean, \Link2}
     */
    private function linkedRecord(
        array $denied_actions = [],
        ?\SugarRelationship $relationship = null,
        string $side = REL_RHS,
        array $linked_ids = [],
    ): array {
        $relationship ??= new \M2MRelationship([
            'join_key_lhs' => 'meeting_id',
            'join_key_rhs' => 'user_id',
            'fields' => [
                ['name' => 'id'],
                ['name' => 'meeting_id'],
                ['name' => 'user_id'],
                ['name' => 'accept_status'],
                ['name' => 'date_modified'],
                ['name' => 'deleted'],
            ],
        ]);
        $record = LegacyStubs::record('Meetings', self::RECORD_ID, $denied_actions, self::FIELD_DEFS);
        $link = new \Link2($relationship, 'Users', $side, $linked_ids);
        $record->users = $link;

        return [$record, $link];
    }

    private function assertDenied(ToolResult $result, string $expected): void
    {
        self::assertFalse($result->success, 'Tool should refuse the operation.');
        self::assertStringContainsString('Insufficient permissions', (string) $result->error);
        self::assertStringContainsString($expected, (string) $result->error);
    }
}
