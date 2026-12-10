@extends('adminlte::page')

@section('title', $report->name().' - Statistics')

@section('content_header')
    <h1><a href="{{ route('statistics') }}">Statistics</a> / {{ $report->name() }}</h1>
@stop

@section('content')
<p class="lead">{{ $report->question() }}</p>

@if($report->isPlaceholder())
    <div class="callout callout-info">
        <h5>Coming later</h5>
        <p>{{ $report->about() }}</p>
    </div>
@elseif(! $build)
    <div class="callout callout-warning">
        <h5>Not worked out yet</h5>
        <p>The figures for the Statistics pages have not been worked out on this server yet.
        @can('dev-tools')
            Use <a href="{{ route('metrics') }}">Statistics tables</a> to work them out.
        @endcan
        </p>
    </div>
@else
    <div class="row">
    @foreach($charts as $chart)
        <div class="{{ ($chart['half'] ?? false) ? 'col-lg-6' : 'col-12' }}">
            <div class="card">
                <div class="card-body">
                    <x-chart :chart="$chart" />
                </div>
            </div>
        </div>
    @endforeach
    </div>

    @foreach($tables as $table)
        <div class="card">
            <div class="card-header"><h3 class="card-title">{{ $table['title'] }}</h3></div>
            <div class="card-body p-0">
                <table class="table table-sm table-striped mb-0">
                    <thead><tr>
                        @foreach($table['headers'] as $i => $header)
                            <th @class(['text-right' => $i > 0])>{{ $header }}</th>
                        @endforeach
                    </tr></thead>
                    <tbody>
                        @foreach($table['rows'] as $row)
                            <tr>
                                @foreach($row as $i => $cell)
                                    <td @class(['text-right' => $i > 0, 'text-nowrap'])>{{ $cell }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($table['note'])
                <div class="card-footer text-muted small">{{ $table['note'] }}</div>
            @endif
        </div>
    @endforeach

    <p>{{ $report->about() }}</p>
    <p class="text-muted small">
        Statistics presented are current to {{ \Carbon\CarbonImmutable::parse($build->as_of)->subDay()->format('j F Y') }}.
        All dates are in Toronto time. Monthly figures run to the end of {{ $period->monthEnd()->format('F Y') }};
        weekly figures to the week ending {{ $period->weekEnd()->format('j F Y') }}.
        @if($report->credits())
            <br>{{ $report->credits() }}
        @endif
    </p>
@endif
@stop

@section('plugins.Chartjs', true)
