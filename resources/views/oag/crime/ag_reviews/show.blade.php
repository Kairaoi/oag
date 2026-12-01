@extends('layouts.app')

@php
    use App\Models\OAG\Crime\AgReview;

    $stage = $agReview->stage();
    $case = $agReview->case;
    $stageColors = [
        AgReview::STATUS_PENDING_DPP => 'bg-info',
        AgReview::STATUS_PENDING_AG => 'bg-warning text-dark',
        AgReview::STATUS_RETURNED_BY_AG => 'bg-danger',
        AgReview::STATUS_RETURNED => 'bg-secondary',
        AgReview::STATUS_APPROVED => 'bg-success',
    ];

    // Progress through the procedure (steps 5-12): done / current / upcoming.
    $afterApproval = $agReview->isProsecution() ? 'Registry files the charge' : 'Registry returns file to Police';
    $steps = [
        ['label' => 'Lawyer submits', 'state' => 'done'],
        ['label' => 'DPP review', 'state' => match ($stage) {
            AgReview::STATUS_PENDING_DPP, AgReview::STATUS_RETURNED_BY_AG => 'current',
            AgReview::STATUS_RETURNED => $agReview->forwarded_to_ag_at ? 'done' : 'returned',
            default => 'done',
        }],
        ['label' => 'AG decision', 'state' => match ($stage) {
            AgReview::STATUS_PENDING_AG => 'current',
            AgReview::STATUS_APPROVED => 'done',
            AgReview::STATUS_RETURNED_BY_AG => 'returned',
            AgReview::STATUS_RETURNED => $agReview->ag_decision === 'rejected' ? 'returned' : 'upcoming',
            default => 'upcoming',
        }],
        ['label' => $afterApproval, 'state' => $stage === AgReview::STATUS_APPROVED ? 'current' : 'upcoming'],
    ];

    $waitingOn = match ($stage) {
        AgReview::STATUS_PENDING_DPP => 'Waiting for the DPP to review the brief and charge.',
        AgReview::STATUS_RETURNED_BY_AG => 'The AG returned it with comments; waiting for the DPP to pass it back to the lawyer.',
        AgReview::STATUS_PENDING_AG => 'Waiting for the AG\'s decision.',
        AgReview::STATUS_RETURNED => 'Returned to the lawyer for revision. The lawyer resubmits as a new round.',
        AgReview::STATUS_APPROVED => $agReview->isProsecution()
            ? 'Approved. The Registry files the signed charge in court.'
            : 'Approved. The Registry returns the file to the Police and records it.',
        default => '',
    };

    $fileIcon = fn ($name) => match (strtolower(pathinfo($name, PATHINFO_EXTENSION))) {
        'pdf' => 'fa-file-pdf text-danger',
        'doc', 'docx' => 'fa-file-word text-primary',
        'jpg', 'jpeg', 'png' => 'fa-file-image text-success',
        default => 'fa-file text-secondary',
    };
@endphp

@push('styles')
<style>
    .sub-steps { display: flex; list-style: none; padding: 0; margin: 0; }
    .sub-steps li { flex: 1; position: relative; text-align: center; padding-top: 2rem; font-size: .82rem; color: #5d6779; }
    .sub-steps li::before { content: ''; position: absolute; top: .7rem; left: 0; right: 0; height: 3px; background: #e3e7ef; }
    .sub-steps li:first-child::before { left: 50%; }
    .sub-steps li:last-child::before { right: 50%; }
    .sub-steps .dot { position: absolute; top: .2rem; left: 50%; transform: translateX(-50%); width: 1.15rem; height: 1.15rem; border-radius: 50%; background: #fff; border: 3px solid #c3ccdf; z-index: 1; }
    .sub-steps li.done .dot { background: #198754; border-color: #198754; }
    .sub-steps li.done::before { background: #198754; }
    .sub-steps li.current .dot { border-color: #0a2463; box-shadow: 0 0 0 4px rgba(10, 36, 99, .15); }
    .sub-steps li.current { color: #0a2463; font-weight: 600; }
    .sub-steps li.returned .dot { background: #dc3545; border-color: #dc3545; }
    .detail-label { color: #8a93a3; font-size: .75rem; text-transform: uppercase; letter-spacing: .03em; }
    .detail-value { color: #1c2434; }
    .recommendation-callout { border-left: 4px solid #0a2463; background: #f4f6fa; border-radius: .5rem; padding: .85rem 1rem; }
    .doc-link { display: flex; align-items: center; gap: .6rem; padding: .55rem .75rem; border: 1px solid #e3e7ef; border-radius: .5rem; text-decoration: none; color: #1c2434; }
    .doc-link:hover { background: #f8f9fc; border-color: #c3ccdf; }
    .doc-link i { font-size: 1.15rem; }
    .action-panel { position: sticky; top: 1rem; }
    .note-block { white-space: pre-line; background: #f8f9fc; border-radius: .5rem; padding: .6rem .8rem; font-size: .9rem; }
</style>
@endpush

@section('content')
<div class="container">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <!-- Header -->
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
        <div>
            <div class="text-muted small mb-1">Submission Details</div>
            <h1 class="h3 mb-1">{{ $case->case_name ?? 'Case' }}</h1>
            <div class="text-muted">
                File {{ $case->case_file_number ?? '—' }} &middot; Lawyer {{ $case->lawyer->name ?? '—' }}
                &middot; submitted {{ \Carbon\Carbon::parse($agReview->submitted_at)->format('j M Y') }}
            </div>
        </div>
        <span class="badge fs-6 {{ $stageColors[$stage] ?? 'bg-secondary' }}">{{ $agReview->stageLabel() }}</span>
    </div>

    <!-- Progress -->
    <div class="card mb-4">
        <div class="card-body py-3">
            <ol class="sub-steps">
                @foreach ($steps as $step)
                    <li class="{{ $step['state'] }}"><span class="dot"></span>{{ $step['label'] }}</li>
                @endforeach
            </ol>
        </div>
    </div>

    <div class="row g-4">
        <!-- Main column -->
        <div class="col-lg-8">
            <!-- The submission -->
            <div class="card mb-4">
                <div class="card-header bg-white fw-semibold">Lawyer's submission</div>
                <div class="card-body">
                    <div class="recommendation-callout mb-3">
                        <div class="detail-label">Recommendation</div>
                        <div class="fw-semibold">{{ $agReview->recommendationLabel() }}</div>
                    </div>

                    <div class="detail-label mb-1">Brief</div>
                    <div class="note-block mb-4">{{ $agReview->submission_notes ?: 'None provided' }}</div>

                    <div class="detail-label mb-2">Documents</div>
                    @php $docs = $agReview->documents; @endphp
                    @if ($docs->isEmpty())
                        <p class="text-muted mb-0">None attached (paper file).</p>
                    @else
                        @foreach (AgReview::DOCUMENTS as $type => $label)
                            @php $ofType = $docs->where('type', $type); @endphp
                            @if ($ofType->isNotEmpty())
                                <div class="small fw-semibold text-muted mb-2">{{ $label }}</div>
                                <div class="row g-2 mb-3">
                                    @foreach ($ofType as $doc)
                                        <div class="col-md-6">
                                            <a class="doc-link" href="{{ route('crime.ag-reviews.download', [$agReview->id, $doc->id]) }}">
                                                <i class="fas {{ $fileIcon($doc->original_name) }}"></i>
                                                <span class="text-truncate">{{ $doc->original_name }}</span>
                                                <i class="fas fa-download ms-auto text-muted small"></i>
                                            </a>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        @endforeach
                    @endif
                </div>
            </div>

            <!-- DPP and AG notes on this round -->
            @if ($agReview->dpp_comments || $agReview->ag_decision !== 'pending')
                <div class="card mb-4">
                    <div class="card-header bg-white fw-semibold">Review notes</div>
                    <div class="card-body">
                        @if ($agReview->dpp_decided_at || $agReview->dpp_comments)
                            <div class="mb-3">
                                <div class="detail-label">DPP — {{ $agReview->dpp->name ?? '' }}
                                    @if ($agReview->forwarded_to_ag_at) &middot; forwarded to the AG {{ $agReview->forwarded_to_ag_at->format('j M Y') }}
                                    @elseif ($agReview->dpp_decided_at) &middot; {{ $agReview->dpp_decided_at->format('j M Y') }} @endif
                                </div>
                                @if ($agReview->dpp_comments)<div class="note-block mt-1">{{ $agReview->dpp_comments }}</div>@endif
                            </div>
                        @endif
                        @if ($agReview->ag_decision !== 'pending')
                            <div>
                                <div class="detail-label">
                                    AG — {{ $agReview->ag_decision === 'approved' ? 'Approved' : 'Returned to the DPP' }}
                                    @if ($agReview->decision_date) &middot; {{ \Carbon\Carbon::parse($agReview->decision_date)->format('j M Y') }} @endif
                                    @if ($agReview->charge_signed_at) &middot; charge signed @endif
                                </div>
                                @if ($agReview->ag_comments)<div class="note-block mt-1">{{ $agReview->ag_comments }}</div>@endif
                            </div>
                        @endif
                    </div>
                </div>
            @endif

            <!-- Case and evidence -->
            <div class="card mb-4">
                <div class="card-header bg-white fw-semibold">Case and evidence</div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-sm-6"><div class="detail-label">Island</div><div class="detail-value">{{ $case->island->island_name ?? '—' }}</div></div>
                        <div class="col-sm-6"><div class="detail-label">Assigned lawyer</div><div class="detail-value">{{ $case->lawyer->name ?? '—' }}</div></div>
                        <div class="col-sm-6"><div class="detail-label">Accused</div><div class="detail-value">{{ $case->accused->map(fn ($a) => "{$a->first_name} {$a->last_name}")->implode(', ') ?: 'None recorded' }}</div></div>
                        <div class="col-sm-6"><div class="detail-label">Victims</div><div class="detail-value">{{ $case->victims->map(fn ($v) => "{$v->first_name} {$v->last_name}")->implode(', ') ?: 'None recorded' }}</div></div>
                        @if ($caseReview)
                            <div class="col-sm-6"><div class="detail-label">Evidence finding</div><div class="detail-value">{{ ucfirst(str_replace('_', ' ', $caseReview->evidence_status)) }}</div></div>
                            <div class="col-sm-6"><div class="detail-label">Review date</div><div class="detail-value">{{ $caseReview->review_date ? \Carbon\Carbon::parse($caseReview->review_date)->format('j M Y') : '—' }}</div></div>
                            <div class="col-sm-6"><div class="detail-label">Offences charged</div><div class="detail-value">{{ $caseReview->offence_names ?: '—' }}</div></div>
                            <div class="col-sm-6"><div class="detail-label">Offence category</div><div class="detail-value">{{ $caseReview->category_names ?: '—' }}</div></div>
                            <div class="col-12"><div class="detail-label">Offence particulars</div><div class="detail-value">{{ $caseReview->offence_particulars ?: '—' }}</div></div>
                        @else
                            <div class="col-12 text-muted">No case review found for this case.</div>
                        @endif
                    </div>
                </div>
            </div>

            <!-- Earlier rounds -->
            @if ($priorSubmissions->isNotEmpty())
                <div class="card mb-4">
                    <div class="card-header bg-white fw-semibold">Previous rounds ({{ $priorSubmissions->count() }})</div>
                    <ul class="list-group list-group-flush">
                        @foreach ($priorSubmissions as $prior)
                            <li class="list-group-item">
                                <div class="d-flex justify-content-between flex-wrap gap-2">
                                    <a href="{{ route('crime.ag-reviews.show', $prior->id) }}">{{ \Carbon\Carbon::parse($prior->submitted_at)->format('j M Y') }}</a>
                                    <span class="badge {{ $stageColors[$prior->stage()] ?? 'bg-secondary' }}">{{ $prior->stageLabel() }}</span>
                                </div>
                                @if ($prior->dpp_comments)<div class="small mt-1"><strong>DPP:</strong> {{ $prior->dpp_comments }}</div>@endif
                                @if ($prior->ag_comments)<div class="small mt-1"><strong>AG:</strong> {{ $prior->ag_comments }}</div>@endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>

        <!-- Action panel -->
        <div class="col-lg-4">
            <div class="action-panel">
                @if ($agReview->canDppAct(auth()->user()))
                    @php $fromAg = $stage === AgReview::STATUS_RETURNED_BY_AG; @endphp
                    <div class="card border-primary mb-3">
                        <div class="card-header bg-primary text-white fw-semibold">DPP Review</div>
                        <div class="card-body">
                            <p class="small text-muted">
                                @if ($fromAg)
                                    The AG returned this file with comments. Send it back to {{ $case->lawyer->name ?? 'the assigned lawyer' }} to work on them.
                                @else
                                    Forward the file to the AG once the brief and charge are final, or return it to {{ $case->lawyer->name ?? 'the assigned lawyer' }} with what to work on.
                                @endif
                            </p>
                            <form method="POST" action="{{ route('crime.ag-reviews.dpp-decision', $agReview->id) }}">
                                @csrf
                                <label for="dpp_comments" class="form-label small fw-semibold">
                                    Comments {{ $fromAg ? '(optional, added to the AG\'s)' : '(required when returning)' }}
                                </label>
                                <textarea name="dpp_comments" id="dpp_comments" rows="4" class="form-control mb-3 @error('dpp_comments') is-invalid @enderror">{{ old('dpp_comments') }}</textarea>
                                @error('dpp_comments')
                                    <div class="invalid-feedback d-block mb-2">{{ $message }}</div>
                                @enderror
                                <div class="d-grid gap-2">
                                    @unless ($fromAg)
                                        <button type="submit" name="action" value="forward" class="btn btn-primary">
                                            <i class="fas fa-share me-1"></i> Forward to AG
                                        </button>
                                    @endunless
                                    <button type="submit" name="action" value="return" class="btn btn-outline-danger">
                                        <i class="fas fa-undo me-1"></i> Return to lawyer
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                @elseif ($agReview->canRecordDecision(auth()->user()))
                    <div class="card border-warning mb-3">
                        <div class="card-header bg-warning fw-semibold">Your decision</div>
                        <div class="card-body">
                            <p class="small text-muted">Approve the file{{ $agReview->isProsecution() ? ' and sign the charge' : '' }}, or return it to the DPP with comments.</p>
                            <a href="{{ route('crime.ag-reviews.edit', $agReview->id) }}" class="btn btn-warning w-100">
                                <i class="fas fa-stamp me-1"></i> Record Decision
                            </a>
                        </div>
                    </div>
                @else
                    <div class="card mb-3">
                        <div class="card-header bg-white fw-semibold">Where it is</div>
                        <div class="card-body">
                            <p class="mb-0">{{ $waitingOn }}</p>
                        </div>
                    </div>
                @endif

                <div class="d-grid gap-2">
                    <a href="{{ route('crime.criminalCase.show', $agReview->case_id) }}" class="btn btn-outline-primary">
                        <i class="fas fa-folder-open me-1"></i> View case
                    </a>
                    <a href="{{ route('crime.ag-reviews.index') }}" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left me-1"></i> Back to Submissions
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
