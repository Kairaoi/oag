@extends('layouts.app')

@php
    $case = $case ?? null;
    $existingAccused = $existingAccused ?? collect();
    // One block per accused; after a failed save, every block comes back.
    $rows = old('accused') ?: [[]];
    $defaultIsland = $case?->island_id;
@endphp

@push('styles')
<style>
    .ac-card { background: #fff; border: 1px solid #e3e7ef; border-radius: 12px; }
    .ac-card .sec { padding: 1.1rem 1.5rem; border-top: 1px solid #eef1f6; }
    .ac-card .sec:first-child { border-top: 0; }
    .ac-card .sec-title { font-weight: 600; color: #0a2463; margin-bottom: .75rem; }
    .ac-hint { font-size: .8rem; color: #6b7280; }
    .nc-steps { display: flex; list-style: none; padding: 0; margin: 0 0 1.25rem; gap: .5rem; flex-wrap: wrap; }
    .nc-steps li { flex: 1 1 140px; display: flex; align-items: center; gap: .5rem; padding: .55rem .75rem; border-radius: 10px;
        background: #fff; border: 1px solid #e3e7ef; font-size: .85rem; color: #6b7280; }
    .nc-steps li.done { color: #198754; }
    .nc-steps li.current { border-color: #0a2463; color: #0a2463; font-weight: 600; box-shadow: 0 0 0 1px #0a2463; }
    .nc-steps .n { width: 1.5rem; height: 1.5rem; border-radius: 50%; background: #e8edf7; color: #0a2463; display: inline-flex;
        align-items: center; justify-content: center; font-size: .75rem; font-weight: 700; flex-shrink: 0; }
    .nc-steps li.done .n { background: #198754; color: #fff; }
    .nc-steps li.current .n { background: #0a2463; color: #fff; }
    .ac-added { display: flex; flex-wrap: wrap; gap: .4rem; }
    .ac-person { border: 1px solid #e3e7ef; border-radius: 10px; padding: 1rem 1.1rem; margin-bottom: .9rem; background: #fcfdff; }
    .ac-person-head { display: flex; align-items: center; gap: .5rem; margin-bottom: .75rem; }
    .ac-person-head .num { width: 1.6rem; height: 1.6rem; border-radius: 50%; background: #0a2463; color: #fff; display: inline-flex;
        align-items: center; justify-content: center; font-size: .78rem; font-weight: 700; }
    .ac-person-head .title { font-weight: 600; color: #0a2463; }
    .ac-person details summary { cursor: pointer; font-size: .85rem; color: #0a2463; margin-top: .75rem; }
    .ac-add { border: 2px dashed #c3ccdf; border-radius: 10px; background: #fff; color: #0a2463; width: 100%; padding: .7rem; font-weight: 600; }
    .ac-add:hover { border-color: #0a2463; background: #f4f6fa; }
    .ac-added .badge { font-weight: 500; font-size: .85rem; }
</style>
@endpush

@section('content')
<div class="container ac-page my-4">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <h1 class="h3 mb-1">Add the accused</h1>
    <div class="text-muted mb-3">
        @if ($case)
            <strong class="text-dark">{{ $case->case_name }}</strong>@if ($case->case_file_number) &middot; {{ $case->case_file_number }}@endif
        @else
            Add an accused person to a registered case.
        @endif
    </div>

    @if ($case)
        <ol class="nc-steps">
            <li class="done"><span class="n"><i class="fas fa-check"></i></span> File details</li>
            <li class="current"><span class="n">2</span> Accused</li>
            <li><span class="n">3</span> Victims</li>
            <li><span class="n"><i class="fas fa-user-tie"></i></span> DPP allocates</li>
        </ol>
    @endif

    @if ($existingAccused->isNotEmpty())
        <div class="alert alert-light border d-flex flex-wrap align-items-center gap-2">
            <span class="small text-muted me-1"><i class="fas fa-users me-1"></i> Already added:</span>
            <span class="ac-added">
                @foreach ($existingAccused as $a)
                    <span class="badge bg-light text-dark border">{{ trim($a->first_name.' '.$a->last_name) }}</span>
                @endforeach
            </span>
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger">
            <strong>The accused was not saved.</strong>
            <ul class="mb-0 mt-1">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <form action="{{ route('crime.accused.store') }}" method="POST" class="ac-card mb-4" id="accused-form" data-age-ref="{{ $case?->ageReferenceDate()->format('Y-m-d') }}" data-age-when="{{ $case?->date_of_incident ? 'at the incident' : 'when the file was received' }}">
        @csrf

        <div class="sec">
            @if ($case)
                <input type="hidden" name="case_id" id="case_id" value="{{ $case->id }}" data-case-name="{{ $case->case_name }}">
            @else
                <div class="mb-3">
                    <label for="case_id" class="form-label">Case</label>
                    <select class="form-select @error('case_id') is-invalid @enderror" id="case_id" name="case_id" required>
                        <option value="">Choose the case…</option>
                        @foreach ($cases as $id => $name)
                            <option value="{{ $id }}" data-case-name="{{ $name }}" @selected(old('case_id') == $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div id="accused-list">
                @foreach (array_values($rows) as $i => $row)
                    @include('oag.accused._person', ['i' => $i, 'row' => $row, 'islands' => $islands, 'defaultIsland' => $defaultIsland])
                @endforeach
            </div>

            <button type="button" class="ac-add" id="add-accused"><i class="fas fa-user-plus me-1"></i> Add another accused</button>
            <div class="ac-hint mt-2">Add everyone charged on this file here; they are all saved together.</div>
        </div>

        <div class="sec d-flex flex-wrap justify-content-end gap-2">
            @if ($case)
                <a href="{{ route('crime.criminalCase.show', $case->id) }}" class="btn btn-outline-secondary me-auto">Finish later</a>
            @endif
            <button type="submit" class="btn btn-outline-primary" id="save-only"><i class="fas fa-save me-1"></i> Save</button>
            <button type="submit" name="continue_to_victim" value="1" class="btn btn-primary"><i class="fas fa-arrow-right me-1"></i> Save and add victims</button>
        </div>

        {{-- A blank block for "Add another accused" --}}
        <template id="accused-template">
            @include('oag.accused._person', ['i' => '__N__', 'row' => [], 'islands' => $islands, 'defaultIsland' => $defaultIsland])
        </template>
    </form>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        const list = document.getElementById('accused-list');
        const template = document.getElementById('accused-template').innerHTML;
        const caseInput = document.getElementById('case_id');
        let next = list.querySelectorAll('.ac-person').length;

        function renumber() {
            const blocks = list.querySelectorAll('.ac-person');
            blocks.forEach(function (b, n) {
                b.querySelector('.num').textContent = n + 1;
                b.querySelector('.remove-person').classList.toggle('d-none', blocks.length === 1);
            });
        }

        function showAge(block) {
            const dob = block.querySelector('.dob'), hint = block.querySelector('.age-hint');
            if (!dob.value) { hint.textContent = ''; return; }
            const form = dob.closest('form');
            // Counted to the case's incident date (as saved), not today.
            const b = new Date(dob.value), t = form.dataset.ageRef ? new Date(form.dataset.ageRef) : new Date();
            const when = form.dataset.ageRef ? ' ' + form.dataset.ageWhen : '';
            let age = t.getFullYear() - b.getFullYear();
            if (t.getMonth() < b.getMonth() || (t.getMonth() === b.getMonth() && t.getDate() < b.getDate())) age--;
            hint.textContent = age < 0 ? 'Not born yet' + when + '. Check the date.'
                : 'Age ' + age + when + (age < 10 ? '. Check the date.' : age < 18 ? ' (a child)' : '');
        }

        list.addEventListener('input', function (e) { if (e.target.classList.contains('dob')) showAge(e.target.closest('.ac-person')); });
        list.addEventListener('click', function (e) {
            const btn = e.target.closest('.remove-person');
            if (!btn) return;
            btn.closest('.ac-person').remove();
            renumber();
        });

        document.getElementById('add-accused').addEventListener('click', function () {
            list.insertAdjacentHTML('beforeend', template.replaceAll('__N__', next++));
            renumber();
            const added = list.lastElementChild;
            added.querySelector('input').focus();
            added.scrollIntoView({ behavior: 'smooth', block: 'center' });
        });

        // Suggest the first accused's name from "Republic vs <First> <Last>",
        // only when nobody is on the case yet and nothing has been typed.
        const firstAccused = {{ $existingAccused->isEmpty() ? 'true' : 'false' }};
        function suggestName() {
            const block = list.querySelector('.ac-person');
            if (!firstAccused || !block) return;
            const first = block.querySelector('.first-name'), last = block.querySelector('.last-name');
            if (first.value.trim() || last.value.trim()) return;
            const name = caseInput.tagName === 'SELECT'
                ? (caseInput.options[caseInput.selectedIndex]?.dataset.caseName || '')
                : (caseInput.dataset.caseName || '');
            const m = name.match(/\bvs\.?\s+(.+)$/i);
            if (!m) return;
            const parts = m[1].trim().split(/\s+/);
            if (parts.length < 2) return;
            first.value = parts[0];
            last.value = parts.slice(1).join(' ');
            block.querySelector('.name-hint').style.display = '';
        }
        if (caseInput.tagName === 'SELECT') caseInput.addEventListener('change', suggestName);
        suggestName();

        list.querySelectorAll('.ac-person').forEach(showAge);
        renumber();
    })();
</script>
@endpush
