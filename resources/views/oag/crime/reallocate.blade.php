@extends('layouts.app')

@section('content')
<div class="container mt-5">
    <!-- Breadcrumbs -->
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <!-- Main Title -->
    <h1 class="text-center mb-4" style="font-family: 'Courier New', Courier, monospace; color: #333; text-shadow: 1px 1px 2px rgba(0, 0, 0, 0.2);">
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
    <form method="POST" action="{{ route('crime.criminalCase.reallocate', $case->id) }}" class="p-4 shadow-lg rounded" style="background: linear-gradient(90deg, #ff416c, #ff4b2b); border-radius: 20px;">
        @csrf

        <!-- Lawyer Selection -->
        <div class="form-group">
            <label for="to_lawyer_id" class="text-white">Lawyer</label>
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
            <label for="reallocation_reason" class="text-white">Reason</label>
            <textarea name="reallocation_reason" id="reallocation_reason" class="form-control @error('reallocation_reason') is-invalid @enderror" rows="3" required>{{ old('reallocation_reason') }}</textarea>
            @error('reallocation_reason')
                <span class="invalid-feedback" role="alert">
                    <strong>{{ $message }}</strong>
                </span>
            @enderror
        </div>

        <!-- Reallocation Date -->
        <div class="form-group">
            <label for="reallocation_date" class="text-white">Reallocation Date</label>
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
                <a href="{{ url()->previous() }}" class="btn btn-light btn-lg btn-block rounded-pill font-weight-bold">Cancel</a>
            </div>
            <div class="col-md-6">
                <button type="submit" class="btn btn-light btn-lg btn-block rounded-pill font-weight-bold">Reallocate</button>
            </div>
        </div>
    </form>
</div>
@endsection
