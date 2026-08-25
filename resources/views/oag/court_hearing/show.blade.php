@extends('layouts.app')

@section('content')
@include('partials.crime-page-theme')
<div class="container mt-5">
    <!-- Breadcrumbs -->
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('crime.court-hearings.index') }}">Court Hearings</a></li>
            <li class="breadcrumb-item active" aria-current="page">Hearing Details</li>
        </ol>
    </nav>

    <!-- Heading -->
    <h1 class="page-heading mb-4">Court Hearing Details</h1>

    <!-- Court Hearing Details Card -->
    <div class="card shadow-lg rounded page-card">
        <div class="card-header text-white" style="background: #0a2463;">
            <h5>Case: <strong>{{ $hearing->case->case_name ?? 'N/A' }}</strong></h5>
        </div>
        <div class="card-body">
            <p><strong>Hearing Date:</strong> {{ $hearing->hearing_date ? \Carbon\Carbon::parse($hearing->hearing_date)->format('d M Y') : 'N/A' }}</p>
            <p><strong>Hearing Type:</strong> {{ $hearing->hearing_type }}</p>
            <p><strong>Hearing Notes:</strong> {{ $hearing->hearing_notes ?? 'N/A' }}</p>
            <p><strong>Completed:</strong> {{ $hearing->is_completed ? 'Yes' : 'No' }}</p>
            <p><strong>Has Verdict:</strong> {{ $hearing->has_verdict ? 'Yes' : 'No' }}</p>
            <p><strong>Verdict:</strong> {{ $hearing->verdict ? ucfirst(str_replace('_', ' ', $hearing->verdict)) : 'N/A' }}</p>
            <p><strong>Verdict Details:</strong> {{ $hearing->verdict_details ?? 'N/A' }}</p>
            <p><strong>Verdict Date:</strong> {{ $hearing->verdict_date ? \Carbon\Carbon::parse($hearing->verdict_date)->format('d M Y') : 'N/A' }}</p>
            <p><strong>Sentencing Details:</strong> {{ $hearing->sentencing_details ?? 'N/A' }}</p>
            <p><strong>Created By:</strong> {{ $hearing->createdBy->name ?? 'N/A' }}</p>
            <p><strong>Updated By:</strong> {{ $hearing->updatedBy->name ?? 'N/A' }}</p>
            <p><strong>Created At:</strong> {{ $hearing->created_at ? $hearing->created_at->format('d M Y') : 'N/A' }}</p>
            <p><strong>Updated At:</strong> {{ $hearing->updated_at ? $hearing->updated_at->format('d M Y') : 'N/A' }}</p>
        </div>
        <div class="card-footer text-center">
            <a href="{{ route('crime.court-hearings.index') }}" class="btn btn-outline-secondary">Back to List</a>
            <a href="{{ route('crime.court-hearings.edit', $hearing->id) }}" class="btn btn-action">Edit</a>
        </div>
    </div>
</div>
@endsection
