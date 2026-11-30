{{-- Shared by create/edit. Expects $courtCase, $assessment, $seniorLawyers. --}}
@php
    $hasGrounds = old('has_grounds', is_null($assessment->has_grounds) ? '' : ($assessment->has_grounds ? '1' : '0'));
    $grounds = old('grounds', $assessment->exists ? $assessment->grounds->pluck('ground')->all() : []);
    if (count($grounds) === 0) {
        $grounds = [''];
    }
@endphp

@if ($errors->any())
    <div class="alert alert-danger">
        <strong>Please fix the following:</strong>
        <ul class="mb-0 mt-1">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="card mb-4">
    <div class="card-header">Judgment under review</div>
    <div class="card-body">
        <dl class="row mb-0">
            <dt class="col-sm-4">Case</dt>
            <dd class="col-sm-8">{{ $courtCase->case->case_name ?? 'N/A' }} <span class="text-muted">({{ $courtCase->case->case_file_number ?? '' }})</span></dd>
            <dt class="col-sm-4">Court case number</dt>
            <dd class="col-sm-8">{{ $courtCase->high_court_case_number ?: ($courtCase->magistrate_court_case_number ?: 'N/A') }}</dd>
            <dt class="col-sm-4">Judgment delivered</dt>
            <dd class="col-sm-8">{{ optional($courtCase->judgment_delivered_date)->format('j M Y') ?? 'N/A' }}</dd>
            <dt class="col-sm-4">Verdict / outcome</dt>
            <dd class="col-sm-8 mb-0">{{ ucfirst((string) $courtCase->verdict) ?: 'N/A' }} &middot; {{ ucfirst((string) $courtCase->court_outcome) ?: 'N/A' }}</dd>
        </dl>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header">Lawyer's assessment</div>
    <div class="card-body">
        <p class="text-muted small">
            Study the judgment (and transcript, if available) with a senior lawyer and record whether there are grounds to appeal.
            The Head of Department reviews this, and the Attorney General gives final confirmation.
        </p>

        <div class="row g-3">
            <div class="col-md-6">
                <label for="judgment_reviewed_date" class="form-label">Date judgment studied</label>
                <input type="date" name="judgment_reviewed_date" id="judgment_reviewed_date" class="form-control"
                       value="{{ old('judgment_reviewed_date', optional($assessment->judgment_reviewed_date)->format('Y-m-d')) }}">
            </div>
            <div class="col-md-6">
                <label for="transcript_status" class="form-label">Court transcript</label>
                <select name="transcript_status" id="transcript_status" class="form-select">
                    <option value="">— Select —</option>
                    @foreach (\App\Models\OAG\Crime\AppealAssessment::TRANSCRIPT_STATUSES as $value => $label)
                        <option value="{{ $value }}" @selected(old('transcript_status', $assessment->transcript_status) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            @foreach (['judgment' => 'Judgment / ruling', 'transcript' => 'Court transcript'] as $doc => $docLabel)
                @php [$pathCol, $nameCol] = \App\Models\OAG\Crime\AppealAssessment::DOCUMENTS[$doc]; @endphp
                <div class="col-md-6">
                    <label for="{{ $doc }}_file" class="form-label">{{ $docLabel }} file <span class="text-muted fw-normal">(optional)</span></label>
                    <input type="file" name="{{ $doc }}_file" id="{{ $doc }}_file" accept=".pdf,.doc,.docx"
                           class="form-control @error($doc . '_file') is-invalid @enderror">
                    @error($doc . '_file')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                    <div class="form-text">
                        PDF or Word, up to 20 MB.
                        @if ($assessment->exists && $assessment->$pathCol)
                            Current: <a href="{{ route('crime.appeal-assessments.document', [$assessment->id, $doc]) }}">{{ $assessment->$nameCol }}</a> — uploading a new file replaces it.
                        @endif
                    </div>
                </div>
            @endforeach
            <div class="col-md-6">
                <label for="senior_lawyer_id" class="form-label">Senior lawyer consulted</label>
                <select name="senior_lawyer_id" id="senior_lawyer_id" class="form-select">
                    <option value="">— None —</option>
                    @foreach ($seniorLawyers as $lawyer)
                        <option value="{{ $lawyer->id }}" @selected((string) old('senior_lawyer_id', $assessment->senior_lawyer_id) === (string) $lawyer->id)>{{ $lawyer->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <fieldset class="mt-4">
            <legend class="form-label fs-6 fw-semibold">Are there grounds for appeal? <span class="text-danger">*</span></legend>
            <div class="form-check form-check-inline">
                <input class="form-check-input" type="radio" name="has_grounds" id="has_grounds_yes" value="1" @checked($hasGrounds === '1')>
                <label class="form-check-label" for="has_grounds_yes">Yes, there are grounds</label>
            </div>
            <div class="form-check form-check-inline">
                <input class="form-check-input" type="radio" name="has_grounds" id="has_grounds_no" value="0" @checked($hasGrounds === '0')>
                <label class="form-check-label" for="has_grounds_no">No grounds (case will close once the AG confirms)</label>
            </div>
        </fieldset>

        <div id="grounds-section" class="mt-4" @if ($hasGrounds !== '1') hidden @endif>
            <label class="form-label">Grounds of appeal <span class="text-danger">*</span></label>
            <p class="text-muted small mb-2">One entry per ground. These are what will be filed with the higher court.</p>
            <div id="grounds-list">
                @foreach ($grounds as $i => $ground)
                    <div class="input-group mb-2 ground-row">
                        <span class="input-group-text ground-number">{{ $i + 1 }}</span>
                        <textarea name="grounds[]" class="form-control" rows="2" placeholder="Describe the ground">{{ $ground }}</textarea>
                        <button type="button" class="btn btn-outline-danger remove-ground" title="Remove ground" aria-label="Remove ground"><i class="fas fa-times"></i></button>
                    </div>
                @endforeach
            </div>
            <button type="button" id="add-ground" class="btn btn-sm btn-outline-primary"><i class="fas fa-plus me-1"></i>Add another ground</button>
        </div>

        <div class="mt-4">
            <label for="assessment_notes" class="form-label">Notes</label>
            <textarea name="assessment_notes" id="assessment_notes" class="form-control" rows="3"
                      placeholder="Reasoning, or why there are no grounds">{{ old('assessment_notes', $assessment->assessment_notes) }}</textarea>
        </div>
    </div>
</div>

@push('scripts')
<script>
(function () {
    const section = document.getElementById('grounds-section');
    const list = document.getElementById('grounds-list');

    document.querySelectorAll('input[name="has_grounds"]').forEach(function (radio) {
        radio.addEventListener('change', function () {
            section.hidden = this.value !== '1';
        });
    });

    function renumber() {
        list.querySelectorAll('.ground-row').forEach(function (row, i) {
            row.querySelector('.ground-number').textContent = i + 1;
        });
    }

    document.getElementById('add-ground').addEventListener('click', function () {
        const row = list.querySelector('.ground-row').cloneNode(true);
        row.querySelector('textarea').value = '';
        list.appendChild(row);
        renumber();
        row.querySelector('textarea').focus();
    });

    list.addEventListener('click', function (e) {
        const btn = e.target.closest('.remove-ground');
        if (!btn) return;
        const rows = list.querySelectorAll('.ground-row');
        if (rows.length === 1) {
            rows[0].querySelector('textarea').value = '';
            return;
        }
        btn.closest('.ground-row').remove();
        renumber();
    });
})();
</script>
@endpush
