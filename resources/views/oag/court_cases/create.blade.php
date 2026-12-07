@extends('layouts.app')

@php
    use App\Models\OAG\Crime\CourtCase;
    $filed = $chargeFileDated ? \Carbon\Carbon::parse($chargeFileDated) : null;
    $judged = (bool) old('has_judgment');
    $accused = $case->accused->map(fn ($p) => trim($p->first_name.' '.$p->last_name))->filter()->implode(', ');
@endphp

@push('styles')
<style>
    .cc-page { max-width: 1080px; }
    .cc-form { background: #fff; border: 1px solid #e3e7ef; border-radius: 12px; }
    .cc-form .sec { padding: 1.1rem 1.5rem; border-top: 1px solid #eef1f6; }
    .cc-form .sec:first-child { border-top: 0; }
    .cc-form .sec-title { font-weight: 600; color: #0a2463; margin-bottom: .75rem; font-size: 1rem; }
    .cc-form .form-label { font-weight: 600; color: #1f2937; }
    .cc-form .hint, .cc-form .lbl { font-size: .82rem; color: #5f6b7d; }
    .cc-form .val { color: #1c2434; margin-bottom: .6rem; overflow-wrap: anywhere; }
</style>
@endpush

@section('content')
<div class="container cc-page my-4">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <h1 class="h3 mb-1">Record court case</h1>
    <div class="text-muted mb-3"><strong class="text-dark">{{ $case->case_name }}</strong> &middot; {{ $case->case_file_number }}</div>

    @if ($errors->any())
        <div class="alert alert-danger">
            <strong>The court case was not saved.</strong>
            <ul class="mb-0 mt-1">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="row g-4">
        <div class="col-lg-8">
            <form action="{{ route('crime.court-cases.store') }}" method="POST" class="cc-form" id="court-case-form">
                @csrf
                <input type="hidden" name="case_id" value="{{ $case->id }}">
                <input type="hidden" name="charge_file_dated" value="{{ $filed?->format('Y-m-d') }}">

                <div class="sec">
                    <h2 class="sec-title">Filing</h2>
                    <div class="row g-3">
                        <div class="col-md-5">
                            <div class="form-label">Charge filed in Court</div>
                            <div>{{ $filed?->format('j M Y') ?? 'Not recorded' }}</div>
                            <div class="hint">Recorded by the Registry.</div>
                        </div>
                        <div class="col-md-7">
                            <label for="high_court_case_number" class="form-label">High Court case number <span class="text-muted fw-normal">(optional)</span></label>
                            <input type="text" name="high_court_case_number" id="high_court_case_number" maxlength="255"
                                   class="form-control @error('high_court_case_number') is-invalid @enderror" value="{{ old('high_court_case_number') }}">
                            <div class="hint mt-1">If the Court has not given one yet, add it later with Edit.</div>
                        </div>
                    </div>
                </div>

                <div class="sec">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="has_judgment" value="1" id="has_judgment" @checked($judged)>
                        <label class="form-check-label fw-semibold" for="has_judgment">The judgment has already been delivered</label>
                    </div>
                    <div class="hint">Leave this unticked for a new case. Add the judgment later with Edit.</div>

                    <fieldset id="judgment-fields" class="mt-3" @if (! $judged) hidden disabled @endif>
                        <legend class="sec-title">Judgment</legend>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label for="judgment_delivered_date" class="form-label">Judgment delivered</label>
                                <input type="date" name="judgment_delivered_date" id="judgment_delivered_date" required
                                       min="{{ $filed?->format('Y-m-d') }}" max="{{ now('Pacific/Tarawa')->format('Y-m-d') }}"
                                       class="form-control @error('judgment_delivered_date') is-invalid @enderror" value="{{ old('judgment_delivered_date') }}">
                            </div>
                            <div class="col-md-4">
                                <label for="verdict" class="form-label">Verdict</label>
                                <select name="verdict" id="verdict" required class="form-select @error('verdict') is-invalid @enderror">
                                    <option value="">Choose…</option>
                                    @foreach (CourtCase::VERDICTS as $value => $label)
                                        <option value="{{ $value }}" @selected(old('verdict') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label for="court_outcome" class="form-label">Outcome for the prosecution</label>
                                <select name="court_outcome" id="court_outcome" class="form-select @error('court_outcome') is-invalid @enderror">
                                    <option value="">Not recorded</option>
                                    @foreach (CourtCase::OUTCOMES as $value => $label)
                                        <option value="{{ $value }}" @selected(old('court_outcome') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                <div class="hint mt-1">Follows the verdict. Choose it only for Withdrawn or Other.</div>
                            </div>
                            <div class="col-12">
                                <label for="decision_principle_established" class="form-label">Decision principle established <span class="text-muted fw-normal">(optional)</span></label>
                                <textarea name="decision_principle_established" id="decision_principle_established" rows="3"
                                          class="form-control @error('decision_principle_established') is-invalid @enderror">{{ old('decision_principle_established') }}</textarea>
                            </div>
                        </div>
                    </fieldset>
                </div>

                <div class="sec d-flex flex-wrap justify-content-end gap-2">
                    <a href="{{ route('crime.criminalCase.index') }}" class="btn btn-outline-secondary px-4">Cancel</a>
                    <button type="submit" class="btn btn-primary px-4" id="court-case-btn">Save court case</button>
                </div>
            </form>
        </div>

        <div class="col-lg-4">
            <div class="cc-form">
                <div class="sec">
                    <h2 class="sec-title">The case</h2>
                    <div class="lbl">Accused</div>
                    <div class="val">{{ $accused ?: 'Not recorded' }}</div>
                    <div class="lbl">Charges</div>
                    <div class="val">
                        @forelse ($case->offences as $offence)
                            <div>{{ $offence->offence_name }}</div>
                        @empty
                            Not recorded
                        @endforelse
                    </div>
                    <div class="lbl">Assigned lawyer</div>
                    <div class="val">{{ $case->lawyer?->name ?? 'Not recorded' }}</div>
                    <a href="{{ route('crime.criminalCase.show', $case->id) }}">View case</a>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@include('oag.court_cases._outcome_script')

@push('scripts')
<script>
    (function () {
        const tick = document.getElementById('has_judgment');
        const fields = document.getElementById('judgment-fields');
        // Disabled fields are not sent, so an unticked judgment is never saved.
        const apply = () => { fields.hidden = fields.disabled = !tick.checked; };
        tick.addEventListener('change', apply);
        apply();
        document.getElementById('court-case-form').addEventListener('submit', function () {
            document.getElementById('court-case-btn').disabled = true;
        });
    })();
</script>
@endpush
