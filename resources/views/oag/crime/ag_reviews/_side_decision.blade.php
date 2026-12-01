{{-- Record AG Decision side panel: approve (signing the charge for a
     prosecution) or return to the DPP with comments. --}}
<div class="card border-warning mb-3">
    <div class="card-header bg-warning fw-semibold"><i class="fas fa-stamp me-1"></i> Your decision</div>
    <div class="card-body">
        <p class="small text-muted mb-3">
            The lawyer recommends: <strong>{{ $agReview->recommendationLabel() }}</strong>.
            @if ($agReview->isProsecution())
                If you approve, the signed charge goes to the law clerk for filing in court.
            @else
                If you approve, the Registry returns the file to the Police and records it.
            @endif
        </p>

        <form action="{{ route('crime.ag-reviews.update', $agReview->id) }}" method="POST" enctype="multipart/form-data" id="ag-decision-form">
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
                <div id="charge-fields" class="border rounded p-2 mb-3 bg-light">
                    <div class="form-check mb-2">
                        <input class="form-check-input @error('charge_signed') is-invalid @enderror" type="checkbox" name="charge_signed" id="charge_signed" value="1" {{ old('charge_signed') ? 'checked' : '' }}>
                        <label class="form-check-label" for="charge_signed">I have signed the charge</label>
                        @error('charge_signed')
                            <div class="invalid-feedback d-block">{{ $message }}</div>
                        @enderror
                    </div>
                    <label for="signed_charge_file" class="form-label small mb-1">Signed charge <span class="text-muted">(optional scan)</span></label>
                    <input type="file" name="signed_charge_file" id="signed_charge_file" class="form-control form-control-sm @error('signed_charge_file') is-invalid @enderror" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png">
                    @error('signed_charge_file')
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror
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
                       value="{{ old('decision_date', now()->format('Y-m-d')) }}">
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
        const charge = document.getElementById('charge-fields');
        const comments = document.getElementById('ag_comments');
        if (!form) return;
        const sync = () => {
            const value = (form.querySelector('input[name="ag_decision"]:checked') || {}).value;
            if (charge) charge.style.display = value === 'rejected' ? 'none' : '';
            comments.required = value === 'rejected';
        };
        form.querySelectorAll('input[name="ag_decision"]').forEach(r => r.addEventListener('change', sync));
        sync();
    })();
</script>
@endpush
