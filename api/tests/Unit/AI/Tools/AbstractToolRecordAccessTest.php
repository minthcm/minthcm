<?php

namespace MintHCM\Tests\Unit\AI\Tools;

use MintHCM\AI\Tools\AbstractTool;
use MintHCM\AI\Tools\Exceptions\ModuleNotAllowedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/LegacyStubs.php';

final class AbstractToolRecordAccessTest extends TestCase
{
    private const RECORD_ID = '45c498f3-68c7-4130-9dc2-e1869507ede4';

    protected function setUp(): void
    {
        LegacyStubs::reset();
    }

    public function testDeniedRecordAccessThrows(): void
    {
        $bean = $this->bean(false, self::RECORD_ID);

        $this->expectException(ModuleNotAllowedException::class);
        $this->expectExceptionMessage("Insufficient permissions for 'edit' on record " . self::RECORD_ID . ' in module: Meetings');

        $this->tool()->check($bean, 'edit');
    }

    public function testDeniedAccessOnNewRecordReportsCreate(): void
    {
        $bean = $this->bean(false, null);

        $this->expectException(ModuleNotAllowedException::class);
        $this->expectExceptionMessage('Insufficient permissions to create a record in module: Meetings');

        $this->tool()->check($bean, 'save');
    }

    #[DataProvider('actions')]
    public function testActionIsPassedToBeanUnchanged(string $action): void
    {
        $bean = $this->bean(true, self::RECORD_ID);

        $this->tool()->check($bean, $action);

        self::assertSame([$action], $bean->checked_actions);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function actions(): array
    {
        return [
            'edit' => ['edit'],
            'delete' => ['delete'],
            'save' => ['save'],
            'view' => ['view'],
        ];
    }

    private function tool(): object
    {
        return new class extends AbstractTool {
            public function check(\SugarBean $bean, string $acl_action): void
            {
                $this->assertRecordAccess($bean, $acl_action);
            }
        };
    }

    private function bean(bool $allowed, ?string $id): \SugarBean
    {
        $bean = new \SugarBean();
        $bean->id = $id;
        $bean->module_name = 'Meetings';
        $bean->denied_actions = $allowed ? [] : ['edit', 'delete', 'save', 'view'];

        return $bean;
    }
}
