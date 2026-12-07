@extends('layouts.app')

{{-- The Registry's record of every criminal file returned to the Police. Rows: PoliceReturnController::index(). --}}
@php
    $places = ['waiting' => 'Waiting for Police', 'back' => 'File came back', 'closed' => 'Closed at the OAG'];
    $counts = $rows->countBy('place');
@endphp

@push('styles')
@include('oag.crime._list_styles')
@endpush

@section('content')
<div class="container my-4">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <h1 class="h3 mb-1" style="color:#0a2463;">Files returned to Police</h1>
    <div class="text-muted mb-3">Every criminal file the Registry has returned to the Police, and where it is now.</div>

    <div class="rv-filters mb-3">
        <button type="button" class="active" data-filter="">All<span class="count">{{ $rows->count() }}</span></button>
        @foreach ($places as $key => $label)
            <button type="button" data-filter="{{ $key }}">{{ $label }}<span class="count">{{ $counts->get($key, 0) }}</span></button>
        @endforeach
    </div>

    <div class="rv-card table-responsive">
        <table class="table rv-table mb-0">
            <thead>
                <tr>
                    <th>Case</th>
                    <th>Returned</th>
                    <th>Reason</th>
                    <th>Received by (Police)</th>
                    <th>Where it is now</th>
                    <th>Recorded by</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    @php($return = $row->return)
                    <tr data-filter="{{ $row->place }}">
                        <td>
                            <a class="rv-name" href="{{ route('crime.police-returns.show', $return->id) }}">{{ $return->case->case_name }}</a>
                            <div class="small text-muted">{{ $return->case->case_file_number }}</div>
                        </td>
                        <td class="text-nowrap" data-order="{{ $return->date_returned->format('Y-m-d') }}">{{ $return->date_returned->format('j M Y') }}</td>
                        <td class="rv-why">{{ $return->reasonLabel() }}</td>
                        <td>
                            @if ($return->received_by)
                                {{ $return->received_by }}
                            @elseif ($row->can_add_officer)
                                <a href="{{ route('crime.police-returns.show', $return->id) }}">Add the officer's name</a>
                            @else
                                <span class="text-muted">Not recorded</span>
                            @endif
                        </td>
                        <td>
                            @if ($row->place === 'waiting')
                                <span class="badge bg-warning text-dark">Waiting for Police</span>
                                <div class="small text-muted">{{ $row->days === 0 ? 'Since today' : $row->days . ' ' . Str::plural('day', $row->days) }}</div>
                            @elseif ($row->place === 'back')
                                <span class="badge bg-success">File came back</span>
                                <div class="small text-muted">{{ $return->received_back_at->format('j M Y') }}</div>
                            @else
                                <span class="badge bg-secondary">Closed at the OAG</span>
                            @endif
                        </td>
                        <td>{{ $return->returnedBy->name ?? '—' }}</td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('crime.police-returns.show', $return->id) }}" class="btn btn-sm btn-outline-primary">View</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection

@push('scripts')
@include('oag.crime._list_script', ['title' => 'Files returned to Police', 'search' => 'Search returned files', 'empty' => 'No files have been returned to the Police.'])
@endpush
