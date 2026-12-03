@php
    $court = $dispatch->dispatched_to ?: 'High Court';
    // "High Court" -> "IN THE HIGH COURT OF KIRIBATI"; anything else
    // (e.g. "Magistrate's Court") is used as typed rather than guessed at.
    $courtHeading = 'IN THE ' . strtoupper($court) . ' OF KIRIBATI';

    $case = $dispatch->case;
    $agName = $agReview?->updatedBy?->name;
    $dateIssued = \Carbon\Carbon::parse($dispatch->date_dispatched);
    $showFooter = true;
    $signature = $agReview?->signatureDataUri();
    $signedAt = $agReview?->ag_signed_at;
    $signerName = $agReview?->signedBy?->name;
@endphp

@include('oag.crime.partials._charge_document', compact('case', 'courtHeading', 'dateIssued', 'agName', 'showFooter', 'signature', 'signedAt', 'signerName'))
@include('oag.crime.partials._charge_document_styles')
