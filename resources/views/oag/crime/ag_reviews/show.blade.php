@extends('layouts.app')

@section('content')
<div class="container mt-5">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <h1 class="text-center mb-4">Submission Details</h1>

    @include('oag.crime.ag_reviews._case_summary')
    @include('oag.crime.ag_reviews._submission')
    @include('oag.crime.ag_reviews._history')

    @if ($agReview->canDppAct(auth()->user()))
        @php $fromAg = $agReview->stage() === \App\Models\OAG\Crime\AgReview::STATUS_RETURNED_BY_AG; @endphp
        <div class="card shadow-sm mb-4 border-primary">
            <div class="card-header bg-primary text-white">DPP Review</div>
            <div class="card-body">
                @if ($fromAg)
                    <p>The AG returned this file with comments. Send it back to {{ $agReview->case->lawyer->name ?? 'the assigned lawyer' }} to work on them; they will resubmit it to you.</p>
                @else
                    <p>Forward the file to the AG once the brief and charge are final, or return it to {{ $agReview->case->lawyer->name ?? 'the assigned lawyer' }} with what to work on.</p>
                @endif

                <form method="POST" action="{{ route('crime.ag-reviews.dpp-decision', $agReview->id) }}">
                    @csrf
                    <div class="mb-3">
                        <label for="dpp_comments" class="form-label">
                            Comments {{ $fromAg ? '(optional, added to the AG\'s)' : '(required when returning)' }}
                        </label>
                        <textarea name="dpp_comments" id="dpp_comments" rows="3" class="form-control @error('dpp_comments') is-invalid @enderror">{{ old('dpp_comments') }}</textarea>
                        @error('dpp_comments')
                            <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                        @enderror
                    </div>
                    <div class="d-flex gap-2 flex-wrap">
                        @unless ($fromAg)
                            <button type="submit" name="action" value="forward" class="btn btn-primary">
                                <i class="fas fa-share me-1"></i> Forward to AG
                            </button>
                        @endunless
                        <button type="submit" name="action" value="return" class="btn btn-outline-danger">
                            <i class="fas fa-undo me-1"></i> Return to lawyer
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <div class="text-center mb-5">
        <a href="{{ route('crime.ag-reviews.index') }}" class="btn btn-primary">Back to Submissions</a>
        @if ($agReview->canRecordDecision(auth()->user()))
            <a href="{{ route('crime.ag-reviews.edit', $agReview->id) }}" class="btn btn-warning">Record Decision</a>
        @endif
    </div>
</div>
@endsection
