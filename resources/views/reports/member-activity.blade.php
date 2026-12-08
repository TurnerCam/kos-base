@extends('adminlte::page')

@section('title', 'Report - ' . $report_name)

@section('content_header')
    <h1>Report - {{ $report_name }}</h1>
@stop

@section('content')
@include('shared.alerts')

<div class="card card-outline card-primary">
    <div class="card-body">
        <form action="{{ route('reports.member-activity-run') }}" method="POST">
            @csrf

            <div class="row">
                <div class="form-group col-md-3">
                    <label for="fromDate">From</label>
                    <input id="fromDate" name="fromDate" type="date" class="form-control" value="{{ old('fromDate', $run['fromDate'] ?? '') }}" required>
                </div>
                <div class="form-group col-md-3">
                    <label for="toDate">To</label>
                    <input id="toDate" name="toDate" type="date" class="form-control" value="{{ old('toDate', $run['toDate'] ?? '') }}" required>
                </div>
                <div class="form-group col-md-3">
                    <label for="member_id">Member</label>
                    <select id="member_id" name="member_id" class="form-control">
                        <option value="">Any member</option>
                        @foreach($members as $member)
                            <option value="{{ $member->id }}" @selected((string) old('member_id', $run['member_id'] ?? '') === (string) $member->id)>{{ $member->get_name() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-md-3">
                    <label for="gatekeeper_id">Door or tool</label>
                    <select id="gatekeeper_id" name="gatekeeper_id" class="form-control">
                        <option value="">Any door or tool</option>
                        @foreach($gatekeepers as $gatekeeper)
                            <option value="{{ $gatekeeper->id }}" @selected((string) old('gatekeeper_id', $run['gatekeeper_id'] ?? '') === (string) $gatekeeper->id)>{{ $gatekeeper->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <p class="text-muted">Choose a member, a door or tool, or both.</p>

            <div class="alert alert-warning" role="alert" id="watchdog-warning">
                <p><i class="fas fa-eye"></i> <strong>{{ config('watchdog.warning') }}</strong></p>
                <div class="row">
                    <div class="form-group col-md-4">
                        <label for="reason_category">Reason</label>
                        <select id="reason_category" name="reason_category" class="form-control" required>
                            <option value="">Choose…</option>
                            @foreach($reason_categories as $key => $label)
                                <option value="{{ $key }}" @selected(old('reason_category', $run['reason_category'] ?? '') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-8">
                        <label for="reason">Details</label>
                        <input id="reason" name="reason" type="text" class="form-control" minlength="{{ config('watchdog.reason_min_length') }}" maxlength="1000" value="{{ old('reason', $run['reason'] ?? '') }}" required>
                    </div>
                </div>
            </div>

            <button type="submit" class="btn btn-primary">Run report</button>
        </form>
    </div>
</div>

@isset($data)
<div class="card card-outline card-success">
    <div class="card-header">
        <h3 class="card-title">{{ $data->count() }} {{ Str::plural('record', $data->count()) }}, {{ $run['fromDate'] }} to {{ $run['toDate'] }}</h3>
        <div class="card-tools">
            <form action="{{ route('reports.member-activity-export') }}" method="POST" class="d-inline">
                @csrf
                @foreach(['fromDate', 'toDate', 'member_id', 'gatekeeper_id', 'reason_category', 'reason'] as $field)
                    <input type="hidden" name="{{ $field }}" value="{{ $run[$field] ?? '' }}">
                @endforeach
                <button type="submit" class="btn btn-sm btn-outline-secondary" title="Downloading is logged in the watchdog as well"><i class="fas fa-file-csv"></i> Download CSV</button>
            </form>
        </div>
    </div>
    <div class="card-body">
        <table class="table table-striped" id="data-table">
            <thead>
                <tr><th>Timestamp</th><th>Name</th><th>Door or tool</th></tr>
            </thead>
            <tbody>
                @foreach($data as $authentication)
                    <tr>
                        <td>{{ $authentication->lock_in }}</td>
                        <td>{{ $authentication->user?->get_name() }}</td>
                        <td>{{ $authentication->gatekeeper?->name }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endisset

@stop

@section('css')
    <link rel="stylesheet" href="/css/kos.css">
@stop

@isset($data)
@section('js')
    <script>
        $(document).ready(function () {
            $('#data-table').dataTable({
                ordering: true,
                pagingType: "simple_numbers",
                iDisplayLength: {{ config('kwartzlabos.results_per_page.default') }},
                "language": {
                    "emptyTable": "No records for this search."
                },
            });
        });
    </script>
@stop
@endisset
