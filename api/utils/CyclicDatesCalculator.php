<?php
namespace MintHCM\Utils;

use DateInterval;
use DateTime;
use DateTimeInterface;
use DateTimeZone;

/**
 * Calculates occurrence start dates of a cyclic record (Meetings/Calls).
 *
 * The calculation runs on the wall-clock time of the given zone, so every
 * occurrence keeps the series' local time across DST changes and weekdays are
 * resolved on the local date. Input and output dates are in UTC.
 */
class CyclicDatesCalculator
{
    const ALLOWED_WEEK_DAYS = [
        1 => 'Sunday',
        2 => 'Monday',
        3 => 'Tuesday',
        4 => 'Wednesday',
        5 => 'Thursday',
        6 => 'Friday',
        7 => 'Saturday',
    ];

    protected DateTime $local_start_date_object;

    public function __construct(
        protected string $repeat_type,
        protected DateTimeZone $time_zone,
        protected int $repeat_interval = 0,
        protected string $repeat_interval_unit = '',
        protected string $repeat_dow = '',
        protected int $repeat_count = 0,
        protected string $repeat_until = '',
    ) {
    }

    /**
     * Return the start dates of the next occurrences (without the first one).
     *
     * @param DateTimeInterface $start_date_object series start
     * @return DateTime[] occurrence starts in UTC, in chronological order
     */
    public function calculateStartDates(DateTimeInterface $start_date_object): array
    {
        $this->local_start_date_object = DateTime::createFromInterface($start_date_object)
            ->setTimezone($this->time_zone);
        $utc = new DateTimeZone('UTC');
        return array_map(
            fn(DateTime $date_object) => $date_object->setTimezone($utc),
            $this->isCustomDaysOfWeek()
                ? $this->calculateCustomStartDates(clone $this->local_start_date_object)
                : $this->calculateIntervalStartDates(clone $this->local_start_date_object)
        );
    }

    protected function isCustomDaysOfWeek(): bool
    {
        return $this->repeat_type === 'every_weekday'
            || (
                $this->repeat_type === 'custom'
                && $this->repeat_interval_unit === 'week'
                && !empty($this->repeat_dow)
            );
    }

    protected function calculateCustomStartDates(DateTime $start_date_object): array
    {
        if (!empty($this->repeat_count)) {
            return $this->calculateCustomStartDatesByCount($start_date_object, $this->repeat_count);
        }
        return $this->calculateCustomStartDatesByUntil($start_date_object, $this->getRepeatUntilDateObject());
    }

    protected function calculateIntervalStartDates(DateTime $start_date_object): array
    {
        if (!empty($this->repeat_count)) {
            return $this->calculateIntervalStartDatesByCount($start_date_object, $this->repeat_count);
        }
        return $this->calculateIntervalStartDatesByUntil($start_date_object, $this->getRepeatUntilDateObject());
    }

    protected function calculateCustomStartDatesByCount(DateTime $start_date_object, int $count): array
    {
        $start_date_objects = [];
        $date_interval = $this->getDateRepeatInterval();
        $expected_days_of_week = $this->getRepeatDOWNames();
        $count--;
        $days_back = (int) $start_date_object->format('w');
        $current_week_start_date_object = (clone $start_date_object)->modify("-{$days_back} days");
        while ($count > 0) {
            foreach ($expected_days_of_week as $day) {
                $candidate_date_start_object = $this->withStartTime(
                    (clone $current_week_start_date_object)->modify($day)
                );
                if ($candidate_date_start_object <= $start_date_object) {
                    continue;
                }
                $start_date_objects[] = $candidate_date_start_object;
                $count--;
                if ($count <= 0) {
                    break 2;
                }
            }
            $current_week_start_date_object = (clone $current_week_start_date_object)->add($date_interval);
        }
        return $start_date_objects;
    }

    protected function calculateCustomStartDatesByUntil(DateTime $start_date_object, DateTime $until_date_object): array
    {
        $start_date_objects = [];
        $date_interval = $this->getDateRepeatInterval();
        $expected_days_of_week = $this->getRepeatDOWNames();
        $days_back = (int) $start_date_object->format('w');
        $current_week_start_date_object = (clone $start_date_object)->modify("-{$days_back} days");
        while ($current_week_start_date_object <= $until_date_object) {
            foreach ($expected_days_of_week as $day) {
                $candidate_date_start_object = $this->withStartTime(
                    (clone $current_week_start_date_object)->modify($day)
                );
                if ($candidate_date_start_object <= $start_date_object) {
                    continue;
                }
                if ($candidate_date_start_object > $until_date_object) {
                    break 2;
                }
                $start_date_objects[] = $candidate_date_start_object;
            }
            $current_week_start_date_object = (clone $current_week_start_date_object)->add($date_interval);
        }
        return $start_date_objects;
    }

    protected function calculateIntervalStartDatesByCount(DateTime $start_date_object, int $count): array
    {
        $start_date_objects = [];
        $date_interval = $this->getDateRepeatInterval();
        $count--;
        $candidate_date_start_object = $this->withStartTime((clone $start_date_object)->add($date_interval));
        while ($count > 0) {
            $start_date_objects[] = $candidate_date_start_object;
            $count--;
            if ($count <= 0) {
                break;
            }
            $candidate_date_start_object = $this->withStartTime((clone $candidate_date_start_object)->add($date_interval));
        }
        return $start_date_objects;
    }

    protected function calculateIntervalStartDatesByUntil(DateTime $start_date_object, DateTime $until_date_object): array
    {
        $start_date_objects = [];
        $date_interval = $this->getDateRepeatInterval();
        $candidate_date_start_object = $this->withStartTime((clone $start_date_object)->add($date_interval));
        while ($candidate_date_start_object <= $until_date_object) {
            $start_date_objects[] = $candidate_date_start_object;
            $candidate_date_start_object = $this->withStartTime((clone $candidate_date_start_object)->add($date_interval));
        }
        return $start_date_objects;
    }

    /**
     * Restore the series' local time-of-day (modify('<Weekday>') resets it to midnight).
     */
    protected function withStartTime(DateTime $date_object): DateTime
    {
        return $date_object->setTime(
            (int) $this->local_start_date_object->format('H'),
            (int) $this->local_start_date_object->format('i'),
            (int) $this->local_start_date_object->format('s'),
        );
    }

    protected function getRepeatDOWNames(): array
    {
        if ($this->repeat_type === 'every_weekday') {
            return ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
        }
        if ($this->repeat_type === 'custom' && !empty($this->repeat_dow)) {
            $days_of_week_numbers = array_unique(str_split($this->repeat_dow));
            sort($days_of_week_numbers);
            $days_of_week_names = [];
            foreach ($days_of_week_numbers as $day_of_week_number) {
                $days_of_week_names[] = static::ALLOWED_WEEK_DAYS[(int) $day_of_week_number];
            }
            return $days_of_week_names;
        }
        return [];
    }

    protected function getDateRepeatInterval(): DateInterval
    {
        $date_interval = new DateInterval("P1D");
        switch ($this->repeat_type) {
            case 'daily':
                $date_interval = new DateInterval("P1D");
                break;
            case 'every_weekday':
            case 'weekly':
                $date_interval = new DateInterval("P7D");
                break;
            case 'every_two_weeks':
                $date_interval = new DateInterval("P14D");
                break;
            case 'monthly':
                $date_interval = new DateInterval("P1M");
                break;
            case 'yearly':
                $date_interval = new DateInterval("P1Y");
                break;
            case 'custom':
                $date_interval = $this->getIntervalForCustom();
                break;
            default:
                break;
        }
        return $date_interval;
    }

    /**
     * repeat_until is inclusive up to the end of that day in the series' zone.
     */
    protected function getRepeatUntilDateObject(): DateTime
    {
        return new DateTime($this->repeat_until . ' 23:59:59', $this->time_zone);
    }

    protected function getIntervalForCustom(): DateInterval
    {
        if (empty($this->repeat_interval) || empty($this->repeat_interval_unit)) {
            return new DateInterval("P7D");
        }

        $interval_value = $this->repeat_interval;

        switch ($this->repeat_interval_unit) {
            case 'day':
                return new DateInterval("P{$interval_value}D");
            case 'week':
                return new DateInterval("P" . ($interval_value * 7) . "D");
            case 'month':
                return new DateInterval("P{$interval_value}M");
            case 'year':
                return new DateInterval("P{$interval_value}Y");
            default:
                return new DateInterval("P7D");
        }
    }
}
