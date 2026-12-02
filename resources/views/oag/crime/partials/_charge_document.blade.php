{{--
    The "Information by the Attorney-General" charge document layout.

    Expects: $case (with accused, lawyer, offences[.pivot] loaded)
    Optional: $courtHeading (e.g. "IN THE HIGH COURT OF KIRIBATI") — omit
              while the filing court isn't decided yet (DPP review stage).
    Optional: $dateIssued (Carbon), $agName — only used when $showFooter.
    Optional: $showFooter (bool, default true) — the dated line, AG
              signature block, and "Charged by" line only make sense once
              the case has actually been dispatched; the DPP review preview
              omits them since neither is known yet.
--}}
@php
    $showFooter = $showFooter ?? true;

    $accusedNames = $case->accused
        ->map(fn ($a) => trim($a->first_name . ' ' . $a->last_name))
        ->filter()
        ->implode(' and ');
@endphp

<div class="charge-doc {{ $class ?? '' }}">
    @isset($courtHeading)
        <div class="charge-doc-heading">{{ $courtHeading }}</div>
    @endisset
    <div class="charge-doc-caption">The Republic v {{ $accusedNames ?: 'N/A' }}</div>

    <div class="charge-doc-subheading">Information by the Attorney-General</div>

    <p class="charge-doc-intro">
        {{ $accusedNames ?: 'The accused' }} is charged with the following offence{{ $case->offences->count() === 1 ? '' : 's' }}:
    </p>

    @include('oag.crime.partials._charge_counts', ['offences' => $case->offences])

    @if($showFooter)
        <p class="charge-doc-date">Dated today the {{ $dateIssued->format('jS') }} of {{ $dateIssued->format('F Y') }}</p>

        <div class="charge-doc-signature">
            <div class="charge-doc-signline"></div>
            <div class="charge-doc-signname">{{ $agName ?: 'Attorney General' }}</div>
            <div class="charge-doc-signtitle">Attorney General</div>
        </div>

        <p class="charge-doc-chargedby">Charged by: {{ $case->lawyer->name ?? 'Not on record' }}</p>
    @endif
</div>
