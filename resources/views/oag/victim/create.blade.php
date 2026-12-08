@extends('layouts.app')

@php
    $case = $case ?? null;
    $existingVictims = $existingVictims ?? collect();
    $existingAccused = $existingAccused ?? collect();
    // One block per victim; after a failed save, every block comes back.
    $rows = old('victims') ?: [[]];
    $defaultIsland = $case?->island_id;
    $nameOf = fn ($p) => trim($p->first_name.' '.$p->last_name);
    // Not every file has a victim: the Registry says which, rather than
    // being made to fill in a blank victim. Re-shown after a failed save.
    $choice = old('no_victims') ? 'no' : (old('victims') ? 'yes' : '');
@endphp

@push('styles')
<style>
    .vc-card { background: #fff; border: 1px solid #e3e7ef; border-radius: 12px; }
    .vc-card .sec { padding: 1.1rem 1.5rem; border-top: 1px solid #eef1f6; }
    .vc-card .sec:first-child { border-top: 0; }
    .vc-hint { font-size: .8rem; color: #6b7280; }
    .nc-steps { display: flex; list-style: none; padding: 0; margin: 0 0 1.25rem; gap: .5rem; flex-wrap: wrap; }
    .nc-steps li { flex: 1 1 140px; display: flex; align-items: center; gap: .5rem; padding: .55rem .75rem; border-radius: 10px;
        background: #fff; border: 1px solid #e3e7ef; font-size: .85rem; color: #6b7280; }
    .nc-steps li.done { color: #198754; }
    .nc-steps li.current { border-color: #0a2463; color: #0a2463; font-weight: 600; box-shadow: 0 0 0 1px #0a2463; }
    .nc-steps .n { width: 1.5rem; height: 1.5rem; border-radius: 50%; background: #e8edf7; color: #0a2463; display: inline-flex;
        align-items: center; justify-content: center; font-size: .75rem; font-weight: 700; flex-shrink: 0; }
    .nc-steps li.done .n { background: #198754; color: #fff; }
    .nc-steps li.current .n { background: #0a2463; color: #fff; }
    .vc-person { border: 1px solid #e3e7ef; border-radius: 10px; padding: 1rem 1.1rem; margin-bottom: .9rem; background: #fcfdff; }
    .vc-person-head { display: flex; align-items: center; gap: .5rem; margin-bottom: .75rem; }
    .vc-person-head .num { width: 1.6rem; height: 1.6rem; border-radius: 50%; background: #0a2463; color: #fff; display: inline-flex;
        align-items: center; justify-content: center; font-size: .78rem; font-weight: 700; }
    .vc-person-head .title { font-weight: 600; color: #0a2463; }
    .vc-person details summary { cursor: pointer; font-size: .85rem; color: #0a2463; margin-top: .75rem; }
    .vc-add { border: 2px dashed #c3ccdf; border-radius: 10px; background: #fff; color: #0a2463; width: 100%; padding: .7rem; font-weight: 600; }
    .vc-add:hover { border-color: #0a2463; background: #f4f6fa; }
    .vc-choice { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: .6rem; margin-bottom: 1rem; }
    .vc-choice label { display: flex; gap: .7rem; align-items: flex-start; border: 1px solid #e3e7ef; border-radius: 10px; padding: .8rem 1rem; cursor: pointer; background: #fff; }
    .vc-choice label:hover { border-color: #c3ccdf; background: #fafbfd; }
    .vc-choice label:has(input:checked) { border-color: #0a2463; background: #f4f6fa; box-shadow: 0 0 0 1px #0a2463; }
    .vc-choice .t { font-weight: 600; color: #1c2434; }
    .vc-choice .s { font-size: .82rem; color: #6b7280; }
</style>
@endpush

@section('content')
<div class="container my-4">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <h1 class="h3 mb-1">Add the victims</h1>
    <div class="text-muted mb-3">
        @if ($case)
            <strong class="text-dark">{{ $case->case_name }}</strong>@if ($case->case_file_number) &middot; {{ $case->case_file_number }}@endif
            @if ($existingAccused->isNotEmpty()) &middot; Accused: {{ $existingAccused->map($nameOf)->implode(', ') }}@endif
        @else
            Add a victim to a registered case.
        @endif
    </div>

    @if ($case)
        <ol class="nc-steps">
            <li class="done"><span class="n"><i class="fas fa-check"></i></span> File details</li>
            <li class="{{ $existingAccused->isNotEmpty() ? 'done' : '' }}"><span class="n">{!! $existingAccused->isNotEmpty() ? '<i class="fas fa-check"></i>' : '2' !!}</span> Accused</li>
            <li class="current"><span class="n">3</span> Victims</li>
            <li><span class="n"><i class="fas fa-user-tie"></i></span> DPP allocates</li>
        </ol>
    @endif

    @if ($existingVictims->isNotEmpty())
        <div class="alert alert-light border d-flex flex-wrap align-items-center gap-2">
            <span class="small text-muted me-1"><i class="fas fa-users me-1"></i> Already added:</span>
            @foreach ($existingVictims as $v)
                <span class="badge bg-light text-dark border fw-normal">{{ $nameOf($v) }}@if ($v->age_group) <span class="text-muted">({{ $v->age_group }})</span>@endif</span>
            @endforeach
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger">
            <strong>The victims were not saved.</strong>
            <ul class="mb-0 mt-1">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <form action="{{ route('crime.victim.store') }}" method="POST" class="vc-card mb-4" id="victim-form" data-age-ref="{{ $case?->ageReferenceDate()->format('Y-m-d') }}" data-age-when="{{ $case?->date_of_incident ? 'at the incident' : 'when the file was received' }}">
        @csrf

        <div class="sec">
            @if ($case)
                <input type="hidden" name="case_id" value="{{ $case->id }}">
            @else
                <div class="mb-3">
                    <label for="case_id" class="form-label">Case</label>
                    <select class="form-select @error('case_id') is-invalid @enderror" id="case_id" name="case_id" required>
                        <option value="">Choose the case…</option>
                        @foreach ($cases as $id => $name)
                            <option value="{{ $id }}" @selected(old('case_id', $selected_case_id ?? '') == $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            @if ($case)
                <div class="vc-choice" role="radiogroup" aria-label="Victims on this file">
                    <label for="choice_yes">
                        <input class="form-check-input mt-1" type="radio" name="victim_choice" id="choice_yes" value="yes" @checked($choice === 'yes')>
                        <span><span class="t d-block">{{ $existingVictims->isEmpty() ? 'This case has victims' : 'Add more victims' }}</span>
                            <span class="s d-block">Record each victim below.</span></span>
                    </label>
                    <label for="choice_no">
                        <input class="form-check-input mt-1" type="radio" name="victim_choice" id="choice_no" value="no" @checked($choice === 'no')>
                        <span><span class="t d-block">{{ $existingVictims->isEmpty() ? 'No victims on this file' : 'No more victims' }}</span>
                            <span class="s d-block">{{ $existingVictims->isEmpty() ? 'For example a drug or public-order offence. Registration finishes without a victim.' : 'Finish registration with the victims already added.' }}</span></span>
                    </label>
                </div>
                <input type="hidden" name="no_victims" id="no_victims" value="{{ $choice === 'no' ? '1' : '' }}">
            @endif

            <div id="victim-entry" @if ($case && $choice !== 'yes') style="display:none;" @endif>
            <div id="victim-list">
                @foreach (array_values($rows) as $i => $row)
                    @include('oag.victim._person', ['i' => $i, 'row' => $row, 'islands' => $islands, 'defaultIsland' => $defaultIsland])
                @endforeach
            </div>

            <button type="button" class="vc-add" id="add-victim"><i class="fas fa-user-plus me-1"></i> Add another victim</button>
            <div class="vc-hint mt-2">Add every victim on this file here; they are all saved together. Age and age group are worked out from the date of birth.</div>
            </div>
        </div>

        <div class="sec d-flex flex-wrap align-items-center justify-content-end gap-2">
            @if ($case)
                <a href="{{ route('crime.criminalCase.show', $case->id) }}" class="btn btn-outline-secondary me-auto">Finish later</a>
            @endif
            <button type="submit" class="btn btn-primary" id="victim-submit" @if ($case && $choice === '') disabled @endif>
                <i class="fas fa-check me-1"></i> <span id="victim-submit-text">{{ $choice === 'no' ? 'Finish registration (no victims)' : ($case && $choice === '' ? 'Choose an option above' : 'Save and finish registration') }}</span>
            </button>
        </div>

        {{-- A blank block for "Add another victim" --}}
        <template id="victim-template">
            @include('oag.victim._person', ['i' => '__N__', 'row' => [], 'islands' => $islands, 'defaultIsland' => $defaultIsland])
        </template>
    </form>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        const list = document.getElementById('victim-list');
        const template = document.getElementById('victim-template').innerHTML;
        let next = list.querySelectorAll('.vc-person').length;

        function renumber() {
            const blocks = list.querySelectorAll('.vc-person');
            blocks.forEach(function (b, n) {
                b.querySelector('.num').textContent = n + 1;
                b.querySelector('.remove-person').classList.toggle('d-none', blocks.length === 1);
            });
        }

        // The age and age group the system will record (same brackets as the server).
        function showAge(block) {
            const dob = block.querySelector('.dob'), hint = block.querySelector('.age-hint');
            if (!dob.value) { hint.textContent = ''; return; }
            const form = dob.closest('form');
            // Counted to the case's incident date (as saved), not today.
            const b = new Date(dob.value), t = form.dataset.ageRef ? new Date(form.dataset.ageRef) : new Date();
            const when = form.dataset.ageRef ? ' ' + form.dataset.ageWhen : '';
            let age = t.getFullYear() - b.getFullYear();
            if (t.getMonth() < b.getMonth() || (t.getMonth() === b.getMonth() && t.getDate() < b.getDate())) age--;
            if (age < 0) { hint.textContent = 'Not born yet' + when + '. Check the date.'; return; }
            const group = age < 13 ? 'Under 13' : age < 15 ? 'Under 15' : age < 18 ? 'Under 18' : 'Above 18';
            hint.textContent = 'Age ' + age + when + ' · ' + group;
        }

        list.addEventListener('input', function (e) { if (e.target.classList.contains('dob')) showAge(e.target.closest('.vc-person')); });
        list.addEventListener('click', function (e) {
            const btn = e.target.closest('.remove-person');
            if (!btn) return;
            btn.closest('.vc-person').remove();
            renumber();
        });
        document.getElementById('add-victim').addEventListener('click', function () {
            list.insertAdjacentHTML('beforeend', template.replaceAll('__N__', next++));
            renumber();
            const added = list.lastElementChild;
            added.querySelector('input').focus();
            added.scrollIntoView({ behavior: 'smooth', block: 'center' });
        });

        list.querySelectorAll('.vc-person').forEach(showAge);
        renumber();

        // Victims or none: with none, the victim fields are hidden and
        // disabled (so they are neither required nor sent).
        const entry = document.getElementById('victim-entry');
        const noVictims = document.getElementById('no_victims');
        const submit = document.getElementById('victim-submit');
        const submitText = document.getElementById('victim-submit-text');
        function applyChoice() {
            const picked = (document.querySelector('input[name="victim_choice"]:checked') || {}).value;
            if (!noVictims || !picked) return;
            const none = picked === 'no';
            entry.style.display = none ? 'none' : '';
            entry.querySelectorAll('#victim-list input, #victim-list select, #victim-list textarea').forEach((el) => { el.disabled = none; });
            noVictims.value = none ? '1' : '';
            submit.disabled = false;
            submitText.textContent = none ? 'Finish registration (no victims)' : 'Save and finish registration';
            if (!none) { const first = entry.querySelector('#victim-list input'); if (first) first.focus(); }
        }
        document.querySelectorAll('input[name="victim_choice"]').forEach((r) => r.addEventListener('change', applyChoice));
        applyChoice();
    })();
</script>
@endpush
