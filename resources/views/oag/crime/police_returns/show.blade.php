@extends('layouts.app')

@php
    $case = $policeReturn->case;
    $today = now('Pacific/Tarawa')->toDateString();
    $awaiting = $policeReturn->isAwaitingPolice();
    $days = (int) $policeReturn->date_returned->diffInDays(\Carbon\Carbon::parse($today));
    [$status, $statusClass] = match (true) {
        $awaiting => ['Waiting for Police', 'bg-warning text-dark'],
        $policeReturn->received_back_at !== null => ['Back from the Police', 'bg-success'],
        default => ['File closed at the OAG', 'bg-secondary'],
    };
@endphp

@include('oag.crime.police_returns._styles')

@section('content')
<div class="container pr-page my-4">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
        <h1 class="h3 mb-0">File returned to Police</h1>
        <span class="badge {{ $statusClass }}">{{ $status }}</span>
    </div>
    <div class="text-muted mb-3"><strong class="text-dark">{{ $case->case_name ?? 'Case deleted' }}</strong>@if ($case) &middot; {{ $case->case_file_number }}@endif</div>

    @if (session('success'))
        <div class="alert alert-success" role="status">{{ session('success') }}</div>
    @endif

    <div class="row g-4">
        <div class="col-lg-8">
            @if ($policeReturn->received_back_at)
                <div class="pr-card mb-4">
                    <div class="sec">
                        <h2 class="sec-title">Back from the Police</h2>
                        <div>Received back on <strong>{{ $policeReturn->received_back_at->format('j M Y') }}</strong>, recorded by {{ $policeReturn->receivedBackBy->name ?? 'N/A' }}.</div>
                        @if ($policeReturn->received_back_notes)
                            <div class="pr-lbl mt-3 mb-1">What the Police sent</div>
                            <div class="pr-note" tabindex="0">{{ $policeReturn->received_back_notes }}</div>
                        @endif
                    </div>
                </div>
            @endif

            @include('oag.crime.police_returns._why', ['agReview' => $policeReturn->agReview, 'courtCase' => $policeReturn->courtCase])

            @if ($awaiting)
                <div class="pr-card mb-4">
                    @can('RecordClosure:Case')
                        <form action="{{ route('crime.police-returns.receive-back', $policeReturn->id) }}" method="POST" id="receive-back-form">
                            @csrf
                            <div class="sec">
                                <h2 class="sec-title">When the file comes back</h2>
                                <p class="text-muted">Fill this in only once the Police have brought the file back. The case then goes to the lawyer for a new case review.</p>
                                <div class="row g-3">
                                    <div class="col-md-5">
                                        <label for="received_back_at" class="form-label">Date received back</label>
                                        <input type="date" name="received_back_at" id="received_back_at" required
                                               class="form-control @error('received_back_at') is-invalid @enderror"
                                               min="{{ $policeReturn->date_returned->format('Y-m-d') }}" max="{{ $today }}"
                                               value="{{ old('received_back_at', $today) }}">
                                        @error('received_back_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                    <div class="col-12">
                                        <label for="received_back_notes" class="form-label">What the Police sent <span class="text-muted fw-normal">(optional)</span></label>
                                        <textarea name="received_back_notes" id="received_back_notes" rows="3" maxlength="5000"
                                                  placeholder="For example: new witness statement, medical report, photos"
                                                  class="form-control @error('received_back_notes') is-invalid @enderror">{{ old('received_back_notes') }}</textarea>
                                        @error('received_back_notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                </div>
                            </div>
                            <div class="sec text-end">
                                <button type="submit" class="btn btn-success px-4" id="receive-back-btn"><i class="fas fa-inbox me-1"></i> File is back from the Police</button>
                            </div>
                        </form>
                    @else
                        <div class="sec">
                            <h2 class="sec-title">Waiting for the Police</h2>
                            <p class="text-muted mb-0">The Registrar records it here when the Police send the file back.</p>
                        </div>
                    @endcan
                </div>
            @endif
        </div>

        <div class="col-lg-4">
            <div class="pr-card">
                <div class="sec">
                    <h2 class="sec-title">The return</h2>
                    @if ($awaiting)
                        <div class="pr-lbl">With the Police</div>
                        <div class="pr-val"><strong>{{ $days === 0 ? 'Since today' : $days . ' ' . \Illuminate\Support\Str::plural('day', $days) }}</strong></div>
                    @endif
                    <div class="pr-lbl">Reason</div>
                    <div class="pr-val">{{ $policeReturn->reasonLabel() }}</div>
                    <div class="pr-lbl">Date returned</div>
                    <div class="pr-val">{{ $policeReturn->date_returned->format('j M Y') }}</div>
                    <div class="pr-lbl">Recorded by</div>
                    <div class="pr-val">{{ $policeReturn->returnedBy->name ?? 'N/A' }}</div>
                    @if ($policeReturn->courtCase)
                        <div class="pr-lbl">Judgment</div>
                        <div class="pr-val"><a href="{{ route('crime.court-cases.show', $policeReturn->courtCase->id) }}">{{ optional($policeReturn->courtCase->judgment_delivered_date)->format('j M Y') ?? 'View' }}</a></div>
                    @endif
                    @if ($policeReturn->notes)
                        <div class="pr-lbl">Notes</div>
                        <div class="pr-val" style="white-space: pre-line">{{ $policeReturn->notes }}</div>
                    @endif
                    @if (! $policeReturn->received_by && $policeReturn->canBeRecordedBy(auth()->user()))
                        <form action="{{ route('crime.police-returns.received-by', $policeReturn->id) }}" method="POST">
                            @csrf
                            <label for="received_by" class="pr-lbl mb-1">Received by (not recorded yet)</label>
                            <input type="text" name="received_by" id="received_by" required maxlength="255" placeholder="Police officer's name and rank"
                                   class="form-control @error('received_by') is-invalid @enderror" value="{{ old('received_by') }}">
                            @error('received_by')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <button type="submit" class="btn btn-outline-primary btn-sm mt-2">Save officer's name</button>
                        </form>
                    @else
                        <div class="pr-lbl">Received by</div>
                        <div class="pr-val mb-0">{{ $policeReturn->received_by ?: 'Not recorded' }}</div>
                    @endif
                </div>
                @if ($case)
                    @include('oag.crime.police_returns._case')
                @endif
            </div>
            <a href="{{ route('crime.police-returns.index') }}" class="btn btn-outline-secondary w-100 mt-3">Back to returned files</a>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const form = document.getElementById('receive-back-form');
    if (!form) return;
    form.addEventListener('submit', function (e) {
        if (!confirm('Is the file really back from the Police?\n\nThe case will go to the lawyer for a new review. This cannot be undone here.')) {
            e.preventDefault();
            return;
        }
        document.getElementById('receive-back-btn').disabled = true;
    });
})();
</script>
@endpush
