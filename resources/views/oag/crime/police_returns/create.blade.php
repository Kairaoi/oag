@extends('layouts.app')

@php
    $today = now('Pacific/Tarawa')->format('Y-m-d');
    $staysOpen = $reason === \App\Models\OAG\Crime\PoliceReturn::FURTHER_INVESTIGATION;
    $names = fn ($people) => $people->map(fn ($p) => trim($p->first_name.' '.$p->last_name))->filter()->implode(', ');
    $notesHint = match ($reason) {
        'further_investigation' => 'For example: date the Police expect to finish, or what was handed over',
        default => 'For example: documents or exhibits handed over',
    };
    $steps = match ($reason) {
        'further_investigation' => ['The case stays open as "Waiting for Police".', 'When the file comes back, open this return under "Returned to Police" and record it.', 'The lawyer then reviews the case again.'],
        'magistrates_police' => ['The file is closed at the OAG.', "The Police prosecute the case in the Magistrate's Court."],
        'judgment_won' => ['The file is closed at the OAG. The case was won.'],
        default => ['The file is closed at the OAG.', 'The case does not go to court.'],
    };
@endphp

@push('styles')
<style>
    .pr-page { max-width: 1080px; }
    .pr-card { background: #fff; border: 1px solid #e3e7ef; border-radius: 12px; }
    .pr-card .sec { padding: 1.1rem 1.5rem; border-top: 1px solid #eef1f6; }
    .pr-card .sec:first-child { border-top: 0; }
    .pr-card .sec-title { font-weight: 600; color: #0a2463; margin-bottom: .75rem; font-size: 1rem; }
    .pr-card .form-label { font-weight: 600; color: #1f2937; }
    .pr-note { white-space: pre-line; overflow-wrap: anywhere; background: #f8fafc; border: 1px solid #eef1f6; border-radius: 8px; padding: .75rem 1rem; max-height: 18rem; overflow-y: auto; }
    .pr-lbl { color: #5f6b7d; font-size: .82rem; }
    .pr-val { color: #1c2434; margin-bottom: .6rem; overflow-wrap: anywhere; }
    .pr-next { padding-left: 1.1rem; margin: 0; }
    .pr-next li + li { margin-top: .4rem; }
</style>
@endpush

@section('content')
<div class="container pr-page my-4">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <h1 class="h3 mb-1">Return file to Police</h1>
    <div class="text-muted mb-3"><strong class="text-dark">{{ $case->case_name }}</strong> &middot; {{ $case->case_file_number }}</div>

    @if ($errors->any())
        <div class="alert alert-danger">
            <strong>The return was not recorded.</strong>
            <ul class="mb-0 mt-1">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="row g-4">
        <div class="col-lg-8">
            {{-- Why it goes back, so the Registrar can tell the Police. --}}
            <div class="pr-card mb-4">
                <div class="sec">
                    <h2 class="sec-title">Why the file goes back</h2>
                    @if ($agReview)
                        <div>The AG approved on {{ optional($agReview->decision_date)->format('j M Y') }}: <strong>{{ $agReview->recommendationLabel() }}</strong>.</div>
                        @if ($caseReview?->reasonSummary())
                            <div class="mt-1">Reason: <strong>{{ $caseReview->reasonSummary() }}</strong></div>
                        @endif
                    @else
                        <div>The case was won: judgment delivered on {{ $courtCase->judgment_delivered_date->format('j M Y') }} (guilty), with no appeal outstanding. The assigned lawyer returns the file to the Registry for the Police.</div>
                    @endif
                </div>
                @if ($agReview)
                    <div class="sec">
                        @foreach (array_filter(["Lawyer's brief" => $agReview->submission_notes, "DPP's comments" => $agReview->dpp_comments, "AG's comments" => $agReview->ag_comments]) as $title => $text)
                            <div class="pr-lbl mb-1 {{ $loop->first ? '' : 'mt-3' }}">{{ $title }}</div>
                            <div class="pr-note" tabindex="0">{{ $text }}</div>
                        @endforeach
                        <a href="{{ route('crime.ag-reviews.show', $agReview->id) }}" class="d-inline-block mt-3">View the full submission and documents</a>
                    </div>
                @endif
            </div>

            <form action="{{ route('crime.police-returns.store') }}" method="POST" class="pr-card" id="police-return-form">
                @csrf
                <input type="hidden" name="case_id" value="{{ $case->id }}">
                <div class="sec">
                    <h2 class="sec-title">Record the return</h2>
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label for="date_returned" class="form-label">Date returned</label>
                            <input type="date" name="date_returned" id="date_returned" required max="{{ $today }}"
                                   class="form-control @error('date_returned') is-invalid @enderror" value="{{ old('date_returned', $today) }}">
                            @error('date_returned')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-7">
                            <label for="received_by" class="form-label">Received by <span class="text-muted fw-normal">(optional)</span></label>
                            <input type="text" name="received_by" id="received_by" maxlength="255" placeholder="Police officer's name and rank"
                                   class="form-control @error('received_by') is-invalid @enderror" value="{{ old('received_by') }}">
                            @error('received_by')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-12">
                            <label for="notes" class="form-label">Notes <span class="text-muted fw-normal">(optional)</span></label>
                            <textarea name="notes" id="notes" rows="3" maxlength="5000" placeholder="{{ $notesHint }}"
                                      class="form-control @error('notes') is-invalid @enderror">{{ old('notes') }}</textarea>
                            @error('notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>
                <div class="sec d-flex flex-wrap gap-2 justify-content-end">
                    <a href="{{ route('crime.criminalCase.index') }}" class="btn btn-outline-secondary px-4">Cancel</a>
                    <button type="submit" class="btn btn-primary px-4" id="police-return-btn">{{ $staysOpen ? 'Record return' : 'Record return and close file' }}</button>
                </div>
            </form>
        </div>

        <div class="col-lg-4">
            <div class="pr-card">
                <div class="sec">
                    <h2 class="sec-title">After you record it</h2>
                    <ul class="pr-next">@foreach ($steps as $step)<li>{{ $step }}</li>@endforeach</ul>
                </div>
                <div class="sec">
                    <h2 class="sec-title">The case</h2>
                    @foreach ([
                        'Accused' => $names($case->accused),
                        'Assigned lawyer' => $case->lawyer?->name,
                        'Island' => $case->island?->island_name,
                        'File received from Police' => $case->date_file_received ? \Carbon\Carbon::parse($case->date_file_received)->format('j M Y') : null,
                    ] as $label => $value)
                        <div class="pr-lbl">{{ $label }}</div>
                        <div class="pr-val">{{ $value ?: 'Not recorded' }}</div>
                    @endforeach
                    <a href="{{ route('crime.criminalCase.show', $case->id) }}">View case</a>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.getElementById('police-return-form').addEventListener('submit', function () {
    document.getElementById('police-return-btn').disabled = true;
});
</script>
@endpush
