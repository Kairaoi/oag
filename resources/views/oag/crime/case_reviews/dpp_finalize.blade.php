@extends('layouts.app')

@section('content')
@include('partials.crime-page-theme')
<div class="container mt-5">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <h1 class="page-heading mb-4">
        DPP Review — Brief &amp; Charge
    </h1>

    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card shadow-sm mb-4">
        <div class="card-header bg-dark text-white">Case Summary</div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-6 mb-2"><strong>Case Name:</strong> {{ $case->case_name ?? 'N/A' }}</div>
                <div class="col-md-6 mb-2"><strong>Police Case File Number:</strong> {{ $case->case_file_number ?? 'N/A' }}</div>
                <div class="col-md-6 mb-2"><strong>Island:</strong> {{ $case->island->island_name ?? 'N/A' }}</div>
                <div class="col-md-6 mb-2"><strong>Assigned Lawyer:</strong> {{ $case->lawyer->name ?? 'N/A' }}</div>
                <div class="col-md-6 mb-2">
                    <strong>Accused:</strong>
                    {{ $case->accused->map(fn($a) => "{$a->first_name} {$a->last_name}")->implode(', ') ?: 'None recorded' }}
                </div>
                <div class="col-md-6 mb-2">
                    <strong>Victims:</strong>
                    {{ $case->victims->map(fn($v) => "{$v->first_name} {$v->last_name}")->implode(', ') ?: 'None recorded' }}
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm mb-4">
        <div class="card-header bg-dark text-white">Lawyer's Brief &amp; Charge</div>
        <div class="card-body">
            @php
                $classificationLabels = [
                    'sufficient_evidence' => 'Sufficient Evidence',
                    'insufficient_evidence' => 'Insufficient Evidence — Recommend Closure',
                    'triable_magistrates_court' => "Triable in Magistrate's Court",
                ];
            @endphp
            <div class="row">
                <div class="col-md-6 mb-2"><strong>Classification:</strong> {{ $classificationLabels[$review->evidence_status] ?? ucfirst(str_replace('_', ' ', $review->evidence_status)) }}</div>
                <div class="col-md-6 mb-2"><strong>Review Date:</strong> {{ $review->review_date ? \Carbon\Carbon::parse($review->review_date)->format('d M Y') : 'N/A' }}</div>
                @if($case->offences->contains(fn ($o) => $o->pivot->is_domestic_violence))
                    <div class="col-12 mb-2"><span class="badge bg-danger">Domestic Violence</span></div>
                @endif
            </div>
        </div>
    </div>

    <div class="card shadow-sm mb-4">
        <div class="card-header bg-dark text-white">Charge Preview — as it will be filed</div>
        <div class="card-body p-0">
            @include('oag.crime.partials._charge_document', ['case' => $case, 'showFooter' => false, 'class' => 'charge-doc--preview'])
        </div>
    </div>
    @include('oag.crime.partials._charge_document_styles')

    @if($review->dpp_status === 'returned_for_revision' && $review->dpp_comments)
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-dark text-white">Previous DPP Comments</div>
            <div class="card-body">
                <p class="mb-0">{{ $review->dpp_comments }}</p>
            </div>
        </div>
    @endif

    <form action="{{ route('crime.CaseReview.dppFinalize', $review->id) }}" method="POST" class="p-4 shadow-lg rounded page-card">
        @csrf

        <div class="form-group">
            <label for="decision">Decision</label>
            <select name="decision" id="decision" class="form-control @error('decision') is-invalid @enderror" required>
                <option value="">-- Select Decision --</option>
                <option value="finalized" {{ old('decision') == 'finalized' ? 'selected' : '' }}>Finalized — ready for AG submission</option>
                <option value="returned_for_revision" {{ old('decision') == 'returned_for_revision' ? 'selected' : '' }}>Return to lawyer for revision</option>
            </select>
            @error('decision')
                <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
            @enderror
        </div>

        <div class="form-group">
            <label for="dpp_comments">Comments <span class="text-muted">(required if returning for revision)</span></label>
            <textarea name="dpp_comments" id="dpp_comments" class="form-control @error('dpp_comments') is-invalid @enderror" rows="4">{{ old('dpp_comments') }}</textarea>
            @error('dpp_comments')
                <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
            @enderror
        </div>

        <div class="row mt-4">
            <div class="col-md-6 mb-2">
                <a href="{{ route('crime.criminalCase.index') }}" class="btn btn-outline-secondary w-100">Cancel</a>
            </div>
            <div class="col-md-6">
                <button type="submit" class="btn btn-action w-100">Save Decision</button>
            </div>
        </div>
    </form>
</div>
@endsection
