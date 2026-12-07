{{--
    The "Information by the Attorney-General" charge document layout.

    Expects: $case (with accused, lawyer, offences[.pivot] loaded)
    Optional: $courtHeading (e.g. "IN THE HIGH COURT OF KIRIBATI") — omit
              while the filing court isn't decided yet (DPP review stage).
    Optional: $courtCaseNumber — printed under the heading once known.
    Optional: $dateIssued (Carbon), $agName — only used when $showFooter.
    Optional: $showFooter (bool, default true) — the dated line, AG
              signature block, and "Charged by" line only make sense once
              the case has actually been dispatched; the DPP review preview
              omits them since neither is known yet.
    Optional: $signature (data: URI of the AG's signature), $signedAt
              (Carbon), $signerName — once the AG has signed, the
              signature prints above the Attorney General line, also on
              the review preview.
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
        @if (!empty($courtCaseNumber))
            <div class="charge-doc-casenumber">Criminal Case No. {{ $courtCaseNumber }}</div>
        @endif
    @endisset
    <div class="charge-doc-caption">The Republic v {{ $accusedNames ?: 'N/A' }}</div>

    <div class="charge-doc-subheading">Information by the Attorney-General</div>

    <p class="charge-doc-intro">
        {{ $accusedNames ?: 'The accused' }} is charged with the following offence{{ $case->offences->count() === 1 ? '' : 's' }}:
    </p>

    @include('oag.crime.partials._charge_counts', ['offences' => $case->offences])

    @if($showFooter)
        <p class="charge-doc-date">Dated today the {{ $dateIssued->format('jS') }} of {{ $dateIssued->format('F Y') }}</p>
    @endif

    @if($showFooter || !empty($signature))
        <div class="charge-doc-signature">
            @if(!empty($signature))
                <img class="charge-doc-signimg" src="{{ $signature }}" alt="Signature of the Attorney General">
            @endif
            <div class="charge-doc-signline"></div>
            <div class="charge-doc-signname">{{ ($signerName ?? null) ?: ($agName ?? null) ?: 'Attorney General' }}</div>
            <div class="charge-doc-signtitle">Attorney General</div>
            @if(!empty($signature) && !empty($signedAt))
                <div class="charge-doc-signedat">Signed electronically {{ $signedAt->format('j M Y, H:i') }}</div>
            @endif
        </div>
    @endif

    @if($showFooter)
        <p class="charge-doc-chargedby">Charged by: {{ $case->lawyer->name ?? 'Not on record' }}</p>
    @endif
</div>
