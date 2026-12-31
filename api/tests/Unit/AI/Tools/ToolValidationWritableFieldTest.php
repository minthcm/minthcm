<?php

namespace {
    if (!defined('sugarEntry')) {
        define('sugarEntry', true);
    }
    require_once __DIR__ . '/../../../../../legacy/include/AI/bootstrap.php';
}

namespace MintHCM\Tests\Unit\AI\Tools {

    use MintHCM\AI\Tools\Utils\ToolValidation;
    use PHPUnit\Framework\Attributes\DataProvider;
    use PHPUnit\Framework\TestCase;

    final class ToolValidationWritableFieldTest extends TestCase
    {
        private const FIELD_DEFS = [
            'id' => ['name' => 'id', 'type' => 'id'],
            'deleted' => ['name' => 'deleted', 'type' => 'bool'],
            'name' => ['name' => 'name', 'type' => 'varchar'],
        ];

        /**
         * Setting these would make save() write another record or soft-delete it,
         * bypassing the record-level ACL check done on the original record.
         */
        #[DataProvider('recordIdentityFieldProvider')]
        public function testRecordIdentityFieldIsNotWritable(string $field, mixed $value): void
        {
            $validator = ToolValidation::make($value, $field)->writableField(self::FIELD_DEFS);

            $this->assertFalse($validator->isValid());
            $this->assertStringContainsString("Field '{$field}' cannot be set directly", $validator->getErrors()[0]);
        }

        public static function recordIdentityFieldProvider(): array
        {
            return [
                'id' => ['id', '45c498f3-68c7-4130-9dc2-e1869507ede4'],
                'deleted' => ['deleted', 1],
            ];
        }

        public function testRegularFieldIsWritable(): void
        {
            $validator = ToolValidation::make('New name', 'name')->writableField(self::FIELD_DEFS);

            $this->assertTrue($validator->isValid());
        }
    }
}
