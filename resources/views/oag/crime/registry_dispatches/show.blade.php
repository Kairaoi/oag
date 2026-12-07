@extends('layouts.app')

@php
    $case = $dispatch->case;
    $fmt = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('j M Y') : null;
    $fmtTime = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('j M Y, H:i') : null;
    $accused = $case?->accused->map(fn ($a) => trim($a->first_name.' '.$a->last_name))->filter()->implode(', ');
    $lawyer = $case->lawyer->name ?? 'the lawyer';

    // The charge's journey after the AG approves it.
    $steps = [
        ['label' => 'AG approved and signed', 'done' => (bool) ($agReview?->isSigned() || $agReview?->charge_signed_at), 'when' => $agReview?->ag_signed_at ?? $agReview?->charge_signed_at],
        ['label' => 'Filed in court', 'done' => true, 'when' => $dispatch->date_dispatched],
        ['label' => 'Signed copy back', 'done' => (bool) $dispatch->copy_returned_at, 'when' => $dispatch->copy_returned_at],
        ['label' => 'Given to '.$lawyer, 'done' => (bool) $dispatch->given_to_lawyer_at, 'when' => $dispatch->given_to_lawyer_at],
        ['label' => 'Court case recorded', 'done' => (bool) $courtCase, 'when' => $courtCase?->created_at],
    ];
    $current = collect($steps)->search(fn ($s) => !$s['done']);
@endphp

@push('styles')
<style>
    .rd-page { max-width: 1080px; }
    .rd-head, .rd-box { background: #fff; border: 1px solid #e3e7ef; border-radius: 12px; }
    .rd-head { padding: 1.25rem 1.5rem; }
    .rd-meta { display: flex; flex-wrap: wrap; gap: .35rem 1.5rem; color: #5d6779; font-size: .9rem; }
    .rd-meta i { color: #8a93a3; width: 1rem; }
    .rd-box > .hd { padding: .85rem 1.25rem; border-bottom: 1px solid #eef1f6; font-weight: 600; color: #0a2463; display: flex; align-items: center; gap: .5rem; }
    .rd-box > .bd { padding: 1rem 1.25rem; }
    .rd-row { display: flex; justify-content: space-between; gap: 1rem; padding: .35rem 0; border-top: 1px solid #f3f4f7; }
    .rd-row:first-child { border-top: 0; }
    .rd-row .k { color: #6b7280; }
    .rd-row .v { color: #1c2434; font-weight: 500; text-align: right; }

    .rd-steps { display: flex; list-style: none; padding: 0; margin: 0; }
    .rd-steps li { flex: 1; position: relative; text-align: center; padding-top: 2rem; font-size: .8rem; color: #6b7280; }
    .rd-steps li::before { content: ''; position: absolute; top: .7rem; left: 0; right: 0; height: 3px; background: #e3e7ef; }
    .rd-steps li:first-child::before { left: 50%; }
    .rd-steps li:last-child::before { right: 50%; }
    .rd-steps .dot { position: absolute; top: .2rem; left: 50%; transform: translateX(-50%); width: 1.15rem; height: 1.15rem;
        border-radius: 50%; background: #fff; border: 3px solid #c3ccdf; z-index: 1; }
    .rd-steps li.done .dot { background: #198754; border-color: #198754; }
    .rd-steps li.done::before { background: #198754; }
    .rd-steps li.current { color: #0a2463; font-weight: 600; }
    .rd-steps li.current .dot { border-color: #0a2463; box-shadow: 0 0 0 4px rgba(10, 36, 99, .15); }
    .rd-steps .when { display: block; font-weight: 400; color: #8a93a3; font-size: .72rem; }
    @media (max-width: 767.98px) {
        .rd-steps { flex-direction: column; gap: .4rem; }
        .rd-steps li { text-align: left; padding: 0 0 0 1.8rem; }
        .rd-steps li::before { display: none; }
        .rd-steps .dot { left: .55rem; top: .15rem; }
    }

    .notice { display: flex; gap: .75rem; padding: .7rem 0; border-top: 1px solid #f0f2f6; }
    .notice:first-child { border-top: 0; padding-top: 0; }
    .notice .ico { width: 2rem; height: 2rem; border-radius: 50%; background: #e8edf7; color: #0a2463; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
</style>
@endpush

@section('content')
<div class="container rd-page my-4">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    {{-- Header --}}
    <div class="rd-head mb-3">
        <div class="d-flex flex-wrap align-items-start gap-3">
            <div class="me-auto">
                <div class="text-muted small mb-1">Registry dispatch &middot; filed {{ $fmt($dispatch->date_dispatched) }}</div>
                <h1 class="h3 mb-2">{{ $case->case_name ?? 'Unknown case' }}</h1>
                <div class="rd-meta">
                    @if ($case?->case_file_number)<span><i class="fas fa-folder"></i> {{ $case->case_file_number }}</span>@endif
                    <span><i class="fas fa-user-tie"></i> {{ $case->lawyer->name ?? 'Unassigned' }}</span>
                    @if ($accused)<span><i class="fas fa-user"></i> {{ $accused }}</span>@endif
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('crime.registry-dispatches.certificate', $dispatch->id) }}" class="btn btn-primary btn-sm"><i class="fas fa-file-alt me-1"></i> Certificate</a>
                @if ($case)
                    <a href="{{ route('crime.criminalCase.show', $case->id) }}" class="btn btn-outline-primary btn-sm"><i class="fas fa-folder-open me-1"></i> Case details</a>
                @endif
            </div>
        </div>
    </div>

    {{-- Where the charge is --}}
    <div class="rd-box mb-3">
        <div class="bd">
            <ol class="rd-steps">
                @foreach ($steps as $i => $step)
                    <li class="{{ $step['done'] ? 'done' : '' }} {{ $current === $i ? 'current' : '' }}">
                        <span class="dot"></span>
                        {{ $step['label'] }}
                        <span class="when">{{ $step['done'] && $step['when'] ? $fmt($step['when']) : ($current === $i ? 'Next' : '') }}</span>
                    </li>
                @endforeach
            </ol>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            {{-- Next action for the Registry --}}
            @can('RecordCourtNotice:Case')
                @if (!$dispatch->copy_returned_at)
                    <div class="rd-box mb-3" style="border-color:#f5a623;">
                        <div class="hd"><i class="fas fa-reply"></i> Waiting for the court's signed copy</div>
                        <div class="bd">
                            <p class="text-muted small mb-2">When the court returns its signed copy of the charge, record it here and give it to {{ $lawyer }}. They are notified.</p>
                            <form action="{{ route('crime.registry-dispatches.copyReceived', $dispatch->id) }}" method="POST"
                                  onsubmit="return confirm('Confirm the signed charge copy has been received from the court and given to the lawyer?');">
                                @csrf
                                <button type="submit" class="btn btn-primary"><i class="fas fa-check me-1"></i> Copy received and given to {{ $lawyer }}</button>
                            </form>
                        </div>
                    </div>
                @endif
            @endcan

            {{-- Court notices --}}
            <div class="rd-box">
                <div class="hd"><i class="fas fa-envelope-open-text"></i> Court notices
                    <span class="ms-auto small text-muted fw-normal">{{ $notices->count() }}</span>
                </div>
                <div class="bd">
                    @forelse ($notices as $notice)
                        <div class="notice">
                            <span class="ico"><i class="fas fa-envelope"></i></span>
                            <div class="flex-grow-1">
                                <div class="d-flex justify-content-between gap-2">
                                    <strong>{{ ucfirst(str_replace('_', ' ', $notice->notice_type)) }}</strong>
                                    <span class="small text-muted">{{ $fmt($notice->received_at) }}</span>
                                </div>
                                @if ($notice->notice_details)<div class="small text-muted">{{ \Illuminate\Support\Str::limit($notice->notice_details, 160) }}</div>@endif
                                <div class="small {{ $notice->given_to_lawyer_at ? 'text-success' : 'text-warning' }}">
                                    {{ $notice->given_to_lawyer_at ? 'Given to the lawyer '.$fmt($notice->given_to_lawyer_at) : 'Not yet given to the lawyer' }}
                                    &middot; <a href="{{ route('crime.court-notices.show', $notice->id) }}">Open</a>
                                </div>
                            </div>
                        </div>
                    @empty
                        <p class="text-muted small mb-0">No notices from the court yet, such as PTC or hearing dates from the pigeon hole.</p>
                    @endforelse
                    @can('RecordCourtNotice:Case')
                        <a href="{{ route('crime.court-notices.create', $dispatch->case_id) }}" class="btn btn-outline-primary btn-sm mt-3"><i class="fas fa-plus me-1"></i> Log a court notice</a>
                    @endcan
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="rd-box mb-3">
                <div class="hd"><i class="fas fa-truck"></i> Dispatch</div>
                <div class="bd">
                    <div class="rd-row"><span class="k">Filed</span><span class="v">{{ $fmt($dispatch->date_dispatched) }}</span></div>
                    <div class="rd-row"><span class="k">Taken to</span><span class="v">{{ $dispatch->dispatched_to }}</span></div>
                    <div class="rd-row"><span class="k">By</span><span class="v">{{ $dispatch->dispatchedBy->name ?? '—' }}</span></div>
                    <div class="rd-row"><span class="k">AG signature</span><span class="v">
                        @if ($agReview?->isSigned()) Electronic, {{ $fmt($agReview->ag_signed_at) }}
                        @elseif ($agReview?->charge_signed_at) On paper, {{ $fmt($agReview->charge_signed_at) }}
                        @else <span class="text-warning">Not on record</span> @endif
                    </span></div>
                    <div class="rd-row"><span class="k">Signed copy back</span><span class="v">{{ $fmtTime($dispatch->copy_returned_at) ?? 'Not yet' }}</span></div>
                    <div class="rd-row"><span class="k">Given to {{ $lawyer }}</span><span class="v">{{ $fmtTime($dispatch->given_to_lawyer_at) ?? 'Not yet' }}</span></div>
                </div>
            </div>

            <div class="rd-box">
                <div class="hd"><i class="fas fa-gavel"></i> Court case</div>
                <div class="bd">
                    @if ($courtCase)
                        <div class="rd-row"><span class="k">High Court no.</span><span class="v">{{ $courtCase->high_court_case_number ?: '—' }}</span></div>
                        <div class="rd-row"><span class="k">Verdict</span><span class="v">{{ $courtCase->verdictLabel() ?? 'Pending' }}</span></div>
                        <a href="{{ route('crime.court-cases.show', $courtCase->id) }}" class="btn btn-outline-primary btn-sm mt-2">Open court case</a>
                    @else
                        <p class="text-muted small mb-0">Not recorded yet. {{ $lawyer }} records the court case once it is filed.</p>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <a href="{{ route('crime.registry-dispatches.index') }}" class="btn btn-outline-secondary mt-4"><i class="fas fa-arrow-left me-1"></i> All dispatches</a>
</div>
@endsection
