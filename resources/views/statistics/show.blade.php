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
@else
    @foreach($charts as $chart)
        <div class="card">
            <div class="card-body">
                <x-chart :chart="$chart" />
            </div>
        </div>
    @endforeach

    <p>{{ $report->about() }}</p>
    <p class="text-muted small">
        All dates are in Toronto time. Monthly figures run to the end of {{ $period->monthEnd()->format('F Y') }};
        weekly figures to the week ending {{ $period->weekEnd()->format('j F Y') }}.
        @if($report->credits())
            <br>{{ $report->credits() }}
        @endif
    </p>
@endif
@stop

@section('plugins.Chartjs', true)
