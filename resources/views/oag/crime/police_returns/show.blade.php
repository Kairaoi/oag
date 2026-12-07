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

    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if ($policeReturn->received_back_at)
        <div class="card shadow-sm mb-4"><div class="card-body">
            <strong>Back from the Police:</strong> {{ $policeReturn->received_back_at->format('d M Y') }}, recorded by {{ $policeReturn->receivedBackBy->name ?? 'N/A' }}
            @if ($policeReturn->received_back_notes)
                <div class="mt-2" style="white-space: pre-line">{{ $policeReturn->received_back_notes }}</div>
            @endif
        </div></div>
    @elseif ($policeReturn->isAwaitingPolice())
        <div class="card shadow-sm mb-4"><div class="card-body">
            <h2 class="h5">Waiting for the Police</h2>
            @can('RecordClosure:Case')
                <p class="text-muted">When the Police send the file back, record it here. The case then goes back to the lawyer for a new case review.</p>
                <form action="{{ route('crime.police-returns.receive-back', $policeReturn->id) }}" method="POST">
                    @csrf
                    <div class="mb-3">
                        <label for="received_back_at" class="form-label">Date received back</label>
                        <input type="date" name="received_back_at" id="received_back_at" required
                               class="form-control @error('received_back_at') is-invalid @enderror"
                               min="{{ $policeReturn->date_returned->format('Y-m-d') }}" max="{{ now('Pacific/Tarawa')->format('Y-m-d') }}"
                               value="{{ old('received_back_at', now('Pacific/Tarawa')->format('Y-m-d')) }}">
                        @error('received_back_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label for="received_back_notes" class="form-label">What the Police sent <span class="text-muted">(optional)</span></label>
                        <textarea name="received_back_notes" id="received_back_notes" rows="3" class="form-control @error('received_back_notes') is-invalid @enderror">{{ old('received_back_notes') }}</textarea>
                        @error('received_back_notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <button type="submit" class="btn btn-success"><i class="fas fa-inbox me-1"></i> File is back from the Police</button>
                </form>
            @else
                <p class="text-muted mb-0">The Registrar records it here when the Police send the file back.</p>
            @endcan
        </div></div>
    @endif

    <div class="text-center mb-5">
        <a href="{{ route('crime.police-returns.index') }}" class="btn btn-primary">Back to Returned Files</a>
        <a href="{{ route('crime.criminalCase.show', $policeReturn->case_id) }}" class="btn btn-outline-primary">View Case</a>
    </div>
</div>
@endsection
