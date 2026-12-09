@extends('adminlte::page')

@section('title', 'Statistics tables')

@section('content_header')
    <h1>Statistics tables <small class="text-muted">the metrics behind the Statistics pages</small></h1>
@stop

@section('content')
    @if (session('metrics_done'))
        <div class="alert alert-success">{{ session('metrics_done') }}</div>
    @endif
    @if (session('metrics_error'))
        <div class="alert alert-danger">{{ session('metrics_error') }}</div>
    @endif

    <div class="card">
        <div class="card-body">
            <p>
                The Statistics pages and the dashboard chart read only these tables, never the door swipes, status history,
                applications or postal codes themselves. Working them out reads those tables once and writes counts and averages:
                no member ids, and nothing from today. Figures cover complete days, weeks and months before the day they are worked out.
            </p>
            @php($last = $builds->first())
            <p>
                @if ($last)
                    Last worked out on <strong>{{ \Carbon\CarbonImmutable::parse($last->finished_at)->format('j F Y, g:i a') }}</strong>
                    ({{ number_format($last->rows) }} rows in {{ $last->seconds }} seconds).
                @else
                    <strong>Not worked out yet:</strong> the Statistics pages have nothing to show.
                @endif
            </p>
            <form method="post" action="{{ route('metrics.rebuild') }}"
                onsubmit="this.querySelector('button').disabled = true; this.querySelector('button').textContent = 'Working it out...';">
                @csrf
                <button type="submit" class="btn btn-primary">Wipe and recompute</button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3 class="card-title">Series: a value for each hour, day, week or month</h3></div>
        <div class="card-body p-0">
            <table class="table table-sm mb-0">
                <thead><tr><th>Metric</th><th>Each</th><th>For</th><th class="text-right">Rows</th><th>From</th><th>To</th><th>What it counts</th><th>Worked out from</th></tr></thead>
                <tbody>
                @foreach ($series as $name => $metric)
                    @php($count = $counts[$name] ?? null)
                    <tr>
                        <td><code>{{ $name }}</code></td>
                        <td>{{ $metric['period'] }}</td>
                        <td>{{ $metric['for'] }}</td>
                        <td class="text-right">{{ number_format($count->n ?? 0) }}</td>
                        <td class="text-nowrap">{{ $count ? substr($count->first, 0, $metric['period'] === 'hour' ? 13 : 10) : '' }}</td>
                        <td class="text-nowrap">{{ $count ? substr($count->last, 0, $metric['period'] === 'hour' ? 13 : 10) : '' }}</td>
                        <td>{{ $metric['about'] }}</td>
                        <td class="text-nowrap">
                            @if ($metric['query'])
                                <a href="{{ route('metrics.sql', $metric['query']) }}"><code>{{ $metric['query'] }}.sql</code></a>
                            @else
                                door passes (in PHP)
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3 class="card-title">Snapshots: one report's breakdown, as of the day they were worked out</h3></div>
        <div class="card-body p-0">
            <table class="table table-sm mb-0">
                <thead><tr><th>Snapshot</th><th>Query</th><th class="text-right">Rows</th><th class="text-right">Values</th></tr></thead>
                <tbody>
                @foreach ($snapshots as $name => $snapshot)
                    <tr>
                        <td><code>{{ $name }}</code></td>
                        <td><a href="{{ route('metrics.sql', $name) }}"><code>app/Statistics/sql/{{ $name }}.sql</code></a></td>
                        <td class="text-right">{{ number_format($snapshot['rows']) }}</td>
                        <td class="text-right">{{ number_format($snapshot['values']) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    @if ($builds->isNotEmpty())
        <div class="card">
            <div class="card-header"><h3 class="card-title">Recent builds</h3></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Finished</th><th>Figures before</th><th class="text-right">Rows</th><th class="text-right">Seconds</th><th>By</th></tr></thead>
                    <tbody>
                    @foreach ($builds as $build)
                        <tr>
                            <td>{{ \Carbon\CarbonImmutable::parse($build->finished_at)->format('Y-m-d H:i:s') }}</td>
                            <td>{{ $build->as_of }}</td>
                            <td class="text-right">{{ number_format($build->rows) }}</td>
                            <td class="text-right">{{ $build->seconds }}</td>
                            <td>{{ $build->user_id ? trim(($build->first_preferred ?? $build->first_name).' '.($build->last_preferred ?? $build->last_name)) : 'command line' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@stop
