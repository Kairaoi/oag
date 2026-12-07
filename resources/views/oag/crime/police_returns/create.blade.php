@extends('layouts.app')

@section('content')
<div class="container mt-5">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <h1 class="text-center mb-4">Return File to Police</h1>

    <div class="card bg-light mb-4">
        <div class="card-body">
            <p class="mb-1"><strong>{{ $case->case_name }}</strong> ({{ $case->case_file_number }})</p>
            @if ($agReview)
                <p class="mb-1">The AG approved on {{ optional($agReview->decision_date)->format('d M Y') }}: <strong>{{ $agReview->recommendationLabel() }}</strong>.</p>
            @else
                <p class="mb-1">The case was won: judgment delivered on {{ $courtCase->judgment_delivered_date->format('d M Y') }} (guilty), with no appeal outstanding. The assigned lawyer returns the file to the Registry for the Police.</p>
            @endif
            <p class="mb-0 text-muted small">{{ $reason === 'further_investigation' ? 'The case stays open as "Waiting for Police" until you record that the file came back.' : 'Recording the return closes the file at the OAG.' }}</p>
        </div>
    </div>

    <form action="{{ route('crime.police-returns.store') }}" method="POST" class="p-4 shadow-lg rounded" style="background: linear-gradient(90deg, #ff416c, #ff4b2b); border-radius: 20px;">
        @csrf
        <input type="hidden" name="case_id" value="{{ $case->id }}">

        <div class="form-group mb-3">
            <label for="date_returned" class="text-white">Date returned</label>
            <input type="date" name="date_returned" id="date_returned" required
                   class="form-control @error('date_returned') is-invalid @enderror"
                   value="{{ old('date_returned', now('Pacific/Tarawa')->format('Y-m-d')) }}" max="{{ now('Pacific/Tarawa')->format('Y-m-d') }}">
            @error('date_returned')
                <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
            @enderror
        </div>

        <div class="form-group mb-3">
            <label for="received_by" class="text-white">Received by <span class="text-white-50">(Police officer, optional)</span></label>
            <input type="text" name="received_by" id="received_by" class="form-control @error('received_by') is-invalid @enderror" value="{{ old('received_by') }}">
            @error('received_by')
                <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
            @enderror
        </div>

        <div class="form-group mb-3">
            <label for="notes" class="text-white">Notes <span class="text-white-50">(optional)</span></label>
            <textarea name="notes" id="notes" rows="3" class="form-control @error('notes') is-invalid @enderror">{{ old('notes') }}</textarea>
            @error('notes')
                <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
            @enderror
        </div>

        <div class="row mt-4">
            <div class="col-md-6 mb-2">
                <a href="{{ route('crime.criminalCase.index') }}" class="btn btn-light btn-lg w-100 rounded-pill fw-bold">Cancel</a>
            </div>
            <div class="col-md-6">
                <button type="submit" class="btn btn-light btn-lg w-100 rounded-pill fw-bold">Record Return</button>
            </div>
        </div>
    </form>
</div>
@endsection
