@extends('layouts.app')

@php
    use App\Models\OAG\Crime\AppealNotice;
    $case = $notice->case;
    $user = auth()->user();
    $day = fn ($moment) => $moment->copy()->timezone('Pacific/Tarawa')->format('j M Y');
    $canAllocate = $notice->canAllocate($user);
    $canSend = $notice->canSendToDpp($user);
    $lawyer = $notice->allocatedLawyer->name ?? 'The lawyer';
    $badge = $notice->trashed() ? 'bg-secondary'
        : (['with_ag' => 'bg-warning text-dark', 'with_dpp' => 'bg-info text-dark', 'allocated' => 'bg-success'][$notice->status] ?? 'bg-secondary');
    // Who has to act now, and what they do.
    [$who, $next] = match (true) {
        $notice->trashed() => ['Nobody', 'This entry was cancelled. There is nothing to do.'],
        $notice->status === AppealNotice::STATUS_WITH_AG => ['The AG', 'The AG gives the appeal to a lawyer, or passes it to the DPP to choose one.'],
        $notice->status === AppealNotice::STATUS_WITH_DPP => ['The DPP', 'The DPP gives the appeal to a lawyer.'],
        $appeal === null => [$lawyer, 'The lawyer records the appeal from the case\'s Next step menu, with the accused as the one appealing.'],
        $appealDecided => ['Nobody', 'The result of the appeal is recorded.'],
        default => [$lawyer, 'The lawyer handles the appeal and records the result on it.'],
    };
@endphp

@include('oag.crime.police_returns._styles')

@section('content')
<div class="container pr-page my-4">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
        <h1 class="h3 mb-0">Appeal by the accused</h1>
        <span class="badge {{ $badge }}">{{ $notice->statusLabel() }}</span>
    </div>
    <div class="text-muted mb-3"><strong class="text-dark">{{ $case->case_name ?? 'Case deleted' }}</strong>@if ($case) &middot; {{ $case->case_file_number }}@endif</div>

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="pr-card mb-4">
                <div class="sec">
                    <h2 class="sec-title">Who acts next</h2>
                    <div class="fw-semibold">{{ $who }}</div>
                    <div>{{ $next }}</div>
                    @if ($notice->canCancel($user) && ! $canAllocate)
                        <div class="text-muted mt-2">The Registry has nothing more to do for now.</div>
                    @endif
                </div>
            </div>

            @if ($canAllocate)
                <form method="POST" action="{{ route('crime.appeal-notices.allocate', $notice->id) }}" class="pr-card mb-4">
                    @csrf
                    <div class="sec">
                        <h2 class="sec-title">Give the appeal to a lawyer</h2>
                        <label for="allocated_lawyer_id" class="form-label">Lawyer</label>
                        <select name="allocated_lawyer_id" id="allocated_lawyer_id" class="form-select @error('allocated_lawyer_id') is-invalid @enderror" required>
                            <option value="">Choose a lawyer…</option>
                            @foreach ($lawyers as $lawyerId => $name)
                                <option value="{{ $lawyerId }}" @selected((int) old('allocated_lawyer_id', $case?->lawyer_id) === (int) $lawyerId)>{{ $name }}{{ (int) $case?->lawyer_id === (int) $lawyerId ? ' (on this case now)' : '' }}</option>
                            @endforeach
                        </select>
                        @error('allocated_lawyer_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="pr-lbl mt-1">If you choose another lawyer, the whole case moves to them.</div>
                        @if ($canSend)
                            <label for="ag_comments" class="form-label mt-3">Comments <span class="text-muted fw-normal">(optional)</span></label>
                            <textarea name="ag_comments" id="ag_comments" rows="2" maxlength="5000" class="form-control @error('ag_comments') is-invalid @enderror">{{ old('ag_comments') }}</textarea>
                            @error('ag_comments')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        @endif
                    </div>
                    <div class="sec d-flex flex-wrap gap-2 justify-content-end">
                        {{-- First in the page, so pressing Enter allocates; shown last. --}}
                        <button type="submit" class="btn btn-primary px-4 order-last">Allocate</button>
                        @if ($canSend)
                            {{-- Same form, so the comments go along; the DPP chooses the lawyer. --}}
                            <button type="submit" class="btn btn-outline-primary" formnovalidate formaction="{{ route('crime.appeal-notices.send-to-dpp', $notice->id) }}">Send to the DPP for allocation</button>
                        @endif
                    </div>
                </form>
            @endif

            <div class="pr-card mb-4">
                <div class="sec">
                    <h2 class="sec-title">The appeal</h2>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="pr-lbl">Received</div>
                            <div class="pr-val">{{ $notice->received_date->format('j M Y') }}, recorded by {{ $notice->registeredBy->name ?? 'N/A' }}</div>
                        </div>
                        @if ($notice->courtCase)
                            <div class="col-md-6">
                                <div class="pr-lbl">Judgment appealed</div>
                                <div class="pr-val">
                                    <a href="{{ route('crime.court-cases.show', $notice->courtCase->id) }}">{{ optional($notice->courtCase->judgment_delivered_date)->format('j M Y') ?? 'View' }}</a>@if ($notice->courtCase->verdict), {{ strtolower($notice->courtCase->verdictLabel()) }}@endif
                                </div>
                            </div>
                        @endif
                        @if ($notice->ag_actioned_at)
                            <div class="col-md-6">
                                <div class="pr-lbl">AG acted</div>
                                <div class="pr-val">{{ $day($notice->ag_actioned_at) }}, {{ $notice->ag->name ?? 'N/A' }}</div>
                            </div>
                        @endif
                        @if ($notice->allocated_at)
                            <div class="col-md-6">
                                <div class="pr-lbl">Given to</div>
                                <div class="pr-val">{{ $lawyer }}, by {{ $notice->allocatedBy->name ?? 'N/A' }} on {{ $day($notice->allocated_at) }}</div>
                            </div>
                        @endif
                    </div>
                    @foreach (array_filter(['Notes from the Registry' => $notice->notes, "AG's comments" => $notice->ag_comments]) as $title => $text)
                        <div class="pr-lbl mb-1 mt-2">{{ $title }}</div>
                        <div class="pr-note" tabindex="0">{{ $text }}</div>
                    @endforeach
                </div>
            </div>

            @if ($notice->canCancel($user))
                <details class="pr-card" @if ($errors->has('cancel_reason')) open @endif>
                    <summary class="px-4 py-3 text-muted">Recorded by mistake?</summary>
                    <form method="POST" action="{{ route('crime.appeal-notices.cancel', $notice->id) }}" class="sec"
                          onsubmit="return confirm('Cancel this appeal? The AG will be told it was recorded by mistake.')">
                        @csrf
                        <p class="text-muted">Cancel it here if the accused has not appealed, or if it was recorded on the wrong case. This is possible only until a lawyer is given the appeal.</p>
                        <label for="cancel_reason" class="form-label">What went wrong?</label>
                        <input type="text" name="cancel_reason" id="cancel_reason" required maxlength="500" placeholder="For example: recorded on the wrong case"
                               class="form-control @error('cancel_reason') is-invalid @enderror" value="{{ old('cancel_reason') }}">
                        @error('cancel_reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <button type="submit" class="btn btn-outline-danger mt-3">Cancel this appeal</button>
                    </form>
                </details>
            @endif
        </div>

        <div class="col-lg-4">
            @if ($case)
                <div class="pr-card">
                    @include('oag.crime.police_returns._case')
                </div>
            @endif
            <a href="{{ route('crime.appeal-notices.index') }}" class="btn btn-outline-secondary w-100 mt-3">Back to appeals by the accused</a>
        </div>
    </div>
</div>
@endsection
