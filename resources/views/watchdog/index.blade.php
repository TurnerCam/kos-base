@extends('adminlte::page')

@section('title', 'Watchdog')

@section('content_header')
    <h1>Watchdog</h1>
@stop

@section('content')
@include('shared.alerts')

<div class="card card-outline {{ $chain['ok'] ? 'card-success' : 'card-danger' }}">
    <div class="card-body">
        <p>The watchdog records who looked at other members' information, when and why. Nobody is exempt, and opening this page is recorded too. It is separate from the audit log, which records changes.</p>
        @if($chain['ok'])
            <p class="mb-0"><i class="fas fa-check-circle text-success"></i> All {{ $chain['entries'] }} entries match their hashes and the chain is unbroken. Head: <code>{{ $chain['head'] }}</code></p>
        @else
            <p class="mb-0 text-danger"><i class="fas fa-exclamation-triangle"></i> <strong>The watchdog has been tampered with.</strong>
                @if($chain['entry_id']) Entry {{ $chain['entry_id'] }}: @endif {{ $chain['problem'] }}.</p>
        @endif
    </div>
</div>

<div class="card card-outline card-primary">
    <div class="card-body">
        @if($formLookups > 0)
            <p class="small text-muted">
                @if($withForm)
                    Showing the {{ $formLookups }} routine lookups by the membership application form too.
                    <a href="{{ route('watchdog') }}">Leave them out</a>
                @else
                    {{ $formLookups }} routine lookups by the membership application form (checking a new applicant's email and name) are left out.
                    <a href="{{ route('watchdog', ['application_form' => 1]) }}">Show them</a>
                @endif
            </p>
        @endif
        <table class="table table-striped table-sm">
            <thead>
                <tr><th>When</th><th>Who</th><th>What</th><th>Looked up</th><th>Records</th><th>Reason</th></tr>
            </thead>
            <tbody>
                @forelse($entries as $entry)
                    @php($filters = $entry->filterValues())
                    <tr>
                        <td>{{ $entry->created_at }}</td>
                        <td>{{ $entry->actor?->get_name() ?? 'User '.$entry->user_id }}<br><small class="text-muted">{{ implode(', ', json_decode($entry->actor_roles, true) ?: []) }}</small></td>
                        <td>{{ $entry->action }} <small class="text-muted">{{ $entry->subject }}</small>
                            @if(isset($filters['fromDate']))<br><small>{{ $filters['fromDate'] }} to {{ $filters['toDate'] }}</small>@endif
                        </td>
                        <td>
                            @foreach($entry->targetIds() as $id){{ $names[$id] ?? 'Member '.$id }}<br>@endforeach
                            @if(! empty($filters['gatekeeper_id']))<small>{{ $tools[$filters['gatekeeper_id']] ?? 'Gatekeeper '.$filters['gatekeeper_id'] }}</small>@endif
                        </td>
                        <td>{{ $entry->row_count }}</td>
                        <td>@if($entry->reason_category){{ $reasons[$entry->reason_category] ?? $entry->reason_category }}: @endif{{ $entry->reason }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6">Nothing recorded yet.</td></tr>
                @endforelse
            </tbody>
        </table>
        {{ $entries->links() }}
    </div>
</div>
@stop

@section('css')
    <link rel="stylesheet" href="/css/kos.css">
@stop
