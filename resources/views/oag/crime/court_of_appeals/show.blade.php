@extends('layouts.app')

@php
    $case = $appeal->case;
    $fmt = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('j M Y') : null;
    $accused = $case?->accused->map(fn ($a) => trim($a->first_name.' '.$a->last_name))->filter()->implode(', ');
    $outcomeClass = ['win' => 'bg-success', 'lose' => 'bg-danger', 'retrial' => 'bg-primary'][$appeal->court_outcome] ?? 'bg-light text-muted border';
@endphp

@push('styles')
<style>
    .coa-page { max-width: 1080px; }
    .coa-head, .coa-box { background: #fff; border: 1px solid #e3e7ef; border-radius: 12px; }
    .coa-head { padding: 1.25rem 1.5rem; }
    .coa-meta { display: flex; flex-wrap: wrap; gap: .35rem 1.5rem; color: #5d6779; font-size: .9rem; }
    .coa-meta i { color: #8a93a3; width: 1rem; }
    .coa-box > .hd { padding: .85rem 1.25rem; border-bottom: 1px solid #eef1f6; font-weight: 600; color: #0a2463; }
    .coa-box > .bd { padding: 1rem 1.25rem; }
    .coa-label { color: #8a93a3; font-size: .7rem; text-transform: uppercase; letter-spacing: .04em; }
    .coa-value { color: #1c2434; }
    .coa-value.muted { color: #b6bdc9; }
    .coa-note { white-space: pre-line; background: #f8f9fc; border-radius: .5rem; padding: .6rem .8rem; }
    .coa-trail { list-style: none; padding: 0; margin: 0; }
    .coa-trail li { display: flex; gap: .75rem; align-items: center; padding: .55rem 0; border-top: 1px solid #f0f2f6; }
    .coa-trail li:first-child { border-top: 0; padding-top: 0; }
    .coa-trail .ico { width: 2rem; height: 2rem; border-radius: 50%; background: #e8edf7; color: #0a2463; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
</style>
@endpush

@section('content')
<div class="container coa-page my-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('crime.courtOfAppeal.index') }}">Court of Appeal</a></li>
            <li class="breadcrumb-item active" aria-current="page">{{ $case?->case_name ?? 'Record #'.$appeal->id }}</li>
        </ol>
    </nav>

    {{-- Header --}}
    <div class="coa-head mb-3">
        <div class="d-flex flex-wrap align-items-start gap-3">
            <div class="me-auto">
                <div class="text-muted small mb-1">Court of Appeal @if ($appeal->appeal_case_number) &middot; No. {{ $appeal->appeal_case_number }}@endif</div>
                <h1 class="h3 mb-2">{{ $case?->case_name ?? 'Unknown case' }}</h1>
                <div class="coa-meta mb-2">
                    @if ($case?->case_file_number)<span><i class="fas fa-folder"></i> {{ $case->case_file_number }}</span>@endif
                    <span><i class="fas fa-user-tie"></i> {{ $case?->lawyer->name ?? 'Unassigned' }}</span>
                    @if ($accused)<span><i class="fas fa-user"></i> {{ $accused }}</span>@endif
                </div>
                <div class="d-flex flex-wrap gap-2">
                    @if ($appeal->partyLabel())<span class="badge bg-light text-dark border">{{ $appeal->partyLabel() }}</span>@endif
                    @if ($appeal->court_outcome)
                        <span class="badge {{ $outcomeClass }}">{{ $appeal->outcomeLabel() }}</span>
                    @else
                        <span class="badge bg-light text-muted border">Awaiting decision</span>
                    @endif
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                @if ($appeal->canBeEditedBy(auth()->user()))
                    <a href="{{ route('crime.courtOfAppeal.edit', $appeal->id) }}" class="btn btn-primary btn-sm"><i class="fas fa-edit me-1"></i> Edit</a>
                @endif
                @if ($case)
                    <a href="{{ route('crime.criminalCase.show', $case->id) }}" class="btn btn-outline-primary btn-sm"><i class="fas fa-folder-open me-1"></i> Case details</a>
                @endif
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="coa-box mb-3">
                <div class="hd"><i class="fas fa-landmark me-1"></i> Filing</div>
                <div class="bd row g-3">
                    <div class="col-sm-6"><div class="coa-label">Court of Appeal no.</div><div class="coa-value {{ $appeal->appeal_case_number ? '' : 'muted' }}">{{ $appeal->appeal_case_number ?: 'Not given yet' }}</div></div>
                    <div class="col-sm-6"><div class="coa-label">{{ $appeal->filing_date_source === 'defendant' ? 'Received' : 'Filed' }}</div><div class="coa-value">{{ $fmt($appeal->appeal_filing_date) ?? '—' }}</div></div>
                    <div class="col-12"><div class="coa-label">Brought by</div><div class="coa-value">{{ $appeal->partyLabel() ?? '—' }}</div></div>
                </div>
            </div>

            <div class="coa-box">
                <div class="hd"><i class="fas fa-gavel me-1"></i> Decision</div>
                <div class="bd row g-3">
                    <div class="col-sm-6"><div class="coa-label">Judgment delivered</div><div class="coa-value {{ $appeal->judgment_delivered_date ? '' : 'muted' }}">{{ $fmt($appeal->judgment_delivered_date) ?? 'Not yet' }}</div></div>
                    <div class="col-sm-6"><div class="coa-label">Outcome for the OAG</div><div class="coa-value {{ $appeal->court_outcome ? '' : 'muted' }}">{{ $appeal->outcomeLabel() ?? 'Pending' }}</div></div>
                    @if ($appeal->decision_principle_established)
                        <div class="col-12"><div class="coa-label mb-1">Decision principle established</div><div class="coa-note">{{ $appeal->decision_principle_established }}</div></div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="coa-box">
                <div class="hd"><i class="fas fa-route me-1"></i> How it got here</div>
                <div class="bd">
                    <ul class="coa-trail">
                        @if ($courtCase)
                            <li>
                                <span class="ico"><i class="fas fa-gavel"></i></span>
                                <div class="flex-grow-1">
                                    <div class="fw-semibold">High Court {{ $courtCase->high_court_case_number }}</div>
                                    <div class="small text-muted">{{ $fmt($courtCase->judgment_delivered_date) ?? 'Judgment pending' }}@if ($courtCase->verdict) &middot; {{ $courtCase->verdictLabel() }}@endif</div>
                                </div>
                                <a href="{{ route('crime.court-cases.show', $courtCase->id) }}" class="small">Open</a>
                            </li>
                        @endif
                        @if ($priorAppeal)
                            <li>
                                <span class="ico"><i class="fas fa-balance-scale"></i></span>
                                <div class="flex-grow-1">
                                    <div class="fw-semibold">Appeal {{ $priorAppeal->appeal_case_number }}</div>
                                    <div class="small text-muted">{{ $fmt($priorAppeal->judgment_delivered_date) ?? 'Decision pending' }}@if ($priorAppeal->court_outcome) &middot; OAG {{ $priorAppeal->court_outcome === 'win' ? 'won' : 'lost' }}@endif</div>
                                </div>
                                <a href="{{ route('crime.appeal.show', $priorAppeal->id) }}" class="small">Open</a>
                            </li>
                        @endif
                        <li>
                            <span class="ico" style="background:#0a2463;color:#fff;"><i class="fas fa-landmark"></i></span>
                            <div class="flex-grow-1">
                                <div class="fw-semibold">Court of Appeal</div>
                                <div class="small text-muted">This record</div>
                            </div>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <div class="small text-muted mt-3">
        Recorded by {{ $appeal->creator->name ?? 'unknown' }} on {{ $fmt($appeal->created_at) }}@if ($appeal->updater && $appeal->updated_at && $appeal->updated_at->ne($appeal->created_at)) &middot; last updated by {{ $appeal->updater->name }} on {{ $fmt($appeal->updated_at) }}@endif.
    </div>

    <a href="{{ route('crime.courtOfAppeal.index') }}" class="btn btn-outline-secondary mt-3"><i class="fas fa-arrow-left me-1"></i> All Court of Appeal cases</a>
</div>
@endsection
