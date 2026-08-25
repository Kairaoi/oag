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
        Edit Case
    </h1>

    <!-- Form -->
    <form action="{{ route('crime.criminalCase.update', $criminalCase->id) }}" method="POST" class="p-4 shadow-lg rounded page-card">
        @csrf
        @method('PUT')

        <!-- Case File Number -->
        <div class="form-group">
            <label for="case_file_number">Police Case File Number</label>
            <input type="text" class="form-control @error('case_file_number') is-invalid @enderror" id="case_file_number" name="case_file_number" value="{{ old('case_file_number', $criminalCase->case_file_number) }}" required>
            @error('case_file_number')
                <span class="invalid-feedback" role="alert">
                    <strong>{{ $message }}</strong>
                </span>
            @enderror
        </div>

        <!-- Date File Received -->
        <div class="form-group">
            <label for="date_file_received">Date File Received</label>
            <input type="date" class="form-control @error('date_file_received') is-invalid @enderror" id="date_file_received" name="date_file_received" value="{{ old('date_file_received', $criminalCase->date_file_received) }}" required>
            @error('date_file_received')
                <span class="invalid-feedback" role="alert">
                    <strong>{{ $message }}</strong>
                </span>
            @enderror
        </div>

        <!-- Case Name -->
        <div class="form-group">
            <label for="case_name">Case Name</label>
            <input type="text" class="form-control @error('case_name') is-invalid @enderror" id="case_name" name="case_name" value="{{ old('case_name', $criminalCase->case_name) }}" required>
            @error('case_name')
                <span class="invalid-feedback" role="alert">
                    <strong>{{ $message }}</strong>
                </span>
            @enderror
        </div>

        <!-- Date of Allocation -->
        <div class="form-group">
            <label for="date_of_allocation">Date of Allocation</label>
            <input type="date" class="form-control @error('date_of_allocation') is-invalid @enderror" id="date_of_allocation" name="date_of_allocation" value="{{ old('date_of_allocation', $criminalCase->date_of_allocation) }}">
            @error('date_of_allocation')
                <span class="invalid-feedback" role="alert">
                    <strong>{{ $message }}</strong>
                </span>
            @enderror
        </div>

        <!-- Lawyer Field -->
        <div class="form-group">
            <label for="lawyer_id">Lawyer</label>
            <select class="form-control @error('lawyer_id') is-invalid @enderror" id="lawyer_id" name="lawyer_id" required>
                <option value="">Select a lawyer</option>
                @foreach($lawyers as $id => $name)
                    <option value="{{ $id }}" {{ old('lawyer_id', $criminalCase->lawyer_id) == $id ? 'selected' : '' }}>
                        {{ $name }}
                    </option>
                @endforeach
            </select>
            @error('lawyer_id')
                <span class="invalid-feedback" role="alert">
                    <strong>{{ $message }}</strong>
                </span>
            @enderror
        </div>
        
        <!-- Island Field -->
        <div class="form-group">
            <label for="island_id">Island</label>
            <select class="form-control @error('island_id') is-invalid @enderror" id="island_id" name="island_id" required>
                <option value="">Select an island</option>
                @foreach($islands as $id => $name)
                    <option value="{{ $id }}" {{ old('island_id', $criminalCase->island_id) == $id ? 'selected' : '' }}>
                        {{ $name }}
                    </option>
                @endforeach
            </select>
            @error('island_id')
                <span class="invalid-feedback" role="alert">
                    <strong>{{ $message }}</strong>
                </span>
            @enderror
        </div>

        <!-- Submit Button -->
        <button type="submit" class="btn btn-action">Update Case</button>
        <a href="{{ route('crime.criminalCase.createAccused', $criminalCase->id) }}" class="btn btn-success">
            Add Accused to this Case
        </a>

        <!-- Add Victim -->
        <div class="form-check mt-3">
            <input type="checkbox" class="form-check-input" id="add_victim_checkbox"
                   onclick="window.location.href='{{ route('crime.criminalCase.createVictim', $criminalCase->id) }}'">
            <label class="form-check-label" for="add_victim_checkbox">Add Victim to this Case</label>
        </div>
    </form>
</div>
@endsection
