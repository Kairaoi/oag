{{--
    Shared styling for the "Information by the Attorney-General" charge
    document layout — used by both the Registry Dispatch Certificate (the
    final filed document) and the DPP Review preview (so DPP sees the brief
    formatted exactly as it will eventually be filed). Include once per page.
--}}
@push('styles')
<style>
    .charge-doc {
        max-width: 780px;
        margin: 0 auto;
        padding: 2.5rem 1rem;
        font-family: Georgia, 'Times New Roman', serif;
        color: #1a1a1a;
        line-height: 1.7;
    }
    .charge-doc-heading,
    .charge-doc-caption,
    .charge-doc-subheading {
        text-align: center;
    }
    .charge-doc-heading {
        font-weight: 700;
        font-size: 1.15rem;
        letter-spacing: 0.5px;
        margin-bottom: 0.5rem;
    }
    .charge-doc-caption {
        font-weight: 600;
        font-size: 1.05rem;
        margin-bottom: 1.75rem;
    }
    .charge-doc-subheading {
        font-weight: 700;
        margin-bottom: 1.75rem;
    }
    .charge-doc-intro {
        margin-bottom: 1.5rem;
    }
    .charge-doc-count {
        margin-bottom: 1.75rem;
    }
    .charge-doc-count-label {
        font-weight: 700;
        margin-bottom: 0.75rem;
    }
    .charge-doc-section-label {
        font-weight: 700;
        text-align: center;
        margin-bottom: 0.4rem;
    }
    .charge-doc-statement {
        font-style: italic;
        margin-bottom: 1rem;
    }
    .charge-doc-particular {
        margin-bottom: 0.5rem;
    }
    .charge-doc-date {
        margin-top: 2.5rem;
    }
    .charge-doc-signature {
        margin-top: 3.5rem;
        margin-left: auto;
        width: 260px;
        text-align: center;
    }
    .charge-doc-signimg { display: block; max-height: 70px; max-width: 220px; margin: 0 auto -6px; }
    .charge-doc-signedat { font-size: .72rem; color: #6b7280; margin-top: .15rem; }
    .charge-doc-signline {
        border-bottom: 1px dotted #1a1a1a;
        height: 2.5rem;
    }
    .charge-doc-signname {
        font-weight: 600;
        margin-top: 0.25rem;
    }
    .charge-doc-signtitle {
        font-size: 0.9rem;
    }
    .charge-doc-chargedby {
        margin-top: 2.5rem;
    }
    .charge-doc--preview {
        border: 1px dashed #c3ccdf;
        border-radius: 4px;
        background: #fbfcfe;
    }
    @media print {
        .charge-doc {
            padding: 0;
        }
    }
</style>
@endpush
