<?php

namespace {
    // Minimal stand-in for the legacy class (the API test bootstrap does not load legacy).
    if (!class_exists('SugarDateTime')) {
        class SugarDateTime extends \DateTime
        {
            public function asDb($tz = true)
            {
                return $this->format('Y-m-d H:i:s');
            }
        }
    }
}

namespace MintHCM\Tests\Unit\Lib\MintLogic\Validators {

    use MintHCM\Lib\MintLogic\Exceptions\ValidationException;
    use MintHCM\Lib\MintLogic\Modules\Delegations\Validators\DelegationValidator;
    use MintHCM\Lib\MintLogic\Modules\TermsOfEmployment\Validators\ContractTermDatesReadonlyValidator;
    use MintHCM\Lib\MintLogic\Modules\TermsOfEmployment\Validators\LastTermClosedValidator;
    use MintHCM\Lib\MintLogic\Modules\TermsOfEmployment\Validators\TermDatesValidator;
    use MintHCM\Lib\MintLogic\Modules\WorkSchedules\Validators\WorkSchedulesTypeExistsValidator;
    use MintHCM\Lib\MintLogic\Modules\WorkSchedules\Validators\WorkSchedulesTypeWorkOffValidator;
    use MintHCM\Lib\MintLogic\Validator;
    use MintHCM\Lib\MintLogic\Validators\IsUnique;
    use MintHCM\Lib\MintLogic\Validators\ReservationValidator;
    use PHPUnit\Framework\TestCase;

    require_once __DIR__ . '/../../../../../lib/MintLogic/Validators/DelegationValidator.php';

    /**
     * Records every SQL statement and escapes like mysqli_real_escape_string.
     */
    final class RecordingDb
    {
        /** @var string[] */
        public array $queries = [];
        /** @var array<int, array|false> rows returned by fetchByAssoc, in order */
        public array $rows = [];
        /** @var int[] num_rows of query() results, in order (default 0) */
        public array $num_rows = [];

        public function quoted($value): string
        {
            return "'" . addslashes((string) $value) . "'";
        }

        public function query(string $sql): object
        {
            $this->queries[] = $sql;
            return (object) ['num_rows' => array_shift($this->num_rows) ?? 0];
        }

        public function fetchByAssoc($result)
        {
            return array_shift($this->rows) ?? false;
        }

        public function getOne(string $sql)
        {
            $this->queries[] = $sql;
            return false;
        }
    }

    trait UsesRecordingDb
    {
        public ?RecordingDb $test_db = null;

        protected function getDb()
        {
            return $this->test_db;
        }
    }

    final class SqlInjectionTest extends TestCase
    {
        private const PAYLOAD = "x' OR (SELECT 1 FROM (SELECT SLEEP(5))a)-- -";

        private RecordingDb $db;

        protected function setUp(): void
        {
            $this->db = new RecordingDb();
        }

        public function testReadonlyValidatorQuotesInjectedIdFromReport(): void
        {
            $bean = (object) ['id' => self::PAYLOAD];

            $result = $this->validateWith(new class extends ContractTermDatesReadonlyValidator { use UsesRecordingDb; }, $bean);

            self::assertSame(['contract_name' => false, 'term_starting_date' => false, 'term_ending_date' => false], $result);
            $this->assertAllQueriesSafe(1);
        }

        public function testReadonlyValidatorQuotesContractIdAndDates(): void
        {
            $this->db->rows = [['contract_id' => 'c1', 'term_starting_date' => '2026-01-01', 'term_ending_date' => null]];
            $bean = (object) [
                'id' => 'existing-id',
                'contract_id' => self::PAYLOAD,
                'term_starting_date' => self::PAYLOAD,
                'term_ending_date' => self::PAYLOAD,
            ];

            $this->validateWith(new class extends ContractTermDatesReadonlyValidator { use UsesRecordingDb; }, $bean);

            $this->assertAllQueriesSafe(2);
        }

        public function testReadonlyValidatorKeepsOpenEndedTermFallback(): void
        {
            $this->db->rows = [['contract_id' => 'c1', 'term_starting_date' => '2026-01-01', 'term_ending_date' => null]];
            $bean = (object) ['id' => 'existing-id'];

            $this->validateWith(new class extends ContractTermDatesReadonlyValidator { use UsesRecordingDb; }, $bean);

            self::assertStringContainsString("t2.term_starting_date > '2099-12-31'", $this->db->queries[1]);
            self::assertStringContainsString("t1.contract_id = 'c1'", $this->db->queries[1]);
        }

        public function testTermDatesValidatorQuotesIdContractIdAndDates(): void
        {
            $this->db->num_rows = [1, 0, 0];
            $bean = (object) [
                'id' => self::PAYLOAD,
                'contract_id' => self::PAYLOAD,
                'term_starting_date' => '2026-01-01',
                'term_ending_date' => '2026-12-31',
            ];

            $this->validateWith(new class extends TermDatesValidator { use UsesRecordingDb; }, $bean);

            $this->assertAllQueriesSafe(3);
        }

        public function testLastTermClosedValidatorQuotesIdAndContractId(): void
        {
            $bean = (object) ['id' => self::PAYLOAD, 'contract_id' => self::PAYLOAD];

            $this->validateWith(new class extends LastTermClosedValidator { use UsesRecordingDb; }, $bean);

            $this->assertAllQueriesSafe(1);
        }

        public function testWorkSchedulesTypeExistsValidatorQuotesUserAndId(): void
        {
            $bean = (object) [
                'id' => self::PAYLOAD,
                'assigned_user_id' => self::PAYLOAD,
                'date_start' => '2026-01-01 08:00:00',
                'date_end' => '2026-01-01 16:00:00',
            ];

            $this->validateWith(new class extends WorkSchedulesTypeExistsValidator { use UsesRecordingDb; }, $bean);

            $this->assertAllQueriesSafe(1);
        }

        public function testWorkSchedulesTypeWorkOffValidatorQuotesId(): void
        {
            $bean = (object) ['id' => self::PAYLOAD, 'type' => 'holiday'];

            $this->validateWith(new class extends WorkSchedulesTypeWorkOffValidator { use UsesRecordingDb; }, $bean);

            $this->assertAllQueriesSafe(1);
        }

        public function testReservationValidatorQuotesAllValues(): void
        {
            $bean = (object) [
                'table_name' => 'reservations',
                'id' => self::PAYLOAD,
                'resource_id' => self::PAYLOAD,
                'starting_date' => self::PAYLOAD,
                'ending_date' => self::PAYLOAD,
            ];

            $this->validateWith(new class extends ReservationValidator { use UsesRecordingDb; }, $bean);

            $this->assertAllQueriesSafe(1);
        }

        public function testDelegationValidatorQuotesAllValues(): void
        {
            $bean = (object) [
                'table_name' => 'delegations',
                'id' => self::PAYLOAD,
                'name' => "O'Brien trip " . self::PAYLOAD,
                'start_date' => self::PAYLOAD,
                'end_date' => self::PAYLOAD,
            ];

            $this->validateWith(new class extends DelegationValidator { use UsesRecordingDb; }, $bean);

            $this->assertAllQueriesSafe(1);
        }

        public function testIsUniqueQuotesValueAndId(): void
        {
            $bean = (object) [
                'table_name' => 'certificates',
                'field_defs' => ['name' => ['name' => 'name', 'type' => 'name']],
                'id' => self::PAYLOAD,
                'name' => self::PAYLOAD,
            ];

            $this->validateWith(new class extends IsUnique { use UsesRecordingDb; }, $bean, 'name');

            $this->assertAllQueriesSafe(1);
        }

        public function testIsUniqueSkipsFieldOutsideFieldDefs(): void
        {
            $field = "name = '' OR SLEEP(5) OR name";
            $bean = (object) [
                'table_name' => 'certificates',
                'field_defs' => ['name' => ['name' => 'name', 'type' => 'name']],
                'id' => '1',
                $field => 'value',
            ];

            $this->validateWith(new class extends IsUnique { use UsesRecordingDb; }, $bean, $field);

            self::assertSame([], $this->db->queries);
        }

        public function testIsUniqueSkipsNonDbField(): void
        {
            $bean = (object) [
                'table_name' => 'certificates',
                'field_defs' => ['full_name' => ['name' => 'full_name', 'source' => 'non-db']],
                'id' => '1',
                'full_name' => 'value',
            ];

            $this->validateWith(new class extends IsUnique { use UsesRecordingDb; }, $bean, 'full_name');

            self::assertSame([], $this->db->queries);
        }

        /**
         * Points the validator's getDb() at the recording fake and runs validate().
         */
        private function validateWith(Validator $validator, object $bean, ?string $field = null)
        {
            $validator->test_db = $this->db;
            try {
                return null === $field ? $validator->validate($bean) : $validator->validate($bean, $field);
            } catch (ValidationException) {
                return null;
            }
        }

        private function assertAllQueriesSafe(int $expected_count): void
        {
            self::assertCount($expected_count, $this->db->queries);
            foreach ($this->db->queries as $sql) {
                // Remove every properly quoted literal; the payload must not survive outside of one.
                $outside_literals = preg_replace("/'(?:[^'\\\\]|\\\\.)*'/s", "''", $sql);
                self::assertStringNotContainsString('SLEEP', $outside_literals, "Payload escaped a string literal:\n{$sql}");
                self::assertSame(0, substr_count($outside_literals, "'") % 2, "Unbalanced quotes:\n{$sql}");
            }
        }
    }
}
