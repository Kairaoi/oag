{{-- Record AG Decision side panel: approve the charge for a prosecution, or
     return to the DPP with comments. The charge is signed by hand on the
     printed hard copy — the court's copy — so there is no on-screen signature. --}}
<div class="card border-warning mb-3">
    <div class="card-header bg-warning fw-semibold"><i class="fas fa-stamp me-1"></i> Your decision</div>
    <div class="card-body">
        <p class="small text-muted mb-3">
            The lawyer recommends: <strong>{{ $agReview->recommendationLabel() }}</strong>.
            @if ($agReview->isProsecution())
                If you approve, print the charge, sign it by hand, and the law clerk files the signed hard copy in court.
            @else
                If you approve, the Registry returns the file to the Police and records it.
            @endif
        </p>

        <form action="{{ route('crime.ag-reviews.update', $agReview->id) }}" method="POST" id="ag-decision-form">
            @csrf
            @method('PUT')

            <div class="mb-3">
                <div class="form-check mb-2">
                    <input class="form-check-input @error('ag_decision') is-invalid @enderror" type="radio" name="ag_decision" id="decision_approved" value="approved" {{ old('ag_decision') === 'approved' ? 'checked' : '' }} required>
                    <label class="form-check-label fw-semibold" for="decision_approved">Approve</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input @error('ag_decision') is-invalid @enderror" type="radio" name="ag_decision" id="decision_rejected" value="rejected" {{ old('ag_decision') === 'rejected' ? 'checked' : '' }}>
                    <label class="form-check-label fw-semibold" for="decision_rejected">Return to the DPP with comments</label>
                </div>
                @error('ag_decision')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
            </div>

            @if ($agReview->isProsecution())
                <div id="charge-note" class="alert alert-info small py-2 px-3 mb-3">
                    <i class="fas fa-pen-nib me-1"></i>
                    The charge is <strong>signed by hand</strong> on the printed hard copy — that signed hard copy is the court's copy.
                </div>
            @endif

            <div class="mb-3">
                <label for="ag_comments" class="form-label small fw-semibold">Comments <span class="text-muted fw-normal">(required when returning)</span></label>
                <textarea name="ag_comments" id="ag_comments" rows="4" class="form-control @error('ag_comments') is-invalid @enderror">{{ old('ag_comments') }}</textarea>
                @error('ag_comments')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
            </div>

            <div class="mb-3">
                <label for="decision_date" class="form-label small fw-semibold">Decision date</label>
                <input type="date" name="decision_date" id="decision_date" required
                       class="form-control @error('decision_date') is-invalid @enderror"
                       value="{{ old('decision_date', now('Pacific/Tarawa')->format('Y-m-d')) }}">
                @error('decision_date')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
            </div>

            <button type="submit" class="btn btn-warning w-100 fw-semibold">Save Decision</button>
        </form>
    </div>
</div>

<div class="d-grid gap-2">
    <a href="{{ route('crime.ag-reviews.show', $agReview->id) }}" class="btn btn-outline-secondary">Cancel</a>
</div>

@push('scripts')
<script>
    (function () {
        const form = document.getElementById('ag-decision-form');
        if (!form) return;
        const note = document.getElementById('charge-note');
        const comments = document.getElementById('ag_comments');
        const decision = () => (form.querySelector('input[name="ag_decision"]:checked') || {}).value;
        const sync = () => {
            const returning = decision() === 'rejected';
            if (note) note.style.display = returning ? 'none' : '';
            comments.required = returning;
        };
        form.querySelectorAll('input[name="ag_decision"]').forEach(r => r.addEventListener('change', sync));
        sync();
    })();
</script>
@endpush
