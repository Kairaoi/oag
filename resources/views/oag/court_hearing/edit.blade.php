@extends('layouts.app')

@section('content')
@include('partials.crime-page-theme')
<div class="container mt-5">
    <!-- Breadcrumbs -->
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('crime.court-hearings.index') }}">Court Hearings</a></li>
            <li class="breadcrumb-item active" aria-current="page">Edit</li>
        </ol>
    </nav>

    <!-- Heading -->
    <h2 class="page-heading mb-4">
        Edit Court Hearing
    </h2>

    <!-- Form -->
    <form action="{{ route('crime.court-hearings.update', $hearing->id) }}" method="POST" class="p-4 shadow-lg rounded page-card">
        @csrf
        @method('PUT')

        <!-- Case Selection -->
        <div class="mb-3">
            <label for="case_id" class="form-label">Case</label>
            <select name="case_id" id="case_id" class="form-control @error('case_id') is-invalid @enderror" required>
                <option value="">Select Case</option>
                @foreach($cases as $id => $case)
                    <option value="{{ $id }}" {{ old('case_id', $hearing->case_id) == $id ? 'selected' : '' }}>{{ $case }}</option>
                @endforeach
            </select>
            @error('case_id')
                <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
            @enderror
        </div>

        <!-- Hearing Date -->
        <div class="mb-3">
            <label for="hearing_date" class="form-label">Hearing Date</label>
            <input type="date" name="hearing_date" id="hearing_date" class="form-control @error('hearing_date') is-invalid @enderror" value="{{ old('hearing_date', $hearing->hearing_date ? \Carbon\Carbon::parse($hearing->hearing_date)->format('Y-m-d') : '') }}" required>
            @error('hearing_date')
                <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
            @enderror
        </div>

        <!-- Hearing Type -->
        <div class="mb-3">
            <label for="hearing_type" class="form-label">Hearing Type</label>
            <input type="text" name="hearing_type" id="hearing_type" class="form-control @error('hearing_type') is-invalid @enderror" value="{{ old('hearing_type', $hearing->hearing_type) }}" required>
            @error('hearing_type')
                <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
            @enderror
        </div>

        <!-- Hearing Notes -->
        <div class="mb-3">
            <label for="hearing_notes" class="form-label">Hearing Notes</label>
            <textarea name="hearing_notes" id="hearing_notes" class="form-control @error('hearing_notes') is-invalid @enderror">{{ old('hearing_notes', $hearing->hearing_notes) }}</textarea>
            @error('hearing_notes')
                <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
            @enderror
        </div>

        <!-- Is Completed -->
        <div class="mb-3">
            <label for="is_completed" class="form-label">Is Completed?</label>
            <select name="is_completed" id="is_completed" class="form-control">
                <option value="0" {{ (int) old('is_completed', $hearing->is_completed) === 0 ? 'selected' : '' }}>No</option>
                <option value="1" {{ (int) old('is_completed', $hearing->is_completed) === 1 ? 'selected' : '' }}>Yes</option>
            </select>
        </div>

        <!-- Has Verdict -->
        <div class="mb-3">
            <label for="has_verdict" class="form-label">Has Verdict?</label>
            <select name="has_verdict" id="has_verdict" class="form-control">
                <option value="0" {{ (int) old('has_verdict', $hearing->has_verdict) === 0 ? 'selected' : '' }}>No</option>
                <option value="1" {{ (int) old('has_verdict', $hearing->has_verdict) === 1 ? 'selected' : '' }}>Yes</option>
            </select>
        </div>

        <!-- Verdict -->
        <div class="mb-3">
            <label for="verdict" class="form-label">Verdict</label>
            <select name="verdict" id="verdict" class="form-control @error('verdict') is-invalid @enderror">
                <option value="">Select Verdict</option>
                @foreach(['guilty' => 'Guilty', 'not_guilty' => 'Not Guilty', 'dismissed' => 'Dismissed', 'withdrawn' => 'Withdrawn', 'other' => 'Other'] as $value => $label)
                    <option value="{{ $value }}" {{ old('verdict', $hearing->verdict) === $value ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
            @error('verdict')
                <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
            @enderror
        </div>

        <!-- Verdict Details -->
        <div class="mb-3">
            <label for="verdict_details" class="form-label">Verdict Details</label>
            <textarea name="verdict_details" id="verdict_details" class="form-control @error('verdict_details') is-invalid @enderror">{{ old('verdict_details', $hearing->verdict_details) }}</textarea>
            @error('verdict_details')
                <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
            @enderror
        </div>

        <!-- Verdict Date -->
        <div class="mb-3">
            <label for="verdict_date" class="form-label">Verdict Date</label>
            <input type="date" name="verdict_date" id="verdict_date" class="form-control @error('verdict_date') is-invalid @enderror" value="{{ old('verdict_date', $hearing->verdict_date ? \Carbon\Carbon::parse($hearing->verdict_date)->format('Y-m-d') : '') }}">
            @error('verdict_date')
                <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
            @enderror
        </div>

        <!-- Sentencing Details -->
        <div class="mb-3">
            <label for="sentencing_details" class="form-label">Sentencing Details</label>
            <textarea name="sentencing_details" id="sentencing_details" class="form-control @error('sentencing_details') is-invalid @enderror">{{ old('sentencing_details', $hearing->sentencing_details) }}</textarea>
            @error('sentencing_details')
                <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
            @enderror
        </div>

        <button type="submit" class="btn btn-action">Update Hearing</button>
        <a href="{{ route('crime.court-hearings.index') }}" class="btn btn-outline-secondary">Cancel</a>
    </form>
</div>
@endsection
