@extends('layouts.app')

@php
    $case = $case ?? null;
    $existingAccused = $existingAccused ?? collect();
@endphp

@push('styles')
<style>
    .ac-page { max-width: 860px; }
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

    <form action="{{ route('crime.accused.store') }}" method="POST" class="ac-card mb-4" id="accused-form">
        @csrf

        <div class="sec">
            <div class="sec-title"><i class="fas fa-user me-1"></i> Who</div>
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
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="first_name" class="form-label">First name</label>
                    <input type="text" id="first_name" name="first_name" maxlength="255" required
                           class="form-control @error('first_name') is-invalid @enderror" value="{{ old('first_name') }}">
                </div>
                <div class="col-md-6">
                    <label for="last_name" class="form-label">Last name</label>
                    <input type="text" id="last_name" name="last_name" maxlength="255" required
                           class="form-control @error('last_name') is-invalid @enderror" value="{{ old('last_name') }}">
                </div>
                <div class="col-12 ac-hint" id="name-hint" style="display:none;"><i class="fas fa-magic me-1"></i> Filled in from the case name; change it if needed.</div>
                <div class="col-md-4">
                    <label for="gender" class="form-label">Gender</label>
                    <select id="gender" name="gender" required class="form-select @error('gender') is-invalid @enderror">
                        <option value="">Choose…</option>
                        @foreach (['Male', 'Female', 'Other'] as $g)
                            <option value="{{ $g }}" @selected(old('gender') === $g)>{{ $g }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label for="date_of_birth" class="form-label">Date of birth</label>
                    <input type="date" id="date_of_birth" name="date_of_birth" required max="{{ now()->format('Y-m-d') }}"
                           class="form-control @error('date_of_birth') is-invalid @enderror" value="{{ old('date_of_birth') }}">
                    <div class="ac-hint" id="age-hint"></div>
                </div>
                <div class="col-md-4">
                    <label for="island_id" class="form-label">Home island</label>
                    <select id="island_id" name="island_id" required class="form-select @error('island_id') is-invalid @enderror">
                        <option value="">Choose…</option>
                        @foreach ($islands as $id => $name)
                            <option value="{{ $id }}" @selected(old('island_id', $case?->island_id) == $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        <div class="sec">
            <div class="sec-title"><i class="fas fa-address-card me-1"></i> Contact <span class="text-muted fw-normal small">(optional)</span></div>
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="phone" class="form-label">Phone</label>
                    <input type="text" id="phone" name="phone" maxlength="20" class="form-control @error('phone') is-invalid @enderror" value="{{ old('phone') }}">
                </div>
                <div class="col-md-6">
                    <label for="contact" class="form-label">Other contact</label>
                    <input type="text" id="contact" name="contact" maxlength="255" placeholder="e.g. email, or a relative to contact"
                           class="form-control @error('contact') is-invalid @enderror" value="{{ old('contact') }}">
                </div>
                <div class="col-12">
                    <label for="address" class="form-label">Address</label>
                    <textarea id="address" name="address" rows="2" class="form-control @error('address') is-invalid @enderror">{{ old('address') }}</textarea>
                </div>
            </div>
        </div>

        <div class="sec d-flex flex-wrap justify-content-end gap-2">
            @if ($case)
                <a href="{{ route('crime.criminalCase.show', $case->id) }}" class="btn btn-outline-secondary me-auto">Finish later</a>
            @endif
            <button type="submit" name="add_another_accused" value="1" class="btn btn-outline-primary"><i class="fas fa-user-plus me-1"></i> Save and add another accused</button>
            <button type="submit" name="continue_to_victim" value="1" class="btn btn-primary"><i class="fas fa-arrow-right me-1"></i> Save and add victims</button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        const caseInput = document.getElementById('case_id');
        const first = document.getElementById('first_name');
        const last = document.getElementById('last_name');
        const nameHint = document.getElementById('name-hint');

        // Case names follow "Republic vs <First> <Last>": suggest the accused's
        // name from it, without overwriting anything already typed. Only for
        // the first accused on the case.
        const firstAccused = {{ $existingAccused->isEmpty() ? 'true' : 'false' }};
        function suggestName() {
            if (!firstAccused || first.value.trim() || last.value.trim()) return;
            const name = caseInput.tagName === 'SELECT'
                ? (caseInput.options[caseInput.selectedIndex]?.dataset.caseName || '')
                : (caseInput.dataset.caseName || '');
            const m = name.match(/\bvs\.?\s+(.+)$/i);
            if (!m) return;
            const parts = m[1].trim().split(/\s+/);
            if (parts.length < 2) return;
            first.value = parts[0];
            last.value = parts.slice(1).join(' ');
            nameHint.style.display = '';
        }
        if (caseInput.tagName === 'SELECT') caseInput.addEventListener('change', suggestName);
        suggestName();

        // Show the age the system will record from the date of birth.
        const dob = document.getElementById('date_of_birth');
        const ageHint = document.getElementById('age-hint');
        function showAge() {
            if (!dob.value) { ageHint.textContent = ''; return; }
            const b = new Date(dob.value), t = new Date();
            let age = t.getFullYear() - b.getFullYear();
            if (t.getMonth() < b.getMonth() || (t.getMonth() === b.getMonth() && t.getDate() < b.getDate())) age--;
            ageHint.textContent = age >= 0 ? 'Age ' + age + (age < 18 ? ' (a child)' : '') : '';
        }
        dob.addEventListener('input', showAge);
        showAge();
    })();
</script>
@endpush
