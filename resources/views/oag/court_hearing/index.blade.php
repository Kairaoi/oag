@extends('layouts.app')

{{-- Court hearings and PTCs, those still needing a result first. --}}
@php
    use App\Models\OAG\Crime\CourtHearing;
    $user = auth()->user();
    $badges = ['needed' => 'bg-warning text-dark', 'upcoming' => 'bg-primary', 'completed' => 'bg-success', 'not_recorded' => 'bg-secondary'];
    // A hearing can be under several buttons.
    $tagsOf = function ($hearing) {
        $ptc = $hearing->hearing_type === CourtHearing::TYPE_PTC;

        return array_filter([$hearing->state(), $ptc ? 'ptc' : null, $ptc && $hearing->state() === 'upcoming' ? 'upcoming_ptc' : null]);
    };
    $counts = $hearings->flatMap($tagsOf)->countBy();
@endphp

@push('styles')
@include('oag.crime._list_styles')
@endpush

@section('content')
<div class="container my-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ url('/') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('crime.boards.index') }}">Crime Management</a></li>
            <li class="breadcrumb-item active" aria-current="page">Court Hearings</li>
        </ol>
    </nav>

    <div class="d-flex flex-wrap align-items-start gap-2 mb-3">
        <div class="me-auto">
            <h1 class="h3 mb-1" style="color:#0a2463;">Court Hearings</h1>
            <div class="text-muted">Court dates and pre-trial conferences (PTC). After each one, the lawyer records what happened.</div>
        </div>
        @hasanyrole('user|dpp|super_admin')
            <a href="{{ route('crime.court-hearings.create') }}" class="btn btn-primary"><i class="fas fa-plus me-1"></i> Add hearing</a>
        @endhasanyrole
    </div>

    <div class="rv-filters mb-3">
        @foreach (['' => 'All', 'needed' => 'Result needed', 'upcoming' => 'Upcoming', 'upcoming_ptc' => 'Upcoming PTC', 'ptc' => 'All PTC'] as $key => $label)
            <button type="button" @class(['active' => $filter === $key]) data-filter="{{ $key }}">{{ $label }}<span class="count">{{ $key === '' ? $hearings->count() : $counts->get($key, 0) }}</span></button>
        @endforeach
    </div>

    <div class="rv-card table-responsive">
        <table class="table rv-table mb-0">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Case</th>
                    <th>Hearing</th>
                    <th>Lawyer</th>
                    <th>Status</th>
                    <th>Verdict</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($hearings as $hearing)
                    @php($state = $hearing->state())
                    <tr data-filter="{{ implode(' ', $tagsOf($hearing)) }}" @class(['todo' => $state === 'needed'])>
                        <td class="text-nowrap" data-order="{{ $hearing->hearing_date->toDateString() }}">{{ $hearing->hearing_date->format('j M Y') }}</td>
                        <td>
                            <a class="rv-name" href="{{ route('crime.court-hearings.show', $hearing->id) }}">{{ $hearing->case->case_name ?? 'Case deleted' }}</a>
                            <div class="small text-muted">{{ $hearing->case?->case_file_number }}</div>
                        </td>
                        <td>{{ $hearing->typeLabel() }}</td>
                        <td>{{ $hearing->case?->lawyer->name ?? '—' }}</td>
                        <td><span class="badge {{ $badges[$state] }}">{{ CourtHearing::STATES[$state] }}</span></td>
                        <td>{{ $hearing->verdict ? ucfirst(str_replace('_', ' ', $hearing->verdict)) : '—' }}</td>
                        <td class="text-end text-nowrap">
                            @if ($hearing->canRecordResult($user))
                                <a href="{{ route('crime.court-hearings.show', $hearing->id) }}#record" class="btn btn-sm btn-primary">Record what happened</a>
                            @else
                                <a href="{{ route('crime.court-hearings.show', $hearing->id) }}" class="btn btn-sm btn-outline-primary">View</a>
                            @endif
                            @if (CourtHearing::canBeManagedBy($user, $hearing->case?->lawyer_id))
                                <a href="{{ route('crime.court-hearings.edit', $hearing->id) }}" class="btn btn-sm btn-outline-secondary">Edit</a>
                                <form action="{{ route('crime.court-hearings.destroy', $hearing->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Delete this hearing?')">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-sm btn-light border text-danger" title="Delete" aria-label="Delete"><i class="fas fa-trash"></i></button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection

@push('scripts')
@include('oag.crime._list_script', ['title' => 'Court Hearings', 'search' => 'Search hearings', 'empty' => 'No court hearings recorded.'])
@endpush
