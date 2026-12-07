{{-- A dismissed or withdrawn appeal failed, so the result follows from who appealed. --}}
@push('scripts')
<script>
    (function () {
        const status = document.getElementById('appeal_status');
        const outcome = document.getElementById('court_outcome');
        if (!status || !outcome) return;
        const form = status.form;
        const name = @json($filedByName);
        const failed = @json(\App\Support\CaseResult::FAILED_APPEAL);
        let typed = outcome.value;
        function apply() {
            const picked = form.querySelector(`select[name="${name}"], input[name="${name}"]:checked`);
            const isFailed = failed.includes(status.value);
            outcome.disabled = isFailed;
            outcome.value = isFailed ? (picked && picked.value === 'defendant' ? 'win' : 'lose') : typed;
        }
        outcome.addEventListener('change', () => { typed = outcome.value; });
        status.addEventListener('change', function () {
            // Reopened after "dismissed": the old result no longer applies.
            if (outcome.disabled && !failed.includes(status.value)) typed = '';
            apply();
        });
        form.querySelectorAll(`[name="${name}"]`).forEach((el) => el.addEventListener('change', apply));
        apply();
    })();
</script>
@endpush
