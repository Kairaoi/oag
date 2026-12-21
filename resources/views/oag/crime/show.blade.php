@extends('layouts.app')

@php
    use App\Support\CrimeWorkflow;

    $case = $criminalCase;
    $stages = collect(CrimeWorkflow::STAGES)->except('rejected');
    $stageKeys = $stages->keys()->all();
    $currentIndex = array_search($stage, $stageKeys, true);
    $stageInfo = CrimeWorkflow::STAGES[$stage] ?? null;
    $canSeeRecords = auth()->user()->hasAnyRole(['user', 'dpp', 'super_admin']) || auth()->user()->can('Review:Case');
    $date = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('j M Y') : '—';
    $person = fn ($p) => trim(($p->first_name ?? '') . ' ' . ($p->last_name ?? ''));
    // Gender · born <date> · age at the incident (fixed when recorded) · island
    $ageWhen = $case->date_of_incident ? 'at the incident' : 'when the file was received';
    $personFacts = fn ($p) => collect([
        $p->gender ?? null,
        $p->date_of_birth ? 'born ' . \Carbon\Carbon::parse($p->date_of_birth)->format('j M Y') : null,
        ($p->age ?? '') !== '' && $p->age !== null ? $p->age . ' ' . $ageWhen : null,
        $p->island->island_name ?? null,
    ])->filter()->implode(' · ');

    // After judgment the stage alone doesn't say who acts next (procedure
    // 15-16): work it out, with the action for the person who has it.
    $user = auth()->user();
    $who = $stageInfo['who'] ?? null;
    $nextNote = null;
    $nextAction = null; // [label, url, icon]
    $lost = in_array($row->latest_verdict ?? null, ['not_guilty', 'dismissed'], true);
    $judgedId = $row->latest_judged_court_case_id ?? null;
    $assessmentId = $row->latest_assessment_id ?? null;
    $assessmentStatus = $row->latest_assessment_status ?? null;
    if ($case->status === 'accepted' && $lost && $judgedId && empty($row->appeal_count) && empty($row->court_of_appeal_count)) {
        if (!$assessmentId) {
            $who = 'AG';
            $nextNote = 'The case was lost. The AG decides whether to appeal (procedure 16). If not, the DPP closes the case.';
            if ($user->can('DecideAppealGrounds:Case')) {
                $nextAction = ['Decide on an appeal', route('crime.appeal-assessments.advise', $judgedId), 'fa-balance-scale'];
            } elseif ($user->can('Close:Case') && !empty($row->can_close)) {
                $nextAction = ['Close case (no appeal)', route('crime.criminalCase.close', $case->id), 'fa-lock'];
            }
        } elseif ($assessmentStatus === 'advised_by_ag') {
            $who = 'DPP';
            $nextNote = 'The AG advised an appeal. The DPP passes the file to the lawyer to lodge it.';
            if ($user->can('Allocate:Case')) {
                $nextAction = ['Pass to lawyer', route('crime.appeal-assessments.show', $assessmentId), 'fa-share'];
            }
        } elseif (!empty($row->ag_declined_appeal)) {
            $who = 'DPP';
            $nextNote = 'The AG decided not to appeal. The DPP closes the case.';
            if ($user->can('Close:Case') && !empty($row->can_close)) {
                $nextAction = ['Close case (no appeal)', route('crime.criminalCase.close', $case->id), 'fa-lock'];
            }
        } elseif ($assessmentStatus === 'confirmed' && ($row->confirmed_grounds_count ?? 0) > 0) {
            $who = 'Lawyer';
            $inHighCourt = ($row->lodge_appeal_in ?? null) === 'high_court';
            $nextNote = 'The AG advised an appeal and the DPP passed it on. The lawyer lodges it in the ' . ($inHighCourt ? 'High Court' : 'Court of Appeal') . '.';
            if ($user->hasRole('user') && (int) $case->lawyer_id === (int) $user->id) {
                $nextAction = ['Lodge the appeal', route($inHighCourt ? 'crime.appeal.create' : 'crime.courtOfAppeal.create', $case->id), 'fa-balance-scale'];
            }
        }
    }
    if ($caseStatus === 'Appeal Decided' && !empty($row->can_close)) {
        $returns = !empty($row->can_return_after_judgment);
        $who = $returns ? 'Registrar' : 'DPP';
        $nextNote = 'The appeal is decided. ' . ($returns ? 'The Registrar returns the file to the Police.' : 'The DPP closes the case.');
        if (! $returns && $user->can('Close:Case')) {
            $nextAction = ['Close case', route('crime.criminalCase.close', $case->id), 'fa-lock'];
        }
    }
    if ($caseStatus === 'Appeal Decided' && !empty($row->findings_due_id)) {
        $who = 'Lawyer';
        $nextNote = "The appeal is decided. The lawyer records the court's findings. The DPP closes the case.";
    }
    // An appeal in court: the lawyer records its result, then the findings on the AG's grounds.
    if (! $nextAction && $case->status === 'accepted' && $user->hasRole('user') && (int) $case->lawyer_id === (int) $user->id) {
        $nextAction = match (true) {
            !empty($row->open_court_of_appeal_id) => ['Record the appeal result', route('crime.courtOfAppeal.edit', $row->open_court_of_appeal_id), 'fa-gavel'],
            !empty($row->open_appeal_id) => ['Record the appeal result', route('crime.appeal.edit', $row->open_appeal_id), 'fa-gavel'],
            !empty($row->findings_due_id) => ["Record the court's findings", route('crime.appeal-assessments.outcome.edit', $row->findings_due_id), 'fa-list-ol'],
            default => null,
        };
    }
    // A change of lawyer can come at any stage; the new one accepts first.
    if ($case->status === 'reallocated') {
        $who = null;
        $nextNote = 'Waiting for ' . ($case->lawyer->name ?? 'the lawyer') . ' to accept the case.';
        $nextAction = null;
    }
    if ($assessmentId && $canSeeRecords || ($assessmentId && $user->hasRole('ag'))) {
        $groundsLink = route('crime.appeal-assessments.show', $assessmentId);
    }
@endphp

@push('styles')
<style>
    .case-steps { display: flex; list-style: none; padding: 0; margin: 0; overflow-x: auto; }
    .case-steps li { flex: 1; min-width: 92px; position: relative; text-align: center; padding-top: 2rem; font-size: .76rem; color: #5d6779; }
    .case-steps li::before { content: ''; position: absolute; top: .7rem; left: 0; right: 0; height: 3px; background: #e3e7ef; }
    .case-steps li:first-child::before { left: 50%; }
    .case-steps li:last-child::before { right: 50%; }
    .case-steps .dot { position: absolute; top: .2rem; left: 50%; transform: translateX(-50%); width: 1.15rem; height: 1.15rem; border-radius: 50%; background: #fff; border: 3px solid #c3ccdf; z-index: 1; }
    .case-steps li.done .dot { background: #198754; border-color: #198754; }
    .case-steps li.done::before { background: #198754; }
    .case-steps li.current .dot { border-color: #0a2463; box-shadow: 0 0 0 4px rgba(10, 36, 99, .15); }
    .case-steps li.current { color: #0a2463; font-weight: 600; }
    .detail-label { color: #8a93a3; font-size: .75rem; text-transform: uppercase; letter-spacing: .03em; }
    .detail-value { color: #1c2434; }
    .person-row { display: flex; justify-content: space-between; gap: .75rem; padding: .6rem 0; border-bottom: 1px solid #eef0f4; }
    .person-row:last-child { border-bottom: 0; }
    .side-panel { position: sticky; top: 1rem; }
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
            <div class="text-muted small mb-1">Criminal Case</div>
            <h1 class="h3 mb-1">{{ $case->case_name }}</h1>
            <div class="text-muted">
                File {{ $case->case_file_number ?: '—' }} &middot; received {{ $date($case->date_file_received) }}
                &middot; {{ $case->island->island_name ?? 'island not recorded' }}
            </div>
        </div>
        <span class="badge fs-6 bg-primary">{{ $row->status_label ?? $caseStatus }}</span>
    </div>

    <!-- Progress through the procedure -->
    <div class="card mb-4">
        <div class="card-body py-3">
            @if ($stage === 'rejected')
                <div class="text-danger"><i class="fas fa-times-circle me-1"></i>
                    Rejected by the allocated lawyer{{ $case->rejection_reason ? ': ' . $case->rejection_reason : '' }}. Waiting for the DPP to choose another lawyer.
                </div>
            @else
                <ol class="case-steps">
                    @foreach ($stages as $key => $s)
                        @php $i = array_search($key, $stageKeys, true); @endphp
                        <li class="{{ $currentIndex === false ? '' : ($i < $currentIndex ? 'done' : ($i === $currentIndex ? ($key === 'closed' ? 'done' : 'current') : '')) }}">
                            <span class="dot"></span>{{ $s['label'] }}
                        </li>
                    @endforeach
                </ol>
            @endif
        </div>
    </div>

    @if ($dateWarnings = $case->dateWarnings())
        <div class="alert alert-warning">
            <strong><i class="fas fa-exclamation-triangle me-1"></i> Check the dates against the Police file.</strong>
            <ul class="mb-0 mt-1">@foreach ($dateWarnings as $warning)<li>{{ $warning }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="row g-4">
        <!-- Main column -->
        <div class="col-lg-8">
            <div class="card mb-4">
                <div class="card-header bg-white fw-semibold">Case details</div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-sm-6"><div class="detail-label">Police case file number</div><div class="detail-value">{{ $case->case_file_number ?: '—' }}</div></div>
                        <div class="col-sm-6"><div class="detail-label">Island</div><div class="detail-value">{{ $case->island->island_name ?? '—' }}</div></div>
                        <div class="col-sm-6"><div class="detail-label">Date file received</div><div class="detail-value">{{ $date($case->date_file_received) }}</div></div>
                        <div class="col-sm-6"><div class="detail-label">Date of incident</div><div class="detail-value">{{ $date($case->date_of_incident) }}</div></div>
                        <div class="col-sm-6"><div class="detail-label">Counsel</div><div class="detail-value">{{ $case->lawyer->name ?? 'Not yet allocated' }}</div></div>
                        <div class="col-sm-6">
                            <div class="detail-label">Allocated</div>
                            <div class="detail-value">
                                @if ($case->date_of_allocation)
                                    {{ $date($case->date_of_allocation) }}{{ $case->allocatedBy ? ' by ' . $case->allocatedBy->name : '' }}
                                @else
                                    —
                                @endif
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="detail-label">Accepted</div>
                            <div class="detail-value">{{ $case->accepted_at ? $date($case->accepted_at) . ($case->acceptedBy ? ' by ' . $case->acceptedBy->name : '') : '—' }}</div>
                        </div>
                        <div class="col-sm-6"><div class="detail-label">Registered by</div><div class="detail-value">{{ $case->createdBy->name ?? '—' }}</div></div>
                        @if ($case->closed_at || $case->closure_notes)
                            <div class="col-12">
                                <div class="detail-label">Closed</div>
                                <div class="detail-value">{{ $date($case->closed_at) }}{{ $case->closure_notes ? ' — ' . $case->closure_notes : '' }}</div>
                                @if (! empty($closureReason))
                                    <div class="detail-value">Reason: {{ $closureReason }}</div>
                                @endif
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Where the physical case file is, and its chain of custody. --}}
            @include('oag.crime._file_custody')

            <div class="row g-4 mb-4">
                <div class="col-md-6">
                    <div class="card h-100">
                        <div class="card-header bg-white fw-semibold">Accused ({{ $case->accused->count() }})</div>
                        <div class="card-body py-1">
                            @forelse ($case->accused as $a)
                                <div class="person-row">
                                    <span class="fw-semibold">{{ $person($a) ?: 'Unnamed' }}</span>
                                    <span class="text-muted small text-end">{{ $personFacts($a) }}</span>
                                </div>
                            @empty
                                <p class="text-danger my-2">No accused added yet.</p>
                            @endforelse
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card h-100">
                        <div class="card-header bg-white fw-semibold">Victims ({{ $case->victims->count() }})</div>
                        <div class="card-body py-1">
                            @forelse ($case->victims as $v)
                                <div class="person-row">
                                    <span class="fw-semibold">{{ $person($v) ?: 'Unnamed' }}</span>
                                    <span class="text-muted small text-end">{{ $personFacts($v) }}</span>
                                </div>
                            @empty
                                <p class="text-muted my-2">No victims recorded.</p>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-header bg-white fw-semibold">Offences</div>
                <div class="card-body">
                    @forelse ($case->offences as $offence)
                        <span class="badge bg-light text-dark border me-1 mb-1 fw-normal">
                            {{ $offence->offence_name }}
                            @if ($offence->offenceCategory)<span class="text-muted">· {{ $offence->offenceCategory->category_name }}</span>@endif
                        </span>
                    @empty
                        <p class="text-muted mb-0">No offences recorded yet — they are added in the lawyer's Case Review.</p>
                    @endforelse
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <span class="fw-semibold">Court hearings &amp; PTC dates ({{ $case->courtHearings->count() }})</span>
                    @if (\App\Models\OAG\Crime\CourtHearing::canBeManagedBy($user, $case->lawyer_id) && $case->mayHaveHearings())
                        <a href="{{ route('crime.court-hearings.create', ['case_id' => $case->id]) }}" class="btn btn-sm btn-outline-primary"><i class="fas fa-plus me-1"></i> Add hearing</a>
                    @endif
                </div>
                <div class="card-body py-1">
                    @forelse ($case->courtHearings as $hearing)
                        <div class="person-row">
                            <span>
                                <span class="fw-semibold">{{ $date($hearing->hearing_date) }}</span>
                                <span class="badge {{ $hearing->hearing_type === \App\Models\OAG\Crime\CourtHearing::TYPE_PTC ? 'bg-primary' : 'bg-light text-dark border' }} ms-2">{{ $hearing->typeLabel() }}</span>
                            </span>
                            <span class="text-muted small text-end">
                                {{ \App\Models\OAG\Crime\CourtHearing::STATES[$hearing->state()] }}
                                @if ($canSeeRecords)
                                    &middot; <a href="{{ route('crime.court-hearings.show', $hearing->id) }}">View</a>
                                @endif
                            </span>
                        </div>
                    @empty
                        <p class="text-muted my-2">No court hearings recorded.</p>
                    @endforelse
                </div>
            </div>
        </div>

        <!-- Side panel -->
        <div class="col-lg-4">
            <div class="side-panel">
                <div class="card mb-3">
                    <div class="card-header bg-white fw-semibold">Where it is</div>
                    <div class="card-body">
                        <div class="fw-semibold">{{ $stageInfo['label'] ?? $caseStatus }}</div>
                        <div class="text-muted small mb-0">
                            {{ $row->status_label ?? $caseStatus }}@if ($who) &middot; with the {{ $who }}@endif
                        </div>
                        @if ($case->status === 'closed' && ! empty($closureReason))
                            <div class="small mt-1 mb-0">Reason: {{ $closureReason }}</div>
                        @endif
                        @if ($nextNote)
                            <p class="small mt-2 mb-0">{{ $nextNote }}</p>
                        @endif
                        @if ($row?->appeal_deadline)
                            @include('oag.crime._appeal_deadline', ['deadline' => \Carbon\Carbon::parse($row->appeal_deadline)])
                        @endif
                        @if ($nextAction)
                            <a href="{{ $nextAction[1] }}" class="btn btn-success w-100 mt-3">
                                <i class="fas {{ $nextAction[2] }} me-1"></i> {{ $nextAction[0] }}
                            </a>
                        @endif
                    </div>
                </div>

                {{-- What each court decided, and when --}}
                @if ($courtResults->isNotEmpty())
                    @php $won = $row ? ($case->status === 'closed' ? $row->final_result : \App\Support\CaseResult::current($row)) : null;
                        $won = in_array($won, ['win', 'lose'], true) ? $won : null; @endphp
                    <div class="card mb-3">
                        <div class="card-header bg-white fw-semibold">Result</div>
                        <div class="card-body">
                            @if ($won)
                                <div class="fw-semibold mb-2 {{ $won === 'win' ? 'text-success' : 'text-danger' }}">
                                    {{ $case->status === 'closed' ? 'The OAG ' . ($won === 'win' ? 'won' : 'lost') . ' the case' : 'Result so far: OAG ' . ($won === 'win' ? 'won' : 'lost') }}
                                </div>
                            @endif
                            @foreach ($courtResults as $item)
                                <div class="person-row">
                                    <span><span class="detail-label d-block">{{ $item->court }}</span>{{ $item->text }}@if ($item->result) (OAG {{ $item->result === 'win' ? 'won' : 'lost' }})@endif</span>
                                    <span class="text-muted small text-nowrap">{{ $date($item->date) }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="card mb-3">
                    <div class="card-header bg-white fw-semibold">Records</div>
                    <div class="list-group list-group-flush">
                        @if (!empty($row->latest_ag_review_id))
                            <a class="list-group-item list-group-item-action" href="{{ route('crime.ag-reviews.show', $row->latest_ag_review_id) }}">
                                <i class="fas fa-landmark me-2 text-primary"></i> DPP &amp; AG submission
                            </a>
                        @endif
                        @isset($groundsLink)
                            <a class="list-group-item list-group-item-action" href="{{ $groundsLink }}">
                                <i class="fas fa-balance-scale me-2 text-primary"></i> {{ !empty($row->ag_declined_appeal) ? 'AG decision: no appeal' : 'Grounds for appeal' }}
                            </a>
                        @endisset
                        @if ($canSeeRecords)
                            <a class="list-group-item list-group-item-action" href="{{ route('crime.caseTimeline', $case->id) }}">
                                <i class="fas fa-stream me-2 text-primary"></i> Case timeline
                            </a>
                            @if ($case->status === 'accepted')
                                <a class="list-group-item list-group-item-action" href="{{ route('crime.relatedRecords', $case->id) }}">
                                    <i class="fas fa-folder-open me-2 text-primary"></i> Related records
                                </a>
                            @endif
                        @endif
                        @if (empty($row->latest_ag_review_id) && !$canSeeRecords)
                            <div class="list-group-item text-muted small">No further records yet.</div>
                        @endif
                    </div>
                </div>

                <div class="d-grid gap-2">
                    @if ($case->canBeEditedBy(auth()->user()))
                        <a href="{{ route('crime.criminalCase.edit', $case->id) }}" class="btn btn-primary">
                            <i class="fas fa-edit me-1"></i> Edit case
                        </a>
                    @endif
                    <a href="{{ route('crime.criminalCase.index') }}" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left me-1"></i> Back to Criminal Cases
                    </a>
                    @if (\App\Models\OAG\Crime\CriminalCase::canBeDeletedBy(auth()->user()))
                        <form action="{{ route('crime.criminalCase.destroy', $case->id) }}" method="POST" onsubmit="return confirm('Are you sure you want to delete this case?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-outline-danger w-100"><i class="fas fa-trash-alt me-1"></i> Delete case</button>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
