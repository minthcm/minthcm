<?php

namespace MintHCM\Tests\Unit\Utils;

use MintHCM\Utils\CyclicRecordsSaver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CyclicRecordsSaverTest extends TestCase
{
    // NOTE: only the constant is covered — instantiating CyclicRecordsSaver requires the legacy
    // bootstrap (TimeDate, beans, DB), which is not available in tests/bootstrap.php.
    #[DataProvider('perOccurrenceFieldProvider')]
    public function testUpdateDoesNotOverwritePerOccurrenceFields(string $field): void
    {
        self::assertContains($field, CyclicRecordsSaver::UPDATE_SKIP_FIELDS);
    }

    public static function perOccurrenceFieldProvider(): array
    {
        return [
            ['status'],
            ['external_id'],
            ['join_url'],
            ['outlook_id'],
            ['gsync_id'],
            ['gsync_lastsync'],
            ['email_reminder_sent'],
            ['date_start'],
            ['date_end'],
        ];
    }
}
