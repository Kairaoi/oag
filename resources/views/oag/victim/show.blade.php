@extends('layouts.app')

@section('content')
@include('partials.crime-page-theme')
<div class="container mt-5">
   <!-- Breadcrumbs -->
    <nav aria-label="breadcrumb">
    {{ Breadcrumbs::render() }}
    </nav>


    <!-- Heading -->
    <h1 class="page-heading mb-4">
        Show Victim
    </h1>

    <!-- Victim Details -->
    <div class="p-4 shadow-lg rounded page-card">
        <div class="form-group">
            <label for="case_id">Case</label>
            <p class="form-control-plaintext">{{ $cases[$victim->case_id] ?? 'N/A' }}</p>
        </div>

        <div class="form-group">
            <label for="council_id">Council</label>
            <p class="form-control-plaintext">{{ $councils[$victim->council_id] ?? 'N/A' }}</p>
        </div>

        <div class="form-group">
            <label for="island_id">Island</label>
            <p class="form-control-plaintext">{{ $islands[$victim->island_id] ?? 'N/A' }}</p>
        </div>

        <div class="form-group">
            <label for="first_name">First Name</label>
            <p class="form-control-plaintext">{{ $victim->first_name }}</p>
        </div>

        <div class="form-group">
            <label for="last_name">Last Name</label>
            <p class="form-control-plaintext">{{ $victim->last_name }}</p>
        </div>

        <div class="form-group">
            <label for="victim_particulars">Victim Particulars</label>
            <p class="form-control-plaintext">{{ $victim->victim_particulars }}</p>
        </div>

        <div class="form-group">
            <label for="gender">Gender</label>
            <p class="form-control-plaintext">{{ $victim->gender }}</p>
        </div>

        <div class="form-group">
            <label for="date_of_birth">Date of Birth</label>
            <p class="form-control-plaintext">{{ $victim->date_of_birth }}</p>
        </div>

        <a href="{{ route('crime.victim.index') }}" class="btn btn-light btn-lg btn-block" style="border-radius: 30px; font-weight: bold;">Back to List</a>
    </div>
</div>
@endsection
