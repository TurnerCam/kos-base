<?php

namespace App\Http\Controllers;

use App\Metrics\Builder;
use App\Metrics\Register;
use App\Statistics\Period;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

/**
 * /dev/metrics: the metrics tables behind the Statistics pages (App\Metrics), for members with the
 * developer tools permission. Shows what is in them and when they were last worked out, with a
 * button to wipe them and work everything out again. In every environment, production included:
 * the tables hold only aggregates, and rebuilding them reads and changes nothing else.
 */
class MetricsController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('dev-tools'), 403);

        $counts = DB::table('metrics')
            ->selectRaw('name, COUNT(*) AS n, MIN(starts_at) AS first, MAX(starts_at) AS last')
            ->groupBy('name')->get()->keyBy('name');
        $snapshots = [];
        foreach (Register::SNAPSHOTS as $name) {
            $snapshots[$name] = [
                'values' => $counts->filter(fn ($row, $key) => str_starts_with($key, $name.'.'))->sum('n'),
                'rows' => DB::table('metrics')->where('name', 'like', $name.'.%')->distinct()->count('position'),
            ];
        }

        return view('dev.metrics', [
            'series' => Register::SERIES,
            'counts' => $counts,
            'snapshots' => $snapshots,
            'builds' => DB::table('metric_builds')->leftJoin('users', 'users.id', '=', 'metric_builds.user_id')
                ->orderByDesc('metric_builds.id')->limit(10)
                ->get(['metric_builds.*', 'users.first_name', 'users.first_preferred', 'users.last_name', 'users.last_preferred']),
        ]);
    }

    /**
     * One of the queries the metrics are worked out from, as it is in app/Statistics/sql: only
     * those the register names, so no other file can be shown.
     */
    public function sql(Request $request, string $query): View
    {
        abort_unless($request->user()->can('dev-tools'), 403);
        $queries = [...Register::SNAPSHOTS, ...array_filter(array_column(Register::SERIES, 'query'))];
        abort_unless(in_array($query, $queries, true), 404);

        return view('dev.metrics-sql', [
            'query' => $query,
            'path' => "app/Statistics/sql/{$query}.sql",
            'sql' => file_get_contents(app_path("Statistics/sql/{$query}.sql")),
            'metrics' => array_keys(array_filter(Register::SERIES, fn ($m) => $m['query'] === $query)),
        ]);
    }

    public function rebuild(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('dev-tools'), 403);

        try {
            $build = (new Builder)->run(new Period, $request->user()->id);
        } catch (Throwable $e) {
            Log::error('Working out the metrics failed: '.$e->getMessage(), ['exception' => $e]);

            return redirect()->route('metrics')->with('metrics_error', 'Working out the metrics failed, so the last figures were kept: '.$e->getMessage());
        }

        return redirect()->route('metrics')->with('metrics_done',
            'Wiped and worked out again: '.number_format($build->rows).' rows in '.$build->seconds.' seconds.');
    }
}
