{{-- Expects: $offences (a collection of Offence models with the case_offence pivot loaded) --}}
@forelse($offences as $index => $offence)
    <div class="charge-doc-count">
        <div class="charge-doc-count-label">Count {{ $index + 1 }}</div>

        <div class="charge-doc-section-label">Statement of Offence</div>
        <p class="charge-doc-statement">
            <strong>{{ $offence->offence_name }}</strong>
            @if($offence->pivot->statute_reference)
                contrary to {{ $offence->pivot->statute_reference }}
            @endif
        </p>

        <div class="charge-doc-section-label">Particular of Offence</div>
        <p class="charge-doc-particular">
            {{ $offence->pivot->particulars ?: 'Not on record.' }}
        </p>
    </div>
@empty
    <p class="charge-doc-particular">No offences are recorded against this case.</p>
@endforelse
