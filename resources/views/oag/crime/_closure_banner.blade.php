{{-- A clear "this case is closing / closed, and why" banner for the DPP, AG
     and Registrar. Shown when the lawyer's finding is to close the file.
     $review: the CaseReview (model), or null. $closed: true once the case is
     actually closed (otherwise it is only recommended for closure). --}}
@php $closed = $closed ?? false; @endphp
@if (isset($review) && $review && $review->evidence_status === 'insufficient_evidence')
    <div class="alert {{ $closed ? 'alert-secondary' : 'alert-warning' }} border d-flex align-items-start gap-3 mb-4" role="alert">
        <i class="fas fa-lock fa-lg mt-1"></i>
        <div>
            <div class="fw-semibold mb-1">
                {{ $closed ? 'This case is closed.' : 'This case is recommended for closure.' }}
            </div>
            <div class="small mb-0">
                Reason: {{ $review->reasonSummary() ?? 'Not recorded' }}
            </div>
        </div>
    </div>
@endif
