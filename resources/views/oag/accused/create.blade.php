@extends('layouts.app')

@section('content')
@include('partials.crime-page-theme')
<div class="container mt-5">

    <!-- Breadcrumbs -->
   <nav aria-label="breadcrumb">
    {{ Breadcrumbs::render() }}
    </nav>

    <h1 class="page-heading mb-4">Create New Accused</h1>

    <form action="{{ route('crime.accused.store') }}" method="POST" class="p-4 shadow-lg rounded page-card">
        @csrf

        <!-- Case Selection -->
        <div class="form-group">
            <label for="case_id">Case</label>
            <select class="form-control @error('case_id') is-invalid @enderror" id="case_id" name="case_id" required>
                <option value="">Select a case</option>
                @foreach($cases as $id => $name)
                    <option value="{{ $id }}" {{ (old('case_id') == $id || $selected_case_id == $id) ? 'selected' : '' }}>
                        {{ $name }}
                    </option>
                @endforeach
            </select>
            @error('case_id')
                <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
            @enderror
        </div>

        <!-- First & Last Name -->
        <div class="form-group">
            <label for="first_name">First Name</label>
            <input type="text" class="form-control @error('first_name') is-invalid @enderror" id="first_name" name="first_name" value="{{ old('first_name') }}" required>
            @error('first_name')<span class="invalid-feedback"><strong>{{ $message }}</strong></span>@enderror
        </div>
        <div class="form-group">
            <label for="last_name">Last Name</label>
            <input type="text" class="form-control @error('last_name') is-invalid @enderror" id="last_name" name="last_name" value="{{ old('last_name') }}" required>
            @error('last_name')<span class="invalid-feedback"><strong>{{ $message }}</strong></span>@enderror
        </div>

        <!-- Address -->
        <div class="form-group">
            <label for="address">Address</label>
            <textarea class="form-control @error('address') is-invalid @enderror" id="address" name="address" rows="2">{{ old('address') }}</textarea>
            @error('address')<span class="invalid-feedback"><strong>{{ $message }}</strong></span>@enderror
        </div>

        <!-- Contact -->
        <div class="form-group">
            <label for="contact">Contact Info</label>
            <input type="text" class="form-control @error('contact') is-invalid @enderror" id="contact" name="contact" value="{{ old('contact') }}">
            @error('contact')<span class="invalid-feedback"><strong>{{ $message }}</strong></span>@enderror
        </div>

        <!-- Phone -->
        <div class="form-group">
            <label for="phone">Phone</label>
            <input type="text" class="form-control @error('phone') is-invalid @enderror" id="phone" name="phone" value="{{ old('phone') }}">
            @error('phone')<span class="invalid-feedback"><strong>{{ $message }}</strong></span>@enderror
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
            @error('gender')<span class="invalid-feedback"><strong>{{ $message }}</strong></span>@enderror
        </div>

        <!-- Date of Birth -->
        <div class="form-group">
            <label for="date_of_birth">Date of Birth</label>
            <input type="date" class="form-control @error('date_of_birth') is-invalid @enderror" id="date_of_birth" name="date_of_birth" value="{{ old('date_of_birth') }}" required>
            @error('date_of_birth')<span class="invalid-feedback"><strong>{{ $message }}</strong></span>@enderror
        </div>

        <!-- Island -->
        <div class="form-group">
            <label for="island_id">Home Island</label>
            <select class="form-control @error('island_id') is-invalid @enderror" id="island_id" name="island_id" required>
                <option value="">Select island</option>
                @foreach($islands as $id => $name)
                    <option value="{{ $id }}" {{ old('island_id') == $id ? 'selected' : '' }}>{{ $name }}</option>
                @endforeach
            </select>
            @error('island_id')<span class="invalid-feedback"><strong>{{ $message }}</strong></span>@enderror
        </div>

        <!-- Workflow Options -->
        <div class="form-group mt-3">
            <div class="d-flex justify-content-between flex-wrap">
                <div class="form-check mb-2">
                    <input type="checkbox" name="add_another_accused" id="add_another_accused" value="1" class="form-check-input">
                    <label class="form-check-label" for="add_another_accused">
                        Add another accused after saving
                    </label>
                </div>
                <div class="form-check mb-2">
                    <input type="checkbox" name="continue_to_victim" id="continue_to_victim" value="1" class="form-check-input">
                    <label class="form-check-label" for="continue_to_victim">
                        Continue to add victim after saving
                    </label>
                </div>
            </div>
        </div>

        <!-- Submit Button -->
        <div class="form-group mt-4 text-center">
            <button type="submit" class="btn btn-action px-5">Create Accused</button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
    document.getElementById('add_another_accused').addEventListener('change', function() {
        if(this.checked) {
            document.getElementById('continue_to_victim').checked = false;
        }
    });

    document.getElementById('continue_to_victim').addEventListener('change', function() {
        if(this.checked) {
            document.getElementById('add_another_accused').checked = false;
        }
    });

    // Case names typically follow "Republic vs <First> <Last>" — suggest the
    // accused's name from that pattern when a case is selected, without ever
    // overwriting anything the user has already typed themselves.
    function suggestAccusedNameFromCase() {
        const caseSelect = document.getElementById('case_id');
        const firstNameInput = document.getElementById('first_name');
        const lastNameInput = document.getElementById('last_name');

        if (firstNameInput.value.trim() !== '' || lastNameInput.value.trim() !== '') {
            return;
        }

        const selectedText = caseSelect.options[caseSelect.selectedIndex]?.text ?? '';
        const match = selectedText.match(/\bvs\.?\s+(.+)$/i);
        if (!match) {
            return;
        }

        const nameParts = match[1].trim().split(/\s+/);
        if (nameParts.length < 2) {
            return;
        }

        firstNameInput.value = nameParts[0];
        lastNameInput.value = nameParts.slice(1).join(' ');
    }

    document.getElementById('case_id').addEventListener('change', suggestAccusedNameFromCase);
    suggestAccusedNameFromCase();
</script>
@endpush
