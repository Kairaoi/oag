@extends('layouts.app')

@section('content')
<div class="container">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('crime.court-cases.show', $assessment->court_case_id) }}">Court Case</a></li>
            <li class="breadcrumb-item"><a href="{{ route('crime.appeal-assessments.show', $assessment->id) }}">Grounds for Appeal</a></li>
            <li class="breadcrumb-item active" aria-current="page">Court's Findings</li>
        </ol>
    </nav>

    <h2 class="h4 mb-1" style="color: #0a2463;">Court's finding on each ground</h2>
    <p class="text-muted mb-4">{{ $assessment->case->case_name ?? '' }} &middot; {{ $assessment->appealResult() }}. Choose a finding for each ground. The answers are in the court's written judgment.</p>

    @if ($errors->any())
        <div class="alert alert-danger">
            @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
        </div>
    @endif

    <form method="POST" action="{{ route('crime.appeal-assessments.outcome.update', $assessment->id) }}" id="findings-form">
        @csrf
        @method('PUT')

        <div class="card mb-4">
            <div class="card-header">Grounds of appeal</div>
            <div class="card-body">
                @foreach ($assessment->groundsToRecord() as $i => $ground)
                    <div class="border rounded p-3 mb-3">
                        <div class="mb-2"><span class="fw-semibold">Ground {{ $i + 1 }}.</span> <span style="white-space: pre-line;">{{ $ground->ground }}</span></div>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label small" for="finding_{{ $ground->id }}">Finding</label>
                                <select name="findings[{{ $ground->id }}][court_finding]" id="finding_{{ $ground->id }}" required class="form-select form-select-sm @error("findings.{$ground->id}.court_finding") is-invalid @enderror">
                                    <option value="">— Select —</option>
                                    @foreach (\App\Models\OAG\Crime\AppealAssessmentGround::FINDINGS as $value => $label)
                                        <option value="{{ $value }}" @selected(old("findings.{$ground->id}.court_finding", $ground->court_finding) === $value)>{{ $label }}: {{ \App\Models\OAG\Crime\AppealAssessmentGround::FINDING_MEANINGS[$value] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-8">
                                <label class="form-label small" for="principles_{{ $ground->id }}">What the court said on this ground</label>
                                <textarea name="findings[{{ $ground->id }}][court_principles]" id="principles_{{ $ground->id }}" class="form-control form-control-sm" rows="3">{{ old("findings.{$ground->id}.court_principles", $ground->court_principles) }}</textarea>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="d-flex justify-content-end gap-2">
            <a href="{{ route('crime.appeal-assessments.show', $assessment->id) }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">Save findings</button>
        </div>
    </form>
</div>
@endsection

@if ($unlikely = $assessment->unlikelyFinding())
    @push('scripts')
    <script>
        document.getElementById('findings-form').addEventListener('submit', function (e) {
            const [finding, warning] = @json($unlikely);
            const all = [...this.querySelectorAll('select[name$="[court_finding]"]')];
            if (all.length && all.every((s) => s.value === finding) && !confirm(warning + ' Click OK to save it anyway.')) e.preventDefault();
        });
    </script>
    @endpush
@endif
