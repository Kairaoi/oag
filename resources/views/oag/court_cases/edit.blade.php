@extends('layouts.app')

@php
    use App\Models\OAG\Crime\CourtCase;
    $case = $courtCase->case;
    $dateVal = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('Y-m-d') : '';
    $appealed = old('is_appealed', $courtCase->is_appealed === null ? '' : ($courtCase->is_appealed ? '1' : '0'));
@endphp

@push('styles')
<style>
    .cc-page { max-width: 860px; }
    .cc-form { background: #fff; border: 1px solid #e3e7ef; border-radius: 12px; }
    .cc-form .sec { padding: 1.1rem 1.5rem; border-top: 1px solid #eef1f6; }
    .cc-form .sec:first-child { border-top: 0; }
    .cc-form .sec-title { font-weight: 600; color: #0a2463; margin-bottom: .75rem; }
    .cc-form .form-label { font-weight: 500; }
    .cc-form .hint { font-size: .8rem; color: #6b7280; }
</style>
@endpush

@section('content')
<div class="container cc-page my-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('crime.court-cases.index') }}">Court Cases</a></li>
            <li class="breadcrumb-item"><a href="{{ route('crime.court-cases.show', $courtCase->id) }}">{{ $case?->case_name ?? 'Court case' }}</a></li>
            <li class="breadcrumb-item active" aria-current="page">Edit</li>
        </ol>
    </nav>

    <h1 class="h3 mb-1">Edit court case</h1>
    <div class="text-muted mb-3">{{ $case?->case_name }}@if ($case?->case_file_number) &middot; {{ $case->case_file_number }}@endif</div>

    @if ($errors->any())
        <div class="alert alert-danger">
            <strong>The court case was not saved.</strong>
            <ul class="mb-0 mt-1">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <form action="{{ route('crime.court-cases.update', $courtCase->id) }}" method="POST" class="cc-form mb-4">
        @csrf
        @method('PUT')

        <div class="sec">
            <div class="sec-title"><i class="fas fa-file-signature me-1"></i> Filing</div>
            <div class="row g-3">
                <div class="col-md-4">
                    <label for="charge_file_dated" class="form-label">Charge filed</label>
                    <input type="date" name="charge_file_dated" id="charge_file_dated" required
                           class="form-control @error('charge_file_dated') is-invalid @enderror"
                           value="{{ old('charge_file_dated', $dateVal($courtCase->charge_file_dated)) }}">
                </div>
                <div class="col-md-4">
                    <label for="high_court_case_number" class="form-label">High Court case no.</label>
                    <input type="text" name="high_court_case_number" id="high_court_case_number" maxlength="255"
                           class="form-control @error('high_court_case_number') is-invalid @enderror"
                           value="{{ old('high_court_case_number', $courtCase->high_court_case_number) }}">
                </div>
                <div class="col-md-4">
                    <label for="magistrate_court_case_number" class="form-label">Magistrate's Court case no.</label>
                    <input type="text" name="magistrate_court_case_number" id="magistrate_court_case_number" maxlength="255"
                           class="form-control @error('magistrate_court_case_number') is-invalid @enderror"
                           value="{{ old('magistrate_court_case_number', $courtCase->magistrate_court_case_number) }}">
                    <div class="hint">If it was heard there instead.</div>
                </div>
            </div>
        </div>

        <div class="sec">
            <div class="sec-title"><i class="fas fa-gavel me-1"></i> Judgment</div>
            <div class="row g-3">
                <div class="col-md-4">
                    <label for="judgment_delivered_date" class="form-label">Judgment delivered</label>
                    <input type="date" name="judgment_delivered_date" id="judgment_delivered_date" max="{{ now('Pacific/Tarawa')->format('Y-m-d') }}"
                           class="form-control @error('judgment_delivered_date') is-invalid @enderror"
                           value="{{ old('judgment_delivered_date', $dateVal($courtCase->judgment_delivered_date)) }}">
                </div>
                <div class="col-md-4">
                    <label for="verdict" class="form-label">Verdict</label>
                    <select name="verdict" id="verdict" class="form-select @error('verdict') is-invalid @enderror">
                        <option value="">Pending</option>
                        @foreach (CourtCase::VERDICTS as $value => $label)
                            <option value="{{ $value }}" @selected(old('verdict', $courtCase->verdict) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label for="court_outcome" class="form-label">Outcome for the prosecution</label>
                    <select name="court_outcome" id="court_outcome" class="form-select @error('court_outcome') is-invalid @enderror">
                        <option value="">Pending</option>
                        @foreach (CourtCase::OUTCOMES as $value => $label)
                            <option value="{{ $value }}" @selected(old('court_outcome', $courtCase->court_outcome) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <div class="hint">Follows the verdict. Choose it only for Withdrawn or Other.</div>
                </div>
                <div class="col-md-4">
                    <label for="appeal_deadline" class="form-label">Last day to appeal <span class="text-muted fw-normal">(optional)</span></label>
                    <input type="date" name="appeal_deadline" id="appeal_deadline"
                           class="form-control @error('appeal_deadline') is-invalid @enderror"
                           value="{{ old('appeal_deadline', $dateVal($courtCase->appeal_deadline)) }}">
                </div>
                <div class="col-md-8 d-flex align-items-end">
                    <div class="hint">Leave blank to use {{ config('crime.appeal_days', 30) }} days after the judgment. Enter a date if the law or the court gives a different one, such as an extension.</div>
                </div>
                <div class="col-12">
                    <label class="form-label d-block">Appeal</label>
                    @foreach (['' => 'Not recorded', '1' => 'Appealed', '0' => 'Not appealed'] as $value => $label)
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="radio" name="is_appealed" id="appeal_{{ $value === '' ? 'none' : $value }}" value="{{ $value }}" @checked((string) $appealed === (string) $value)>
                            <label class="form-check-label" for="appeal_{{ $value === '' ? 'none' : $value }}">{{ $label }}</label>
                        </div>
                    @endforeach
                </div>
                <div class="col-12">
                    <label for="decision_principle_established" class="form-label">Decision principle established <span class="text-muted fw-normal">(optional)</span></label>
                    <textarea name="decision_principle_established" id="decision_principle_established" rows="3"
                              class="form-control @error('decision_principle_established') is-invalid @enderror">{{ old('decision_principle_established', $courtCase->decision_principle_established) }}</textarea>
                </div>
            </div>
        </div>

        <div class="sec d-flex justify-content-end gap-2">
            <a href="{{ route('crime.court-cases.show', $courtCase->id) }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i> Save</button>
        </div>
    </form>
</div>

@include('oag.court_cases._outcome_script')
@endsection
