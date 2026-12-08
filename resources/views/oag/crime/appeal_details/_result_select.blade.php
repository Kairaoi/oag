{{-- The result of an appeal, worded by who appealed. The saved value is always the result for the OAG.
     Needs $selected and $filedBy; follows the page's "Who appealed" list. --}}
@php
    $resultWords = [
        'court' => ['win' => 'Our appeal succeeded (OAG won)', 'lose' => 'Our appeal failed (OAG lost)'],
        'defendant' => ['win' => "The accused's appeal failed (OAG won)", 'lose' => "The accused's appeal succeeded (OAG lost)"],
    ];
    $words = $resultWords[$filedBy] ?? ['win' => 'OAG won', 'lose' => 'OAG lost'];
@endphp
<label for="court_outcome" class="form-label">Result of the appeal</label>
<select name="court_outcome" id="court_outcome" class="form-select @error('court_outcome') is-invalid @enderror">
    <option value="">Not decided yet</option>
    @foreach ($words + ['retrial' => 'New trial ordered'] as $value => $label)
        <option value="{{ $value }}" @selected($selected === $value)>{{ $label }}</option>
    @endforeach
</select>
<div class="ap-hint mt-1">If the appeal was withdrawn, it failed. If the court orders a new trial, the case goes back to court.</div>

@push('scripts')
<script>
    (function () {
        const words = @json($resultWords);
        const who = document.getElementById('filing_date_source');
        const outcome = document.getElementById('court_outcome');
        who.addEventListener('change', function () {
            Object.entries(words[who.value] || {}).forEach(([value, label]) => {
                outcome.querySelector(`option[value="${value}"]`).textContent = label;
            });
        });
    })();
</script>
@endpush
