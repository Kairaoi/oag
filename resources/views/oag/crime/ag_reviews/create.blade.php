@extends('layouts.app')

@section('content')
<div class="container mt-5">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <h1 class="text-center mb-4">Submit File to the DPP</h1>

    <div class="card bg-light mb-4">
        <div class="card-body">
            <p class="mb-1">Submit the file with your brief and charge to the DPP. The DPP may return it to you for changes, and forwards it to the AG once it is final.</p>
            <p class="mb-0 text-muted small">
                From your Case Review: <strong>{{ ucfirst(str_replace('_', ' ', $caseReview->evidence_status)) }}</strong>,
                recommending <strong>{{ \App\Models\OAG\Crime\AgReview::RECOMMENDATIONS[$caseReview->recommendation] ?? $caseReview->recommendation }}</strong>.
                To change either, <a href="{{ route('crime.CaseReview.edit', $caseReview->id) }}">edit the Case Review</a> first.
            </p>
        </div>
    </div>

    @if ($previous && $previous->stage() === \App\Models\OAG\Crime\AgReview::STATUS_RETURNED)
        <div class="alert alert-warning">
            <strong>Returned for revision</strong> on {{ optional($previous->dpp_decided_at)->format('d M Y') }}.
            @if ($previous->ag_comments)
                <div class="mt-2"><strong>AG:</strong> <span style="white-space: pre-line">{{ $previous->ag_comments }}</span></div>
            @endif
            @if ($previous->dpp_comments)
                <div class="mt-2"><strong>DPP:</strong> <span style="white-space: pre-line">{{ $previous->dpp_comments }}</span></div>
            @endif
        </div>
    @endif

    <form action="{{ route('crime.ag-reviews.store') }}" method="POST" enctype="multipart/form-data" class="p-4 shadow-lg rounded" style="background: linear-gradient(90deg, #ff416c, #ff4b2b); border-radius: 20px;">
        @csrf
        <input type="hidden" name="case_id" value="{{ $case->id }}">

        <div class="form-group mb-3">
            <label class="text-white">Case</label>
            <input type="text" class="form-control" value="{{ $case->case_name }}" disabled>
        </div>

        <div class="form-group mb-3">
            <label for="submission_notes" class="text-white">Brief</label>
            <textarea name="submission_notes" id="submission_notes" rows="5" required
                      class="form-control @error('submission_notes') is-invalid @enderror"
                      placeholder="Facts, evidence, the charge you propose (or why the file should go back to the Police)">{{ old('submission_notes') }}</textarea>
            @error('submission_notes')
                <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
            @enderror
        </div>

        @php $chargeRequired = $caseReview->recommendation === 'prosecute'; @endphp

        @if ($carryForward->isNotEmpty())
            {{-- Resubmission: the previous round's documents come forward unless unticked. --}}
            <div class="bg-white bg-opacity-25 rounded p-3 mb-3">
                <label class="text-white d-block mb-2">Documents from your previous submission <span class="text-white-50">(untick any that no longer apply)</span></label>
                @foreach ($carryForward as $doc)
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="keep_documents[]" value="{{ $doc->id }}" id="keep_{{ $doc->id }}"
                               {{ in_array($doc->id, old('keep_documents', $carryForward->pluck('id')->all())) ? 'checked' : '' }}>
                        <label class="form-check-label text-white" for="keep_{{ $doc->id }}">
                            {{ \App\Models\OAG\Crime\AgReview::DOCUMENTS[$doc->type] ?? $doc->type }}: {{ $doc->original_name }}
                        </label>
                    </div>
                @endforeach
            </div>
        @endif

        <div class="row">
            <div class="col-md-6 mb-3">
                <label for="charge_files" class="text-white">
                    {{ $carryForward->isNotEmpty() ? 'Add draft charge(s)' : 'Draft charge(s)' }}
                    <span class="text-white-50">{{ $chargeRequired ? '(required for a prosecution)' : '(optional)' }}</span>
                </label>
                <input type="file" name="charge_files[]" id="charge_files" multiple
                       class="form-control @error('charge_files') is-invalid @enderror @error('charge_files.*') is-invalid @enderror" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png">
                @error('charge_files')
                    <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                @enderror
                @error('charge_files.*')
                    <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                @enderror
            </div>
            <div class="col-md-6 mb-3">
                <label for="brief_files" class="text-white">
                    {{ $carryForward->isNotEmpty() ? 'Add legal brief / supporting documents' : 'Legal brief / supporting documents' }}
                    <span class="text-white-50">(optional)</span>
                </label>
                <input type="file" name="brief_files[]" id="brief_files" multiple
                       class="form-control @error('brief_files.*') is-invalid @enderror" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png">
                @error('brief_files.*')
                    <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                @enderror
            </div>
            <div class="col-12 mb-3">
                <small class="text-white-50">You can select several files at once (PDF, Word or image, up to 20 MB each).</small>
            </div>
        </div>

        <div class="form-group mb-3">
            <label for="submitted_at" class="text-white">Date submitted</label>
            <input type="date" name="submitted_at" id="submitted_at"
                   class="form-control @error('submitted_at') is-invalid @enderror"
                   value="{{ old('submitted_at', now()->format('Y-m-d')) }}" required>
            @error('submitted_at')
                <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
            @enderror
        </div>

        <div class="row mt-4">
            <div class="col-md-6 mb-2">
                <a href="{{ route('crime.criminalCase.index') }}" class="btn btn-light btn-lg w-100 rounded-pill fw-bold">Cancel</a>
            </div>
            <div class="col-md-6">
                <button type="submit" class="btn btn-light btn-lg w-100 rounded-pill fw-bold">Submit to DPP</button>
            </div>
        </div>
    </form>
</div>
@endsection
