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
        Create New Case
    </h1>

    <!-- Form -->
    <form action="{{ route('crime.criminalCase.store') }}" method="POST" class="p-4 shadow-lg rounded page-card">
        @csrf

        <!-- Case File Number -->
        <div class="form-group">
            <label for="case_file_number">Police Case File Number</label>
            <input type="text" class="form-control @error('case_file_number') is-invalid @enderror" id="case_file_number" name="case_file_number" value="{{ old('case_file_number') }}" required>
            @error('case_file_number')
                <span class="invalid-feedback" role="alert">
                    <strong>{{ $message }}</strong>
                </span>
            @enderror
        </div>

        <!-- Date File Received -->
        <div class="form-group">
            <label for="date_file_received">Date File Received</label>
            <input type="date" class="form-control @error('date_file_received') is-invalid @enderror" id="date_file_received" name="date_file_received" value="{{ old('date_file_received') }}" required>
            @error('date_file_received')
                <span class="invalid-feedback" role="alert">
                    <strong>{{ $message }}</strong>
                </span>
            @enderror
        </div>

      <!-- Case Name -->
<div class="form-group">
    <label for="case_name">Case Name</label>
    <input type="text" 
           class="form-control @error('case_name') is-invalid @enderror" 
           id="case_name" 
           name="case_name" 
           value="{{ old('case_name', 'Republic vs ') }}" 
           required>
    @error('case_name')
        <span class="invalid-feedback" role="alert">
            <strong>{{ $message }}</strong>
        </span>
    @enderror
</div>



        <!-- Date of Allocation -->
        <div class="form-group">
            <label for="date_of_incident">Date of Incident</label>
            <input type="date" class="form-control @error('date_of_incident') is-invalid @enderror" id="date_of_incident" name="date_of_incident" value="{{ old('date_of_incident') }}">
            @error('date_of_incident')
                <span class="invalid-feedback" role="alert">
                    <strong>{{ $message }}</strong>
                </span>
            @enderror
        </div>
        
        <!-- Island Field -->
        <div class="form-group">
            <label for="island_id">Place of Incident</label>
            <select class="form-control @error('island_id') is-invalid @enderror" id="island_id" name="island_id" required>
                <option value="">Select an island</option>
                @foreach($islands as $id => $name)
                    <option value="{{ $id }}" {{ old('island_id') == $id ? 'selected' : '' }}>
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
        <button type="submit" class="btn btn-action">Create Case</button>
        @if(isset($criminalCase))
    <a href="{{ route('crime.criminalCase.createAccused', $criminalCase->id) }}" class="btn btn-success">
        Add Accused to this Case
    </a>
@endif

    </form>
</div>
@endsection