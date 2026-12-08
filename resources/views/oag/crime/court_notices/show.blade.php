@extends('layouts.app')

@php
    $case = $notice->case;
    $fmt = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('j M Y') : null;
    $fmtTime = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('j M Y, H:i') : null;
    $accused = $case?->accused->map(fn ($a) => trim($a->first_name.' '.$a->last_name))->filter()->implode(', ');
    $lawyer = $case?->lawyer->name ?? 'the lawyer';
    $typeLabel = ['PTC' => 'PTC (Pre-Trial Conference)'][$notice->notice_type] ?? $notice->notice_type;
@endphp

@push('styles')
<style>
    .cn-head, .cn-box { background: #fff; border: 1px solid #e3e7ef; border-radius: 12px; }
    .cn-head { padding: 1.25rem 1.5rem; }
    .cn-meta { display: flex; flex-wrap: wrap; gap: .35rem 1.5rem; color: #5d6779; font-size: .9rem; }
    .cn-meta i { color: #8a93a3; width: 1rem; }
    .cn-box > .hd { padding: .85rem 1.25rem; border-bottom: 1px solid #eef1f6; font-weight: 600; color: #0a2463; display: flex; align-items: center; gap: .5rem; }
    .cn-box > .bd { padding: 1rem 1.25rem; }
    .cn-label { color: #8a93a3; font-size: .7rem; text-transform: uppercase; letter-spacing: .04em; }
    .cn-value { color: #1c2434; }
    .cn-note { white-space: pre-line; background: #f8f9fc; border-radius: .5rem; padding: .6rem .8rem; }
    .cn-other { display: flex; gap: .6rem; align-items: center; padding: .5rem 0; border-top: 1px solid #f0f2f6; text-decoration: none; color: #1c2434; }
    .cn-other:first-child { border-top: 0; padding-top: 0; }
    .cn-other:hover { color: #0a2463; }
</style>
@endpush

@section('content')
<div class="container cn-page my-4">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    {{-- Header --}}
    <div class="cn-head mb-3">
        <div class="d-flex flex-wrap align-items-start gap-3">
            <div class="me-auto">
                <div class="text-muted small mb-1">Court notice &middot; received {{ $fmt($notice->received_at) }}</div>
                <h1 class="h3 mb-2">{{ $typeLabel }} &mdash; {{ $case->case_name ?? 'Unknown case' }}</h1>
                <div class="cn-meta mb-2">
                    @if ($case?->case_file_number)<span><i class="fas fa-folder"></i> {{ $case->case_file_number }}</span>@endif
                    <span><i class="fas fa-user-tie"></i> {{ $case->lawyer->name ?? 'Unassigned' }}</span>
                    @if ($accused)<span><i class="fas fa-user"></i> {{ $accused }}</span>@endif
                    @if ($courtCase?->high_court_case_number)<span><i class="fas fa-gavel"></i> High Court {{ $courtCase->high_court_case_number }}</span>@endif
                </div>
                @if ($notice->given_to_lawyer_at)
                    <span class="badge bg-success"><i class="fas fa-check me-1"></i>Given to {{ $lawyer }}</span>
                @else
                    <span class="badge bg-warning text-dark"><i class="fas fa-clock me-1"></i>Not yet given to {{ $lawyer }}</span>
                @endif
            </div>
            <div class="d-flex flex-wrap gap-2">
                @if ($case)
                    <a href="{{ route('crime.criminalCase.show', $case->id) }}" class="btn btn-outline-primary btn-sm"><i class="fas fa-folder-open me-1"></i> Case details</a>
                @endif
                @if ($courtCase)
                    <a href="{{ route('crime.court-cases.show', $courtCase->id) }}" class="btn btn-outline-primary btn-sm"><i class="fas fa-gavel me-1"></i> Court case</a>
                @endif
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            {{-- Next step for the Registry --}}
            @can('RecordCourtNotice:Case')
                @if (!$notice->given_to_lawyer_at)
                    <div class="cn-box mb-3" style="border-color:#f5a623;">
                        <div class="hd"><i class="fas fa-hand-holding"></i> Give it to {{ $lawyer }}</div>
                        <div class="bd">
                            <p class="small text-muted mb-2">Once the notice is handed to {{ $lawyer }}, record it here; they are notified.</p>
                            <form action="{{ route('crime.court-notices.givenToLawyer', $notice->id) }}" method="POST"
                                  onsubmit="return confirm('Confirm this notice has been given to the lawyer?');">
                                @csrf
                                <button type="submit" class="btn btn-primary"><i class="fas fa-check me-1"></i> Given to {{ $lawyer }}</button>
                            </form>
                        </div>
                    </div>
                @endif
            @endcan

            <div class="cn-box">
                <div class="hd"><i class="fas fa-envelope-open-text"></i> Notice</div>
                <div class="bd row g-3">
                    <div class="col-sm-6"><div class="cn-label">Type</div><div class="cn-value">{{ $typeLabel }}</div></div>
                    <div class="col-sm-6"><div class="cn-label">Collected from the pigeon hole</div><div class="cn-value">{{ $fmtTime($notice->received_at) }}</div></div>
                    <div class="col-sm-6"><div class="cn-label">Collected by</div><div class="cn-value">{{ $notice->receivedBy->name ?? '—' }}</div></div>
                    <div class="col-sm-6"><div class="cn-label">Given to {{ $lawyer }}</div><div class="cn-value">
                        @if ($notice->given_to_lawyer_at)
                            {{ $fmtTime($notice->given_to_lawyer_at->copy()->timezone('Pacific/Tarawa')) }}<span class="text-muted small"> by {{ $notice->givenToLawyerBy->name ?? '—' }}</span>
                        @else
                            <span class="text-warning">Not yet</span>
                        @endif
                    </div></div>
                    @if ($notice->hearing_date)
                        <div class="col-12"><div class="cn-label">{{ $notice->notice_type === 'PTC' ? 'PTC date' : 'Hearing date' }}</div><div class="cn-value fw-semibold">{{ $notice->hearing_date->format('l j M Y') }}</div></div>
                    @endif
                    <div class="col-12">
                        <div class="cn-label mb-1">Details</div>
                        @if ($notice->notice_details)
                            <div class="cn-note">{{ $notice->notice_details }}</div>
                        @else
                            <div class="text-muted small">No details recorded (for example the date and time of the PTC or hearing).</div>
                        @endif
                    </div>
                </div>
            </div>

            @if ($otherPtcs->isNotEmpty())
                <div class="alert alert-warning mt-3 mb-0">
                    This case also has a PTC on
                    @foreach ($otherPtcs as $ptc)<a href="{{ route('crime.court-hearings.show', $ptc->id) }}">{{ $ptc->hearing_date->format('j M Y') }}</a>{{ $loop->last ? '.' : ', ' }}@endforeach
                    If it was postponed, {{ $lawyer }} or the DPP should mark the old one completed.
                </div>
            @endif

            {{-- The notice is the paper; the hearing puts its date in the PTC / hearings list. --}}
            @if (!$notice->hearing_date && $case && \App\Models\OAG\Crime\CourtHearing::canBeManagedBy(auth()->user(), $case->lawyer_id))
                <a href="{{ route('crime.court-hearings.create', array_filter(['case_id' => $case->id, 'hearing_type' => $notice->notice_type === 'PTC' ? 'PTC' : null])) }}" class="btn btn-primary mt-3">
                    <i class="fas fa-calendar-plus me-1"></i> {{ $notice->notice_type === 'PTC' ? 'Add the PTC date' : 'Add the hearing date' }}
                </a>
            @endif
        </div>

        <div class="col-lg-5">
            <div class="cn-box">
                <div class="hd"><i class="fas fa-inbox"></i> Other notices on this case
                    <span class="ms-auto small text-muted fw-normal">{{ $otherNotices->count() }}</span>
                </div>
                <div class="bd">
                    @forelse ($otherNotices as $other)
                        <a class="cn-other" href="{{ route('crime.court-notices.show', $other->id) }}">
                            <i class="fas fa-envelope text-primary"></i>
                            <span class="flex-grow-1">{{ $other->notice_type }}<span class="small text-muted"> &middot; {{ $fmt($other->received_at) }}</span></span>
                            <span class="small {{ $other->given_to_lawyer_at ? 'text-success' : 'text-warning' }}">{{ $other->given_to_lawyer_at ? 'Given' : 'Not given' }}</span>
                        </a>
                    @empty
                        <p class="text-muted small mb-0">This is the only notice so far.</p>
                    @endforelse
                    @can('RecordCourtNotice:Case')
                        @if ($case)
                            <a href="{{ route('crime.court-notices.create', $case->id) }}" class="btn btn-outline-primary btn-sm mt-3"><i class="fas fa-plus me-1"></i> Record another notice</a>
                        @endif
                    @endcan
                </div>
            </div>
        </div>
    </div>

    <a href="{{ route('crime.court-notices.index') }}" class="btn btn-outline-secondary mt-4"><i class="fas fa-arrow-left me-1"></i> All court notices</a>
</div>
@endsection
