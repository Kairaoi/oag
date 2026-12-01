@extends('layouts.app')

@section('content')
<div class="container mt-5">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <h1 class="text-center mb-4">Record Appeal by the Accused</h1>

    <div class="card bg-light mb-4">
        <div class="card-body">
            <p class="mb-1"><strong>{{ $case->case_name }}</strong> ({{ $case->case_file_number }})</p>
            <p class="mb-0 text-muted small">Recording it brings the appeal to the AG, who allocates it to a lawyer or sends it to the DPP for allocation.</p>
        </div>
    </div>

    <form action="{{ route('crime.appeal-notices.store') }}" method="POST" class="p-4 shadow-lg rounded" style="background: linear-gradient(90deg, #ff416c, #ff4b2b); border-radius: 20px;">
        @csrf
        <input type="hidden" name="case_id" value="{{ $case->id }}">

        <div class="form-group mb-3">
            <label for="court_case_id" class="text-white">Judgment appealed against</label>
            <select name="court_case_id" id="court_case_id" class="form-control @error('court_case_id') is-invalid @enderror" required>
                @foreach ($courtCases as $cc)
                    <option value="{{ $cc->id }}" {{ old('court_case_id') == $cc->id ? 'selected' : '' }}>
                        {{ $cc->high_court_case_number ?: ($cc->magistrate_court_case_number ?: 'Court case #' . $cc->id) }}
                        — judgment {{ $cc->judgment_delivered_date->format('d M Y') }}{{ $cc->verdict ? ' (' . str_replace('_', ' ', $cc->verdict) . ')' : '' }}
                    </option>
                @endforeach
            </select>
            @error('court_case_id')
                <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
            @enderror
        </div>

        <div class="form-group mb-3">
            <label for="received_date" class="text-white">Date the appeal was received</label>
            <input type="date" name="received_date" id="received_date" required max="{{ now()->format('Y-m-d') }}"
                   class="form-control @error('received_date') is-invalid @enderror" value="{{ old('received_date', now()->format('Y-m-d')) }}">
            @error('received_date')
                <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
            @enderror
        </div>

        <div class="form-group mb-3">
            <label for="notes" class="text-white">Notes <span class="text-white-50">(optional)</span></label>
            <textarea name="notes" id="notes" rows="3" class="form-control @error('notes') is-invalid @enderror">{{ old('notes') }}</textarea>
        </div>

        <div class="row mt-4">
            <div class="col-md-6 mb-2">
                <a href="{{ route('crime.criminalCase.index') }}" class="btn btn-light btn-lg w-100 rounded-pill fw-bold">Cancel</a>
            </div>
            <div class="col-md-6">
                <button type="submit" class="btn btn-light btn-lg w-100 rounded-pill fw-bold">Record and bring to the AG</button>
            </div>
        </div>
    </form>
</div>
@endsection
