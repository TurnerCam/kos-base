<?php

namespace App\Statistics\Reports;

use App\Statistics\Chart;
use App\Statistics\Period;
use App\Statistics\Report;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class WeeklyVisits extends Report
{
    public function name(): string
    {
        return 'Weekly visits';
    }

    public function question(): string
    {
        return 'How many visits to the lab are there each week?';
    }

    public function group(): string
    {
        return 'Visits';
    }

    public function about(): string
    {
        return 'A visit is one key fob coming in through any door on one day: several passes on the same day are one visit. A key fob stands in for a person, so guests are not counted. Complete Monday-to-Sunday weeks only.';
    }

    public function charts(Period $period): array
    {
        $first = DB::table('authentications')->where('result', 'allow')
            ->whereIn('gatekeeper_id', DB::table('gatekeepers')->select('id')->where('type', 'doorway'))->min('created_at');
        $from = $first ? CarbonImmutable::parse($first)->startOfWeek(CarbonImmutable::MONDAY) : $period->weekStart();
        $rows = $this->rows('weekly-visits', $period, ['visits_from' => $from]);
        $visits = self::numbers($rows, 'visits');

        return [Chart::line(self::labels($rows, 'week_start'))
            ->series('Each week', $visits, ['faint' => true])
            ->series('13-week average', self::movingAverage($visits))];
    }
}
