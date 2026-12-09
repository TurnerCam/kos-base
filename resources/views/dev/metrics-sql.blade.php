@extends('adminlte::page')

@section('title', $query.'.sql - Statistics tables')

@section('content_header')
    <h1><a href="{{ route('metrics') }}">Statistics tables</a> / {{ $query }}.sql</h1>
@stop

@section('content')
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"><code>{{ $path }}</code></h3>
        </div>
        <div class="card-body">
            <p>
                @if ($metrics)
                    Worked out into the series
                    @foreach ($metrics as $metric)<code>{{ $metric }}</code>@if (! $loop->last), @endif @endforeach.
                @else
                    Stored as the snapshot <code>{{ $query }}</code>: one metric per row and number column, named
                    <code>{{ $query }}.&lt;column&gt;</code>, with the text columns as labels.
                @endif
                Values in braces, such as <code>{month_end}</code>, are dates and numbers filled in when the metrics are
                worked out (<code>App\Statistics\Period</code>); <code>{doors}</code> is the lab's doors, found by type.
            </p>
            <pre class="mb-0 p-3 bg-light border rounded" style="white-space: pre; overflow-x: auto;"><code>{{ $sql }}</code></pre>
        </div>
    </div>
@stop
