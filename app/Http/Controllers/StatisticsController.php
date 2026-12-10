<?php

namespace App\Http\Controllers;

use App\Metrics\Metrics;
use App\Statistics\Catalogue;
use App\Statistics\Period;

/**
 * Statistics: reports about the lab as a whole (visits, membership, tools), open to every member.
 * They show totals and groups, never one member's records.
 */
class StatisticsController extends Controller
{
    public function index()
    {
        return view('statistics.index', ['groups' => Catalogue::grouped()]);
    }

    public function show(string $report)
    {
        $found = Catalogue::find($report);
        abort_if($found === null, 404);
        // Reports read the metrics tables only, as of the day they were last worked out.
        $build = Metrics::lastBuild();
        $period = Period::current();

        return view('statistics.show', [
            'report' => $found,
            'charts' => $build && ! $found->isPlaceholder() ? array_map(fn ($chart) => $chart->toArray(), $found->charts($period)) : [],
            'tables' => $build && ! $found->isPlaceholder() ? array_map(fn ($table) => $table->toArray(), $found->tables($period)) : [],
            'period' => $period,
            'build' => $build,
        ]);
    }
}
