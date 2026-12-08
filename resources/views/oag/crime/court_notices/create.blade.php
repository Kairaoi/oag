@extends('layouts.app')

@php
    use App\Models\OAG\Crime\CourtHearing;
    $days = \App\Console\Commands\SendPtcReminders::DAYS_BEFORE;
    $types = ['PTC' => 'Pre-Trial Conference (PTC)', 'Hearing Notice' => 'Another hearing (trial, mention, bail...)', 'Other' => 'Something else, with no court date'];
@endphp

@push('styles')
<style>
    .cn-form { background: #fff; border: 1px solid #e3e7ef; border-radius: 12px; }
    .cn-form .sec { padding: 1.1rem 1.5rem; border-top: 1px solid #eef1f6; }
    .cn-form .form-label { font-weight: 500; }
</style>
@endpush

@section('content')
<div class="container my-4">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <h1 class="h3 mb-1">Record a court notice</h1>
    <div class="text-muted">{{ $case->case_name }}@if ($case->case_file_number) &middot; {{ $case->case_file_number }}@endif &middot; {{ $case->lawyer->name ?? 'No lawyer' }}</div>
    <p class="text-muted mb-3">For a paper from the High Court that the driver brought from the pigeon hole.</p>

    @if ($errors->any())
        <div class="alert alert-danger">
            <strong>The notice was not saved.</strong>
            <ul class="mb-0 mt-1">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form action="{{ route('crime.court-notices.store') }}" method="POST" class="cn-form mb-4">
        @csrf
        <input type="hidden" name="case_id" value="{{ $case->id }}">

        <div class="sec border-top-0">
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="notice_type" class="form-label">What is the notice about?</label>
                    <select name="notice_type" id="notice_type" class="form-select @error('notice_type') is-invalid @enderror" required>
                        @foreach ($types as $key => $label)
                            <option value="{{ $key }}" @selected(old('notice_type', 'PTC') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label for="received_at" class="form-label">Received from the driver</label>
                    <input type="datetime-local" name="received_at" id="received_at" class="form-control @error('received_at') is-invalid @enderror"
                           value="{{ old('received_at', now('Pacific/Tarawa')->format('Y-m-d\TH:i')) }}" required>
                </div>
                <div class="col-md-6" data-for="Hearing Notice">
                    <label for="hearing_type" class="form-label">Type of hearing</label>
                    <select name="hearing_type" id="hearing_type" class="form-select @error('hearing_type') is-invalid @enderror">
                        <option value="">Choose a type</option>
                        @foreach (Arr::except(CourtHearing::TYPES, CourtHearing::TYPE_PTC) as $key => $label)
                            <option value="{{ $key }}" @selected(old('hearing_type') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6" data-for="PTC,Hearing Notice">
                    <label for="hearing_date" class="form-label">Court date on the notice</label>
                    <input type="date" name="hearing_date" id="hearing_date" class="form-control @error('hearing_date') is-invalid @enderror" value="{{ old('hearing_date') }}">
                    <div class="form-text">Goes into Court Hearings automatically.<span data-for="PTC"> The lawyer is reminded {{ $days }} days before.</span></div>
                </div>
                <div class="col-12">
                    <label for="notice_details" class="form-label">Details <span class="text-muted fw-normal">(optional)</span></label>
                    <textarea name="notice_details" id="notice_details" rows="3" class="form-control @error('notice_details') is-invalid @enderror"
                              placeholder="The time and place, for example: 9:00am, High Court, Betio">{{ old('notice_details') }}</textarea>
                </div>
            </div>
        </div>

        <div class="sec d-flex flex-wrap justify-content-end align-items-center gap-2">
            <span class="text-muted small me-auto"><i class="fas fa-arrow-right me-1"></i> Next, give the paper to the lawyer and mark it as given.</span>
            <a href="{{ route('crime.criminalCase.show', $case->id) }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i> Save notice</button>
        </div>
    </form>
</div>

<script>
    // Show only the boxes that belong to the chosen kind of notice.
    (function () {
        const type = document.getElementById('notice_type');
        const sync = () => document.querySelectorAll('[data-for]').forEach(box => {
            const on = box.dataset.for.split(',').includes(type.value);
            box.style.display = on ? '' : 'none';
            box.querySelectorAll('input, select').forEach(field => { field.required = on; });
        });
        type.addEventListener('change', sync);
        sync();
    })();
</script>
@endsection
