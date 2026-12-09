@extends('layouts.app')

@php
    use App\Models\OAG\Crime\AppealAssessment;

    $statusClass = [
        AppealAssessment::STATUS_PENDING_HOD => 'bg-warning text-dark',
        AppealAssessment::STATUS_PENDING_AG => 'bg-info text-white',
        AppealAssessment::STATUS_RETURNED => 'bg-danger',
        AppealAssessment::STATUS_CONFIRMED => 'bg-success',
        AppealAssessment::STATUS_ADVISED => 'bg-primary',
    ][$assessment->status] ?? 'bg-secondary';

    $appealResult = $assessment->appealResult();

    // Workflow steps: done / current / upcoming
    $steps = $assessment->isAgAdvice()
        // Procedure 16: AG advises -> DPP passes the file to the lawyer.
        ? [
            ['label' => 'AG advises appeal', 'done' => true, 'who' => $assessment->ag->name ?? null, 'when' => $assessment->ag_decided_at],
            ['label' => 'DPP passes to lawyer', 'done' => $assessment->status === AppealAssessment::STATUS_CONFIRMED, 'who' => $assessment->hod->name ?? null, 'when' => $assessment->hod_decided_at],
        ]
        : [
            ['label' => 'Lawyer assessment', 'done' => true, 'who' => $assessment->lawyer->name ?? null, 'when' => $assessment->created_at],
            ['label' => 'DPP review', 'done' => $assessment->hod_decision === 'agreed' && $assessment->status !== AppealAssessment::STATUS_PENDING_HOD, 'who' => $assessment->hod->name ?? null, 'when' => $assessment->hod_decided_at],
            ['label' => 'AG confirmation', 'done' => $assessment->status === AppealAssessment::STATUS_CONFIRMED, 'who' => $assessment->ag->name ?? null, 'when' => $assessment->ag_decided_at],
        ];
    if ($assessment->has_grounds) {
        $steps[] = ['label' => 'Appeal outcome', 'done' => $assessment->appeal_outcome || $appealResult, 'who' => $appealResult, 'when' => $appealResult ? null : $assessment->appeal_outcome_date];
    }
@endphp

@push('styles')
<style>
    .wf-steps { display: flex; gap: 0; list-style: none; padding: 0; margin: 0; overflow-x: auto; }
    .wf-steps li { flex: 1; min-width: 150px; position: relative; padding-top: 2.1rem; text-align: center; font-size: 0.82rem; }
    .wf-steps li::before { content: ''; position: absolute; top: 0.8rem; left: 0; right: 0; height: 2px; background: #dfe3ea; }
    .wf-steps li:first-child::before { left: 50%; }
    .wf-steps li:last-child::before { right: 50%; }
    .wf-steps .dot { position: absolute; top: 0.25rem; left: 50%; transform: translateX(-50%); width: 1.25rem; height: 1.25rem; border-radius: 50%; background: #fff; border: 2px solid #c3ccdf; display: flex; align-items: center; justify-content: center; font-size: 0.6rem; color: #fff; }
    .wf-steps li.done .dot { background: #198754; border-color: #198754; }
    .wf-steps .step-label { font-weight: 600; color: #1c2434; }
    .wf-steps .step-meta { color: #5d6779; font-size: 0.75rem; }
    .ground-item { border-left: 3px solid #0a2463; }
</style>
@endpush

@section('content')
<div class="container">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('crime.court-cases.show', $assessment->court_case_id) }}">Court Case</a></li>
            <li class="breadcrumb-item active" aria-current="page">Grounds for Appeal</li>
        </ol>
    </nav>

    @if ($errors->any())
        <div class="alert alert-danger">
            @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
        </div>
    @endif

    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h2 class="h4 mb-1" style="color: #0a2463;">{{ $assessment->isNoAppeal() ? 'Decision on an appeal' : 'Grounds for appeal assessment' }}</h2>
            <div class="text-muted">{{ $assessment->case->case_name ?? 'N/A' }} &middot; {{ $assessment->case->case_file_number ?? '' }}</div>
        </div>
        <span class="badge {{ $statusClass }} fs-6 fw-semibold">{{ $assessment->status_label }}</span>
    </div>

    @if ($assessment->isNoAppeal())
        <div class="card">
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-3">Decided by</dt>
                    <dd class="col-sm-9">{{ $assessment->ag->name ?? 'N/A' }}, {{ $assessment->ag_decided_at->timezone('Pacific/Tarawa')->format('j M Y') }}</dd>
                    <dt class="col-sm-3">Reason</dt>
                    <dd class="col-sm-9" style="white-space: pre-line;">{{ $assessment->ag_comments }}</dd>
                    <dt class="col-sm-3">Next step</dt>
                    <dd class="col-sm-9 mb-0">{{ $assessment->case?->status === 'closed' ? 'None. The case is closed.' : 'The DPP closes the case.' }}</dd>
                </dl>
                @if ($canChangeDecision)
                    <a href="{{ route('crime.appeal-assessments.advise', $assessment->court_case_id) }}" class="btn btn-outline-primary mt-3"><i class="fas fa-pen me-1"></i>Change decision</a>
                @endif
            </div>
        </div>
    @else
    <div class="card mb-4">
        <div class="card-body">
            <ol class="wf-steps">
                @foreach ($steps as $step)
                    <li class="{{ $step['done'] ? 'done' : '' }}">
                        <span class="dot">@if ($step['done'])<i class="fas fa-check"></i>@endif</span>
                        <div class="step-label">{{ $step['label'] }}</div>
                        <div class="step-meta">
                            @if ($step['done'])
                                {{ $step['who'] }}@if ($step['who'] && $step['when']) &middot; @endif{{ optional($step['when'])->format('j M Y') }}
                            @else
                                Pending
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
        </div>
    </div>


    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Assessment</span>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        @if ($assessment->has_grounds)
                            <span class="badge bg-primary fs-6"><i class="fas fa-check me-1"></i>Grounds for appeal</span>
                        @else
                            <span class="badge bg-secondary fs-6"><i class="fas fa-times me-1"></i>No grounds for appeal</span>
                        @endif
                    </div>
                    <dl class="row mb-0">
                        <dt class="col-sm-5">Responsible lawyer</dt>
                        <dd class="col-sm-7">{{ $assessment->lawyer->name ?? 'N/A' }}</dd>
                        <dt class="col-sm-5">Senior lawyer consulted</dt>
                        <dd class="col-sm-7">{{ $assessment->seniorLawyer->name ?? '—' }}</dd>
                        <dt class="col-sm-5">Judgment delivered</dt>
                        <dd class="col-sm-7">{{ optional($assessment->courtCase->judgment_delivered_date)->format('j M Y') ?? 'N/A' }}</dd>
                        <dt class="col-sm-5">Judgment studied</dt>
                        <dd class="col-sm-7">{{ optional($assessment->judgment_reviewed_date)->format('j M Y') ?? '—' }}</dd>
                        <dt class="col-sm-5">Transcript</dt>
                        <dd class="col-sm-7">{{ AppealAssessment::TRANSCRIPT_STATUSES[$assessment->transcript_status] ?? '—' }}</dd>
                        <dt class="col-sm-5">Documents</dt>
                        <dd class="col-sm-7">
                            @php $anyDoc = false; @endphp
                            @foreach (['judgment' => 'Judgment', 'transcript' => 'Transcript'] as $doc => $docLabel)
                                @php [$pathCol, $nameCol] = AppealAssessment::DOCUMENTS[$doc]; @endphp
                                @if ($assessment->$pathCol)
                                    @php $anyDoc = true; @endphp
                                    <div><a href="{{ route('crime.appeal-assessments.document', [$assessment->id, $doc]) }}"><i class="fas fa-file-download me-1"></i>{{ $docLabel }}</a> <span class="text-muted small">{{ $assessment->$nameCol }}</span></div>
                                @endif
                            @endforeach
                            @unless ($anyDoc) — @endunless
                        </dd>
                        <dt class="col-sm-5">Notes</dt>
                        <dd class="col-sm-7 mb-0" style="white-space: pre-line;">{{ $assessment->assessment_notes ?: '—' }}</dd>
                    </dl>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header">Review &amp; confirmation</div>
                <div class="card-body">
                    <h6 class="fw-semibold mb-1">DPP</h6>
                    @if ($assessment->hod_decision)
                        <p class="mb-1">{{ $assessment->hod_decision === 'agreed' ? ($assessment->isAgAdvice() ? 'Passed to the lawyer' : 'Agreed') : 'Returned' }} by {{ $assessment->hod->name ?? 'N/A' }} on {{ $assessment->hod_decided_at?->timezone('Pacific/Tarawa')->format('j M Y') }}</p>
                        @if ($assessment->hod_comments)<p class="text-muted small mb-3" style="white-space: pre-line;">{{ $assessment->hod_comments }}</p>@endif
                    @else
                        <p class="text-muted mb-3">Not yet reviewed.</p>
                    @endif

                    <h6 class="fw-semibold mb-1 mt-3">Attorney General</h6>
                    @if ($assessment->ag_decision)
                        <p class="mb-1">{{ ['confirmed' => 'Confirmed', 'advised' => 'Advised an appeal'][$assessment->ag_decision] ?? 'Returned' }} by {{ $assessment->ag->name ?? 'N/A' }} on {{ $assessment->ag_decided_at?->timezone('Pacific/Tarawa')->format('j M Y') }}</p>
                        @if ($assessment->ag_comments)<p class="text-muted small mb-0" style="white-space: pre-line;">{{ $assessment->ag_comments }}</p>@endif
                    @else
                        <p class="text-muted mb-0">Not yet confirmed.</p>
                    @endif

                    @if ($canDppPass)
                        <hr>
                        <form method="POST" action="{{ route('crime.appeal-assessments.dpp-pass', $assessment->id) }}">
                            @csrf
                            <p class="small mb-2">The AG has advised an appeal. Pass the file to {{ $assessment->lawyer->name ?? 'the assigned lawyer' }} to lodge it.</p>
                            <label for="dpp_pass_comments" class="form-label">DPP comments (optional)</label>
                            <textarea name="comments" id="dpp_pass_comments" class="form-control mb-3" rows="2">{{ old('comments') }}</textarea>
                            <button type="submit" class="btn btn-success"><i class="fas fa-share me-1"></i>Pass to lawyer</button>
                        </form>
                    @endif

                </div>
            </div>
        </div>
    </div>

    @if ($assessment->has_grounds)
        <div class="card mt-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Grounds of appeal ({{ $assessment->grounds->count() }})</span>
                @if ($canRecordOutcome)
                    <a href="{{ route('crime.appeal-assessments.outcome.edit', $assessment->id) }}" class="btn btn-sm btn-primary">
                        <i class="fas fa-gavel me-1"></i>{{ $assessment->grounds->contains(fn ($g) => ! $g->court_finding) ? 'Record the court\'s findings' : 'Change the findings' }}
                    </a>
                @endif
            </div>
            <div class="card-body">
                @if ($appealResult)
                    <div class="alert alert-light border mb-4 fw-semibold">{{ $appealResult }}</div>
                @elseif (! $assessment->appeal_outcome)
                    <p class="text-muted">The lawyer records the result on the appeal once the court has decided. The court's finding on each ground is added here after that.</p>
                @endif
                @php $unlikely = $assessment->unlikelyFinding(); @endphp
                @if ($unlikely && $assessment->grounds->isNotEmpty() && $assessment->grounds->every(fn ($g) => $g->court_finding === $unlikely[0]))
                    <div class="alert alert-warning"><i class="fas fa-exclamation-triangle me-1"></i>{{ $unlikely[1] }} If not, correct the findings or the result of the appeal.</div>
                @endif
                @if ($assessment->appeal_outcome && ! $appealResult)
                    <div class="alert alert-light border mb-4">
                        <div class="fw-semibold">{{ AppealAssessment::OUTCOMES[$assessment->appeal_outcome] ?? $assessment->appeal_outcome }}
                            <span class="text-muted fw-normal">&middot; {{ optional($assessment->appeal_outcome_date)->format('j M Y') }}</span></div>
                        @if ($assessment->appeal_outcome_notes)<div class="mt-1" style="white-space: pre-line;">{{ $assessment->appeal_outcome_notes }}</div>@endif
                    </div>
                @endif

                @foreach ($assessment->grounds as $ground)
                    <div class="ground-item ps-3 mb-3">
                        <div class="d-flex justify-content-between gap-2">
                            <div><span class="fw-semibold">Ground {{ $loop->iteration }}.</span> <span style="white-space: pre-line;">{{ $ground->ground }}</span></div>
                            @if ($ground->court_finding)
                                <span class="badge bg-light text-dark border align-self-start">{{ $ground->court_finding_label }}: {{ \App\Models\OAG\Crime\AppealAssessmentGround::FINDING_MEANINGS[$ground->court_finding] ?? '' }}</span>
                            @endif
                        </div>
                        @if ($ground->court_principles)
                            <div class="small text-muted mt-1"><strong>What the court said:</strong> <span style="white-space: pre-line;">{{ $ground->court_principles }}</span></div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    @endif

    <div class="mt-4">
        <a href="{{ route('crime.court-cases.show', $assessment->court_case_id) }}" class="btn btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i>Back to court case</a>
    </div>
</div>
@endsection
