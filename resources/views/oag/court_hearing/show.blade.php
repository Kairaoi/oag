@extends('layouts.app')

@section('content')
@include('partials.crime-page-theme')
<div class="container mt-5">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('crime.court-hearings.index') }}">Court Hearings</a></li>
            <li class="breadcrumb-item active" aria-current="page">Details</li>
        </ol>
    </nav>

    <h1 class="page-heading mb-4">Court Hearing Details</h1>

    <div class="card page-card mb-4">
        <div class="card-header bg-white">
            <h2 class="h4 mb-0">{{ $hearing->typeLabel() }} &middot; {{ $hearing->hearing_date->format('j M Y') }}</h2>
        </div>
        <div class="card-body">
            <dl class="row mb-0">
                <dt class="col-sm-3">Case</dt>
                <dd class="col-sm-9">
                    @if ($hearing->case)
                        <a href="{{ route('crime.criminalCase.show', $hearing->case_id) }}">{{ $hearing->case->case_name }}</a>
                        ({{ $hearing->case->case_file_number ?: 'no file number' }})
                    @else
                        Case deleted
                    @endif
                </dd>
                <dt class="col-sm-3">Completed</dt>
                <dd class="col-sm-9">{{ $hearing->is_completed ? 'Yes' : 'No' }}</dd>
                <dt class="col-sm-3">Notes</dt>
                <dd class="col-sm-9" style="white-space: pre-line">{{ $hearing->hearing_notes ?: '—' }}</dd>
                @if ($hearing->has_verdict || $hearing->verdict)
                    <dt class="col-sm-3">Verdict</dt>
                    <dd class="col-sm-9">{{ $hearing->verdict ? ucfirst(str_replace('_', ' ', $hearing->verdict)) : '—' }}{{ $hearing->verdict_date ? ', ' . $hearing->verdict_date->format('j M Y') : '' }}</dd>
                    <dt class="col-sm-3">Verdict details</dt>
                    <dd class="col-sm-9" style="white-space: pre-line">{{ $hearing->verdict_details ?: '—' }}</dd>
                    <dt class="col-sm-3">Sentencing details</dt>
                    <dd class="col-sm-9" style="white-space: pre-line">{{ $hearing->sentencing_details ?: '—' }}</dd>
                @endif
                <dt class="col-sm-3">Recorded by</dt>
                <dd class="col-sm-9 mb-0">{{ $hearing->createdBy->name ?? '—' }}</dd>
            </dl>
        </div>
    </div>

    @if (\App\Models\OAG\Crime\CourtHearing::canBeManagedBy(auth()->user(), $hearing->case?->lawyer_id))
        <a href="{{ route('crime.court-hearings.edit', $hearing->id) }}" class="btn btn-action">Edit</a>
    @endif
    <a href="{{ route('crime.court-hearings.index') }}" class="btn btn-outline-secondary">Back to List</a>
</div>
@endsection
