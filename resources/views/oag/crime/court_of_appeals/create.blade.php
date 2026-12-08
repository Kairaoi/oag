@extends('layouts.app')

@php
    $accused = $case?->accused->map(fn ($a) => trim($a->first_name.' '.$a->last_name))->filter()->implode(', ');
    $fmt = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('j M Y') : null;
    $outcomeLabel = fn ($o) => ['win' => 'Won', 'lose' => 'Lost'][$o] ?? null;
    // Who took the matter further: "court" = the Republic, "defendant" = the accused.
    $who = old('filing_date_source', $priorAppeal?->filing_date_source ?? $appellant ?? '');
@endphp

@push('styles')
<style>
    .coa-card { background: #fff; border: 1px solid #e3e7ef; border-radius: 12px; }
    .coa-card .sec { padding: 1.1rem 1.5rem; border-top: 1px solid #eef1f6; }
    .coa-card .sec:first-child { border-top: 0; }
    .coa-card .sec-title { font-weight: 600; color: #0a2463; margin-bottom: .75rem; }
    .coa-step { display: inline-flex; align-items: center; justify-content: center; width: 1.5rem; height: 1.5rem; border-radius: 50%;
        background: #0a2463; color: #fff; font-size: .75rem; margin-right: .4rem; }
    .coa-hint { font-size: .8rem; color: #6b7280; }
    .coa-from { background: #f8f9fc; border: 1px solid #eef1f6; border-radius: 10px; padding: .75rem 1rem; font-size: .9rem; }
    .who-option { display: flex; gap: .75rem; align-items: flex-start; border: 1px solid #e3e7ef; border-radius: 10px; padding: .8rem 1rem; cursor: pointer; height: 100%; }
    .who-option:hover { border-color: #c3ccdf; background: #fafbfd; }
    .who-option:has(input:checked) { border-color: #0a2463; background: #f4f6fa; box-shadow: 0 0 0 1px #0a2463; }
    .who-option .t { font-weight: 600; color: #1c2434; }
    .who-option .s { font-size: .82rem; color: #6b7280; }
</style>
@endpush

@section('content')
<div class="container coa-page my-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('crime.courtOfAppeal.index') }}">Court of Appeal</a></li>
            <li class="breadcrumb-item active" aria-current="page">Record a case</li>
        </ol>
    </nav>

    <h1 class="h3 mb-1">Take a case to the Court of Appeal</h1>
    <div class="text-muted mb-3">
        @if ($case)
            <strong class="text-dark">{{ $case->case_name }}</strong>
            @if ($case->case_file_number) &middot; {{ $case->case_file_number }}@endif
            @if ($accused) &middot; Accused: {{ $accused }}@endif
        @else
            Records a Court of Appeal filing against an existing criminal case.
        @endif
    </div>

    @if ($errors->any())
        <div class="alert alert-danger">
            <strong>The Court of Appeal case was not recorded.</strong>
            <ul class="mb-0 mt-1">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <form action="{{ route('crime.courtOfAppeal.store') }}" method="POST" class="coa-card mb-4" id="coa-form">
        @csrf

        {{-- 1. What is being taken further --}}
        <div class="sec">
            <div class="sec-title"><span class="coa-step">1</span> Decision being appealed</div>
            @if ($case)
                <input type="hidden" name="case_id" value="{{ $case->id }}">
                <div class="coa-from mb-3">
                    @if ($priorAppeal)
                        <div><strong>Appeal {{ $priorAppeal->appeal_case_number ?: '' }}</strong>
                            @if ($priorAppeal->judgment_delivered_date) &middot; decided {{ $fmt($priorAppeal->judgment_delivered_date) }}@endif
                            @if ($outcomeLabel($priorAppeal->court_outcome)) &middot; OAG {{ strtolower($outcomeLabel($priorAppeal->court_outcome)) }}@endif
                        </div>
                        <div class="coa-hint">The appeal decision is what goes to the Court of Appeal.</div>
                    @elseif ($courtCase)
                        <div><strong>High Court {{ $courtCase->high_court_case_number ?: 'judgment' }}</strong>
                            @if ($courtCase->judgment_delivered_date) &middot; judgment {{ $fmt($courtCase->judgment_delivered_date) }}@endif
                            @if ($courtCase->verdict) &middot; {{ $courtCase->verdictLabel() }}@endif
                        </div>
                        <div class="coa-hint">Was this judgment given by the Magistrate's Court? Then the appeal goes to the High Court.
                            <a href="{{ route('crime.court-cases.edit', $courtCase->id) }}">Correct the court case numbers first</a>.</div>
                    @else
                        <div class="text-muted">No judgment recorded yet.</div>
                    @endif
                </div>
            @else
                <div class="mb-3">
                    <label for="case_id" class="form-label">Case</label>
                    <select id="case_id" name="case_id" class="form-select @error('case_id') is-invalid @enderror" required>
                        <option value="">Choose the case…</option>
                        @foreach ($cases as $id => $name)
                            <option value="{{ $id }}" @selected(old('case_id') == $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div class="form-label">Who is taking it to the Court of Appeal?</div>
            <div class="row g-2">
                @foreach (['court' => ['The Republic (OAG)', 'We appeal the decision.'], 'defendant' => ['The accused', 'The defence appealed; the OAG responds.']] as $value => [$title, $sub])
                    <div class="col-md-6">
                        <label class="who-option" for="who_{{ $value }}">
                            <input class="form-check-input mt-1" type="radio" name="filing_date_source" id="who_{{ $value }}" value="{{ $value }}" @checked($who === $value) required>
                            <span><span class="t d-block">{{ $title }}</span><span class="s d-block">{{ $sub }}</span></span>
                        </label>
                    </div>
                @endforeach
            </div>
            @error('filing_date_source')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
        </div>

        {{-- 2. The filing --}}
        <div class="sec">
            <div class="sec-title"><span class="coa-step">2</span> The filing</div>
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="appeal_case_number" class="form-label">Court of Appeal case number</label>
                    <input type="text" name="appeal_case_number" id="appeal_case_number" maxlength="255"
                           class="form-control @error('appeal_case_number') is-invalid @enderror" value="{{ old('appeal_case_number') }}">
                    <div class="coa-hint">If the court has given one.</div>
                </div>
                <div class="col-md-6">
                    <label for="appeal_filing_date" class="form-label" id="filing_date_label">Date filed</label>
                    <input type="date" name="appeal_filing_date" id="appeal_filing_date" required max="{{ now('Pacific/Tarawa')->format('Y-m-d') }}"
                           class="form-control @error('appeal_filing_date') is-invalid @enderror" value="{{ old('appeal_filing_date', now('Pacific/Tarawa')->format('Y-m-d')) }}">
                    <div class="coa-hint" id="filing_date_hint">The date the OAG filed it.</div>
                    @error('appeal_filing_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>

        {{-- 3. Outcome, filled in later --}}
        <div class="sec">
            <div class="sec-title"><span class="coa-step">3</span> Outcome <span class="text-muted fw-normal small">(leave blank until the Court of Appeal decides)</span></div>
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="judgment_delivered_date" class="form-label">Judgment delivered</label>
                    <input type="date" name="judgment_delivered_date" id="judgment_delivered_date"
                           class="form-control @error('judgment_delivered_date') is-invalid @enderror" value="{{ old('judgment_delivered_date') }}">
                </div>
                <div class="col-md-6">
                    <label for="court_outcome" class="form-label">Outcome for the OAG</label>
                    <select name="court_outcome" id="court_outcome" class="form-select @error('court_outcome') is-invalid @enderror">
                        <option value="">Not decided yet</option>
                        <option value="win" @selected(old('court_outcome') === 'win')>Won</option>
                        <option value="lose" @selected(old('court_outcome') === 'lose')>Lost</option>
                        <option value="retrial" @selected(old('court_outcome') === 'retrial')>New trial ordered</option>
                    </select>
                </div>
                <div class="col-12">
                    <label for="decision_principle_established" class="form-label">Decision principle established</label>
                    <textarea name="decision_principle_established" id="decision_principle_established" rows="3"
                              class="form-control @error('decision_principle_established') is-invalid @enderror">{{ old('decision_principle_established') }}</textarea>
                </div>
            </div>
        </div>

        <div class="sec d-flex justify-content-end gap-2">
            <a href="{{ $case ? route('crime.criminalCase.show', $case->id) : route('crime.courtOfAppeal.index') }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary" id="coa-submit"><i class="fas fa-landmark me-1"></i> Record Court of Appeal case</button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        const form = document.getElementById('coa-form');
        const label = document.getElementById('filing_date_label');
        const hint = document.getElementById('filing_date_hint');
        function sync() {
            const who = (form.querySelector('input[name="filing_date_source"]:checked') || {}).value;
            label.textContent = who === 'defendant' ? 'Date received' : 'Date filed';
            hint.textContent = who === 'defendant' ? "The date the accused's appeal was received." : 'The date the OAG filed it.';
        }
        form.querySelectorAll('input[name="filing_date_source"]').forEach((r) => r.addEventListener('change', sync));
        sync();
        form.addEventListener('submit', function () {
            const btn = document.getElementById('coa-submit');
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving…';
        });
    })();
</script>
@endpush
