@extends('adminlte::page')

@section('title', 'Statistics')

@section('content_header')
    <h1>Statistics</h1>
@stop

@section('content')
<p>Reports about the lab as a whole: visits, membership and tools. They show totals and groups, never one member's records.</p>

<div class="row">
@foreach($groups as $group => $reports)
    <div class="col-lg-6">
        <div class="card card-outline {{ $group === 'Coming later' ? 'card-secondary' : 'card-primary' }}">
            <div class="card-header"><h3 class="card-title">{{ $group }}</h3></div>
            <div class="list-group list-group-flush">
                @foreach($reports as $report)
                    <a class="list-group-item list-group-item-action" href="{{ route('statistics.show', $report->slug()) }}">
                        <strong>{{ $report->name() }}</strong>
                        <span class="text-muted d-block small">{{ $report->question() }}</span>
                    </a>
                @endforeach
            </div>
        </div>
    </div>
@endforeach
</div>
@stop
