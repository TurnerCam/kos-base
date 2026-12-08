<?php

namespace App\Statistics;

use App\Statistics\Reports as R;

/**
 * Every statistics report, in the order the Statistics page lists them within each group.
 */
final class Catalogue
{
    /** The sections of the Statistics page, in order. */
    public const GROUPS = ['Visits', 'Membership', 'Joining', 'Staying', 'Tools', 'Coming later'];

    /** @return list<Report> */
    public static function all(): array
    {
        return [
            new R\DailyVisitors,
            new R\Interviews,
            new R\InterviewOutcomes,
            new R\Retention,
            new R\Membership,
            new R\Statuses,
            new R\WeeklyVisits,
            new R\Distance,
            new R\Hiatuses,
            new R\Cancellations,
            new R\LaserUse,
            new R\Tenure,
            new R\BusyHours,
            new R\LastVisit,
            new R\EarlyVisits,
            new R\LengthOfStay,
            new R\FadeOut,
            new R\Comebacks,
            new R\VisitFrequency,
            new R\BusyHoursByYear,
            new R\DistanceAndStaying,
            new R\Seasons,
            new R\EveningArrivals,
            ...self::placeholders(),
        ];
    }

    public static function find(string $slug): ?Report
    {
        foreach (self::all() as $report) {
            if ($report->slug() === $slug) {
                return $report;
            }
        }

        return null;
    }

    /** @return array<string, list<Report>> */
    public static function grouped(): array
    {
        $groups = array_fill_keys(self::GROUPS, []);
        foreach (self::all() as $report) {
            $groups[$report->isPlaceholder() ? 'Coming later' : $report->group()][] = $report;
        }

        return array_filter($groups);
    }

    /** @return list<Placeholder> */
    private static function placeholders(): array
    {
        $slack = ' The data is not in kOS: it comes from the 3D printers\' status messages in the Slack channel #status-3d-printers, '
            .'which kOS would need to collect first.';

        return [
            new Placeholder('Teamless regulars', 'Which members visit often but are on no team?', 'Membership',
                'A list of active members who came in on three or more days in the last eight complete weeks and have no team '
                .'assignment or pending team request, so teams can invite them. It names members, so it will be for the Board only, '
                .'and each look at it will be recorded in the watchdog.'),
            new Placeholder('Printer time', 'What share of the time is each 3D printer printing?', 'Tools',
                'For each 3D printer, the share of the hours in a period that it spent printing.'.$slack),
            new Placeholder('Print outcomes', 'How often does each 3D printer finish a print?', 'Tools',
                'For each 3D printer, how many prints finished, failed or were cancelled.'.$slack),
            new Placeholder('Print claims', 'What share of 3D prints are claimed?', 'Tools',
                'How many finished prints were claimed by the person who started them, by month.'.$slack),
            new Placeholder('Print length', 'How long do 3D prints run?', 'Tools',
                'Prints grouped by how long they ran, in 30-minute blocks.'.$slack),
            new Placeholder('Claims by length', 'Are longer prints claimed more often?', 'Tools',
                'The share of prints claimed, for each length of print in 30-minute blocks.'.$slack),
            new Placeholder('Printer hours', 'Which days and hours are the 3D printers in use?', 'Tools',
                'A heat map of 3D printer use by day of the week and hour of the day.'.$slack),
            new Placeholder('Pronouns', 'How do members\' pronouns break down, today and at each year end?', 'Membership',
                'Members grouped by the pronouns they gave in kOS, today and at the end of each recent year. Pronouns typed in as free '
                .'text are grouped, never shown as typed, and small groups are combined.'),
            new Placeholder('Applicants by pronoun', 'Who is applying and joining each year, by pronoun?', 'Joining',
                'People interviewed each year, grouped by the pronouns given on their application, and how many of them joined.'),
        ];
    }
}
