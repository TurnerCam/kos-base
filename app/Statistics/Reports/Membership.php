<?php

namespace App\Statistics\Reports;

use App\Metrics\Metrics;
use App\Statistics\Chart;
use App\Statistics\Period;
use App\Statistics\Report;
use Carbon\CarbonImmutable;

final class Membership extends Report
{
    public function name(): string
    {
        return 'Membership';
    }

    public function question(): string
    {
        return 'How has the number of members changed, and how many joined and left each year?';
    }

    public function group(): string
    {
        return 'Membership';
    }

    public function about(): string
    {
        return 'Members at the end of each month: active or on hiatus. Joined counts first-time and returning members; '
            .'left counts anyone who stopped being a member. The last year is the year to date.';
    }

    public function charts(Period $period): array
    {
        $from = CarbonImmutable::parse('2000-01-01');
        $to = $period->monthEnd()->addDay();
        $members = Metrics::series('members', $from, $to);
        $joined = Metrics::series('members_joined', $from, $to);
        $left = Metrics::series('members_left', $from, $to);

        $years = [];
        foreach (array_keys($members) as $month) {
            $year = substr($month, 0, 4);
            $years[$year]['joined'] = ($years[$year]['joined'] ?? 0) + (int) ($joined[$month] ?? 0);
            $years[$year]['left'] = ($years[$year]['left'] ?? 0) + (int) ($left[$month] ?? 0);
        }

        return [
            Chart::line(array_map(fn ($m) => substr($m, 0, 7), array_keys($members)))->title('Members at the end of each month')
                ->series('Members', array_map('intval', array_values($members)), ['fill' => true]),
            Chart::bar(array_map('strval', array_keys($years)))->title('Joined and left each year')
                ->series('Joined', array_column($years, 'joined'))
                ->series('Left', array_column($years, 'left')),
        ];
    }
}
