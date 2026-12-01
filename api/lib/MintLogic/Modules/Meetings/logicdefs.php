<?php

use MintHCM\Lib\MintLogic\Formula;
use MintHCM\Lib\MintLogic\Hook;
use MintHCM\Lib\MintLogic\Modules\Meetings\MeetingDuration;
use MintHCM\Lib\MintLogic\Modules\Meetings\Validators\MeetingDateEndValidator;

/**
 * Duration anchors the start/end/duration triple: a meeting slides along the
 * timeline instead of stretching.
 *
 * | changed      | recalculated | untouched |
 * |--------------|--------------|-----------|
 * | date_start   | date_end     | duration  |
 * | date_end     | duration     | date_start|
 * | duration     | date_end     | date_start|
 *
 * RULE ORDER IS LOAD-BEARING. MintLogic::calculateLogic() writes each rule's
 * update back onto the bean before evaluating the next one, and a single request
 * can carry several changed fields (the Vue form throttles changes for up to a
 * second, and a scheduler drag sets start, end and duration at once). With
 * duration_follows_end_date first, duration is re-derived from the new range and
 * the following rule writes back the same end date. Reversing the two makes the
 * second rule overwrite the end date the user just set.
 *
 * BOTH rules below must run on Hook::INIT (not just Hook::CHANGE), even though
 * neither should visibly move anything on a normal load: Vue's useLogic() builds
 * its triggerFields list only from the rules present in the initial payload
 * (getInitial()) — a rule missing Hook::INIT never registers, so its
 * triggerFields are invisible client-side and its Hook::CHANGE branch is
 * effectively dead code, no matter how correct the PHP is in isolation.
 */
return [
    // validateBean() is called on save (ModuleController::update()/create() are the only
    // callers) and only reads this key — the per-rule 'validation' entry above is UI-only,
    // consumed exclusively by the /Logic endpoint.
    'bean' => [
        'validation' => [
            MeetingDateEndValidator::class,
        ],
    ],
    'rules' => [
        'init' => [
            'hooks' => [Hook::INIT],
            'trigger' => Formula::empty('$id'),
            'logic' => [
                'update' => function ($bean) {
                    if (!empty($bean->date_start) || !empty($bean->date_end)) {
                        return [];
                    }
                    $now = new DateTime('now', new DateTimeZone('UTC'));
                    $minutes = (int) $now->format('i');
                    $minutes = (int) (ceil($minutes / 15) * 15);
                    if ($minutes == 60) {
                        $now->modify('+1 hour');
                        $minutes = 0;
                    }
                    $now->setTime($now->format('H'), $minutes, 0);
                    return [
                        'date_start' => $now->format('Y-m-d H:i:s'),
                        'date_end' => $now->modify('+15 minutes')->format('Y-m-d H:i:s'),
                        'duration_hours' => 0,
                        'duration_minutes' => 15,
                    ];
                },
            ],
        ],
        // Editing the end date re-measures the meeting; the start date stays put.
        // Also runs on INIT so the displayed duration always matches the stored dates.
        'duration_follows_end_date' => [
            'hooks' => [Hook::INIT, Hook::CHANGE],
            'triggerFields' => ['date_end'],
            'trigger' => Formula::and(
                Formula::notEmpty('$date_start'),
                Formula::notEmpty('$date_end')
            ),
            'logic' => [
                'update' => function ($bean) {
                    // A reversed range (date_end < date_start) is a data problem, not something
                    // to silently fix here — clamping it to duration (0,0) would zero out the
                    // meeting's length. Leave duration untouched; the validation entry below
                    // reports the error on date_end instead.
                    if (MeetingDuration::isReversed($bean->date_start, $bean->date_end)) {
                        return [];
                    }
                    $duration = MeetingDuration::between($bean->date_start, $bean->date_end);
                    return [
                        'duration_hours' => $duration->hours,
                        'duration_minutes' => $duration->minutes,
                    ];
                },
                // Catches both a freshly loaded record with a reversed range already stored,
                // and a user directly editing date_end to before date_start. Kept here too
                // (alongside the bean-level entry above) so the /Logic endpoint still reports
                // the error inline as the user types, before they attempt to save.
                'validation' => [
                    'date_end' => MeetingDateEndValidator::class,
                ],
            ],
        ],
        // Editing the start date or the duration moves the end date. Must include INIT —
        // Vue's useLogic() only discovers a rule's triggerFields from the rules returned on
        // initial load (getInitial()); a CHANGE-only rule never enters that list, so its
        // triggerFields are invisible to the frontend and fetchLogic() would never fire for
        // date_start/duration edits at all. On INIT date_start/duration are already the
        // persisted values, so recomputing date_end reproduces the stored value (idempotent) —
        // it only self-heals a genuinely inconsistent record, it never "moves" anything on load.
        'end_date_follows_start_and_duration' => [
            'hooks' => [Hook::INIT, Hook::CHANGE],
            'triggerFields' => ['date_start', 'duration_hours', 'duration_minutes'],
            'trigger' => Formula::notEmpty('$date_start'),
            'logic' => [
                'update' => function ($bean) {
                    // Neither date_start nor date_end changed relative to what's persisted —
                    // this rule only fired because Hook::INIT evaluates unconditionally on load
                    // (see comment above). If the stored range is reversed, don't silently
                    // rewrite date_end to date_start + duration: that's exactly the same silent
                    // "fix" the validation above is meant to surface as an error instead.
                    // A live edit of date_start or duration always changes at least one of them
                    // relative to fetched_row, so this guard never blocks the normal workflow.
                    if (MeetingDuration::isUnedited($bean) && MeetingDuration::isReversed($bean->date_start, $bean->date_end)) {
                        return [];
                    }
                    $date_end = MeetingDuration::fromBean($bean)->endDateFor($bean->date_start);
                    if (null === $date_end) {
                        return [];
                    }
                    return ['date_end' => $date_end];
                },
            ],
        ],
    ],
];
