@extends('layouts.app')

{{-- Everything recorded on one case, in the order the procedure runs:
     case review -> submissions to the DPP/AG -> court -> appeal -> Court of Appeal. --}}
@php
    use App\Models\OAG\Crime\AgReview;
    use Carbon\Carbon;

    $date = fn ($value) => $value ? Carbon::parse($value)->format('j M Y') : null;
    $words = fn ($value) => $value ? ucfirst(str_replace('_', ' ', $value)) : null;

    $outcomeBadge = fn ($value) => match (strtolower((string) $value)) {
        'won', 'convicted', 'guilty', 'allowed', 'upheld' => 'bg-success',
        'lost', 'acquitted', 'not_guilty', 'dismissed' => 'bg-danger',
        '' => 'bg-light text-muted border',
        default => 'bg-secondary',
    };
    $stageBadge = [
        AgReview::STATUS_PENDING_DPP => 'bg-info text-dark',
        AgReview::STATUS_RETURNED_BY_AG => 'bg-danger',
        AgReview::STATUS_PENDING_AG => 'bg-warning text-dark',
        AgReview::STATUS_RETURNED => 'bg-secondary',
        AgReview::STATUS_APPROVED => 'bg-success',
        AgReview::STATUS_INVESTIGATED => 'bg-secondary',
    ];

    $sections = [
        ['id' => 'reviews', 'label' => 'Case Review', 'icon' => 'fa-clipboard-check', 'count' => $caseReviews->count()],
        ['id' => 'submissions', 'label' => 'DPP / AG', 'icon' => 'fa-stamp', 'count' => $submissions->count()],
        ['id' => 'court', 'label' => 'Court', 'icon' => 'fa-gavel', 'count' => $courtCases->count()],
        ['id' => 'appeals', 'label' => 'Appeal', 'icon' => 'fa-balance-scale', 'count' => $appealDetails->count()],
        ['id' => 'coa', 'label' => 'Court of Appeal', 'icon' => 'fa-landmark', 'count' => $courtOfAppeals->count()],
    ];
    $accused = $case->accused->map(fn ($a) => trim($a->first_name.' '.$a->last_name))->filter()->implode(', ');
@endphp

@push('styles')
<style>
    .rr-page { max-width: 1080px; }
    .rr-head { background: #fff; border: 1px solid #e3e7ef; border-radius: 12px; padding: 1.25rem 1.5rem; }
    .rr-meta { display: flex; flex-wrap: wrap; gap: .35rem 1.5rem; color: #5d6779; font-size: .9rem; }
    .rr-meta i { color: #8a93a3; width: 1rem; }

    .rr-steps { display: flex; gap: .5rem; flex-wrap: wrap; }
    .rr-step { flex: 1 1 150px; display: flex; align-items: center; gap: .6rem; padding: .7rem .9rem; border-radius: 10px;
        border: 1px solid #e3e7ef; background: #fff; color: #5d6779; text-decoration: none; }
    .rr-step:hover { border-color: #0a2463; color: #0a2463; }
    .rr-step .ico { width: 2rem; height: 2rem; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center;
        background: #eef1f6; color: #8a93a3; flex-shrink: 0; }
    .rr-step.has .ico { background: #0a2463; color: #fff; }
    .rr-step .lbl { font-size: .82rem; line-height: 1.15; }
    .rr-step .num { font-weight: 700; font-size: 1.05rem; color: #1c2434; }
    .rr-step:not(.has) .num { color: #b6bdc9; }

    .rr-card { border: 1px solid #e3e7ef; border-radius: 12px; overflow: hidden; scroll-margin-top: 1rem; }
    .rr-card > .card-header { background: #fff; border-bottom: 1px solid #eef1f6; display: flex; align-items: center; gap: .6rem; padding: .85rem 1.25rem; }
    .rr-card > .card-header h2 { font-size: 1.05rem; margin: 0; color: #0a2463; }
    .rr-card > .card-header .count { margin-left: auto; color: #8a93a3; font-size: .85rem; }
    .rr-item { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)) auto; gap: .5rem 1.25rem; align-items: center;
        padding: .9rem 1.25rem; border-top: 1px solid #f0f2f6; }
    .rr-item:first-child { border-top: 0; }
    .rr-item:hover { background: #fafbfd; }
    .rr-label { color: #8a93a3; font-size: .7rem; text-transform: uppercase; letter-spacing: .04em; }
    .rr-value { color: #1c2434; }
    .rr-value.muted { color: #b6bdc9; }
    .rr-actions { display: flex; gap: .4rem; justify-content: flex-end; }
    .rr-empty { padding: 1.1rem 1.25rem; color: #8a93a3; display: flex; align-items: center; gap: .6rem; }
    @media (max-width: 575.98px) {
        .rr-item { grid-template-columns: 1fr 1fr; }
        .rr-actions { grid-column: 1 / -1; justify-content: flex-start; }
    }
    @media print {
        .rr-noprint, nav[aria-label=breadcrumb], .navbar, footer { display: none !important; }
        .rr-card { break-inside: avoid; }
    }
</style>
@endpush

@section('content')
<div class="container rr-page my-4">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    {{-- Case header --}}
    <div class="rr-head mb-3">
        <div class="d-flex flex-wrap align-items-start gap-3">
            <div class="me-auto">
                <div class="text-muted small mb-1">Related records &middot; Case #{{ $case->id }}@if ($case->case_file_number) &middot; {{ $case->case_file_number }}@endif</div>
                <h1 class="h3 mb-2">{{ $case->case_name }}</h1>
                <div class="rr-meta">
                    <span><i class="fas fa-user-tie"></i> {{ $case->lawyer->name ?? 'Unassigned' }}</span>
                    @if ($case->island)<span><i class="fas fa-map-marker-alt"></i> {{ $case->island->island_name }}</span>@endif
                    @if ($accused)<span><i class="fas fa-user"></i> {{ $accused }}</span>@endif
                    @if ($case->date_file_received)<span><i class="fas fa-inbox"></i> Received {{ $date($case->date_file_received) }}</span>@endif
                    <span><i class="fas fa-flag"></i> {{ $words($case->status) }}</span>
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2 rr-noprint">
                <a href="{{ route('crime.criminalCase.show', $case->id) }}" class="btn btn-outline-primary btn-sm"><i class="fas fa-folder-open me-1"></i> Case details</a>
                <a href="{{ route('crime.caseTimeline', $case->id) }}" class="btn btn-outline-primary btn-sm"><i class="fas fa-stream me-1"></i> Timeline</a>
                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()"><i class="fas fa-print me-1"></i> Print</button>
            </div>
        </div>
    </div>

    {{-- Where the case has got to: a count per stage, each jumping to its section --}}
    <div class="rr-steps mb-4 rr-noprint">
        @foreach ($sections as $s)
            <a href="#{{ $s['id'] }}" class="rr-step {{ $s['count'] ? 'has' : '' }}">
                <span class="ico"><i class="fas {{ $s['icon'] }}"></i></span>
                <span><span class="num d-block">{{ $s['count'] }}</span><span class="lbl">{{ $s['label'] }}</span></span>
            </a>
        @endforeach
    </div>

    {{-- 1. Case review --}}
    <div class="card rr-card mb-3" id="reviews">
        <div class="card-header"><i class="fas fa-clipboard-check text-primary"></i><h2>Case Review</h2><span class="count">{{ $caseReviews->count() }}</span></div>
        @forelse ($caseReviews as $review)
            <div class="rr-item">
                <div><div class="rr-label">Reviewed</div><div class="rr-value">{{ $date($review->review_date) ?? '—' }}</div></div>
                <div><div class="rr-label">Evidence</div><div class="rr-value">{{ $review->evidence_status ? \App\Models\OAG\Crime\CaseReview::findingLabel($review->evidence_status) : '—' }}</div></div>
                <div><div class="rr-label">Reviewed by</div><div class="rr-value">{{ $review->created_by_name ?: '—' }}</div></div>
                <div><div class="rr-label">Offences</div><div class="rr-value">{{ $review->offence_names ?: '—' }}</div></div>
                @if ($review->date_file_closed)
                    <div><div class="rr-label">Closed</div><div class="rr-value">{{ $date($review->date_file_closed) }}</div></div>
                @endif
                <div class="rr-actions rr-noprint">
                    <a href="{{ route('crime.CaseReview.show', $review->id) }}" class="btn btn-light btn-sm border">View</a>
                    @if (auth()->user()->hasRole('user'))
                        <a href="{{ route('crime.CaseReview.edit', $review->id) }}" class="btn btn-outline-primary btn-sm"><i class="fas fa-edit me-1"></i>Edit</a>
                    @endif
                </div>
            </div>
        @empty
            <div class="rr-empty"><i class="far fa-clipboard"></i> No case review yet.</div>
        @endforelse
    </div>

    {{-- 2. Submissions to the DPP and AG --}}
    <div class="card rr-card mb-3" id="submissions">
        <div class="card-header"><i class="fas fa-stamp text-primary"></i><h2>Submissions to the DPP / AG</h2><span class="count">{{ $submissions->count() }}</span></div>
        @forelse ($submissions as $i => $sub)
            @php $stage = $sub->stage(); @endphp
            <div class="rr-item">
                <div><div class="rr-label">Round</div><div class="rr-value">{{ $submissions->count() - $i }}@if ($i === 0 && $submissions->count() > 1) <span class="text-muted small">(latest)</span>@endif</div></div>
                <div><div class="rr-label">Submitted</div><div class="rr-value">{{ $date($sub->submitted_at) ?? '—' }}</div></div>
                <div><div class="rr-label">Recommendation</div><div class="rr-value">{{ $sub->recommendationLabel() }}</div></div>
                <div>
                    <div class="rr-label">Status</div>
                    <span class="badge {{ $stageBadge[$stage] ?? 'bg-secondary' }}">{{ $sub->stageLabel() }}</span>
                    @if ($sub->isSigned())
                        <span class="badge bg-light text-success border ms-1" title="Signed by {{ $sub->signedBy?->name }}"><i class="fas fa-signature"></i> Signed</span>
                    @endif
                </div>
                <div><div class="rr-label">Documents</div><div class="rr-value">{{ $sub->documents_count ?: 'None' }}</div></div>
                <div class="rr-actions rr-noprint">
                    <a href="{{ route('crime.ag-reviews.show', $sub->id) }}" class="btn btn-outline-primary btn-sm"><i class="fas fa-eye me-1"></i>Open</a>
                </div>
            </div>
        @empty
            <div class="rr-empty"><i class="far fa-paper-plane"></i> Not submitted to the DPP yet.</div>
        @endforelse
    </div>

    {{-- 3. Court --}}
    <div class="card rr-card mb-3" id="court">
        <div class="card-header"><i class="fas fa-gavel text-primary"></i><h2>Court</h2><span class="count">{{ $courtCases->count() }}</span></div>
        @forelse ($courtCases as $courtCase)
            <div class="rr-item">
                <div><div class="rr-label">Case no.</div><div class="rr-value">{{ $courtCase->high_court_case_number ?: '—' }}</div></div>
                <div><div class="rr-label">Charge filed</div><div class="rr-value">{{ $date($courtCase->charge_file_dated) ?? '—' }}</div></div>
                <div><div class="rr-label">Verdict</div><div class="rr-value {{ $courtCase->verdict ? '' : 'muted' }}">{{ $words($courtCase->verdict) ?? 'Pending' }}</div></div>
                <div>
                    <div class="rr-label">Outcome</div>
                    <span class="badge {{ $outcomeBadge($courtCase->court_outcome) }}">{{ $words($courtCase->court_outcome) ?? 'Pending' }}</span>
                </div>
                <div><div class="rr-label">Judgment</div><div class="rr-value {{ $courtCase->judgment_delivered_date ? '' : 'muted' }}">{{ $date($courtCase->judgment_delivered_date) ?? 'Not yet' }}</div></div>
                <div class="rr-actions rr-noprint">
                    <a href="{{ route('crime.court-cases.show', $courtCase->id) }}" class="btn btn-light btn-sm border">View</a>
                    <a href="{{ route('crime.court-cases.edit', $courtCase->id) }}" class="btn btn-outline-primary btn-sm"><i class="fas fa-edit me-1"></i>Edit</a>
                </div>
            </div>
        @empty
            <div class="rr-empty"><i class="fas fa-gavel"></i> No court case recorded yet.</div>
        @endforelse
    </div>

    {{-- 4. Appeal --}}
    <div class="card rr-card mb-3" id="appeals">
        <div class="card-header"><i class="fas fa-balance-scale text-primary"></i><h2>Appeal</h2><span class="count">{{ $appealDetails->count() }}</span></div>
        @forelse ($appealDetails as $appeal)
            <div class="rr-item">
                <div><div class="rr-label">Appeal no.</div><div class="rr-value">{{ $appeal->appeal_case_number ?: '—' }}</div></div>
                <div><div class="rr-label">Filed</div><div class="rr-value">{{ $date($appeal->appeal_filing_date) ?? '—' }}</div></div>
                <div><div class="rr-label">Verdict</div><div class="rr-value {{ $appeal->verdict ? '' : 'muted' }}">{{ $words($appeal->verdict) ?? 'Pending' }}</div></div>
                <div>
                    <div class="rr-label">Outcome</div>
                    <span class="badge {{ $outcomeBadge($appeal->court_outcome) }}">{{ $words($appeal->court_outcome) ?? 'Pending' }}</span>
                </div>
                <div><div class="rr-label">Judgment</div><div class="rr-value {{ $appeal->judgment_delivered_date ? '' : 'muted' }}">{{ $date($appeal->judgment_delivered_date) ?? 'Not yet' }}</div></div>
                <div class="rr-actions rr-noprint">
                    <a href="{{ route('crime.appeal.show', $appeal->id) }}" class="btn btn-light btn-sm border">View</a>
                    <a href="{{ route('crime.appeal.edit', $appeal->id) }}" class="btn btn-outline-primary btn-sm"><i class="fas fa-edit me-1"></i>Edit</a>
                </div>
            </div>
        @empty
            <div class="rr-empty"><i class="fas fa-balance-scale"></i> No appeal.</div>
        @endforelse
    </div>

    {{-- 5. Court of Appeal --}}
    <div class="card rr-card mb-4" id="coa">
        <div class="card-header"><i class="fas fa-landmark text-primary"></i><h2>Court of Appeal</h2><span class="count">{{ $courtOfAppeals->count() }}</span></div>
        @forelse ($courtOfAppeals as $coa)
            <div class="rr-item">
                <div><div class="rr-label">Appeal no.</div><div class="rr-value">{{ $coa->appeal_case_number ?: '—' }}</div></div>
                <div><div class="rr-label">Filed</div><div class="rr-value">{{ $date($coa->appeal_filing_date) ?? '—' }}</div></div>
                <div>
                    <div class="rr-label">Outcome</div>
                    <span class="badge {{ $outcomeBadge($coa->court_outcome) }}">{{ $words($coa->court_outcome) ?? 'Pending' }}</span>
                </div>
                <div><div class="rr-label">Judgment</div><div class="rr-value {{ $coa->judgment_delivered_date ? '' : 'muted' }}">{{ $date($coa->judgment_delivered_date) ?? 'Not yet' }}</div></div>
                <div class="rr-actions rr-noprint">
                    @if (!empty($coa->id))
                        <a href="{{ route('crime.courtOfAppeal.show', $coa->id) }}" class="btn btn-light btn-sm border">View</a>
                    @endif
                </div>
            </div>
        @empty
            <div class="rr-empty"><i class="fas fa-landmark"></i> No Court of Appeal case.</div>
        @endforelse
    </div>

    <a href="{{ route('crime.criminalCase.index') }}" class="btn btn-outline-secondary rr-noprint">
        <i class="fas fa-arrow-left me-1"></i> Back to all cases
    </a>
</div>
@endsection
