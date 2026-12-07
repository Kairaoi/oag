@extends('layouts.app')

@php
    use App\Models\OAG\Crime\AgReview;
    $chargeRequired = $caseReview->recommendation === 'prosecute';
    // No charge when the file is being closed or investigated further.
    $hasCharge = ! in_array($caseReview->recommendation, ['closure', 'further_investigation'], true);
    [$briefLabel, $briefHint] = match ($caseReview->recommendation) {
        'further_investigation' => ['What should the Police do?', 'What is missing and what the Police should get, for example: a statement from a named witness, a medical report, photos of the scene'],
        'closure' => ['Why should the file be closed?', 'The facts, the evidence, and why the case should not go to court'],
        'magistrates_police' => ['Brief for the DPP and AG', "Facts, evidence, the charge you propose, and why it can be tried in the Magistrate's Court"],
        default => ['Brief for the DPP and AG', 'Facts, evidence and the charge you propose'],
    };
    $isResubmission = $carryForward->isNotEmpty();
    $hadFileErrors = $errors->has('charge_files') || $errors->has('charge_files.*') || $errors->has('brief_files.*');
@endphp

@push('styles')
<style>
    .submit-page { max-width: 960px; }
    .submit-card { border: 1px solid #e3e7ef; border-radius: 12px; box-shadow: 0 1px 3px rgba(16, 24, 40, .06); }
    .submit-card .card-header { background: #fff; border-bottom: 1px solid #eef1f6; padding: 1rem 1.25rem; }
    .submit-card .step-no { display: inline-flex; align-items: center; justify-content: center; width: 1.6rem; height: 1.6rem;
        border-radius: 50%; background: #0b2a5b; color: #fff; font-size: .8rem; font-weight: 600; margin-right: .5rem; }
    .submit-card .form-label { font-weight: 600; color: #1f2937; }
    .submit-card .hint { font-size: .82rem; color: #6b7280; }
    .drop-zone { border: 2px dashed #cbd3e1; border-radius: 10px; padding: 1.25rem; text-align: center; background: #f8fafc;
        cursor: pointer; transition: border-color .15s, background .15s; }
    .drop-zone:hover, .drop-zone.is-dragover { border-color: #0b2a5b; background: #eef3fb; }
    .drop-zone.is-invalid { border-color: #dc3545; background: #fff5f5; }
    .drop-zone .fa-cloud-upload-alt { font-size: 1.6rem; color: #0b2a5b; }
    .drop-zone input[type=file] { position: absolute; width: 1px; height: 1px; opacity: 0; }
    .file-list { list-style: none; padding: 0; margin: .75rem 0 0; text-align: left; }
    .file-list li { display: flex; align-items: center; gap: .5rem; padding: .4rem .6rem; border-radius: 6px; background: #fff;
        border: 1px solid #e5e7eb; margin-bottom: .35rem; font-size: .88rem; }
    .file-list li.bad { border-color: #f5c2c7; background: #fff5f5; color: #b02a37; }
    .file-list .size { margin-left: auto; color: #6b7280; font-size: .8rem; white-space: nowrap; }
    .field-error { color: #b02a37; font-size: .85rem; margin-top: .4rem; }
</style>
@endpush

@section('content')
<div class="container submit-page my-4">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div>
            <h1 class="h3 mb-1">Submit file to the DPP</h1>
            <div class="text-muted">{{ $case->case_name }}@if ($case->case_file_number) · {{ $case->case_file_number }}@endif</div>
        </div>
        @if ($isResubmission)
            <span class="badge bg-warning text-dark fs-6">Resubmission</span>
        @endif
    </div>

    {{-- What this step does, and what the Case Review decided. --}}
    <div class="alert alert-light border d-flex gap-3 align-items-start">
        <i class="fas fa-info-circle text-primary mt-1"></i>
        <div>
            <div>The DPP reviews your brief{{ $hasCharge ? ' and charge' : '' }}, may return it to you for changes, and forwards it to the AG once it is final.</div>
            <div class="small text-muted mt-1">
                Case Review: <strong>{{ \App\Models\OAG\Crime\CaseReview::findingLabel($caseReview->evidence_status) }}</strong>,
                recommending <strong>{{ AgReview::RECOMMENDATIONS[$caseReview->recommendation] ?? $caseReview->recommendation }}</strong>.
                @if ($caseReview->reasonSummary()) Reason: <strong>{{ $caseReview->reasonSummary() }}</strong>. @endif
                To change these, <a href="{{ route('crime.CaseReview.edit', $caseReview->id) }}">edit the Case Review</a> first.
            </div>
        </div>
    </div>

    @if ($previous && $previous->stage() === AgReview::STATUS_RETURNED)
        <div class="alert alert-warning">
            <strong><i class="fas fa-undo me-1"></i> Returned for revision</strong> on {{ optional($previous->dpp_decided_at)->format('d M Y') }}.
            @if ($previous->ag_comments)
                <div class="mt-2"><strong>AG:</strong> <span style="white-space: pre-line">{{ $previous->ag_comments }}</span></div>
            @endif
            @if ($previous->dpp_comments)
                <div class="mt-2"><strong>DPP:</strong> <span style="white-space: pre-line">{{ $previous->dpp_comments }}</span></div>
            @endif
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger">
            <strong><i class="fas fa-exclamation-triangle me-1"></i> The file was not submitted.</strong>
            <ul class="mb-0 mt-2">
                @foreach ($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
            @if ($hadFileErrors)
                <div class="small mt-2">Your browser clears attached files after an error, so please attach them again.</div>
            @endif
        </div>
    @endif

    <form action="{{ route('crime.ag-reviews.store') }}" method="POST" enctype="multipart/form-data" id="submit-dpp-form">
        @csrf
        <input type="hidden" name="case_id" value="{{ $case->id }}">

        {{-- 1. Brief --}}
        <div class="card submit-card mb-3">
            <div class="card-header"><span class="step-no">1</span><strong>Your brief</strong></div>
            <div class="card-body">
                <label for="submission_notes" class="form-label">{{ $briefLabel }}</label>
                <textarea name="submission_notes" id="submission_notes" rows="6" required
                          class="form-control @error('submission_notes') is-invalid @enderror"
                          placeholder="{{ $briefHint }}">{{ old('submission_notes') }}</textarea>
                @error('submission_notes')
                    <div class="field-error">{{ $message }}</div>
                @enderror
            </div>
        </div>

        {{-- 2. Documents --}}
        <div class="card submit-card mb-3">
            <div class="card-header"><span class="step-no">2</span><strong>Documents</strong>
                <span class="hint ms-2">PDF, Word or image, up to 20 MB each. You can pick several at once.</span>
            </div>
            <div class="card-body">
                @if ($isResubmission)
                    <div class="mb-4">
                        <div class="form-label mb-2">Documents from your previous submission <span class="hint fw-normal">(untick any that no longer apply)</span></div>
                        @foreach ($carryForward as $doc)
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="keep_documents[]" value="{{ $doc->id }}" id="keep_{{ $doc->id }}"
                                       {{ in_array($doc->id, old('keep_documents', $carryForward->when(! $hasCharge, fn ($docs) => $docs->where('type', '!=', 'charge'))->pluck('id')->all())) ? 'checked' : '' }}>
                                <label class="form-check-label" for="keep_{{ $doc->id }}">
                                    <span class="badge bg-light text-dark border me-1">{{ AgReview::DOCUMENTS[$doc->type] ?? $doc->type }}</span>
                                    {{ $doc->original_name }}
                                </label>
                            </div>
                        @endforeach
                    </div>
                @endif

                <div class="row g-3">
                    @foreach ([
                        ['name' => 'charge_files', 'label' => $isResubmission ? 'Add draft charge(s)' : 'Draft charge(s)',
                         'note' => $chargeRequired ? 'Required for a prosecution' : 'Optional', 'required' => $chargeRequired],
                        ['name' => 'brief_files', 'label' => $isResubmission ? 'Add legal brief / supporting documents' : 'Legal brief / supporting documents',
                         'note' => 'Optional', 'required' => false],
                    ] as $field)
                        @continue($field['name'] === 'charge_files' && ! $hasCharge)
                        @php $hasError = $errors->has($field['name']) || $errors->has($field['name'].'.*'); @endphp
                        <div class="col-md-6">
                            <div class="form-label">
                                {{ $field['label'] }}
                                <span class="badge {{ $field['required'] ? 'bg-danger' : 'bg-light text-muted border' }} ms-1 fw-normal">{{ $field['note'] }}</span>
                            </div>
                            <label class="drop-zone d-block position-relative {{ $hasError ? 'is-invalid' : '' }}" for="{{ $field['name'] }}">
                                <i class="fas fa-cloud-upload-alt d-block mb-2"></i>
                                <span class="fw-semibold">Choose files</span> <span class="text-muted">or drag them here</span>
                                <input type="file" name="{{ $field['name'] }}[]" id="{{ $field['name'] }}" multiple
                                       accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" data-file-list="{{ $field['name'] }}_list">
                                <ul class="file-list" id="{{ $field['name'] }}_list"></ul>
                            </label>
                            @foreach ($errors->get($field['name']) as $message)
                                <div class="field-error">{{ $message }}</div>
                            @endforeach
                            @foreach ($errors->get($field['name'].'.*') as $messages)
                                @foreach ((array) $messages as $message)
                                    <div class="field-error">{{ $message }}</div>
                                @endforeach
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- 3. Date and submit --}}
        <div class="card submit-card mb-4">
            <div class="card-header"><span class="step-no">3</span><strong>Submit</strong></div>
            <div class="card-body">
                <div class="row g-3 align-items-end">
                    <div class="col-md-4">
                        <label for="submitted_at" class="form-label">Date submitted</label>
                        <input type="date" name="submitted_at" id="submitted_at"
                               class="form-control @error('submitted_at') is-invalid @enderror"
                               value="{{ old('submitted_at', now('Pacific/Tarawa')->format('Y-m-d')) }}" required>
                        @error('submitted_at')
                            <div class="field-error">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-8 d-flex gap-2 justify-content-md-end">
                        <a href="{{ route('crime.criminalCase.index') }}" class="btn btn-outline-secondary px-4">Cancel</a>
                        <button type="submit" class="btn btn-primary px-4" id="submit-dpp-btn">
                            <i class="fas fa-paper-plane me-1"></i> Submit to DPP
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var allowed = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'];
    var maxBytes = 20 * 1024 * 1024;

    function size(bytes) {
        return bytes >= 1048576 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(bytes / 1024)) + ' KB';
    }
    function problem(file) {
        var ext = (file.name.split('.').pop() || '').toLowerCase();
        if (file.name.indexOf('~$') === 0) return 'Word temporary file — pick the real document';
        if (allowed.indexOf(ext) === -1) return 'Not a PDF, Word or image file';
        if (file.size > maxBytes) return 'Larger than 20 MB';
        if (file.size === 0) return 'Empty file';
        return null;
    }
    function render(input) {
        var list = document.getElementById(input.dataset.fileList);
        var zone = input.closest('.drop-zone');
        list.innerHTML = '';
        var bad = false;
        Array.prototype.forEach.call(input.files, function (file) {
            var issue = problem(file);
            bad = bad || !!issue;
            var li = document.createElement('li');
            if (issue) li.className = 'bad';
            var icon = document.createElement('i');
            icon.className = 'fas ' + (issue ? 'fa-exclamation-circle' : 'fa-file-alt text-primary');
            var name = document.createElement('span');
            name.textContent = file.name + (issue ? ' — ' + issue : '');
            var sz = document.createElement('span');
            sz.className = 'size';
            sz.textContent = size(file.size);
            li.append(icon, name, sz);
            list.appendChild(li);
        });
        zone.classList.toggle('is-invalid', bad);
        input.dataset.bad = bad ? '1' : '';
    }

    document.querySelectorAll('#submit-dpp-form input[type=file]').forEach(function (input) {
        var zone = input.closest('.drop-zone');
        input.addEventListener('change', function () { render(input); });
        ['dragenter', 'dragover'].forEach(function (ev) {
            zone.addEventListener(ev, function (e) { e.preventDefault(); zone.classList.add('is-dragover'); });
        });
        ['dragleave', 'drop'].forEach(function (ev) {
            zone.addEventListener(ev, function (e) { e.preventDefault(); zone.classList.remove('is-dragover'); });
        });
        zone.addEventListener('drop', function (e) {
            if (e.dataTransfer && e.dataTransfer.files.length) {
                input.files = e.dataTransfer.files;
                render(input);
            }
        });
    });

    document.getElementById('submit-dpp-form').addEventListener('submit', function (e) {
        var bad = document.querySelector('#submit-dpp-form input[type=file][data-bad="1"]');
        if (bad) {
            e.preventDefault();
            bad.closest('.drop-zone').scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }
        var btn = document.getElementById('submit-dpp-btn');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Submitting…';
    });
})();
</script>
@endpush
