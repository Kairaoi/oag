@extends('layouts.app')

@section('content')
<div class="container mt-5">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <h1 class="text-center mb-4" style="font-family: 'Courier New', Courier, monospace; color: #333; text-shadow: 1px 1px 2px rgba(0, 0, 0, 0.2);">
        Grounds for Appeal
    </h1>

    <div class="card bg-light mb-4">
        <div class="card-body">
            <h5 class="card-title">Case Lost — Grounds Review</h5>
            <p class="card-text mb-1"><strong>Case:</strong> {{ $case->case_name ?? 'N/A' }}</p>
            <p class="card-text mb-1"><strong>High Court Case Number:</strong> {{ $courtCase->high_court_case_number ?: 'N/A' }}</p>
            <p class="card-text mb-0"><strong>Judgment Delivered:</strong> {{ $courtCase->judgment_delivered_date ? \Carbon\Carbon::parse($courtCase->judgment_delivered_date)->format('d M Y') : 'N/A' }}</p>
        </div>
    </div>

    <form action="{{ route('crime.appeal-grounds-reviews.store') }}" method="POST" class="p-4 shadow-lg rounded" style="background: linear-gradient(90deg, #ff416c, #ff4b2b); border-radius: 20px;">
        @csrf
        <input type="hidden" name="court_case_id" value="{{ $courtCase->id }}">

        <div class="form-group">
            <label for="ag_decision" class="text-white">Grounds for Appeal?</label>
            <select name="ag_decision" id="ag_decision" class="form-control @error('ag_decision') is-invalid @enderror" required>
                <option value="">-- Select Decision --</option>
                <option value="grounds_exist" {{ old('ag_decision') == 'grounds_exist' ? 'selected' : '' }}>Grounds exist — proceed with appeal</option>
                <option value="no_grounds" {{ old('ag_decision') == 'no_grounds' ? 'selected' : '' }}>No grounds — case closed</option>
            </select>
            @error('ag_decision')
                <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
            @enderror
        </div>

        <div class="form-group">
            <label for="decision_date" class="text-white">Decision Date</label>
            <input type="date" name="decision_date" id="decision_date"
                   class="form-control @error('decision_date') is-invalid @enderror"
                   value="{{ old('decision_date', now()->format('Y-m-d')) }}" required>
            @error('decision_date')
                <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
            @enderror
        </div>

        <div class="form-group">
            <label for="ag_comments" class="text-white">Comments</label>
            <textarea name="ag_comments" id="ag_comments" class="form-control @error('ag_comments') is-invalid @enderror" rows="4">{{ old('ag_comments') }}</textarea>
            @error('ag_comments')
                <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
            @enderror
        </div>

        <div class="row mt-4">
            <div class="col-md-6 mb-2">
                <a href="{{ route('crime.criminalCase.index') }}" class="btn btn-light btn-lg btn-block rounded-pill font-weight-bold">Cancel</a>
            </div>
            <div class="col-md-6">
                <button type="submit" class="btn btn-light btn-lg btn-block rounded-pill font-weight-bold">Save Decision</button>
            </div>
        </div>
    </form>
</div>
@endsection
