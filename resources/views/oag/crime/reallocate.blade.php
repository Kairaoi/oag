@extends('layouts.app')

@php $today = now('Pacific/Tarawa')->format('Y-m-d'); @endphp

@section('content')
<div class="container my-4">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <h1 class="h3 mb-1">Change lawyer</h1>
    <div class="text-muted mb-3"><strong class="text-dark">{{ $case->case_name }}</strong> &middot; {{ $case->case_file_number }} &middot; Lawyer now: {{ $case->lawyer->name ?? 'none' }}</div>

    @if ($errors->any())
        <div class="alert alert-danger">
            <strong>The lawyer was not changed.</strong>
            <ul class="mb-0 mt-1">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ route('crime.criminalCase.reallocate', $case->id) }}" class="card mb-4">
        @csrf
        <div class="card-body p-4">
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="to_lawyer_id" class="form-label fw-semibold">New lawyer</label>
                    <select class="form-select @error('to_lawyer_id') is-invalid @enderror" id="to_lawyer_id" name="to_lawyer_id" required>
                        <option value="">Choose the lawyer…</option>
                        @foreach ($lawyers as $id => $name)
                            <option value="{{ $id }}" @selected(old('to_lawyer_id') == $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label for="reallocation_date" class="form-label fw-semibold">Date</label>
                    <input type="date" name="reallocation_date" id="reallocation_date" required max="{{ $today }}"
                           class="form-control @error('reallocation_date') is-invalid @enderror" value="{{ old('reallocation_date', $today) }}">
                </div>
                <div class="col-12">
                    <label for="reallocation_reason" class="form-label fw-semibold">Reason</label>
                    <textarea name="reallocation_reason" id="reallocation_reason" rows="3" required placeholder="For example: on leave, or knows the accused"
                              class="form-control @error('reallocation_reason') is-invalid @enderror">{{ old('reallocation_reason') }}</textarea>
                </div>
            </div>
            <div class="small text-muted mt-3">The review, charges and court records stay as they are. The new lawyer must accept the case before working on it.</div>
            <div class="d-flex flex-wrap justify-content-end gap-2 mt-4">
                <a href="{{ route('crime.criminalCase.index') }}" class="btn btn-outline-secondary px-4">Cancel</a>
                <button type="submit" class="btn btn-primary px-4">Change lawyer</button>
            </div>
        </div>
    </form>
</div>
@endsection
