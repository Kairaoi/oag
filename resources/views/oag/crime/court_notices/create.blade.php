@extends('layouts.app')

@section('content')
@include('partials.crime-page-theme')
<div class="container mt-5">
    <!-- Breadcrumbs -->
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <!-- Title -->
    <h1 class="page-heading mb-4">
        Log Court Notice
    </h1>

    <!-- Info Card -->
    <div class="card bg-light mb-4">
        <div class="card-body">
            <h5 class="card-title">Received via the Pigeon Hole</h5>
            <p class="card-text mb-0">Record a court notice (PTC date, hearing notice, etc.) the driver has brought back from the High Court pigeon hole, so it can be handed on to the responsible lawyer.</p>
        </div>
    </div>

    <!-- Form -->
    <form action="{{ route('crime.court-notices.store') }}" method="POST" class="p-4 shadow-lg rounded page-card">
        @csrf

        <!-- Case (read-only) -->
        <div class="form-group">
            <label>Case</label>
            <input type="text" class="form-control" value="{{ $case->case_name }}" disabled>
            <input type="hidden" name="case_id" value="{{ $case->id }}">
        </div>

        <!-- Notice Type -->
        <div class="form-group">
            <label for="notice_type">Notice Type</label>
            <select name="notice_type" id="notice_type" class="form-control @error('notice_type') is-invalid @enderror" required>
                <option value="PTC" {{ old('notice_type', 'PTC') == 'PTC' ? 'selected' : '' }}>PTC (Pre-Trial Conference)</option>
                <option value="Hearing Notice" {{ old('notice_type') == 'Hearing Notice' ? 'selected' : '' }}>Hearing Notice</option>
                <option value="Other" {{ old('notice_type') == 'Other' ? 'selected' : '' }}>Other</option>
            </select>
            @error('notice_type')
                <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
            @enderror
        </div>

        <!-- PTC date: goes straight into the Upcoming PTC list -->
        <div class="form-group" id="ptc-date-group">
            <label for="hearing_date">PTC Date</label>
            <input type="date" name="hearing_date" id="hearing_date" class="form-control @error('hearing_date') is-invalid @enderror" value="{{ old('hearing_date') }}">
            @error('hearing_date')
                <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
            @enderror
            <small class="text-muted">Added to Upcoming PTC automatically. The lawyer is reminded {{ \App\Console\Commands\SendPtcReminders::DAYS_BEFORE }} days before.</small>
        </div>

        <!-- Notice Details -->
        <div class="form-group">
            <label for="notice_details">Details</label>
            <textarea name="notice_details" id="notice_details" class="form-control @error('notice_details') is-invalid @enderror" rows="3" placeholder="e.g. 9:00am, High Court, Betio">{{ old('notice_details') }}</textarea>
            @error('notice_details')
                <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
            @enderror
        </div>

        <!-- Received At -->
        <div class="form-group">
            <label for="received_at">Received At (from the driver)</label>
            <input type="datetime-local" name="received_at" id="received_at"
                   class="form-control @error('received_at') is-invalid @enderror"
                   value="{{ old('received_at', now('Pacific/Tarawa')->format('Y-m-d\TH:i')) }}" required>
            @error('received_at')
                <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
            @enderror
        </div>

        <!-- Submit and Cancel -->
        <div class="row mt-4">
            <div class="col-md-6 mb-2">
                <a href="{{ route('crime.criminalCase.index') }}" class="btn btn-outline-secondary w-100">Cancel</a>
            </div>
            <div class="col-md-6">
                <button type="submit" class="btn btn-action w-100">Log Notice</button>
            </div>
        </div>
    </form>
</div>

<script>
    (function () {
        const type = document.getElementById('notice_type');
        const date = document.getElementById('hearing_date');
        const sync = () => {
            const ptc = type.value === 'PTC';
            document.getElementById('ptc-date-group').style.display = ptc ? '' : 'none';
            date.required = ptc;
        };
        type.addEventListener('change', sync);
        sync();
    })();
</script>
@endsection
