@extends('layouts.app')

@section('content')
@include('partials.crime-page-theme')
<div class="container mt-5">
    <!-- Breadcrumbs -->
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <!-- Main Title -->
    <h1 class="page-heading mb-4">
        Reallocate Case #{{ $case->id }}
    </h1>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Reallocation Form -->
    <form method="POST" action="{{ route('crime.criminalCase.reallocate', $case->id) }}" class="p-4 shadow-lg rounded page-card">
        @csrf

        <!-- Lawyer Selection -->
        <div class="form-group">
            <label for="to_lawyer_id">Lawyer</label>
            <select class="form-control @error('to_lawyer_id') is-invalid @enderror" id="to_lawyer_id" name="to_lawyer_id" required>
                <option value="">Select a lawyer</option>
                @foreach($lawyers as $id => $name)
                    <option value="{{ $id }}" {{ old('to_lawyer_id') == $id ? 'selected' : '' }}>
                        {{ $name }}
                    </option>
                @endforeach
            </select>
            @error('to_lawyer_id')
                <span class="invalid-feedback" role="alert">
                    <strong>{{ $message }}</strong>
                </span>
            @enderror
        </div>

        <!-- Reason -->
        <div class="form-group">
            <label for="reallocation_reason">Reason</label>
            <textarea name="reallocation_reason" id="reallocation_reason" class="form-control @error('reallocation_reason') is-invalid @enderror" rows="3" required>{{ old('reallocation_reason') }}</textarea>
            @error('reallocation_reason')
                <span class="invalid-feedback" role="alert">
                    <strong>{{ $message }}</strong>
                </span>
            @enderror
        </div>

        <!-- Reallocation Date -->
        <div class="form-group">
            <label for="reallocation_date">Reallocation Date</label>
            <input type="date" name="reallocation_date" id="reallocation_date" class="form-control @error('reallocation_date') is-invalid @enderror" value="{{ old('reallocation_date', date('Y-m-d')) }}" required>
            @error('reallocation_date')
                <span class="invalid-feedback" role="alert">
                    <strong>{{ $message }}</strong>
                </span>
            @enderror
        </div>

        <!-- Submit / Cancel -->
        <div class="row mt-4">
            <div class="col-md-6 mb-2">
                <a href="{{ url()->previous() }}" class="btn btn-outline-secondary w-100">Cancel</a>
            </div>
            <div class="col-md-6">
                <button type="submit" class="btn btn-action w-100">Reallocate</button>
            </div>
        </div>
    </form>
</div>
@endsection
