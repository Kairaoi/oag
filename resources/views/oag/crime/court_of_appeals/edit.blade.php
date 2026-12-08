@extends('layouts.app')

@php
    $today = now('Pacific/Tarawa')->format('Y-m-d');
    $date = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('Y-m-d') : '';
    $filedBy = old('filing_date_source', $appeal->filing_date_source);
@endphp

@push('styles')
<style>
    .ap-card { background: #fff; border: 1px solid #e3e7ef; border-radius: 12px; }
    .ap-card .sec { padding: 1.1rem 1.5rem; border-top: 1px solid #eef1f6; }
    .ap-card .sec:first-of-type { border-top: 0; }
    .ap-card .sec-title { font-weight: 600; color: #0a2463; margin-bottom: .75rem; font-size: 1rem; }
    .ap-card .form-label { font-weight: 600; color: #1f2937; }
    .ap-hint { font-size: .82rem; color: #5f6b7d; }
</style>
@endpush

@section('content')
<div class="container my-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('crime.courtOfAppeal.index') }}">Court of Appeal</a></li>
            <li class="breadcrumb-item active" aria-current="page">Update</li>
        </ol>
    </nav>

    <h1 class="h3 mb-1">Update Court of Appeal case</h1>
    <div class="text-muted mb-3"><strong class="text-dark">{{ $appeal->case?->case_name }}</strong> &middot; {{ $appeal->case?->case_file_number }}</div>

    @if ($errors->any())
        <div class="alert alert-danger">
            <strong>The appeal was not saved.</strong>
            <ul class="mb-0 mt-1">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <form action="{{ route('crime.courtOfAppeal.update', $appeal->id) }}" method="POST" class="ap-card mb-4">
        @csrf
        @method('PUT')

        <div class="sec">
            <h2 class="sec-title">Result <span class="text-muted fw-normal">(leave blank until the court has decided)</span></h2>
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="judgment_delivered_date" class="form-label">Appeal judgment delivered</label>
                    <input type="date" name="judgment_delivered_date" id="judgment_delivered_date" max="{{ $today }}"
                           class="form-control @error('judgment_delivered_date') is-invalid @enderror"
                           value="{{ old('judgment_delivered_date', $date($appeal->judgment_delivered_date)) }}">
                </div>
                <div class="col-md-6">
                    <label for="court_outcome" class="form-label">Result for the OAG</label>
                    <select name="court_outcome" id="court_outcome" class="form-select @error('court_outcome') is-invalid @enderror">
                        <option value="">Not decided yet</option>
                        @foreach (\App\Models\OAG\Crime\CourtOfAppeal::OUTCOMES as $value => $label)
                            <option value="{{ $value }}" @selected(old('court_outcome', $appeal->court_outcome) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 ap-hint" id="result-hint" data-court="If our appeal succeeded, choose Won. If it failed or we withdrew it, choose Lost."
                     data-defendant="If the accused's appeal failed or was withdrawn, choose Won. If it succeeded, choose Lost.">
                    Choose the result for the OAG, not for the accused.
                </div>
                <div class="col-12">
                    <label for="decision_principle_established" class="form-label">What the court decided <span class="text-muted fw-normal">(optional)</span></label>
                    <textarea name="decision_principle_established" id="decision_principle_established" rows="3" placeholder="For example: conviction overturned, or sentence reduced"
                              class="form-control @error('decision_principle_established') is-invalid @enderror">{{ old('decision_principle_established', $appeal->decision_principle_established) }}</textarea>
                </div>
            </div>
        </div>

        <div class="sec">
            <h2 class="sec-title">The appeal</h2>
            <div class="row g-3">
                <div class="col-md-4">
                    <label for="filing_date_source" class="form-label">Who appealed</label>
                    <select name="filing_date_source" id="filing_date_source" required class="form-select @error('filing_date_source') is-invalid @enderror">
                        <option value="">Choose…</option>
                        <option value="court" @selected($filedBy === 'court')>The Republic (OAG)</option>
                        <option value="defendant" @selected($filedBy === 'defendant')>The accused</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label for="appeal_filing_date" class="form-label">Date filed or received</label>
                    <input type="date" name="appeal_filing_date" id="appeal_filing_date" required max="{{ $today }}"
                           class="form-control @error('appeal_filing_date') is-invalid @enderror"
                           value="{{ old('appeal_filing_date', $date($appeal->appeal_filing_date)) }}">
                </div>
                <div class="col-md-4">
                    <label for="appeal_case_number" class="form-label">Court of Appeal case number</label>
                    <input type="text" name="appeal_case_number" id="appeal_case_number" maxlength="255"
                           class="form-control @error('appeal_case_number') is-invalid @enderror" value="{{ old('appeal_case_number', $appeal->appeal_case_number) }}">
                </div>
            </div>
        </div>

        <div class="sec d-flex flex-wrap justify-content-end gap-2">
            <a href="{{ route('crime.courtOfAppeal.show', $appeal->id) }}" class="btn btn-outline-secondary px-4">Cancel</a>
            <button type="submit" class="btn btn-primary px-4">Save appeal</button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        const who = document.getElementById('filing_date_source');
        const hint = document.getElementById('result-hint');
        const apply = () => { if (hint.dataset[who.value]) hint.textContent = hint.dataset[who.value]; };
        who.addEventListener('change', apply);
        apply();
    })();
</script>
@endpush
