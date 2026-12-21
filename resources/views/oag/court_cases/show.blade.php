@extends('layouts.app')

@php
    use App\Models\OAG\Crime\CourtCase;
    $case = $courtCase->case;
    $fmt = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('j M Y') : null;
    $verdictClass = ['guilty' => 'bg-success', 'not_guilty' => 'bg-danger', 'dismissed' => 'bg-danger'][$courtCase->verdict] ?? 'bg-secondary';
    $outcomeClass = ['win' => 'bg-success', 'lose' => 'bg-danger'][$courtCase->court_outcome] ?? 'bg-secondary';
    $accused = $case?->accused->map(fn ($a) => trim($a->first_name.' '.$a->last_name))->filter()->implode(', ');
@endphp

@push('styles')
<style>
    .cc-head, .cc-box { background: #fff; border: 1px solid #e3e7ef; border-radius: 12px; }
    .cc-head { padding: 1.25rem 1.5rem; }
    .cc-meta { display: flex; flex-wrap: wrap; gap: .35rem 1.5rem; color: #5d6779; font-size: .9rem; }
    .cc-meta i { color: #8a93a3; width: 1rem; }
    .cc-box > .hd { padding: .85rem 1.25rem; border-bottom: 1px solid #eef1f6; font-weight: 600; color: #0a2463; }
    .cc-box > .bd { padding: 1rem 1.25rem; }
    .cc-label { color: #8a93a3; font-size: .7rem; text-transform: uppercase; letter-spacing: .04em; }
    .cc-value { color: #1c2434; }
    .cc-value.muted { color: #b6bdc9; }
    .cc-note { white-space: pre-line; background: #f8f9fc; border-radius: .5rem; padding: .6rem .8rem; }
    #judgment-copies, #grounds-for-appeal { border: 1px solid #e3e7ef; border-radius: 12px; overflow: hidden; }
    #judgment-copies .card-header, #grounds-for-appeal .card-header { background: #fff; font-weight: 600; color: #0a2463; }
</style>
@endpush

@section('content')
<div class="container cc-page my-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('crime.court-cases.index') }}">Court Cases</a></li>
            <li class="breadcrumb-item active" aria-current="page">{{ $case?->case_name ?? 'Court case' }}</li>
        </ol>
    </nav>

    {{-- Header --}}
    <div class="cc-head mb-3">
        <div class="d-flex flex-wrap align-items-start gap-3">
            <div class="me-auto">
                <div class="text-muted small mb-1">Court case @if ($courtCase->high_court_case_number) &middot; High Court no. {{ $courtCase->high_court_case_number }}@endif</div>
                <h1 class="h3 mb-2">{{ $case?->case_name ?? 'Unknown case' }}</h1>
                <div class="cc-meta mb-2">
                    @if ($case?->case_file_number)<span><i class="fas fa-folder"></i> {{ $case->case_file_number }}</span>@endif
                    <span><i class="fas fa-user-tie"></i> {{ $case?->lawyer->name ?? 'Unassigned' }}</span>
                    @if ($accused)<span><i class="fas fa-user"></i> {{ $accused }}</span>@endif
                </div>
                <div class="d-flex flex-wrap gap-2">
                    @if ($order)
                        <span class="badge bg-primary">New trial</span>
                    @endif
                    @if ($courtCase->verdict)
                        <span class="badge {{ $verdictClass }}">Verdict: {{ $courtCase->verdictLabel() }}</span>
                    @else
                        <span class="badge bg-light text-muted border">Awaiting judgment</span>
                    @endif
                    @if ($courtCase->court_outcome)
                        <span class="badge {{ $outcomeClass }}">{{ $courtCase->outcomeLabel() }}</span>
                    @endif
                    @if ($courtCase->is_appealed)
                        <span class="badge bg-warning text-dark">Appealed</span>
                    @endif
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                @if ($courtCase->canBeEditedBy(auth()->user()))
                    <a href="{{ route('crime.court-cases.edit', $courtCase->id) }}" class="btn btn-primary btn-sm"><i class="fas fa-edit me-1"></i> Edit</a>
                @endif
                @if ($case)
                    <a href="{{ route('crime.criminalCase.show', $case->id) }}" class="btn btn-outline-primary btn-sm"><i class="fas fa-folder-open me-1"></i> Case details</a>
                    @if (auth()->user()->hasAnyRole(['user', 'dpp', 'super_admin']))
                        <a href="{{ route('crime.relatedRecords', $case->id) }}" class="btn btn-outline-primary btn-sm"><i class="fas fa-layer-group me-1"></i> Related records</a>
                    @endif
                @endif
            </div>
        </div>
    </div>

    @if ($order)
        <div class="alert alert-info">The court ordered this new trial on {{ $fmt($order->judgment_delivered_date) }}. When the judgment is delivered, add it here with Edit.</div>
    @endif
    @if ($courtCase->retrial_id)
        <div class="alert alert-secondary">This judgment was replaced by a new trial. <a href="{{ route('crime.court-cases.show', $courtCase->retrial_id) }}">View the new trial</a></div>
    @elseif ($showDeadline)
        @include('oag.crime._appeal_deadline', ['deadline' => $courtCase->lastDayToAppeal(), 'lost' => in_array($courtCase->verdict, ['not_guilty', 'dismissed'], true)])
    @endif

    <div class="row g-3 mb-1">
        {{-- Filing --}}
        <div class="col-md-6">
            <div class="cc-box h-100">
                <div class="hd"><i class="fas fa-file-signature me-1"></i> Filing</div>
                <div class="bd row g-3">
                    <div class="col-6"><div class="cc-label">Charge filed</div><div class="cc-value">{{ $fmt($courtCase->charge_file_dated) ?? '—' }}</div></div>
                    <div class="col-6"><div class="cc-label">High Court no.</div><div class="cc-value {{ $courtCase->high_court_case_number ? '' : 'muted' }}">{{ $courtCase->high_court_case_number ?: 'Not recorded' }}</div></div>
                    <div class="col-6"><div class="cc-label">Magistrate's Court no.</div><div class="cc-value {{ $courtCase->magistrate_court_case_number ? '' : 'muted' }}">{{ $courtCase->magistrate_court_case_number ?: 'Not applicable' }}</div></div>
                </div>
            </div>
        </div>

        {{-- Judgment --}}
        <div class="col-md-6">
            <div class="cc-box h-100">
                <div class="hd"><i class="fas fa-gavel me-1"></i> Judgment</div>
                <div class="bd row g-3">
                    <div class="col-6"><div class="cc-label">Delivered</div><div class="cc-value {{ $courtCase->judgment_delivered_date ? '' : 'muted' }}">{{ $fmt($courtCase->judgment_delivered_date) ?? 'Not yet' }}</div></div>
                    <div class="col-6"><div class="cc-label">Verdict</div><div class="cc-value {{ $courtCase->verdict ? '' : 'muted' }}">{{ $courtCase->verdictLabel() ?? 'Pending' }}</div></div>
                    <div class="col-6"><div class="cc-label">Outcome for the prosecution</div><div class="cc-value {{ $courtCase->court_outcome ? '' : 'muted' }}">{{ $courtCase->outcomeLabel() ?? 'Pending' }}</div></div>
                    <div class="col-6"><div class="cc-label">Appeal</div><div class="cc-value {{ $courtCase->is_appealed === null ? 'muted' : '' }}">{{ $courtCase->is_appealed === null ? 'Not recorded' : ($courtCase->is_appealed ? 'Appealed' : 'Not appealed') }}</div></div>
                </div>
            </div>
        </div>

        @if ($courtCase->decision_principle_established)
            <div class="col-12">
                <div class="cc-box">
                    <div class="hd"><i class="fas fa-book me-1"></i> Decision principle established</div>
                    <div class="bd"><div class="cc-note">{{ $courtCase->decision_principle_established }}</div></div>
                </div>
            </div>
        @endif
    </div>

    <!-- Judgment copies to the AG and law librarian (procedure 15(2)) -->
    @if ($courtCase->judgment_delivered_date)
        <div class="card mt-4" id="judgment-copies">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="fas fa-copy me-2"></i>Judgment copies</span>
                @if ($courtCase->judgment_copies_distributed_at)
                    <span class="badge bg-success">Recorded</span>
                @else
                    <span class="badge bg-warning text-dark">Not yet recorded</span>
                @endif
            </div>
            <div class="card-body">
                @if ($courtCase->judgment_copies_distributed_at)
                    <p class="mb-0">
                        Copies given to the AG and the law librarian, and recorded by the law clerk on
                        {{ $courtCase->judgment_copies_distributed_at->format('d M Y') }}
                        @php $recorder = \App\Models\User::find($courtCase->judgment_copies_recorded_by); @endphp
                        @if ($recorder) ({{ $recorder->name }}) @endif.
                    </p>
                @elseif (auth()->user()->can('RecordCourtNotice:Case'))
                    <p class="text-muted">Copy the judgment for the AG and the law librarian, then record it here.</p>
                    <form method="POST" action="{{ route('crime.court-cases.judgment-copies', $courtCase->id) }}" class="row g-2 align-items-end">
                        @csrf
                        <div class="col-sm-6 col-md-4">
                            <label for="judgment_copies_distributed_at" class="form-label">Date copies given</label>
                            <input type="date" name="judgment_copies_distributed_at" id="judgment_copies_distributed_at" required
                                   class="form-control @error('judgment_copies_distributed_at') is-invalid @enderror"
                                   value="{{ old('judgment_copies_distributed_at', now('Pacific/Tarawa')->format('Y-m-d')) }}" max="{{ now('Pacific/Tarawa')->format('Y-m-d') }}">
                            @error('judgment_copies_distributed_at')
                                <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                            @enderror
                        </div>
                        <div class="col-auto">
                            <button type="submit" class="btn btn-primary"><i class="fas fa-check me-1"></i>Record judgment copies</button>
                        </div>
                    </form>
                @else
                    <p class="text-muted mb-0">The law clerk records the judgment and gives copies to the AG and the law librarian.</p>
                @endif
            </div>
        </div>
    @endif

    <!-- Appeal (after judgment). Two directions, by who lost:
         · the Republic lost (not guilty / dismissed)  → the Republic may appeal
           (grounds assessment: lawyer → HOD → AG advises).
         · the Republic won (the accused was convicted) → the convicted person
           may appeal (the Registry records their notice; AG → DPP → lawyer). -->
    @php
        $appealAssessment = $courtCase->appealAssessment;
        $lost = in_array($courtCase->verdict, ['not_guilty', 'dismissed'], true);
        $againstAccused = $courtCase->judgment_delivered_date
            && ! in_array($courtCase->verdict, \App\Models\OAG\Crime\CourtCase::NOT_AGAINST_ACCUSED, true);
        $appealNotice = $courtCase->judgment_delivered_date
            ? \App\Models\OAG\Crime\AppealNotice::where('court_case_id', $courtCase->id)->latest('id')->first()
            : null;
    @endphp
    <div class="card mt-4" id="grounds-for-appeal">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span><i class="fas fa-balance-scale me-2"></i>Appeal</span>
            @if ($appealAssessment)
                <span class="badge bg-secondary">{{ $appealAssessment->status_label }}</span>
            @elseif ($appealNotice)
                <span class="badge bg-secondary">{{ $appealNotice->statusLabel() }}</span>
            @endif
        </div>
        <div class="card-body">

            @if ($appealAssessment)
                {{-- The Republic's own appeal on a loss. --}}
                <div class="text-uppercase small text-muted mb-1">The Republic lost — the Republic may appeal</div>
                <p class="mb-3">
                    {{ $appealAssessment->isNoAppeal() ? 'The AG decided not to appeal' : ($appealAssessment->isAgAdvice() ? 'The AG advised an appeal' : ($appealAssessment->has_grounds ? 'The lawyer has identified grounds for appeal' : 'The lawyer found no grounds for appeal')) }}
                    @if ($appealAssessment->has_grounds) ({{ $appealAssessment->grounds()->count() }} ground(s)) @endif.
                </p>
                <a href="{{ route('crime.appeal-assessments.show', $appealAssessment->id) }}" class="btn btn-primary">View assessment</a>

            @elseif ($appealNotice)
                {{-- An appeal lodged by the convicted person. --}}
                <div class="text-uppercase small text-muted mb-1">The Republic won — appeal by the convicted person</div>
                <p class="mb-3">An appeal by the convicted person has been recorded &mdash; {{ $appealNotice->statusLabel() }}.</p>
                <a href="{{ route('crime.appeal-notices.show', $appealNotice->id) }}" class="btn btn-primary">View appeal</a>

            @elseif (! $courtCase->judgment_delivered_date)
                <p class="text-muted mb-0">Once the judgment is delivered, the appeal options appear here.</p>
            @elseif ($courtCase->retrial_id)
                <p class="text-muted mb-0">This judgment was replaced by a new trial.</p>

            @elseif ($lost)
                {{-- Procedure 16(1): the AG advises the DPP to lodge an appeal on a lost case. --}}
                <div class="text-uppercase small text-muted mb-1">The Republic lost — the Republic may appeal</div>
                @if (auth()->user()->can('DecideAppealGrounds:Case'))
                    <p class="text-muted">Decide whether to appeal. If yes, the DPP passes the file to the lawyer; if not, the DPP closes the case.</p>
                    <a href="{{ route('crime.appeal-assessments.advise', $courtCase->id) }}" class="btn btn-primary"><i class="fas fa-balance-scale me-1"></i>Decide on an appeal</a>
                @else
                    <p class="text-muted mb-0">If there are grounds, the AG advises the DPP to lodge an appeal; the DPP then passes the file to the assigned lawyer.</p>
                @endif

            @elseif ($againstAccused)
                {{-- The accused was convicted; any appeal comes from them. --}}
                <div class="text-uppercase small text-muted mb-1">The Republic won — the convicted person may appeal</div>
                @if (auth()->user()->can('RecordCourtNotice:Case'))
                    <p class="text-muted">If the convicted person lodges an appeal, record their notice of appeal. It goes to the AG, then the DPP allocates a lawyer to respond.</p>
                    <a href="{{ route('crime.AppealNotice.create', $courtCase->case_id) }}" class="btn btn-primary"><i class="fas fa-file-import me-1"></i>Record a notice of appeal</a>
                @else
                    <p class="text-muted mb-0">Any appeal would be lodged by the convicted person; the Registry records their notice of appeal when it arrives.</p>
                @endif

            @else
                <p class="text-muted mb-0">No appeal applies to this judgment.</p>
            @endif
        </div>
    </div>

    <div class="small text-muted mt-3">
        Recorded by {{ $courtCase->createdBy->name ?? 'unknown' }} on {{ $fmt($courtCase->created_at) }}@if ($courtCase->updatedBy) &middot; last updated by {{ $courtCase->updatedBy->name }} on {{ $fmt($courtCase->updated_at) }}@endif.
    </div>
</div>
@endsection
