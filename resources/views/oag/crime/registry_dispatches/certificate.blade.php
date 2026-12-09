@extends('layouts.app')

@php
    $case = $dispatch->case;
    $fmt = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('j M Y') : null;
@endphp

@push('styles')
<style>
    .cert-page { max-width: 1240px; }
    .cert-panel { background: #fff; border: 1px solid #e3e7ef; border-radius: 12px; }
    .cert-panel + .cert-panel { margin-top: 1rem; }
    .cert-panel .hd { padding: .8rem 1.1rem; border-bottom: 1px solid #eef1f6; font-weight: 600; color: #0a2463; }
    .cert-panel .bd { padding: .9rem 1.1rem; }
    .cert-row { display: flex; justify-content: space-between; gap: .75rem; padding: .3rem 0; font-size: .9rem; }
    .cert-row .k { color: #6b7280; }
    .cert-row .v { color: #1c2434; text-align: right; font-weight: 500; }
    .cert-share input { font-size: .8rem; }
    .cert-desk { background: #eef1f6; border-radius: 12px; padding: 1.5rem; }
    @media (max-width: 575.98px) { .cert-desk { padding: .5rem; } }
</style>
@endpush

@section('content')
<div class="container cert-page my-4">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-3">
        <div>
            <h1 class="h3 mb-1">Filing certificate</h1>
            <div class="text-muted">{{ $case->case_name }}@if ($case->case_file_number) &middot; {{ $case->case_file_number }}@endif</div>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('crime.registry-dispatches.show', $dispatch->id) }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left me-1"></i> Back</a>
            <button type="button" onclick="window.print()" class="btn btn-primary btn-sm"><i class="fas fa-print me-1"></i> Print</button>
        </div>
    </div>

    <div class="row g-4">
        {{-- The document, as it prints --}}
        <div class="col-lg-8">
            <div class="cert-desk">
                @include('oag.crime.registry_dispatches._certificate_content')
            </div>
        </div>

        {{-- Status and sharing --}}
        <div class="col-lg-4">
            <div class="cert-panel">
                <div class="hd"><i class="fas fa-truck me-1"></i> Dispatch</div>
                <div class="bd">
                    <div class="cert-row"><span class="k">Dispatched</span><span class="v">{{ $fmt($dispatch->date_dispatched) ?? '—' }}</span></div>
                    <div class="cert-row"><span class="k">To</span><span class="v">{{ $dispatch->dispatched_to ?: '—' }}</span></div>
                    <div class="cert-row"><span class="k">By</span><span class="v">{{ $dispatch->dispatchedBy->name ?? '—' }}</span></div>
                    <div class="cert-row"><span class="k">Charged by</span><span class="v">{{ $case->lawyer->name ?? 'Not on record' }}</span></div>
                </div>
            </div>

            <div class="cert-panel">
                <div class="hd"><i class="fas fa-signature me-1"></i> AG signature</div>
                <div class="bd">
                    @if ($agReview?->isSigned())
                        <div class="text-success fw-semibold"><i class="fas fa-check-circle me-1"></i> Signed electronically</div>
                        <div class="small text-muted">By {{ $agReview->signedBy?->name ?? 'the Attorney General' }} on {{ $agReview->ag_signed_at?->timezone('Pacific/Tarawa')->format('j M Y, H:i') }}</div>
                    @elseif ($agReview?->charge_signed_at)
                        <div class="fw-semibold"><i class="fas fa-pen-nib me-1"></i> Signed on paper</div>
                        <div class="small text-muted">Recorded {{ $fmt($agReview->charge_signed_at) }}. Sign the printed copy before filing.</div>
                    @else
                        <div class="text-warning fw-semibold"><i class="fas fa-exclamation-triangle me-1"></i> No signature on record</div>
                        <div class="small text-muted">The AG must sign the printed copy before it is filed.</div>
                    @endif
                </div>
            </div>

            <div class="cert-panel">
                <div class="hd"><i class="fas fa-reply me-1"></i> Signed copy from the court</div>
                <div class="bd">
                    @if ($dispatch->copy_returned_at)
                        <div class="text-success fw-semibold"><i class="fas fa-check-circle me-1"></i> Received</div>
                        <div class="small text-muted">{{ $dispatch->copy_returned_at->timezone('Pacific/Tarawa')->format('j M Y, H:i') }} &middot; given to {{ $case->lawyer->name ?? 'the lawyer' }}</div>
                    @else
                        <div class="small text-muted mb-2">Not yet received. When the court returns its signed copy, record it here; the lawyer is notified.</div>
                        @can('RecordCourtNotice:Case')
                            <form action="{{ route('crime.registry-dispatches.copyReceived', $dispatch->id) }}" method="POST">
                                @csrf
                                <button class="btn btn-outline-primary btn-sm w-100"><i class="fas fa-check me-1"></i> Record signed copy received</button>
                            </form>
                        @endcan
                    @endif
                </div>
            </div>

            <div class="cert-panel">
                <div class="hd"><i class="fas fa-link me-1"></i> Share with the High Court</div>
                <div class="bd cert-share">
                    <div class="small text-muted mb-2">Anyone with this link can open and print this certificate without an OAG account, until {{ $shareUrlExpiresAt->format('j M Y') }}. Share it only with the court registry.</div>
                    <div class="input-group input-group-sm">
                        <input type="text" class="form-control" id="share-link" value="{{ $shareUrl }}" readonly aria-label="Share link">
                        <button type="button" class="btn btn-primary" id="copy-share-link-btn"><i class="fas fa-copy me-1"></i> Copy</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
    document.getElementById('copy-share-link-btn').addEventListener('click', function () {
        const input = document.getElementById('share-link');
        const done = () => {
            const original = this.innerHTML;
            this.innerHTML = '<i class="fas fa-check me-1"></i> Copied';
            setTimeout(() => { this.innerHTML = original; }, 2000);
        };
        if (navigator.clipboard) {
            navigator.clipboard.writeText(input.value).then(done).catch(() => { input.select(); });
        } else {
            input.select();
            document.execCommand('copy');
            done();
        }
    });
    document.getElementById('share-link').addEventListener('focus', function () { this.select(); });
</script>
@endpush
@endsection
