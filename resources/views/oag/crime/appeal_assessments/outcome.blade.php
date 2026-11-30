@extends('layouts.app')

@section('content')
<div class="container" style="max-width: 900px;">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('crime.court-cases.show', $assessment->court_case_id) }}">Court Case</a></li>
            <li class="breadcrumb-item"><a href="{{ route('crime.appeal-assessments.show', $assessment->id) }}">Grounds for Appeal</a></li>
            <li class="breadcrumb-item active" aria-current="page">Appeal Outcome</li>
        </ol>
    </nav>

    <h2 class="h4 mb-1" style="color: #0a2463;">Record appeal outcome</h2>
    <p class="text-muted mb-4">After the higher court rules, record the overall outcome and, for each ground, the court's finding and the principles it applied.</p>

    @if ($errors->any())
        <div class="alert alert-danger">
            @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
        </div>
    @endif

    <form method="POST" action="{{ route('crime.appeal-assessments.outcome.update', $assessment->id) }}">
        @csrf
        @method('PUT')

        <div class="card mb-4">
            <div class="card-header">Appeal judgment</div>
            <div class="card-body row g-3">
                <div class="col-md-6">
                    <label for="appeal_outcome" class="form-label">Outcome <span class="text-danger">*</span></label>
                    <select name="appeal_outcome" id="appeal_outcome" class="form-select" required>
                        <option value="">— Select —</option>
                        @foreach (\App\Models\OAG\Crime\AppealAssessment::OUTCOMES as $value => $label)
                            <option value="{{ $value }}" @selected(old('appeal_outcome', $assessment->appeal_outcome) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label for="appeal_outcome_date" class="form-label">Date of appeal ruling <span class="text-danger">*</span></label>
                    <input type="date" name="appeal_outcome_date" id="appeal_outcome_date" class="form-control" required
                           value="{{ old('appeal_outcome_date', optional($assessment->appeal_outcome_date)->format('Y-m-d')) }}">
                </div>
                <div class="col-12">
                    <label for="appeal_outcome_notes" class="form-label">Summary of the appeal judgment</label>
                    <textarea name="appeal_outcome_notes" id="appeal_outcome_notes" class="form-control" rows="3">{{ old('appeal_outcome_notes', $assessment->appeal_outcome_notes) }}</textarea>
                </div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header">Court's finding on each ground</div>
            <div class="card-body">
                @foreach ($assessment->grounds as $ground)
                    <div class="border rounded p-3 mb-3">
                        <div class="mb-2"><span class="fw-semibold">Ground {{ $loop->iteration }}.</span> <span style="white-space: pre-line;">{{ $ground->ground }}</span></div>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label small" for="finding_{{ $ground->id }}">Finding</label>
                                <select name="findings[{{ $ground->id }}][court_finding]" id="finding_{{ $ground->id }}" class="form-select form-select-sm">
                                    <option value="">— Select —</option>
                                    @foreach (\App\Models\OAG\Crime\AppealAssessmentGround::FINDINGS as $value => $label)
                                        <option value="{{ $value }}" @selected(old("findings.{$ground->id}.court_finding", $ground->court_finding) === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-8">
                                <label class="form-label small" for="principles_{{ $ground->id }}">Court's concepts / principles on this ground</label>
                                <textarea name="findings[{{ $ground->id }}][court_principles]" id="principles_{{ $ground->id }}" class="form-control form-control-sm" rows="3">{{ old("findings.{$ground->id}.court_principles", $ground->court_principles) }}</textarea>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="d-flex justify-content-end gap-2">
            <a href="{{ route('crime.appeal-assessments.show', $assessment->id) }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">Save outcome</button>
        </div>
    </form>
</div>
@endsection
