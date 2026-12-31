<?php
namespace MintHCM\Utils;

use DateTime;
use DateTimeZone;
use MintHCM\Data\BeanFactory;
use MintHCM\Data\MintBean;
use MintHCM\Data\TimeDate;
use MintHCM\Lib\Security\CyclicRecordsAccess;
use MintHCM\Lib\Security\CyclicRecordsAccessDeniedException;
use Doctrine\ORM\EntityManagerInterface;
use Exception;

class CyclicRecordsSaver
{
    const REPEAT_LIMIT = 250;

    const ALLOWED_REPEAT_TYPES = [
        'daily',
        'every_weekday',
        'weekly',
        'every_two_weeks',
        'monthly',
        'yearly',
        'custom',
    ];

    const ALLOWED_WEEK_DAYS = CyclicDatesCalculator::ALLOWED_WEEK_DAYS;

    protected const SKIP_FIELDS = [
        'id',
        'date_entered',
        'date_modified',
        'date_indexed',
    ];

    /**
     * Fields that must not be overwritten when propagating parent changes to
     * cyclic children. date_start / date_end belong to each child independently;
     * repeat_* fields carry the original rules and should not be touched.
     * status is tracked per occurrence (closing the parent must not close the
     * whole series), and the external/sync fields identify a single occurrence
     * in external systems (Teams, Outlook, Google Calendar).
     */
    const UPDATE_SKIP_FIELDS = [
        'id',
        'date_entered',
        'date_modified',
        'date_indexed',
        'date_start',
        'date_end',
        'repeat_parent_id',
        'repeat_type',
        'repeat_interval',
        'repeat_dow',
        'repeat_until',
        'repeat_count',
        'status',
        'external_id',
        'join_url',
        'outlook_id',
        'gsync_id',
        'gsync_lastsync',
        'email_reminder_sent',
    ];

    const RELATIONSHIP_LINKS_TO_COPY = [
        'Meetings' => [
            'users',
            'candidates',
            'resources',
        ],
        'Calls' => [
            'users',
            'candidates',
            'resources',
        ],
    ];

    protected $timedate;

    public function __construct(protected $bean, protected EntityManagerInterface $entityManager)
    {
        $this->timedate = new TimeDate();
    }

    public function isCyclicRecord(): bool
    {
        return !empty($this->bean->repeat_parent_id);
    }

    /**
     * Calculate and return all cyclic record date pairs that would be created
     * for this bean, without actually saving anything.
     *
     * @return array<int, array{date_start: string, date_end: string}>
     * @throws \Exception if validation fails
     */
    public function plan(): array
    {
        if (
            empty($this->bean->id)
            || empty($this->bean->repeat_type)
            || $this->hasCyclicRecords()
            || $this->isCyclicRecord()
        ) {
            return [];
        }
        $this->validate();
        // Bean datetime values are in user-local format after SugarCRM's retrieve() conversion.
        // Use timedate->to_db() to get the actual UTC strings before parsing with DateTime.
        $date_start_object = $this->getDbDateTime($this->bean->date_start);
        $duration = $this->getDurationInSeconds();
        $next_start_date_objects = $this->createDatesCalculator()->calculateStartDates($date_start_object);
        if (count($next_start_date_objects) > static::REPEAT_LIMIT) {
            $next_start_date_objects = array_slice($next_start_date_objects, 0, static::REPEAT_LIMIT);
        }
        $records = [];
        foreach ($next_start_date_objects as $next_start_date_object) {
            $next_end_date_object = $this->addSeconds($next_start_date_object, $duration);
            $records[] = [
                'date_start' => $next_start_date_object->format('Y-m-d H:i:s'),
                'date_end'   => $next_end_date_object->format('Y-m-d H:i:s'),
            ];
        }
        return $records;
    }

    /**
     * Return the IDs of all related beans per relationship link for this bean.
     * Used so the caller can pass them back on every batch request, avoiding
     * repeated get_linked_beans() calls across HTTP requests.
     *
     * @return array<string, string[]>  e.g. ['users' => ['id1', 'id2'], ...]
     */
    public function getRelatedIds(): array
    {
        $module = $this->bean->module_dir;
        if (!array_key_exists($module, static::RELATIONSHIP_LINKS_TO_COPY)) {
            return [];
        }
        $related_ids = [];
        foreach (static::RELATIONSHIP_LINKS_TO_COPY[$module] as $field) {
            $beans = $this->bean->get_linked_beans($field);
            $related_ids[$field] = array_map(fn($b) => $b->id, $beans);
        }
        return $related_ids;
    }

    /**
     * Create cyclic records from a pre-calculated plan (array of date pairs).
     * Each item must contain 'date_start' and 'date_end' (Y-m-d H:i:s format).
     * Pass $related_ids (from getRelatedIds()) to avoid re-fetching relationships
     * on every batch request.
     *
     * @param array<int, array{date_start: string, date_end: string}> $records
     * @param array<string, string[]> $related_ids  Pre-collected relationship IDs
     * @return int number of records created
     */
    public function createFromPlan(array $records, array $related_ids = []): int
    {
        $created = 0;
        foreach ($records as $record) {
            $this->createCyclicRecord(
                new DateTime($record['date_start']),
                new DateTime($record['date_end']),
                $related_ids,
            );
            $created++;
        }
        return $created;
    }

    /**
     * Return the IDs of all cyclic children of this bean so the frontend can
     * split them into chunks and POST them back via updateFromPlan().
     *
     * @return string[]
     */
    public function planUpdate(): array
    {
        if (empty($this->bean->id) || $this->isCyclicRecord()) {
            return [];
        }
        $entity_class = $this->getEntityClassName();
        $queryBuilder = $this->entityManager->createQueryBuilder($entity_class);
        $children = $queryBuilder->select('e.id')
            ->from($entity_class, 'e')
            ->where('e.repeat_parent_id = :parentId')
            ->andWhere('e.deleted = 0')
            ->setParameter('parentId', $this->bean->id)
            ->getQuery()
            ->getArrayResult();
        return array_column($children, 'id');
    }

    /**
     * Propagate the current state of the parent bean onto the cyclic children
     * whose IDs are listed in $ids. Identity/repeat-rule fields in
     * UPDATE_SKIP_FIELDS are left untouched on each child, but date_start/
     * date_end are recalculated from the parent's (possibly changed)
     * date_start using the same repeat_type/repeat_interval/repeat_count
     * rules as record creation, so the whole occurrence sequence shifts
     * together with the parent instead of only its time-of-day.
     *
     * @param string[] $ids
     * @return int number of records updated
     * @throws CyclicRecordsAccessDeniedException when any id is not an editable child of this bean
     */
    public function updateFromPlan(array $ids): int
    {
        $updated = 0;
        $time_zone = $this->getUserTimeZone();
        $parent_date_start = $this->getDbDateTime($this->bean->date_start);
        $parent_local_date_start = (clone $parent_date_start)->setTimezone($time_zone);
        $parent_duration = $this->getDurationInSeconds();
        $parent_related_ids = $this->getRelatedIds();

        // Validate the whole batch before anything is written: every id must be an editable
        // child of this bean's series, otherwise the batch is rejected without partial updates.
        $access = CustomLoader::getObject(CyclicRecordsAccess::class);
        $checked = $access->filterUpdatableChildren($this->bean, $ids);
        if (!empty($checked['denied'])) {
            throw new CyclicRecordsAccessDeniedException($checked['denied']);
        }
        $child_beans = $checked['children'];
        // Order matches the original occurrence sequence, independent of the
        // (unordered) IDs the frontend sent, so it can be zipped against the
        // freshly-recalculated sequence of start dates below.
        usort(
            $child_beans,
            fn($a, $b) => strcmp($this->timedate->to_db($a->date_start), $this->timedate->to_db($b->date_start))
        );

        // Recompute the whole occurrence sequence from the parent's new
        // date_start/repeat_* rules, the same way plan() does for creation,
        // instead of patching only the time-of-day onto each child's stale date.
        $next_start_date_objects = $this->createDatesCalculator($time_zone)->calculateStartDates($parent_date_start);

        foreach ($child_beans as $index => $child_bean) {
            $child_id = $child_bean->id;
            foreach ($this->bean->field_defs as $key => $value) {
                if (
                    in_array($key, static::UPDATE_SKIP_FIELDS)
                    || in_array($value['type'], ['link'])
                ) {
                    continue;
                }
                $child_bean->$key = $this->bean->$key;
            }
            if (isset($next_start_date_objects[$index])) {
                $child_start = clone $next_start_date_objects[$index];
            } else {
                // Fewer occurrences than before (e.g. repeat_count was lowered):
                // no recalculated date exists for this child, so only shift its
                // local time-of-day to avoid leaving it on a nonsensical date.
                $child_start = $this->getDbDateTime($child_bean->date_start)
                    ->setTimezone($time_zone)
                    ->setTime(
                        (int) $parent_local_date_start->format('H'),
                        (int) $parent_local_date_start->format('i'),
                        (int) $parent_local_date_start->format('s'),
                    )
                    ->setTimezone(new DateTimeZone('UTC'));
            }
            $child_end = $this->addSeconds($child_start, $parent_duration);
            // Store UTC strings directly; save() will not re-convert values matching the DB datetime pattern.
            $child_bean->date_start = $child_start->format('Y-m-d H:i:s');
            $child_bean->date_end = $child_end->format('Y-m-d H:i:s');
            try {
                $save_result = $child_bean->save();
            } catch (\Throwable $e) {
                $GLOBALS['log']->error(
                    "CyclicRecordsSaver::updateFromPlan: failed to save child {$child_id}: " . $e->getMessage(),
                );
                continue;
            }
            if (empty($save_result)) {
                continue;
            }
            $this->syncRelationshipFields($child_bean, $parent_related_ids);
            $updated++;
        }
        return $updated;
    }

    public function hasCyclicRecords(): bool
    {
        $entity_class = $this->getEntityClassName();
        $queryBuilder = $this->entityManager->createQueryBuilder($entity_class);
        $children = $queryBuilder->select('e.id')
            ->from($entity_class, 'e')
            ->where('e.repeat_parent_id = :parentId')
            ->andWhere('e.deleted = 0')
            ->setParameter('parentId', $this->bean->id)
            ->getQuery()
            ->getArrayResult();
            
        return !empty($children);
    }

    protected function getEntityClassName(): string
    {
        $moduleName = $this->bean->module_name;
        return "MintHCM\\Api\\Entities\\{$moduleName}";
    }

    protected function validate(): void
    {
        try {
            $date_start_object = new DateTime($this->bean->date_start);
        } catch (\Exception $e) {
            throw new Exception("Cannot parse date_start for bean ID {$this->bean->id}");
        }

        try {
            $date_end_object = new DateTime($this->bean->date_end);
        } catch (\Exception $e) {
            throw new Exception("Cannot parse date_end for bean ID {$this->bean->id}");
        }

        if ($date_end_object < $date_start_object) {
            throw new Exception("date_end cannot be before date_start for bean ID {$this->bean->id}");
        }

        if (!in_array($this->bean->repeat_type, static::ALLOWED_REPEAT_TYPES)) {
            throw new Exception("Invalid repeat_type for bean ID {$this->bean->id}");
        }

        if ($this->bean->repeat_type === 'custom') {
            if (empty($this->bean->repeat_interval) || (int) $this->bean->repeat_interval <= 0) {
                throw new Exception("Invalid repeat_interval for bean ID {$this->bean->id}");
            }
            if (empty($this->bean->repeat_interval_unit)) {
                throw new Exception("Invalid repeat_interval_unit for bean ID {$this->bean->id}");
            }
            if (
                $this->bean->repeat_interval_unit === 'week'
                && !empty($this->bean->repeat_dow)
            ) {
                $number_days_of_week = str_split($this->bean->repeat_dow);
                if (!empty(array_diff($number_days_of_week, array_keys(static::ALLOWED_WEEK_DAYS)))) {
                    throw new Exception("Invalid repeat_dow for bean ID {$this->bean->id}");
                }
            }
        }

        if (
            empty($this->bean->repeat_count)
            && empty($this->bean->repeat_until)
        ) {
            throw new Exception("Either repeat_count or repeat_until must be set for bean ID {$this->bean->id}");
        }

        if (
            !empty($this->bean->repeat_count)
            && (int) $this->bean->repeat_count <= 0
        ) {
            throw new Exception("Invalid repeat_count for bean ID {$this->bean->id}");
        }
        
        if (
            !empty($this->bean->repeat_until)
            && (
                new DateTime($this->bean->repeat_until . ' 23:59:59') < new DateTime($this->bean->date_start)
                || new DateTime($this->bean->repeat_until . ' 23:59:59') < new DateTime($this->bean->date_end)
            )
        ) {
            throw new Exception("Invalid repeat_until for bean ID {$this->bean->id}");
        }
    }

    protected function createCyclicRecord(DateTime $next_start_date_object, DateTime $next_end_date_object, array $related_ids = []): void
    {
        $new_bean = BeanFactory::newBean($this->bean->module_name);
        foreach ($this->bean->field_defs as $key => $value) {
            if (
                in_array($key, static::SKIP_FIELDS)
                || in_array($value['type'], ['link'])
            ) {
                continue;
            }
            $new_bean->$key = $this->bean->$key;
        }
        $new_bean->date_start = $next_start_date_object->format('Y-m-d H:i:s');
        $new_bean->date_end = $next_end_date_object->format('Y-m-d H:i:s');
        $new_bean->repeat_parent_id = $this->bean->id;
        $new_bean->save();
        $this->copyRelationshipFields($new_bean, $related_ids);
    }

    /**
     * Occurrences are calculated on the local time of the user saving the series,
     * so they keep the same wall-clock time across DST changes.
     */
    protected function createDatesCalculator(?DateTimeZone $time_zone = null): CyclicDatesCalculator
    {
        return new CyclicDatesCalculator(
            (string) $this->bean->repeat_type,
            $time_zone ?? $this->getUserTimeZone(),
            (int) $this->bean->repeat_interval,
            (string) $this->bean->repeat_interval_unit,
            (string) $this->bean->repeat_dow,
            (int) $this->bean->repeat_count,
            (string) $this->bean->repeat_until,
        );
    }

    protected function getUserTimeZone(): DateTimeZone
    {
        $user_date_object = $this->timedate->fromUser($this->bean->date_start);
        if ($user_date_object instanceof DateTime) {
            return $user_date_object->getTimezone();
        }
        return $this->timedate->tzUser(new DateTime('now', new DateTimeZone('UTC')))->getTimezone();
    }

    /**
     * Parse a bean datetime value (user format) into a UTC DateTime.
     */
    protected function getDbDateTime(string $date): DateTime
    {
        return new DateTime($this->timedate->to_db($date), new DateTimeZone('UTC'));
    }

    /**
     * Duration measured in seconds, so the occurrence lasts as long as the parent even across DST.
     */
    protected function getDurationInSeconds(): int
    {
        return $this->getDbDateTime($this->bean->date_end)->getTimestamp()
            - $this->getDbDateTime($this->bean->date_start)->getTimestamp();
    }

    protected function addSeconds(DateTime $date_object, int $seconds): DateTime
    {
        return (clone $date_object)->setTimestamp($date_object->getTimestamp() + $seconds);
    }

    protected function copyRelationshipFields(MintBean $new_bean, array $related_ids = []): void
    {
        $module = $this->bean->module_dir;
        if (!array_key_exists($module, static::RELATIONSHIP_LINKS_TO_COPY)) {
            return;
        }

        foreach (static::RELATIONSHIP_LINKS_TO_COPY[$module] as $field) {
            $ids = $related_ids[$field] ?? [];
            if (empty($ids)) {
                continue;
            }
            if ($new_bean->load_relationship($field)) {
                foreach ($ids as $id) {
                    $new_bean->$field->add($id);
                }
            }
        }
    }

    protected function syncRelationshipFields(MintBean $child_bean, array $parent_related_ids): void
    {
        $module = $this->bean->module_dir;
        if (!array_key_exists($module, static::RELATIONSHIP_LINKS_TO_COPY)) {
            return;
        }
        foreach (static::RELATIONSHIP_LINKS_TO_COPY[$module] as $field) {
            if (!$child_bean->load_relationship($field)) {
                continue;
            }
            $parent_ids = $parent_related_ids[$field] ?? [];
            $child_ids = $child_bean->$field->get();
            foreach ($child_ids as $child_rel_id) {
                if (!in_array($child_rel_id, $parent_ids)) {
                    $child_bean->$field->remove($child_rel_id);
                }
            }
            foreach ($parent_ids as $parent_id) {
                if (!in_array($parent_id, $child_ids)) {
                    $child_bean->$field->add($parent_id);
                }
            }
        }
    }
}
