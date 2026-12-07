@php
    // The dispatch form defaults to "High Court Registry" (where the file is
    // taken); the document is filed in the court itself, so drop "Registry":
    // "High Court Registry" -> "IN THE HIGH COURT OF KIRIBATI". Anything else
    // (e.g. "Magistrate's Court") is used as typed rather than guessed at.
    $court = trim(preg_replace('/\s+registry$/i', '', trim($dispatch->dispatched_to ?: 'High Court'))) ?: 'High Court';
    $courtHeading = 'IN THE ' . strtoupper($court) . ' OF KIRIBATI';
    $courtCaseNumber = \App\Models\OAG\Crime\CourtCase::where('case_id', $dispatch->case_id)
        ->whereNotNull('high_court_case_number')->orderByDesc('id')->value('high_court_case_number');

    $case = $dispatch->case;
    $agName = $agReview?->updatedBy?->name;
    $dateIssued = \Carbon\Carbon::parse($dispatch->date_dispatched);
    $showFooter = true;
    $signature = $agReview?->signatureDataUri();
    $signedAt = $agReview?->ag_signed_at;
    $signerName = $agReview?->signedBy?->name;
@endphp

{{-- An A4 sheet, so the screen matches what prints and what the court receives. --}}
<div class="cert-sheet">
    @include('oag.crime.partials._charge_document', compact('case', 'courtHeading', 'courtCaseNumber', 'dateIssued', 'agName', 'showFooter', 'signature', 'signedAt', 'signerName'))
</div>
@include('oag.crime.partials._charge_document_styles')

@push('styles')
<style>
    .cert-sheet { background: #fff; max-width: 794px; min-height: 1060px; margin: 0 auto; padding: 56px 64px;
        border: 1px solid #e3e7ef; box-shadow: 0 6px 24px rgba(16, 24, 40, .10); }
    .cert-sheet .charge-doc { padding: 0; max-width: none; }
    .charge-doc-casenumber { text-align: center; font-size: .95rem; margin: -.25rem 0 .75rem; }
    @media (max-width: 575.98px) { .cert-sheet { padding: 28px 20px; min-height: 0; } }
    @media print {
        @page { size: A4; margin: 18mm; }
        body * { visibility: hidden !important; }
        .cert-sheet, .cert-sheet * { visibility: visible !important; }
        .cert-sheet { position: absolute; left: 0; top: 0; width: 100%; max-width: none; min-height: 0; margin: 0;
            padding: 0; border: 0; box-shadow: none; }
    }
</style>
@endpush
