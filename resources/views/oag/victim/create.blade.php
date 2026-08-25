@extends('layouts.app')

@section('content')
@include('partials.crime-page-theme')
<div class="container mt-5">
    <!-- Breadcrumbs -->
    <nav aria-label="breadcrumb">
    {{ Breadcrumbs::render() }}
    </nav>

    <h1 class="page-heading mb-4">Create New Victim</h1>

    <form action="{{ route('crime.victim.store') }}" method="POST" class="p-4 shadow-lg rounded page-card">
        @csrf

        @if(isset($selected_case_id))
        <input type="hidden" name="from_case" value="1">
        @endif

        <!-- Case Selection -->
        <div class="form-group">
            <label for="case_id">Case</label>
            <select class="form-control @error('case_id') is-invalid @enderror" id="case_id" name="case_id" required>
                <option value="">Select a case</option>
                @foreach($cases as $id => $name)
                    <option value="{{ $id }}" {{ old('case_id', $selected_case_id ?? '') == $id ? 'selected' : '' }}>{{ $name }}</option>
                @endforeach
            </select>
            @error('case_id') <span class="invalid-feedback"><strong>{{ $message }}</strong></span> @enderror
        </div>

      

        <!-- Island -->
        <div class="form-group">
            <label for="island_id">Island</label>
            <select class="form-control @error('island_id') is-invalid @enderror" id="island_id" name="island_id" required>
                <option value="">Select an island</option>
                @foreach($islands as $id => $name)
                    <option value="{{ $id }}" {{ old('island_id') == $id ? 'selected' : '' }}>{{ $name }}</option>
                @endforeach
            </select>
            @error('island_id') <span class="invalid-feedback"><strong>{{ $message }}</strong></span> @enderror
        </div>

        <!-- First Name -->
        <div class="form-group">
            <label for="first_name">First Name</label>
            <input type="text" class="form-control @error('first_name') is-invalid @enderror" id="first_name" name="first_name" value="{{ old('first_name') }}" required>
            @error('first_name') <span class="invalid-feedback"><strong>{{ $message }}</strong></span> @enderror
        </div>

        <!-- Last Name -->
        <div class="form-group">
            <label for="last_name">Last Name</label>
            <input type="text" class="form-control @error('last_name') is-invalid @enderror" id="last_name" name="last_name" value="{{ old('last_name') }}" required>
            @error('last_name') <span class="invalid-feedback"><strong>{{ $message }}</strong></span> @enderror
        </div>

        <!-- Address -->
        <div class="form-group">
            <label for="address">Address</label>
            <textarea class="form-control @error('address') is-invalid @enderror" id="address" name="address">{{ old('address') }}</textarea>
            @error('address') <span class="invalid-feedback"><strong>{{ $message }}</strong></span> @enderror
        </div>

        <!-- Contact -->
        <div class="form-group">
            <label for="contact">Contact</label>
            <input type="text" class="form-control @error('contact') is-invalid @enderror" id="contact" name="contact" value="{{ old('contact') }}">
            @error('contact') <span class="invalid-feedback"><strong>{{ $message }}</strong></span> @enderror
        </div>

        <!-- Phone -->
        <div class="form-group">
            <label for="phone">Phone</label>
            <input type="text" class="form-control @error('phone') is-invalid @enderror" id="phone" name="phone" value="{{ old('phone') }}">
            @error('phone') <span class="invalid-feedback"><strong>{{ $message }}</strong></span> @enderror
        </div>

        <!-- Gender -->
        <div class="form-group">
            <label for="gender">Gender</label>
            <select class="form-control @error('gender') is-invalid @enderror" id="gender" name="gender" required>
                <option value="">Select gender</option>
                <option value="Male" {{ old('gender') == 'Male' ? 'selected' : '' }}>Male</option>
                <option value="Female" {{ old('gender') == 'Female' ? 'selected' : '' }}>Female</option>
                <option value="Other" {{ old('gender') == 'Other' ? 'selected' : '' }}>Other</option>
            </select>
            @error('gender') <span class="invalid-feedback"><strong>{{ $message }}</strong></span> @enderror
        </div>

        <!-- DOB -->
        <div class="form-group">
            <label for="date_of_birth">Date of Birth</label>
            <input type="date" class="form-control @error('date_of_birth') is-invalid @enderror" id="date_of_birth" name="date_of_birth" value="{{ old('date_of_birth') }}" required>
            <small class="text-muted">Age and age group are calculated automatically from this.</small>
            @error('date_of_birth') <span class="invalid-feedback"><strong>{{ $message }}</strong></span> @enderror
        </div>

        <!-- Submit -->
        <div class="form-group mt-4 text-center">
            <button type="submit" class="btn btn-action px-5">Create Victim</button>
        </div>
    </form>
</div>
@endsection
