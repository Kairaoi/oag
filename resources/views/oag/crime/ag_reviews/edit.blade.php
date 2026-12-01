@extends('layouts.app')

@section('content')
<div class="container mt-5">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <h1 class="text-center mb-4">Record AG Decision</h1>

    @include('oag.crime.ag_reviews._case_summary')
    @include('oag.crime.ag_reviews._submission')
    @include('oag.crime.ag_reviews._history')

    <form action="{{ route('crime.ag-reviews.update', $agReview->id) }}" method="POST" enctype="multipart/form-data" class="p-4 shadow-lg rounded" style="background: linear-gradient(90deg, #ff416c, #ff4b2b); border-radius: 20px;">
        @csrf
        @method('PUT')

        <p class="text-white mb-3">
            <strong>The lawyer recommends:</strong> {{ $agReview->recommendationLabel() }}.
            @if ($agReview->isProsecution())
                If you approve, the signed charge goes to the law clerk for filing in court.
            @else
                If you approve, the Registry returns the file to the Police and records it.
            @endif
        </p>

        <div class="form-group mb-3">
            <label for="ag_decision" class="text-white">AG Decision</label>
            <select name="ag_decision" id="ag_decision" class="form-control @error('ag_decision') is-invalid @enderror" required>
                <option value="">-- Select Decision --</option>
                <option value="approved" {{ old('ag_decision') == 'approved' ? 'selected' : '' }}>Approve</option>
                <option value="rejected" {{ old('ag_decision') == 'rejected' ? 'selected' : '' }}>Return to the DPP with comments</option>
            </select>
            @error('ag_decision')
                <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
            @enderror
        </div>

        <div class="form-group mb-3">
            <label for="decision_date" class="text-white">Decision Date</label>
            <input type="date" name="decision_date" id="decision_date"
                   class="form-control @error('decision_date') is-invalid @enderror"
                   value="{{ old('decision_date', now()->format('Y-m-d')) }}" required>
            @error('decision_date')
                <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
            @enderror
        </div>

        <div class="form-group mb-3">
            <label for="ag_comments" class="text-white">AG Comments <span class="text-white-50">(required when returning the file)</span></label>
            <textarea name="ag_comments" id="ag_comments"
                      class="form-control @error('ag_comments') is-invalid @enderror"
                      rows="4">{{ old('ag_comments') }}</textarea>
            @error('ag_comments')
                <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
            @enderror
        </div>

        @if ($agReview->isProsecution())
            <div id="charge-fields" class="bg-white bg-opacity-25 rounded p-3 mb-3">
                <div class="form-check mb-2">
                    <input class="form-check-input @error('charge_signed') is-invalid @enderror" type="checkbox" name="charge_signed" id="charge_signed" value="1" {{ old('charge_signed') ? 'checked' : '' }}>
                    <label class="form-check-label text-white" for="charge_signed">I have signed the charge</label>
                    @error('charge_signed')
                        <span class="invalid-feedback d-block" role="alert"><strong>{{ $message }}</strong></span>
                    @enderror
                </div>
                <label for="signed_charge_file" class="text-white">Signed charge <span class="text-white-50">(optional scan)</span></label>
                <input type="file" name="signed_charge_file" id="signed_charge_file" class="form-control @error('signed_charge_file') is-invalid @enderror" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png">
                @error('signed_charge_file')
                    <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                @enderror
            </div>
        @endif

        <div class="row mt-4">
            <div class="col-md-6 mb-2">
                <a href="{{ route('crime.ag-reviews.index') }}" class="btn btn-light btn-lg w-100 rounded-pill fw-bold">Cancel</a>
            </div>
            <div class="col-md-6">
                <button type="submit" class="btn btn-light btn-lg w-100 rounded-pill fw-bold">Save Decision</button>
            </div>
        </div>
    </form>
</div>

@if ($agReview->isProsecution())
    @push('scripts')
    <script>
        (function () {
            const decision = document.getElementById('ag_decision');
            const fields = document.getElementById('charge-fields');
            const sync = () => { fields.style.display = decision.value === 'rejected' ? 'none' : ''; };
            decision.addEventListener('change', sync);
            sync();
        })();
    </script>
    @endpush
@endif
@endsection
