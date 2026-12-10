<?php

namespace App\Metrics;

/**
 * Every metric kOS works out ahead of time, with what it counts and who it is for. This is the
 * list the Board would approve under P&P §1.4: adding a metric, or changing what one counts or
 * who sees it, changes an approved report. None has been approved yet.
 *
 * Two kinds:
 * - Series: one value per hour, day, week or month, for the whole history. They can be reused by
 *   any report, and could be sent to other tools (such as a metrics dashboard) as they are.
 * - Snapshots: one report's breakdown as of the build, such as members by length of membership.
 *   Each comes from that report's query in app/Statistics/sql.
 *
 * Who a metric is for: "members" (shown on the Statistics pages) or "internal" (used by kOS only
 * to work out other figures, never shown or sent as it is).
 */
final class Register
{
    /**
     * query: the query in app/Statistics/sql the series is worked out from, or null for the door
     * series, worked out in PHP from the door passes (Builder::door).
     *
     * @var array<string, array{query: ?string, period: string, for: string, about: string}>
     */
    public const SERIES = [
        'door_visits' => ['query' => null, 'period' => 'day', 'for' => 'members',
            'about' => 'Members who came in through any door, each counted once a day (Toronto days).'],
        'door_fobs' => ['query' => null, 'period' => 'day', 'for' => 'members',
            'about' => 'Key fobs used at any door, each counted once a day.'],
        'door_evening_fobs' => ['query' => null, 'period' => 'day', 'for' => 'members',
            'about' => 'Key fobs used at any door between 6:00 and 7:59 pm, each counted once a day.'],
        'door_fobs_by_hour' => ['query' => null, 'period' => 'hour', 'for' => 'internal',
            'about' => 'Key fobs used at any door in each hour, each counted once an hour. Most hours have fewer than 5, '
                .'so this is only shown averaged over many weeks (Busy hours).'],
        'members' => ['query' => 'membership', 'period' => 'month', 'for' => 'members',
            'about' => 'Members (active or on hiatus; a suspension counts as the status before it) at the end of each month.'],
        'members_on_hiatus' => ['query' => 'membership', 'period' => 'month', 'for' => 'members',
            'about' => 'Of those, members on hiatus at the end of each month.'],
        'members_joined' => ['query' => 'membership', 'period' => 'month', 'for' => 'members',
            'about' => 'People who became members during the month, for the first time or returning.'],
        'members_left' => ['query' => 'membership', 'period' => 'month', 'for' => 'members',
            'about' => 'People who stopped being members during the month.'],
        'interviews' => ['query' => 'interviews', 'period' => 'month', 'for' => 'members',
            'about' => 'Membership interviews (submitted applications) each month.'],
        'laser_sessions' => ['query' => 'laser-use', 'period' => 'week', 'for' => 'members',
            'about' => 'Laser Cutter sessions each Monday-to-Sunday week (taps by one key fob less than a minute apart are one session).'],
    ];

    /**
     * Each snapshot is named after its query in app/Statistics/sql, and is for members.
     *
     * @var list<string>
     */
    public const SNAPSHOTS = [
        'statuses', 'tenure', 'distance', 'last-visit', 'visit-frequency', 'retention', 'interview-outcomes', 'interview-years',
        'length-of-stay', 'hiatuses', 'cancellations', 'comebacks', 'fade-out', 'early-visits', 'distance-and-staying',
    ];
}
