@extends('layouts.app')

@php
    $nameOf = fn ($p) => trim($p->first_name.' '.$p->last_name);
    $fmt = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('j M Y') : null;
    $finding = old('evidence_status', '');
    $countRows = old('offences') ?: [[]];
    $findings = [
        'sufficient_evidence' => ['Sufficient evidence', 'There is enough evidence to charge.', 'fa-check-circle text-success'],
        'insufficient_evidence' => ['Close the file', 'Not enough evidence, settled out of court, or another reason not to go on. The case ends.', 'fa-times-circle text-danger'],
        'returned_to_police' => ['More investigation needed', 'The file goes back to the Police to investigate further.', 'fa-undo text-warning'],
        'pending_review' => ['Still reviewing', 'Save your notes and draft charges; nothing goes to the DPP yet.', 'fa-hourglass-half text-muted'],
    ];
@endphp

@push('styles')
<style>
    .cr-card { background: #fff; border: 1px solid #e3e7ef; border-radius: 12px; }
    .cr-card .sec { padding: 1.1rem 1.5rem; border-top: 1px solid #eef1f6; }
    .cr-card .sec:first-child { border-top: 0; }
    .cr-card .sec-title { font-weight: 600; color: #0a2463; margin-bottom: .75rem; }
    .cr-step { display: inline-flex; align-items: center; justify-content: center; width: 1.5rem; height: 1.5rem; border-radius: 50%;
        background: #0a2463; color: #fff; font-size: .75rem; margin-right: .4rem; }
    .cr-hint { font-size: .8rem; color: #6b7280; }
    .findings { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: .6rem; }
    .finding { display: flex; gap: .65rem; align-items: flex-start; border: 1px solid #e3e7ef; border-radius: 10px; padding: .75rem .9rem; cursor: pointer; background: #fff; }
    .finding:hover { border-color: #c3ccdf; background: #fafbfd; }
    .finding:has(input:checked) { border-color: #0a2463; background: #f4f6fa; box-shadow: 0 0 0 1px #0a2463; }
    .finding .t { font-weight: 600; color: #1c2434; }
    .finding .s { font-size: .82rem; color: #6b7280; }
    .cr-count { border: 1px solid #e3e7ef; border-radius: 10px; padding: 1rem 1.1rem; margin-bottom: .9rem; background: #fcfdff; }
    .cr-count-head { display: flex; align-items: center; gap: .5rem; margin-bottom: .75rem; }
    .cr-count-head .num { width: 1.6rem; height: 1.6rem; border-radius: 50%; background: #0a2463; color: #fff; display: inline-flex;
        align-items: center; justify-content: center; font-size: .78rem; font-weight: 700; }
    .cr-count-head .title { font-weight: 600; color: #0a2463; }
    .cr-add { border: 2px dashed #c3ccdf; border-radius: 10px; background: #fff; color: #0a2463; width: 100%; padding: .65rem; font-weight: 600; }
    .cr-add:hover { border-color: #0a2463; background: #f4f6fa; }
    .cr-side .lbl { color: #8a93a3; font-size: .7rem; text-transform: uppercase; letter-spacing: .04em; }
    .cr-side .val { color: #1c2434; margin-bottom: .6rem; }
    [data-show-for] { display: none; }
</style>
@endpush

@section('content')
<div class="container my-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('crime.criminalCase.index') }}">Criminal Cases</a></li>
            <li class="breadcrumb-item"><a href="{{ route('crime.criminalCase.show', $case->id) }}">{{ $case->case_name }}</a></li>
            <li class="breadcrumb-item active" aria-current="page">Case review</li>
        </ol>
    </nav>

    <h1 class="h3 mb-1">Case review</h1>
    <div class="text-muted mb-3"><strong class="text-dark">{{ $case->case_name }}</strong> &middot; {{ $case->case_file_number }}</div>

    @if ($errors->any())
        <div class="alert alert-danger">
            <strong>The review was not saved.</strong>
            <ul class="mb-0 mt-1">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="row g-4">
        <div class="col-lg-9">
            <form action="{{ route('crime.CaseReview.store') }}" method="POST" class="cr-card" id="review-form">
                @csrf
                <input type="hidden" name="case_id" value="{{ $case->id }}">

                {{-- 1. The finding --}}
                <div class="sec">
                    <div class="sec-title"><span class="cr-step">1</span> Your finding on the evidence</div>
                    <div class="findings">
                        @foreach ($findings as $value => [$title, $sub, $icon])
                            <label class="finding" for="ev_{{ $value }}">
                                <input class="form-check-input mt-1" type="radio" name="evidence_status" id="ev_{{ $value }}" value="{{ $value }}" @checked($finding === $value) required>
                                <span><span class="t d-block"><i class="fas {{ $icon }} me-1"></i>{{ $title }}</span><span class="s d-block">{{ $sub }}</span></span>
                            </label>
                        @endforeach
                    </div>
                    @error('evidence_status')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
                </div>

                {{-- 2. Recommendation (shown for a finding that has one) --}}
                <div class="sec" data-show-for="sufficient_evidence insufficient_evidence returned_to_police">
                    <div class="sec-title"><span class="cr-step">2</span> Recommendation</div>
                    @include('oag.crime.case_reviews._recommendation', ['current' => null, 'showLabel' => false])
                </div>

                {{-- 2. Notes, while still reviewing --}}
                <div class="sec" data-show-for="pending_review">
                    <div class="sec-title"><span class="cr-step">2</span> Your notes</div>
                    <label for="progress_notes" class="form-label">Notes so far <span class="text-muted fw-normal">(optional)</span></label>
                    <textarea id="progress_notes" name="progress_notes" rows="4" maxlength="10000" class="form-control @error('progress_notes') is-invalid @enderror"
                              placeholder="What you have checked, and what is still missing">{{ old('progress_notes') }}</textarea>
                    @error('progress_notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                {{-- 3a. Counts, for a prosecution, or a draft of them --}}
                <div class="sec" data-show-for="sufficient_evidence pending_review">
                    <div class="sec-title"><span class="cr-step">3</span> <span id="counts-title">Counts to charge</span></div>
                    <div class="cr-hint mb-3">Each count prints on the "Information by the Attorney-General" exactly as written here.</div>
                    <div id="count-list">
                        @foreach (array_values($countRows) as $i => $row)
                            @include('oag.crime.case_reviews._count', ['i' => $i, 'row' => $row, 'categories' => $categories])
                        @endforeach
                    </div>
                    @error('offences')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
                    <button type="button" class="cr-add" id="add-count"><i class="fas fa-plus me-1"></i> Add another count</button>
                </div>

                {{-- 3b. Why it is not going to court --}}
                <div class="sec" data-show-for="insufficient_evidence returned_to_police">
                    <div class="sec-title"><span class="cr-step">3</span> <span id="reason-title">Reason</span></div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="reason_for_closure_id" class="form-label" id="reason_for_closure_label">Reason</label>
                            <select class="form-select @error('reason_for_closure_id') is-invalid @enderror" id="reason_for_closure_id" name="reason_for_closure_id">
                                <option value="">Choose a reason…</option>
                                @foreach ($reasonsForClosure as $id => $reason)
                                    <option value="{{ $id }}" @if (\App\Models\OAG\Crime\ReasonsForClosure::isCloseOnly($reason)) data-close-only @endif @selected(old('reason_for_closure_id') == $id)>{{ $reason }}</option>
                                @endforeach
                            </select>
                            @error('reason_for_closure_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6" data-show-for="insufficient_evidence">
                            <label for="closure_decision" class="form-label">Recommended closure <span class="text-muted fw-normal">(optional; the DPP and AG decide)</span></label>
                            <select class="form-select @error('closure_decision') is-invalid @enderror" id="closure_decision" name="closure_decision">
                                <option value="">No preference</option>
                                <option value="nfa" @selected(old('closure_decision') === 'nfa')>No Further Action (NFA)</option>
                                <option value="nolle_prosequi" @selected(old('closure_decision') === 'nolle_prosequi')>Nolle Prosequi</option>
                            </select>
                        </div>
                    </div>
                </div>

                {{-- Date and save --}}
                <div class="sec d-flex flex-wrap align-items-end gap-3">
                    <div>
                        <label for="review_date" class="form-label">Date of review</label>
                        <input type="datetime-local" class="form-control @error('review_date') is-invalid @enderror" id="review_date" name="review_date"
                               value="{{ old('review_date', now('Pacific/Tarawa')->format('Y-m-d\TH:i')) }}" required>
                        @error('review_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="ms-auto d-flex gap-2">
                        <a href="{{ route('crime.criminalCase.show', $case->id) }}" class="btn btn-outline-secondary">Cancel</a>
                        <button type="submit" class="btn btn-primary" id="review-submit"><i class="fas fa-save me-1"></i> Save review</button>
                    </div>
                </div>

                <template id="count-template">
                    @include('oag.crime.case_reviews._count', ['i' => '__N__', 'row' => [], 'categories' => $categories])
                </template>
            </form>
        </div>

        {{-- The file, for reference while reviewing --}}
        <div class="col-lg-3">
            <div class="cr-card cr-side">
                <div class="sec">
                    <div class="sec-title"><i class="fas fa-folder me-1"></i> The file</div>
                    <div class="lbl">Police file</div><div class="val">{{ $case->case_file_number }}</div>
                    <div class="lbl">Received</div><div class="val">{{ $fmt($case->date_file_received) ?? '—' }}</div>
                    <div class="lbl">Incident</div><div class="val">{{ $fmt($case->date_of_incident) ?? 'Date not known' }}@if ($case->island) &middot; {{ $case->island->island_name }}@endif</div>
                    <div class="lbl">Accused</div>
                    <div class="val">
                        @forelse ($case->accused as $a)
                            <div>{{ $nameOf($a) }}@if ($a->age !== null && $a->age !== '') <span class="text-muted small">({{ $a->age }})</span>@endif</div>
                        @empty
                            <span class="text-muted">None added</span>
                        @endforelse
                    </div>
                    <div class="lbl">Victims</div>
                    <div class="val mb-0">
                        @forelse ($case->victims as $v)
                            <div>{{ $nameOf($v) }}@if ($v->age_group) <span class="text-muted small">({{ $v->age_group }})</span>@endif</div>
                        @empty
                            <span class="text-muted">None recorded</span>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        const form = document.getElementById('review-form');
        const reasonLabel = document.getElementById('reason_for_closure_label');
        const reasonTitle = document.getElementById('reason-title');
        const list = document.getElementById('count-list');
        const template = document.getElementById('count-template').innerHTML;
        let next = list.querySelectorAll('.cr-count').length;

        const finding = () => (form.querySelector('input[name="evidence_status"]:checked') || {}).value || '';

        // Show only the sections that fit the finding; hidden fields are
        // disabled so they are not sent (e.g. counts on a closure).
        function applyFinding() {
            const f = finding();
            form.querySelectorAll('[data-show-for]').forEach(function (el) {
                const show = el.dataset.showFor.split(' ').includes(f);
                el.style.display = show ? 'block' : 'none';
            });
            list.querySelectorAll('input, select, textarea').forEach((el) => { el.disabled = !['sufficient_evidence', 'pending_review'].includes(f); });
            document.getElementById('closure_decision').disabled = f !== 'insufficient_evidence';
            document.getElementById('counts-title').textContent = f === 'pending_review' ? 'Draft charges (optional)' : 'Counts to charge';
            // A reason that ends the case does not fit "More investigation needed".
            document.querySelectorAll('#reason_for_closure_id option[data-close-only]').forEach(function (option) {
                option.hidden = option.disabled = f === 'returned_to_police';
                if (option.disabled && option.selected) option.parentElement.value = '';
            });
            const returning = f === 'returned_to_police';
            reasonLabel.textContent = returning ? 'Reason for returning it' : 'Reason for closure';
            reasonTitle.textContent = returning ? 'Why it goes back to the Police' : 'Why it should not go to court';
        }

        function renumber() {
            const counts = list.querySelectorAll('.cr-count');
            counts.forEach(function (c, n) {
                c.querySelector('.num').textContent = n + 1;
                c.querySelector('.count-no').textContent = n + 1;
                c.querySelector('.remove-count').classList.toggle('d-none', counts.length === 1);
            });
        }

        document.getElementById('add-count').addEventListener('click', function () {
            list.insertAdjacentHTML('beforeend', template.replaceAll('__N__', next++));
            renumber();
            list.lastElementChild.querySelector('input').focus();
        });
        list.addEventListener('click', function (e) {
            const btn = e.target.closest('.remove-count');
            if (!btn) return;
            btn.closest('.cr-count').remove();
            renumber();
        });

        form.querySelectorAll('input[name="evidence_status"]').forEach((r) => r.addEventListener('change', applyFinding));
        applyFinding();
        renumber();

        form.addEventListener('submit', function () {
            const btn = document.getElementById('review-submit');
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving…';
        });
    })();
</script>
@endpush
