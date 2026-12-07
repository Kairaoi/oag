@extends('layouts.app')

@php
    use App\Models\OAG\Crime\CourtCase;
    $selected = (string) old('court_case_id', $courtCases->first()?->id);
    $accused = $case->accused->map(fn ($a) => trim($a->first_name.' '.$a->last_name))->filter()->implode(', ');
@endphp

@push('styles')
<style>
    .an-page { max-width: 860px; }
    .an-card { background: #fff; border: 1px solid #e3e7ef; border-radius: 12px; }
    .an-card .sec { padding: 1.1rem 1.5rem; border-top: 1px solid #eef1f6; }
    .an-card .sec:first-child { border-top: 0; }
    .an-card .sec-title { font-weight: 600; color: #0a2463; margin-bottom: .75rem; }
    .an-step { display: inline-flex; align-items: center; justify-content: center; width: 1.5rem; height: 1.5rem; border-radius: 50%;
        background: #0a2463; color: #fff; font-size: .75rem; margin-right: .4rem; }
    .judgment-option { display: flex; gap: .75rem; align-items: flex-start; border: 1px solid #e3e7ef; border-radius: 10px;
        padding: .75rem 1rem; margin-bottom: .5rem; cursor: pointer; }
    .judgment-option:hover { border-color: #c3ccdf; background: #fafbfd; }
    .judgment-option:has(input:checked) { border-color: #0a2463; background: #f4f6fa; box-shadow: 0 0 0 1px #0a2463; }
    .judgment-option .t { font-weight: 600; color: #1c2434; }
    .judgment-option .s { font-size: .85rem; color: #6b7280; }
    .next-steps { list-style: none; padding: 0; margin: 0; counter-reset: s; }
    .next-steps li { position: relative; padding-left: 2rem; margin-bottom: .5rem; color: #4b5563; font-size: .9rem; }
    .next-steps li::before { counter-increment: s; content: counter(s); position: absolute; left: 0; top: 0; width: 1.4rem; height: 1.4rem;
        border-radius: 50%; background: #e8edf7; color: #0a2463; font-size: .75rem; font-weight: 700; display: flex; align-items: center; justify-content: center; }
</style>
@endpush

@section('content')
<div class="container an-page my-4">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <h1 class="h3 mb-1">Record an appeal by the accused</h1>
    <div class="text-muted mb-3">
        <strong class="text-dark">{{ $case->case_name }}</strong>
        @if ($case->case_file_number) &middot; {{ $case->case_file_number }}@endif
        @if ($accused) &middot; Accused: {{ $accused }}@endif
    </div>

    @if ($errors->any())
        <div class="alert alert-danger">
            <strong>The appeal was not recorded.</strong>
            <ul class="mb-0 mt-1">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <form action="{{ route('crime.appeal-notices.store') }}" method="POST" class="an-card mb-3" id="appeal-notice-form">
        @csrf
        <input type="hidden" name="case_id" value="{{ $case->id }}">

        <div class="sec">
            <div class="sec-title"><span class="an-step">1</span> Judgment being appealed</div>
            @foreach ($courtCases as $cc)
                <label class="judgment-option" for="cc_{{ $cc->id }}">
                    <input class="form-check-input mt-1" type="radio" name="court_case_id" id="cc_{{ $cc->id }}" value="{{ $cc->id }}" @checked($selected === (string) $cc->id) required>
                    <span>
                        <span class="t d-block">
                            @if ($cc->high_court_case_number) High Court {{ $cc->high_court_case_number }}
                            @elseif ($cc->magistrate_court_case_number) Magistrate's Court {{ $cc->magistrate_court_case_number }}
                            @else Court case #{{ $cc->id }} @endif
                        </span>
                        <span class="s">
                            Judgment delivered {{ $cc->judgment_delivered_date->format('j M Y') }}
                            @if ($cc->verdict) &middot; Verdict: {{ $cc->verdictLabel() }}@endif
                            @if ($cc->lastDayToAppeal()) &middot; Last day to appeal: {{ $cc->lastDayToAppeal()->format('j M Y') }}@endif
                        </span>
                    </span>
                </label>
            @endforeach
            @error('court_case_id')
                <div class="text-danger small">{{ $message }}</div>
            @enderror
        </div>

        <div class="sec">
            <div class="sec-title"><span class="an-step">2</span> The appeal</div>
            <div class="row g-3">
                <div class="col-md-5">
                    <label for="received_date" class="form-label">Date the appeal was received</label>
                    <input type="date" name="received_date" id="received_date" required max="{{ now('Pacific/Tarawa')->format('Y-m-d') }}"
                           class="form-control @error('received_date') is-invalid @enderror" value="{{ old('received_date', now('Pacific/Tarawa')->format('Y-m-d')) }}">
                    @error('received_date')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-12">
                    <label for="notes" class="form-label">Notes for the AG <span class="text-muted fw-normal">(optional)</span></label>
                    <textarea name="notes" id="notes" rows="3" maxlength="5000" class="form-control @error('notes') is-invalid @enderror"
                              placeholder="e.g. appeal against conviction and sentence; notice lodged by defence counsel">{{ old('notes') }}</textarea>
                </div>
            </div>
        </div>

        <div class="sec">
            <div class="sec-title"><i class="fas fa-route me-1"></i> What happens next</div>
            <ol class="next-steps">
                <li>The AG is notified and sees the appeal in "Waiting on you".</li>
                <li>The AG allocates it to a lawyer, or sends it to the DPP to allocate.</li>
                <li>The allocated lawyer handles the appeal as respondent and records it under Appeals.</li>
            </ol>
        </div>

        <div class="sec d-flex justify-content-end gap-2">
            <a href="{{ route('crime.criminalCase.index') }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary" id="appeal-notice-submit"><i class="fas fa-file-import me-1"></i> Record and bring to the AG</button>
        </div>
    </form>
</div>

@push('scripts')
<script>
    document.getElementById('appeal-notice-form').addEventListener('submit', function () {
        const btn = document.getElementById('appeal-notice-submit');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Recording…';
    });
</script>
@endpush
@endsection
