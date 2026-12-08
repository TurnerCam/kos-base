<?php

namespace App\Statistics\Reports;

use App\Statistics\Chart;
use App\Statistics\Period;
use App\Statistics\Report;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;

/** The dashboard's chart: different members coming in each day over the last month. */
final class DailyVisitors extends Report
{
    public function name(): string
    {
        return 'Daily visitors';
    }

    public function question(): string
    {
        return 'How many members came to the lab each day over the last 30 days?';
    }

    public function group(): string
    {
        return 'Visits';
    }

    public function about(): string
    {
        return 'Each member counts once a day, however many times or through however many doors they came in. '
            .'Any door counts as an entrance (doors are found by type). Tool use is not a visit.';
    }

    /** @return array{labels: list<string>, values: list<int>} */
    public function data(): array
    {
        $values = [];
        $labels = [];
        foreach (CarbonPeriod::create(Carbon::now()->subMonth(), Carbon::now()) as $date) {
            $values[$date->format('Y-m-d')] = 0;
            $labels[] = $date->format('M j');
        }

        $visits = DB::table('authentications')
            ->where('created_at', '>=', Carbon::now()->subMonth())
            ->where('user_id', '>', 0)
            ->whereIn('gatekeeper_id', DB::table('gatekeepers')->select('id')->where('type', 'doorway'))
            ->get(['user_id', 'created_at'])
            ->groupBy(fn ($row) => Carbon::parse($row->created_at)->format('Y-m-d'));

        foreach ($visits as $day => $rows) {
            if (array_key_exists($day, $values)) {
                $values[$day] = $rows->unique('user_id')->count();
            }
        }

        return ['labels' => $labels, 'values' => array_values($values)];
    }

    public function charts(Period $period): array
    {
        $data = $this->data();

        return [Chart::line($data['labels'])->series('Visiting members', $data['values'], ['fill' => true])->height(300)];
    }
}
