@extends('layouts.app')

@php
    $today = now('Pacific/Tarawa')->format('Y-m-d');
    $date = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('Y-m-d') : '';
    $status = old('appeal_status', $appeal->appeal_status);
    $filedBy = old('filing_date_source', $appeal->filing_date_source);
@endphp

@push('styles')
<style>
    .ap-page { max-width: 860px; }
    .ap-card { background: #fff; border: 1px solid #e3e7ef; border-radius: 12px; }
    .ap-card .sec { padding: 1.1rem 1.5rem; border-top: 1px solid #eef1f6; }
    .ap-card .sec:first-of-type { border-top: 0; }
    .ap-card .sec-title { font-weight: 600; color: #0a2463; margin-bottom: .75rem; font-size: 1rem; }
    .ap-card .form-label { font-weight: 600; color: #1f2937; }
    .ap-hint { font-size: .82rem; color: #5f6b7d; }
</style>
@endpush

@section('content')
<div class="container ap-page my-4">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <h1 class="h3 mb-1">Update appeal</h1>
    <div class="text-muted mb-3"><strong class="text-dark">{{ $appeal->case?->case_name }}</strong> &middot; {{ $appeal->case?->case_file_number }}</div>

    @if ($errors->any())
        <div class="alert alert-danger">
            <strong>The appeal was not saved.</strong>
            <ul class="mb-0 mt-1">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <form action="{{ route('crime.appeal.update', $appeal->id) }}" method="POST" class="ap-card mb-4">
        @csrf
        @method('PUT')

        <div class="sec">
            <h2 class="sec-title">Result</h2>
            <div class="row g-3">
                <div class="col-12">
                    <label for="appeal_status" class="form-label">Where is the appeal?</label>
                    <select name="appeal_status" id="appeal_status" class="form-select @error('appeal_status') is-invalid @enderror" required>
                        @foreach ([
                            'pending' => 'In this court (waiting, or judgment delivered)',
                            'dismissed' => 'Dismissed: the appeal failed',
                            'withdrawn' => 'Withdrawn: the appeal was dropped',
                            'appealed' => 'Taken on to the Court of Appeal',
                        ] as $value => $label)
                            <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label for="judgment_delivered_date" class="form-label">Appeal judgment delivered</label>
                    <input type="date" name="judgment_delivered_date" id="judgment_delivered_date" max="{{ $today }}"
                           class="form-control @error('judgment_delivered_date') is-invalid @enderror"
                           value="{{ old('judgment_delivered_date', $date($appeal->judgment_delivered_date ?? $appeal->appeal_decision_date)) }}">
                    <div class="ap-hint mt-1">Leave blank until the court has decided.</div>
                </div>
                <div class="col-md-6">
                    <label for="court_outcome" class="form-label">Result for the OAG</label>
                    <select name="court_outcome" id="court_outcome" class="form-select @error('court_outcome') is-invalid @enderror">
                        <option value="">Not decided yet</option>
                        <option value="win" @selected(old('court_outcome', $appeal->court_outcome) === 'win')>Won</option>
                        <option value="lose" @selected(old('court_outcome', $appeal->court_outcome) === 'lose')>Lost</option>
                        <option value="retrial" @selected(old('court_outcome', $appeal->court_outcome) === 'retrial')>New trial ordered</option>
                    </select>
                    <div class="ap-hint mt-1">If the accused wins the appeal, choose Lost. If the court orders a new trial, the case goes back to court.</div>
                </div>
                <div class="col-12">
                    <label for="appeal_decision" class="form-label">What the court decided <span class="text-muted fw-normal">(optional)</span></label>
                    <textarea name="appeal_decision" id="appeal_decision" rows="3" placeholder="For example: conviction overturned, or sentence reduced"
                              class="form-control @error('appeal_decision') is-invalid @enderror">{{ old('appeal_decision', $appeal->appeal_decision) }}</textarea>
                </div>
            </div>
        </div>

        <div class="sec">
            <h2 class="sec-title">The appeal</h2>
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="filing_date_source" class="form-label">Who appealed</label>
                    <select name="filing_date_source" id="filing_date_source" class="form-select @error('filing_date_source') is-invalid @enderror">
                        <option value="court" @selected($filedBy === 'court')>The Republic (OAG)</option>
                        <option value="defendant" @selected($filedBy === 'defendant')>The accused</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label for="appeal_filing_date" class="form-label">Date filed or received</label>
                    <input type="date" name="appeal_filing_date" id="appeal_filing_date"
                           class="form-control @error('appeal_filing_date') is-invalid @enderror"
                           value="{{ old('appeal_filing_date', $date($appeal->appeal_filing_date)) }}">
                </div>
                @foreach (['appeal_case_number' => 'Appeal case number', 'high_court_case_number' => 'High Court case number', 'magistrate_court_case_number' => "Magistrate's Court case number"] as $name => $label)
                    <div class="col-md-4">
                        <label for="{{ $name }}" class="form-label">{{ $label }}</label>
                        <input type="text" name="{{ $name }}" id="{{ $name }}" maxlength="255"
                               class="form-control @error($name) is-invalid @enderror" value="{{ old($name, $appeal->$name) }}">
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Grounds are recorded on the grounds-for-appeal assessment, not here. --}}
        @if (($groundsAssessment && $groundsAssessment->grounds->isNotEmpty()) || $appeal->appeal_grounds)
            <div class="sec">
                <h2 class="sec-title">Grounds of appeal</h2>
                @if ($groundsAssessment && $groundsAssessment->grounds->isNotEmpty())
                    <ol class="mb-2 ps-3">
                        @foreach ($groundsAssessment->grounds as $ground)
                            <li style="white-space: pre-line;">{{ $ground->ground }}</li>
                        @endforeach
                    </ol>
                    <a href="{{ route('crime.appeal-assessments.show', $groundsAssessment->id) }}">View the AG's grounds for appeal</a>
                @endif
                @if ($appeal->appeal_grounds)
                    <div class="ap-hint mt-2 mb-1">Recorded earlier (read-only)</div>
                    <div style="white-space: pre-line;">{{ $appeal->appeal_grounds }}</div>
                @endif
            </div>
        @endif

        <div class="sec d-flex flex-wrap justify-content-end gap-2">
            <a href="{{ route('crime.appeal.index') }}" class="btn btn-outline-secondary px-4">Cancel</a>
            <button type="submit" class="btn btn-primary px-4">Save appeal</button>
        </div>
    </form>
</div>
@endsection

@include('oag.crime.appeal_details._result_script', ['filedByName' => 'filing_date_source'])
