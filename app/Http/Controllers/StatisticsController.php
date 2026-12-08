<?php

namespace App\Http\Controllers;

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
        $period = new Period;

        return view('statistics.show', [
            'report' => $found,
            'charts' => array_map(fn ($chart) => $chart->toArray(), $found->charts($period)),
            'period' => $period,
        ]);
    }
}
