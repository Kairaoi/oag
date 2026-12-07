@extends('layouts.app')

@php
    use App\Models\OAG\Crime\CourtHearing;
    $case = $hearing->case;
    $state = $hearing->state();
    $badge = ['needed' => 'bg-warning text-dark', 'upcoming' => 'bg-primary', 'completed' => 'bg-success', 'not_recorded' => 'bg-secondary'][$state];
    $canManage = CourtHearing::canBeManagedBy(auth()->user(), $case?->lawyer_id);
@endphp

@push('styles')
<style>
    .hr-page { max-width: 860px; }
    .hr-box { background: #fff; border: 1px solid #e3e7ef; border-radius: 12px; padding: 1.25rem 1.5rem; }
    .hr-box.todo { border-left: 4px solid #f5a623; }
    .hr-meta { display: flex; flex-wrap: wrap; gap: .35rem 1.5rem; color: #5d6779; font-size: .9rem; }
    .hr-meta i { color: #8a93a3; width: 1rem; }
    .hr-label { color: #5d6779; font-size: .72rem; text-transform: uppercase; letter-spacing: .04em; margin-bottom: .2rem; }
    .hr-text { white-space: pre-line; overflow-wrap: anywhere; }
</style>
@endpush

@section('content')
<div class="container hr-page my-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('crime.court-hearings.index') }}">Court Hearings</a></li>
            <li class="breadcrumb-item active" aria-current="page">{{ $case->case_name ?? 'Case deleted' }}</li>
        </ol>
    </nav>

    <div class="hr-box mb-3">
        <div class="d-flex flex-wrap align-items-start gap-3">
            <div class="me-auto">
                <div class="text-muted small mb-1">Court hearing &middot; {{ $case->case_name ?? 'Case deleted' }}</div>
                <h1 class="h3 mb-2">{{ $hearing->typeLabel() }}, {{ $hearing->hearing_date->format('j M Y') }}</h1>
                <div class="hr-meta mb-2">
                    @if ($case?->case_file_number)<span><i class="fas fa-folder"></i> {{ $case->case_file_number }}</span>@endif
                    <span><i class="fas fa-user-tie"></i> {{ $case?->lawyer->name ?? 'No lawyer' }}</span>
                </div>
                <span class="badge {{ $badge }}">{{ CourtHearing::STATES[$state] }}</span>
            </div>
            <div class="d-flex flex-wrap gap-2">
                @if ($canManage)
                    @if ($hearing->is_completed && $case?->status === 'accepted')
                        <a href="{{ route('crime.court-hearings.create', ['case_id' => $case->id]) }}" class="btn btn-primary btn-sm"><i class="fas fa-plus me-1"></i> Add next hearing</a>
                    @endif
                    <a href="{{ route('crime.court-hearings.edit', $hearing->id) }}" class="btn btn-outline-primary btn-sm"><i class="fas fa-edit me-1"></i> Edit</a>
                @endif
                @if ($case)
                    <a href="{{ route('crime.criminalCase.show', $case->id) }}" class="btn btn-outline-primary btn-sm"><i class="fas fa-folder-open me-1"></i> Case details</a>
                @endif
            </div>
        </div>
    </div>

    @if ($hearing->canRecordResult(auth()->user()))
        <form id="record" action="{{ route('crime.court-hearings.result', $hearing->id) }}" method="POST" class="hr-box todo mb-3">
            @csrf
            <label for="result" class="h5 d-block mb-2" style="color:#0a2463;">Record what happened</label>
            <textarea name="result" id="result" rows="4" maxlength="5000" required class="form-control @error('result') is-invalid @enderror"
                      placeholder="For example: both sides attended, trial set for 3 March. Or: adjourned, the accused did not attend.">{{ old('result') }}</textarea>
            @error('result')<div class="invalid-feedback">{{ $message }}</div>@enderror
            <div class="form-text mb-3">Saving marks this hearing as completed. A judgment is recorded on the court case, not here.</div>
            <button class="btn btn-primary"><i class="fas fa-check me-1"></i> Save and complete</button>
        </form>
    @elseif ($state === 'needed')
        <div class="alert alert-warning">This date has passed. The lawyer on the case or the DPP needs to record what happened.</div>
    @endif

    <div class="hr-box">
        <div class="hr-label">Notes</div>
        <div class="hr-text">{{ $hearing->hearing_notes ?: 'None' }}</div>
        @if ($hearing->has_verdict || $hearing->verdict)
            <div class="hr-label mt-3">Verdict</div>
            <div>{{ $hearing->verdict ? ucfirst(str_replace('_', ' ', $hearing->verdict)) : '—' }}{{ $hearing->verdict_date ? ', ' . $hearing->verdict_date->format('j M Y') : '' }}</div>
            <div class="hr-label mt-3">Verdict details</div>
            <div class="hr-text">{{ $hearing->verdict_details ?: '—' }}</div>
            <div class="hr-label mt-3">Sentence</div>
            <div class="hr-text">{{ $hearing->sentencing_details ?: '—' }}</div>
        @endif
    </div>

    <div class="small text-muted mt-3">
        Recorded by {{ $hearing->createdBy->name ?? 'unknown' }}@if ($hearing->updatedBy) &middot; last updated by {{ $hearing->updatedBy->name }} on {{ $hearing->updated_at->timezone('Pacific/Tarawa')->format('j M Y') }}@endif.
    </div>

    <a href="{{ route('crime.court-hearings.index') }}" class="btn btn-outline-secondary mt-3"><i class="fas fa-arrow-left me-1"></i> All court hearings</a>
</div>
@endsection
