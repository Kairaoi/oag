{{-- The lawyer's recommendation, decided with the evidence finding
     (procedure steps 5, 11, 12). Only the options that fit the selected
     finding are shown; "Submit to DPP" sends it with the brief and charge. --}}
@php
    $byEvidence = \App\Models\OAG\Crime\AgReview::RECOMMENDATIONS_BY_EVIDENCE;
    $currentRecommendation = old('recommendation', $current ?? null);
@endphp
<div class="form-group mb-3" id="recommendation_container">
    @if ($showLabel ?? true)
        <label class="form-label fw-semibold d-block mb-1">Recommendation</label>
    @endif
    <div class="small text-muted mb-2">What you recommend for this finding. It goes to the DPP and AG with your brief.</div>
    @foreach (\App\Models\OAG\Crime\AgReview::RECOMMENDATIONS as $value => $label)
        @php $fits = collect($byEvidence)->filter(fn ($opts) => in_array($value, $opts, true))->keys()->implode(' '); @endphp
        <div class="form-check recommendation-option border rounded px-3 py-2 mb-2" data-evidence="{{ $fits }}" style="padding-left: 2.25rem !important;">
            <input class="form-check-input @error('recommendation') is-invalid @enderror" type="radio" name="recommendation"
                   id="rec_{{ $value }}" value="{{ $value }}" {{ $currentRecommendation === $value ? 'checked' : '' }}>
            <label class="form-check-label w-100" for="rec_{{ $value }}" style="cursor: pointer;">{{ $label }}</label>
        </div>
    @endforeach
    @error('recommendation')
        <span class="invalid-feedback d-block" role="alert"><strong>{{ $message }}</strong></span>
    @enderror
</div>

@push('scripts')
<script>
    (function () {
        const box = document.getElementById('recommendation_container');
        // The finding is a dropdown (edit form) or option cards (create form).
        const inputs = document.querySelectorAll('[name="evidence_status"]');
        if (!inputs.length || !box) return;
        const finding = () => {
            const checked = document.querySelector('input[name="evidence_status"]:checked');
            if (checked) return checked.value;
            const select = document.querySelector('select[name="evidence_status"]');
            return select ? select.value : '';
        };
        const sync = () => {
            const fitting = [];
            box.querySelectorAll('.recommendation-option').forEach(opt => {
                const fits = opt.dataset.evidence.split(' ').includes(finding());
                opt.style.display = fits ? '' : 'none';
                const input = opt.querySelector('input');
                input.disabled = !fits;
                if (!fits) input.checked = false;
                if (fits) fitting.push(input);
            });
            // Only one recommendation fits this finding: fill it in.
            if (fitting.length === 1) fitting[0].checked = true;
            box.style.display = fitting.length ? '' : 'none';
        };
        inputs.forEach(el => el.addEventListener('change', sync));
        sync();
    })();
</script>
@endpush
