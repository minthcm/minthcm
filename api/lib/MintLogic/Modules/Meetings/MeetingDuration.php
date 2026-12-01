<?php

namespace MintHCM\Lib\MintLogic\Modules\Meetings;

use DateInterval;
use DateTimeZone;
use Exception;
use MintHCM\Data\MintDateTime;

/**
 * Length of a meeting, expressed as whole hours and minutes.
 *
 * Duration is the anchor of the start/end/duration triple used by the Meetings
 * MintLogic rules: changing the start slides the meeting along the timeline
 * instead of stretching it. This class owns the conversion in both directions
 * so the rule closures stay short.
 */
class MeetingDuration
{
    public function __construct(
        public readonly int $hours,
        public readonly int $minutes
    ) {
    }

    /**
     * Duration between two dates. A missing, unparsable or reversed range yields 0h 0m.
     */
    public static function between(?string $date_start, ?string $date_end): self
    {
        $start = self::toDateTime($date_start);
        $end = self::toDateTime($date_end);
        if (null === $start || null === $end) {
            return new self(0, 0);
        }
        $seconds = max(0, $end->getTimestamp() - $start->getTimestamp());

        return new self(intdiv($seconds, 3600), intdiv($seconds % 3600, 60));
    }

    /**
     * Whether $date_end lies strictly before $date_start. A missing or unparsable
     * date never counts as reversed — that case is handled elsewhere (empty duration,
     * required-field validation).
     */
    public static function isReversed(?string $date_start, ?string $date_end): bool
    {
        $start = self::toDateTime($date_start);
        $end = self::toDateTime($date_end);

        return null !== $start && null !== $end && $end->getTimestamp() < $start->getTimestamp();
    }

    /**
     * Whether the bean's date_start/date_end are unchanged from what's persisted
     * (fetched_row). Compares parsed timestamps rather than raw strings, since
     * fetched_row holds the DB format while $bean's fields may carry the ISO8601
     * format sent by the frontend on Hook::CHANGE.
     */
    public static function isUnedited($bean): bool
    {
        return self::datesEqual($bean->fetched_row['date_start'] ?? null, $bean->date_start)
            && self::datesEqual($bean->fetched_row['date_end'] ?? null, $bean->date_end);
    }

    private static function datesEqual(?string $a, ?string $b): bool
    {
        $dateTimeA = self::toDateTime($a);
        $dateTimeB = self::toDateTime($b);
        if (null === $dateTimeA || null === $dateTimeB) {
            return $a === $b;
        }

        return $dateTimeA->getTimestamp() === $dateTimeB->getTimestamp();
    }

    /**
     * Duration held by the bean's duration_hours / duration_minutes fields.
     * Negative input is clamped to 0 — a meeting cannot end before it starts.
     */
    public static function fromBean($bean): self
    {
        return new self(
            max(0, (int) $bean->duration_hours),
            max(0, (int) $bean->duration_minutes)
        );
    }

    /**
     * End date for a meeting starting at $date_start and lasting this long,
     * in the database timezone. Null when the start date is missing or unparsable.
     */
    public function endDateFor(?string $date_start): ?string
    {
        $start = self::toDateTime($date_start);
        if (null === $start) {
            return null;
        }
        // hours/minutes come from fromBean(), i.e. straight from the request body
        // (ModuleController::getRecordLogic() assigns them without range validation and
        // never calls validateBean(), so vardefs' len => 3 isn't enforced on this path).
        // An out-of-range value (e.g. duration_hours in the billions) makes DateInterval's
        // constructor throw; treat it the same as an unparsable date instead of letting it
        // bubble up as a 500.
        try {
            $end = (clone $start)->add($this->toInterval());
        } catch (Exception $e) {
            return null;
        }
        $end->setTimezone(new DateTimeZone(MintDateTime::DATEBASE_TIMEZONE));

        return $end->format('Y-m-d H:i:s');
    }

    private function toInterval(): DateInterval
    {
        return new DateInterval("PT{$this->hours}H{$this->minutes}M");
    }

    private static function toDateTime(?string $date): ?MintDateTime
    {
        if (empty($date)) {
            return null;
        }
        try {
            return new MintDateTime($date);
        } catch (Exception $e) {
            return null;
        }
    }
}
