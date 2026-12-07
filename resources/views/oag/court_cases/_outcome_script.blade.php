{{-- The outcome follows the verdict; it is chosen only for Withdrawn or Other. --}}
@push('scripts')
<script>
    (function () {
        const map = @json(\App\Models\OAG\Crime\CourtCase::OUTCOME_FOR_VERDICT);
        const verdict = document.getElementById('verdict');
        const outcome = document.getElementById('court_outcome');
        window.applyVerdict = function () {
            const implied = map[verdict.value];
            if (implied) outcome.value = implied;
            if (!verdict.value) outcome.value = '';
            outcome.disabled = !!implied || !verdict.value;
        };
        verdict.addEventListener('change', function () {
            if (!map[verdict.value]) outcome.value = '';
            applyVerdict();
        });
        applyVerdict();
    })();
</script>
@endpush
