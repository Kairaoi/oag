{{-- The outcome follows the verdict; it is chosen only for Withdrawn or Other.
     The server is the authority (CourtCaseController@outcomeFromVerdict); this
     just keeps the field in step on screen and says why it is locked. --}}
@push('scripts')
<script>
    (function () {
        const map = @json(\App\Models\OAG\Crime\CourtCase::OUTCOME_FOR_VERDICT);
        const labels = @json(\App\Models\OAG\Crime\CourtCase::OUTCOMES);
        const verdict = document.getElementById('verdict');
        const outcome = document.getElementById('court_outcome');
        const hint = document.getElementById('outcome_hint');
        if (!verdict || !outcome) return;

        window.applyVerdict = function () {
            const implied = map[verdict.value];
            if (implied) outcome.value = implied;
            if (!verdict.value) outcome.value = '';
            outcome.disabled = !!implied || !verdict.value;

            if (hint) {
                if (implied) {
                    hint.textContent = 'Set automatically to \u201C' + (labels[implied] ?? implied) + '\u201D by this verdict.';
                } else if (!verdict.value) {
                    hint.textContent = 'Choose a verdict first \u2014 the outcome follows it.';
                } else {
                    hint.textContent = 'Choose the outcome for this verdict.';
                }
            }
        };
        verdict.addEventListener('change', function () {
            if (!map[verdict.value]) outcome.value = '';
            applyVerdict();
        });
        applyVerdict();
    })();
</script>
@endpush
