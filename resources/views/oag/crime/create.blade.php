@extends('layouts.app')

@push('styles')
<style>
    .nc-card { background: #fff; border: 1px solid #e3e7ef; border-radius: 12px; }
    .nc-card .sec { padding: 1.1rem 1.5rem; border-top: 1px solid #eef1f6; }
    .nc-card .sec:first-child { border-top: 0; }
    .nc-card .sec-title { font-weight: 600; color: #0a2463; margin-bottom: .75rem; }
    .nc-hint { font-size: .8rem; color: #6b7280; }
    .nc-steps { display: flex; list-style: none; padding: 0; margin: 0 0 1.25rem; gap: .5rem; flex-wrap: wrap; }
    .nc-steps li { flex: 1 1 140px; display: flex; align-items: center; gap: .5rem; padding: .55rem .75rem; border-radius: 10px;
        background: #fff; border: 1px solid #e3e7ef; font-size: .85rem; color: #6b7280; }
    .nc-steps li.current { border-color: #0a2463; color: #0a2463; font-weight: 600; box-shadow: 0 0 0 1px #0a2463; }
    .nc-steps .n { width: 1.5rem; height: 1.5rem; border-radius: 50%; background: #e8edf7; color: #0a2463; display: inline-flex;
        align-items: center; justify-content: center; font-size: .75rem; font-weight: 700; flex-shrink: 0; }
    .nc-steps li.current .n { background: #0a2463; color: #fff; }
</style>
@endpush

@section('content')
<div class="container nc-page my-4">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <h1 class="h3 mb-1">Register a new case</h1>
    <div class="text-muted mb-3">For a file received from the Police. The DPP allocates it to a lawyer once it is registered.</div>

    {{-- Where this sits in registration --}}
    <ol class="nc-steps">
        <li class="current"><span class="n">1</span> File details</li>
        <li><span class="n">2</span> Accused</li>
        <li><span class="n">3</span> Victims</li>
        <li><span class="n"><i class="fas fa-user-tie"></i></span> DPP allocates</li>
    </ol>

    @if ($errors->any())
        <div class="alert alert-danger">
            <strong>The case was not registered.</strong>
            <ul class="mb-0 mt-1">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <form action="{{ route('crime.criminalCase.store') }}" method="POST" class="nc-card mb-4" id="new-case-form">
        @csrf

        <div class="sec">
            <div class="sec-title"><i class="fas fa-folder me-1"></i> The Police file</div>
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="case_file_number" class="form-label">Police case file number</label>
                    <input type="text" id="case_file_number" name="case_file_number" maxlength="255" required autofocus
                           class="form-control @error('case_file_number') is-invalid @enderror" value="{{ old('case_file_number') }}">
                    <div class="nc-hint">As written on the Police file. Must be unique.</div>
                    @error('case_file_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="date_file_received" class="form-label">Date received</label>
                    <input type="date" id="date_file_received" name="date_file_received" required max="{{ now('Pacific/Tarawa')->format('Y-m-d') }}"
                           class="form-control @error('date_file_received') is-invalid @enderror" value="{{ old('date_file_received', now('Pacific/Tarawa')->format('Y-m-d')) }}">
                    @error('date_file_received')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-12">
                    <label for="case_name" class="form-label">Case name</label>
                    <input type="text" id="case_name" name="case_name" maxlength="255" required
                           class="form-control @error('case_name') is-invalid @enderror" value="{{ old('case_name', 'Republic vs ') }}">
                    <div class="nc-hint">"Republic vs" followed by the accused's name, e.g. Republic vs Peter Wong.</div>
                    @error('case_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="text-danger small mt-1 d-none" id="case-name-warning">Add the accused's name after "Republic vs".</div>
                </div>
            </div>
        </div>

        <div class="sec">
            <div class="sec-title"><i class="fas fa-map-marker-alt me-1"></i> The incident</div>
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="island_id" class="form-label">Island</label>
                    <select id="island_id" name="island_id" required class="form-select @error('island_id') is-invalid @enderror">
                        <option value="">Choose the island…</option>
                        @foreach ($islands as $id => $name)
                            <option value="{{ $id }}" @selected(old('island_id') == $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                    @error('island_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="date_of_incident" class="form-label">Date of incident <span class="text-muted fw-normal">(if known)</span></label>
                    <input type="date" id="date_of_incident" name="date_of_incident" max="{{ now('Pacific/Tarawa')->format('Y-m-d') }}"
                           class="form-control @error('date_of_incident') is-invalid @enderror" value="{{ old('date_of_incident') }}">
                    @error('date_of_incident')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>

        <div class="sec d-flex flex-wrap align-items-center gap-2">
            <div class="nc-hint me-auto"><i class="fas fa-arrow-right me-1"></i> Next you add the accused, then the victims.</div>
            <a href="{{ route('crime.criminalCase.index') }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary" id="new-case-submit"><i class="fas fa-save me-1"></i> Register and add accused</button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        const form = document.getElementById('new-case-form');
        const name = document.getElementById('case_name');
        const warning = document.getElementById('case-name-warning');
        const received = document.getElementById('date_file_received');
        const incident = document.getElementById('date_of_incident');
        // The incident can't be after the file reached the OAG.
        const syncMax = () => { incident.max = received.value || incident.max; };
        received.addEventListener('change', syncMax);
        syncMax();

        form.addEventListener('submit', function (e) {
            if (/^\s*republic\s+vs?\.?\s*$/i.test(name.value)) {
                e.preventDefault();
                warning.classList.remove('d-none');
                name.focus();
                return;
            }
            const btn = document.getElementById('new-case-submit');
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Registering…';
        });
        name.addEventListener('input', () => warning.classList.add('d-none'));
    })();
</script>
@endpush
