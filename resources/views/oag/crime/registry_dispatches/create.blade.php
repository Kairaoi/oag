@extends('layouts.app')

@php
    $accused = $case->accused->map(fn ($a) => trim($a->first_name.' '.$a->last_name))->filter()->implode(', ');
    $signed = $agReview?->isSigned();
    $paperSigned = !$signed && $agReview?->charge_signed_at;
    $signedScan = $agReview?->documents?->firstWhere('type', 'signed_charge');
@endphp

@push('styles')
<style>
    .rdc-card { background: #fff; border: 1px solid #e3e7ef; border-radius: 12px; }
    .rdc-card > .hd { padding: .85rem 1.25rem; border-bottom: 1px solid #eef1f6; font-weight: 600; color: #0a2463; display: flex; align-items: center; gap: .5rem; }
    .rdc-card > .bd { padding: 1.1rem 1.25rem; }
    .rdc-hint { font-size: .8rem; color: #6b7280; }
    .rdc-check { display: flex; gap: .6rem; align-items: flex-start; padding: .55rem 0; border-top: 1px solid #f0f2f6; font-size: .9rem; }
    .rdc-check:first-child { border-top: 0; padding-top: 0; }
    .rdc-check i { margin-top: .2rem; }
    .rdc-desk { background: #eef1f6; border-radius: 12px; padding: 1rem; max-height: 720px; overflow: auto; }
    .rdc-desk .charge-doc { background: #fff; border: 1px solid #e3e7ef; box-shadow: 0 4px 16px rgba(16, 24, 40, .08); padding: 2rem 2.25rem; max-width: none; }
</style>
@endpush

@section('content')
<div class="container my-4">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <h1 class="h3 mb-1">File the charge in court</h1>
    <div class="text-muted mb-3">
        <strong class="text-dark">{{ $case->case_name }}</strong>@if ($case->case_file_number) &middot; {{ $case->case_file_number }}@endif
        &middot; Lawyer: {{ $case->lawyer->name ?? 'Unassigned' }}@if ($accused) &middot; Accused: {{ $accused }}@endif
    </div>

    @if ($errors->any())
        <div class="alert alert-danger">
            <strong>The dispatch was not recorded.</strong>
            <ul class="mb-0 mt-1">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="row g-4">
        {{-- The record of filing --}}
        <div class="col-lg-5">
            <div class="rdc-card mb-3">
                <div class="hd"><i class="fas fa-clipboard-check"></i> Before you file</div>
                <div class="bd">
                    <div class="rdc-check">
                        <i class="fas fa-check-circle text-success"></i>
                        <div>Approved by the AG @if ($agReview?->decision_date) on {{ $agReview->decision_date->format('j M Y') }}@endif.</div>
                    </div>
                    <div class="rdc-check">
                        @if ($signed)
                            <i class="fas fa-check-circle text-success"></i>
                            <div>Signed electronically by {{ $agReview->signedBy?->name ?? 'the AG' }}; the signature prints on the charge.</div>
                        @elseif ($paperSigned)
                            <i class="fas fa-pen-nib text-primary"></i>
                            <div>Signed on paper @if ($signedScan)(scan attached: <a href="{{ route('crime.ag-reviews.download', [$agReview->id, $signedScan->id]) }}">{{ $signedScan->original_name }}</a>)@endif. File the paper-signed copy.</div>
                        @else
                            <i class="fas fa-exclamation-triangle text-warning"></i>
                            <div>No AG signature on record. Have the printed charge signed before filing it.</div>
                        @endif
                    </div>
                    <div class="rdc-check">
                        <i class="fas fa-info-circle text-muted"></i>
                        <div>After saving you get the filing certificate to print, or to share with the High Court Registry by link.</div>
                    </div>
                </div>
            </div>

            <form action="{{ route('crime.registry-dispatches.store') }}" method="POST" class="rdc-card" id="dispatch-form">
                @csrf
                <input type="hidden" name="case_id" value="{{ $case->id }}">
                <div class="hd"><i class="fas fa-truck"></i> Record the filing</div>
                <div class="bd">
                    <div class="mb-3">
                        <label for="date_dispatched" class="form-label">Date filed</label>
                        <input type="date" name="date_dispatched" id="date_dispatched" required max="{{ now('Pacific/Tarawa')->format('Y-m-d') }}"
                               class="form-control @error('date_dispatched') is-invalid @enderror"
                               value="{{ old('date_dispatched', now('Pacific/Tarawa')->format('Y-m-d')) }}">
                        <div class="rdc-hint">The date the charge was taken to the court.</div>
                        @error('date_dispatched')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label for="dispatched_to" class="form-label">Taken to</label>
                        <input type="text" name="dispatched_to" id="dispatched_to" required maxlength="255" list="court-options"
                               class="form-control @error('dispatched_to') is-invalid @enderror"
                               value="{{ old('dispatched_to', 'High Court Registry') }}">
                        <datalist id="court-options">
                            <option value="High Court Registry">
                            <option value="Magistrate's Court">
                        </datalist>
                        <div class="rdc-hint">The certificate is headed with the court's name, e.g. "In the High Court of Kiribati".</div>
                        @error('dispatched_to')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="d-flex gap-2 justify-content-end">
                        <a href="{{ route('crime.criminalCase.show', $case->id) }}" class="btn btn-outline-secondary">Cancel</a>
                        <button type="submit" class="btn btn-primary" id="dispatch-submit"><i class="fas fa-paper-plane me-1"></i> Record filing</button>
                    </div>
                </div>
            </form>
        </div>

        {{-- The charge being filed --}}
        <div class="col-lg-7">
            <div class="rdc-card">
                <div class="hd"><i class="fas fa-file-signature"></i> The charge being filed
                    <span class="ms-auto small text-muted fw-normal">Court and date are added when filed</span>
                </div>
                <div class="bd">
                    @if ($case->offences->isNotEmpty())
                        <div class="rdc-desk">
                            @include('oag.crime.partials._charge_document', [
                                'case' => $case, 'showFooter' => false,
                                'signature' => $agReview?->signatureDataUri(),
                                'signedAt' => $agReview?->ag_signed_at,
                                'signerName' => $agReview?->signedBy?->name,
                            ])
                            @include('oag.crime.partials._charge_document_styles')
                        </div>
                    @else
                        <p class="text-muted small mb-0">No offences are recorded on the case review, so there is no charge to preview. File the charge document from the submission.</p>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.getElementById('dispatch-form').addEventListener('submit', function () {
        const btn = document.getElementById('dispatch-submit');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving…';
    });
</script>
@endpush
