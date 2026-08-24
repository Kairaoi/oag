@extends('layouts.app')

@section('content')
<div class="container mt-5">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <h2 class="text-center mb-4">Grounds for Appeal Details</h2>

    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <p class="mb-2"><strong>Case:</strong> {{ $review->case->case_name ?? 'N/A' }}</p>
            <p class="mb-2"><strong>Decision:</strong> {{ ucfirst(str_replace('_', ' ', $review->ag_decision)) }}</p>
            <p class="mb-2"><strong>Decision Date:</strong> {{ $review->decision_date ? \Carbon\Carbon::parse($review->decision_date)->format('d M Y') : 'N/A' }}</p>
            <p class="mb-2"><strong>Submitted By:</strong> {{ $review->submittedBy->name ?? 'N/A' }}</p>
            <p class="mb-0"><strong>Comments:</strong> {{ $review->ag_comments ?: 'None' }}</p>
        </div>
    </div>

    <a href="{{ route('crime.appeal-grounds-reviews.index') }}" class="btn btn-secondary">Back</a>
</div>
@endsection
