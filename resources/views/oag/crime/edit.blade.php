@extends('layouts.app')

@php
    $case = $criminalCase;
    $dateVal = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('Y-m-d') : '';
    $fmt = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('j M Y') : null;
    $nameOf = fn ($p) => trim($p->first_name.' '.$p->last_name);
@endphp

@push('styles')
<style>
    .ec-card { background: #fff; border: 1px solid #e3e7ef; border-radius: 12px; }
    .ec-card > .hd { padding: .85rem 1.25rem; border-bottom: 1px solid #eef1f6; font-weight: 600; color: #0a2463; display: flex; align-items: center; gap: .5rem; }
    .ec-card > .bd { padding: 1.1rem 1.25rem; }
    .ec-card .sec + .sec { border-top: 1px solid #eef1f6; }
    .ec-card .sec { padding: 1.1rem 1.25rem; }
    .ec-card .sec-title { font-weight: 600; color: #0a2463; margin-bottom: .75rem; }
    .ec-hint { font-size: .8rem; color: #6b7280; }
    .ec-ro { background: #f8f9fc; border: 1px solid #eef1f6; border-radius: .4rem; padding: .45rem .75rem; color: #1c2434; min-height: 38px; }
    .ec-person { display: flex; justify-content: space-between; gap: .5rem; padding: .45rem 0; border-top: 1px solid #f0f2f6; font-size: .92rem; }
    .ec-person:first-child { border-top: 0; padding-top: 0; }
</style>
@endpush

@section('content')
<div class="container my-4">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-3">
        <div>
            <h1 class="h3 mb-1">Edit case details</h1>
            <div class="text-muted">{{ $case->case_name }} &middot; {{ $case->case_file_number }}</div>
        </div>
        <a href="{{ route('crime.criminalCase.show', $case->id) }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left me-1"></i> Back to the case</a>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger">
            <strong>The changes were not saved.</strong>
            <ul class="mb-0 mt-1">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="row g-4">
        <div class="col-lg-8">
            <form action="{{ route('crime.criminalCase.update', $case->id) }}" method="POST" class="ec-card" id="edit-case-form">
                @csrf
                @method('PUT')

                <div class="sec">
                    <div class="sec-title"><i class="fas fa-folder me-1"></i> The Police file</div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="case_file_number" class="form-label">Police case file number</label>
                            <input type="text" id="case_file_number" name="case_file_number" maxlength="255" required
                                   class="form-control @error('case_file_number') is-invalid @enderror" value="{{ old('case_file_number', $case->case_file_number) }}">
                            @error('case_file_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label for="date_file_received" class="form-label">Date received</label>
                            <input type="date" id="date_file_received" name="date_file_received" required max="{{ now('Pacific/Tarawa')->format('Y-m-d') }}"
                                   class="form-control @error('date_file_received') is-invalid @enderror" value="{{ old('date_file_received', $dateVal($case->date_file_received)) }}">
                            @error('date_file_received')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-12">
                            <label for="case_name" class="form-label">Case name</label>
                            <input type="text" id="case_name" name="case_name" maxlength="255" required
                                   class="form-control @error('case_name') is-invalid @enderror" value="{{ old('case_name', $case->case_name) }}">
                            <div class="ec-hint">"Republic vs" followed by the accused's name.</div>
                            @error('case_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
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
                                    <option value="{{ $id }}" @selected(old('island_id', $case->island_id) == $id)>{{ $name }}</option>
                                @endforeach
                            </select>
                            @error('island_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label for="date_of_incident" class="form-label">Date of incident <span class="text-muted fw-normal">(if known)</span></label>
                            <input type="date" id="date_of_incident" name="date_of_incident" max="{{ now('Pacific/Tarawa')->format('Y-m-d') }}"
                                   class="form-control @error('date_of_incident') is-invalid @enderror" value="{{ old('date_of_incident', $dateVal($case->date_of_incident)) }}">
                            <div class="ec-hint">Ages of the accused and victims are counted to this date (or to the date received if blank); changing it recounts them.</div>
                            @error('date_of_incident')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>

                <div class="sec d-flex justify-content-end gap-2">
                    <a href="{{ route('crime.criminalCase.show', $case->id) }}" class="btn btn-outline-secondary">Cancel</a>
                    <button type="submit" class="btn btn-primary" id="edit-case-submit"><i class="fas fa-save me-1"></i> Save changes</button>
                </div>
            </form>
        </div>

        <div class="col-lg-4">
            {{-- Set by the DPP's allocation, not edited here --}}
            <div class="ec-card mb-3">
                <div class="hd"><i class="fas fa-user-tie"></i> Allocation</div>
                <div class="bd">
                    <div class="mb-2"><div class="ec-hint">Lawyer</div><div class="ec-ro">{{ $case->lawyer->name ?? 'Not yet allocated' }}</div></div>
                    <div class="mb-2"><div class="ec-hint">Date allocated</div><div class="ec-ro">{{ $fmt($case->date_of_allocation) ?? '—' }}</div></div>
                    <div class="ec-hint">The DPP allocates and reallocates the case from the case list.</div>
                </div>
            </div>

            <div class="ec-card mb-3">
                <div class="hd"><i class="fas fa-user-shield"></i> Accused <span class="ms-auto small text-muted fw-normal">{{ $case->accused->count() }}</span></div>
                <div class="bd">
                    @forelse ($case->accused as $p)
                        <div class="ec-person"><span>{{ $nameOf($p) }}</span><span class="text-muted small">{{ $p->age !== null && $p->age !== '' ? $p->age.' yrs' : '' }}</span></div>
                    @empty
                        <div class="text-danger small">No accused added yet.</div>
                    @endforelse
                    <a href="{{ route('crime.criminalCase.createAccused', $case->id) }}" class="btn btn-outline-primary btn-sm mt-3 w-100"><i class="fas fa-user-plus me-1"></i> Add accused</a>
                </div>
            </div>

            <div class="ec-card">
                <div class="hd"><i class="fas fa-user-injured"></i> Victims <span class="ms-auto small text-muted fw-normal">{{ $case->victims->count() }}</span></div>
                <div class="bd">
                    @forelse ($case->victims as $p)
                        <div class="ec-person"><span>{{ $nameOf($p) }}</span><span class="text-muted small">{{ $p->age_group }}</span></div>
                    @empty
                        <div class="text-muted small">No victims recorded.</div>
                    @endforelse
                    <a href="{{ route('crime.criminalCase.createVictim', $case->id) }}" class="btn btn-outline-primary btn-sm mt-3 w-100"><i class="fas fa-user-plus me-1"></i> Add victims</a>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        const received = document.getElementById('date_file_received');
        const incident = document.getElementById('date_of_incident');
        const syncMax = () => { if (received.value) incident.max = received.value; };
        received.addEventListener('change', syncMax);
        syncMax();
        document.getElementById('edit-case-form').addEventListener('submit', function () {
            const btn = document.getElementById('edit-case-submit');
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving…';
        });
    })();
</script>
@endpush
