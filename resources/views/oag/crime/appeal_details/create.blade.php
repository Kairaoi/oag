@extends('layouts.app')

@php
    // Who is appealing: "court" = the Republic (OAG appeals a lost case),
    // "defendant" = the accused appeals and the OAG responds.
    $who = old('filing_date_type', $eligibility
        ? ($eligibility['defendant'] && !$eligibility['court'] ? 'defendant' : ($eligibility['court'] && !$eligibility['defendant'] ? 'court' : ''))
        : '');
    $accused = $originalCase?->accused->map(fn ($a) => trim($a->first_name.' '.$a->last_name))->filter()->implode(', ');
@endphp

@push('styles')
<style>
    .ap-card { background: #fff; border: 1px solid #e3e7ef; border-radius: 12px; }
    .ap-card .sec { padding: 1.1rem 1.5rem; border-top: 1px solid #eef1f6; }
    .ap-card .sec:first-child { border-top: 0; }
    .ap-card .sec-title { font-weight: 600; color: #0a2463; margin-bottom: .75rem; }
    .ap-step { display: inline-flex; align-items: center; justify-content: center; width: 1.5rem; height: 1.5rem; border-radius: 50%;
        background: #0a2463; color: #fff; font-size: .75rem; margin-right: .4rem; }
    .ap-hint { font-size: .8rem; color: #6b7280; }
    .who-option { display: flex; gap: .75rem; align-items: flex-start; border: 1px solid #e3e7ef; border-radius: 10px; padding: .8rem 1rem; cursor: pointer; height: 100%; }
    .who-option:hover { border-color: #c3ccdf; background: #fafbfd; }
    .who-option:has(input:checked) { border-color: #0a2463; background: #f4f6fa; box-shadow: 0 0 0 1px #0a2463; }
    .who-option.unavailable { opacity: .6; cursor: not-allowed; }
    .who-option .t { font-weight: 600; color: #1c2434; }
    .who-option .s { font-size: .82rem; color: #6b7280; }
    .who-option .state { font-size: .78rem; margin-top: .3rem; }
</style>
@endpush

@section('content')
<div class="container ap-page my-4">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <h1 class="h3 mb-1">Record an appeal in the High Court</h1>
    <div class="text-muted mb-3">
        @if ($originalCase)
            <strong class="text-dark">{{ $originalCase->case_name }}</strong>
            @if ($originalCase->case_file_number) &middot; {{ $originalCase->case_file_number }}@endif
            @if ($accused) &middot; Accused: {{ $accused }}@endif
            @if ($courtCase?->judgment_delivered_date) &middot; Judgment {{ $courtCase->judgment_delivered_date->format('j M Y') }}@if ($courtCase->verdict) ({{ $courtCase->verdictLabel() }})@endif @endif
        @else
            Links a new appeal to an existing criminal case.
        @endif
    </div>

    @if ($errors->any())
        <div class="alert alert-danger">
            <strong>The appeal was not recorded.</strong>
            <ul class="mb-0 mt-1">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    @if ($goesToCourtOfAppeal)
        <div class="alert alert-warning">
            This form is for appeals from the Magistrate's Court. This judgment was given by the High Court, so the appeal goes to the Court of Appeal.
            <a href="{{ route('crime.courtOfAppeal.create', $originalCase->id) }}" class="alert-link">Open the Court of Appeal form</a>
        </div>
    @endif

    @if (count($cases) === 0)
        <div class="alert alert-warning">
            No case can take an appeal right now. Every case either already has an appeal in progress or is itself an appeal case.
            Resolve an existing appeal (mark it dismissed or withdrawn) to make its case eligible again.
        </div>
    @else
    <form action="{{ route('crime.appeal.store') }}" method="POST" class="ap-card mb-4" id="appeal-form">
        @csrf

        {{-- 1. Who is appealing --}}
        <div class="sec">
            <div class="sec-title"><span class="ap-step">1</span> Who is appealing?</div>

            @if ($originalCase)
                <input type="hidden" name="case_id" value="{{ $originalCase->id }}">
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

            <div class="row g-2">
                @foreach ([
                    'court' => ['The Republic (OAG)', 'We appeal the judgment, on grounds the AG has advised.',
                                'Ready: the AG advised an appeal and the DPP passed it to you.',
                                'Not yet: the AG must advise an appeal and the DPP pass it to you first.'],
                    'defendant' => ['The accused', 'The defence appealed; the OAG responds as respondent.',
                                'Ready: the appeal was recorded by the Registry and allocated to you.',
                                'Not yet: the Registry must record the appeal and the AG or DPP allocate it first.'],
                ] as $value => [$title, $sub, $ready, $notYet])
                    @php $available = $eligibility === null || $eligibility[$value]; @endphp
                    <div class="col-md-6">
                        <label class="who-option {{ $available ? '' : 'unavailable' }}" for="who_{{ $value }}">
                            <input class="form-check-input mt-1" type="radio" name="filing_date_type" id="who_{{ $value }}" value="{{ $value }}"
                                   @checked($who === $value) @disabled(!$available) required>
                            <span>
                                <span class="t d-block">{{ $title }}</span>
                                <span class="s d-block">{{ $sub }}</span>
                                @if ($eligibility !== null)
                                    <span class="state d-block {{ $available ? 'text-success' : 'text-muted' }}">
                                        <i class="fas {{ $available ? 'fa-check-circle' : 'fa-clock' }} me-1"></i>{{ $available ? $ready : $notYet }}
                                    </span>
                                @endif
                            </span>
                        </label>
                    </div>
                @endforeach
            </div>
            @error('filing_date_type')
                <div class="text-danger small mt-2">{{ $message }}</div>
            @enderror
        </div>

        {{-- 2. The appeal --}}
        <div class="sec">
            <div class="sec-title"><span class="ap-step">2</span> The appeal</div>
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="appeal_case_number" class="form-label">Appeal case number</label>
                    <input type="text" name="appeal_case_number" id="appeal_case_number" required maxlength="255"
                           class="form-control @error('appeal_case_number') is-invalid @enderror" value="{{ old('appeal_case_number') }}">
                    @error('appeal_case_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="filing_date_value" class="form-label" id="filing_date_label">Date filed</label>
                    <input type="date" name="filing_date_value" id="filing_date_value" required max="{{ now('Pacific/Tarawa')->format('Y-m-d') }}"
                           class="form-control @error('filing_date_value') is-invalid @enderror" value="{{ old('filing_date_value', now('Pacific/Tarawa')->format('Y-m-d')) }}">
                    <div class="ap-hint" id="filing_date_hint">The date the OAG filed the appeal.</div>
                    @error('filing_date_value')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="high_court_case_number" class="form-label">High Court case no.</label>
                    <input type="text" name="high_court_case_number" id="high_court_case_number" maxlength="255"
                           class="form-control @error('high_court_case_number') is-invalid @enderror"
                           value="{{ old('high_court_case_number', $suggestedValues['high_court_case_number'] ?? '') }}">
                    <div class="ap-hint">Of the judgment being appealed.</div>
                </div>
                <div class="col-md-6">
                    <label for="magistrate_court_case_number" class="form-label">Magistrate's Court case no.</label>
                    <input type="text" name="magistrate_court_case_number" id="magistrate_court_case_number" maxlength="255"
                           class="form-control @error('magistrate_court_case_number') is-invalid @enderror"
                           value="{{ old('magistrate_court_case_number', $suggestedValues['magistrate_court_case_number'] ?? '') }}">
                    <div class="ap-hint">If it was heard there.</div>
                </div>
                <div class="col-md-6">
                    <label for="appeal_status" class="form-label">Status</label>
                    <select name="appeal_status" id="appeal_status" class="form-select @error('appeal_status') is-invalid @enderror" required>
                        @foreach (['pending' => 'In this court (waiting, or judgment delivered)', 'dismissed' => 'Dismissed: the appeal failed', 'withdrawn' => 'Withdrawn: the appeal was dropped', 'appealed' => 'Taken on to the Court of Appeal'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('appeal_status', 'pending') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        {{-- 3. Outcome, usually filled in later --}}
        <div class="sec">
            <div class="sec-title"><span class="ap-step">3</span> Outcome <span class="text-muted fw-normal small">(leave blank until the appeal is decided)</span></div>
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="judgment_delivered_date" class="form-label">Appeal judgment delivered</label>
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
            <a href="{{ $originalCase ? route('crime.criminalCase.show', $originalCase->id) : route('crime.criminalCase.index') }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary" id="appeal-submit"><i class="fas fa-balance-scale me-1"></i> Record appeal</button>
        </div>
    </form>
    @endif
</div>
@endsection

@push('scripts')
<script>
    (function () {
        const form = document.getElementById('appeal-form');
        if (!form) return;
        const label = document.getElementById('filing_date_label');
        const hint = document.getElementById('filing_date_hint');
        function sync() {
            const who = (form.querySelector('input[name="filing_date_type"]:checked') || {}).value;
            if (who === 'defendant') {
                label.textContent = 'Date received';
                hint.textContent = "The date the accused's appeal was received.";
            } else {
                label.textContent = 'Date filed';
                hint.textContent = 'The date the OAG filed the appeal.';
            }
        }
        form.querySelectorAll('input[name="filing_date_type"]').forEach((r) => r.addEventListener('change', sync));
        sync();
        form.addEventListener('submit', function () {
            const btn = document.getElementById('appeal-submit');
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving…';
        });
    })();
</script>
@endpush

@include('oag.crime.appeal_details._result_script', ['filedByName' => 'filing_date_type'])
