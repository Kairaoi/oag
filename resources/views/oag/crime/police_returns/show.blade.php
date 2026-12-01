@extends('layouts.app')

@section('content')
<div class="container mt-5">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <h1 class="text-center mb-4">File Returned to Police</h1>

    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <div class="row">
                <div class="col-md-6 mb-2"><strong>Case:</strong> {{ $policeReturn->case->case_name ?? 'N/A' }}</div>
                <div class="col-md-6 mb-2"><strong>File No.:</strong> {{ $policeReturn->case->case_file_number ?? 'N/A' }}</div>
                <div class="col-md-6 mb-2"><strong>Reason:</strong> {{ $policeReturn->reasonLabel() }}</div>
                <div class="col-md-6 mb-2"><strong>Date returned:</strong> {{ $policeReturn->date_returned->format('d M Y') }}</div>
                <div class="col-md-6 mb-2"><strong>Received by:</strong> {{ $policeReturn->received_by ?: 'Not recorded' }}</div>
                <div class="col-md-6 mb-2"><strong>Recorded by:</strong> {{ $policeReturn->returnedBy->name ?? 'N/A' }}</div>
                <div class="col-md-6 mb-2"><strong>Assigned lawyer:</strong> {{ $policeReturn->case->lawyer->name ?? 'N/A' }}</div>
                @if ($policeReturn->agReview)
                    <div class="col-md-6 mb-2">
                        <strong>AG approval:</strong>
                        <a href="{{ route('crime.ag-reviews.show', $policeReturn->agReview->id) }}">{{ optional($policeReturn->agReview->decision_date)->format('d M Y') }}</a>
                    </div>
                @endif
                @if ($policeReturn->courtCase)
                    <div class="col-md-6 mb-2">
                        <strong>Judgment:</strong>
                        <a href="{{ route('crime.court-cases.show', $policeReturn->courtCase->id) }}">{{ optional($policeReturn->courtCase->judgment_delivered_date)->format('d M Y') }}</a>
                    </div>
                @endif
                @if ($policeReturn->notes)
                    <div class="col-12 mb-2"><strong>Notes:</strong> <span style="white-space: pre-line">{{ $policeReturn->notes }}</span></div>
                @endif
            </div>
        </div>
    </div>

    <div class="text-center mb-5">
        <a href="{{ route('crime.police-returns.index') }}" class="btn btn-primary">Back to Returned Files</a>
        <a href="{{ route('crime.criminalCase.show', $policeReturn->case_id) }}" class="btn btn-outline-primary">View Case</a>
    </div>
</div>
@endsection
