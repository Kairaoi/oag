@extends('layouts.app')

@section('content')
@include('partials.crime-page-theme')
<div class="container mt-5">
    <!-- Breadcrumbs -->
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('crime.CaseReview.index') }}">Case Reviews</a></li>
            <li class="breadcrumb-item active" aria-current="page">Edit Case Review</li>
        </ol>
    </nav>
    
    <h1 class="page-heading mb-4">Edit Case Review</h1>

    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('crime.CaseReview.update', $caseReview->id) }}" method="POST" class="p-4 shadow-lg rounded page-card">
        @csrf
        @method('PUT')

        <!-- Case Selection -->
        <div class="form-group">
            <label for="case_id">Case</label>
            <select class="form-control @error('case_id') is-invalid @enderror" id="case_id" name="case_id" required>
                <option value="">Select a case</option>
                <option value="{{ $case->id }}" {{ old('case_id', $caseReview->case_id) == $case->id ? 'selected' : '' }}>
                    {{ $case->case_name }}
                </option>
            </select>
            @error('case_id')
                <span class="invalid-feedback" role="alert">
                    <strong>{{ $message }}</strong>
                </span>
            @enderror
        </div>

        <!-- Action Type Selection -->
        <div class="form-group">
            <label for="action_type">Action Type</label>
            <select class="form-control" id="action_type" name="action_type" required>
                <option value="review" {{ old('action_type', $caseReview->action_type) == 'review' ? 'selected' : '' }}>Review Case</option>
                <option value="reallocate" {{ old('action_type', $caseReview->action_type) == 'reallocate' ? 'selected' : '' }}>Reallocate Case</option>
                <option value="update_court_info" {{ old('action_type', $caseReview->action_type) == 'update_court_info' ? 'selected' : '' }}>Update Court Information</option>
            </select>
        </div>

        <!-- Evidence Status -->
        <div class="form-group">
            <label for="evidence_status">Evidence Status</label>
            <select class="form-control @error('evidence_status') is-invalid @enderror" id="evidence_status" name="evidence_status" required>
                <option value="pending_review" {{ old('evidence_status', $caseReview->evidence_status) == 'pending_review' ? 'selected' : '' }}>Pending Review</option>
                <option value="sufficient_evidence" {{ old('evidence_status', $caseReview->evidence_status) == 'sufficient_evidence' ? 'selected' : '' }}>Sufficient Evidence</option>
                <option value="insufficient_evidence" {{ old('evidence_status', $caseReview->evidence_status) == 'insufficient_evidence' ? 'selected' : '' }}>Insufficient Evidence &mdash; Recommend Closure</option>
                <option value="triable_magistrates_court" {{ old('evidence_status', $caseReview->evidence_status) == 'triable_magistrates_court' ? 'selected' : '' }}>Triable in Magistrate's Court</option>
            </select>
            @error('evidence_status')
                <span class="invalid-feedback" role="alert">
                    <strong>{{ $message }}</strong>
                </span>
            @enderror
        </div>

        <!-- Conditionally displayed fields based on action type -->
        <div id="reallocation_container" style="display: none;">
            <div class="form-group">
                <label for="new_lawyer_id">Reallocate To</label>
                <select class="form-control" id="new_lawyer_id" name="new_lawyer_id">
                    <option value="">Select new lawyer</option>
                    @foreach($councils as $id => $name)
                        <option value="{{ $id }}" {{ old('new_lawyer_id', $caseReview->new_lawyer_id) == $id ? 'selected' : '' }}>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            
            <div class="form-group">
                <label for="reallocation_reason">Reason for Reallocation</label>
                <textarea class="form-control" id="reallocation_reason" name="reallocation_reason" rows="2">{{ old('reallocation_reason', $caseReview->reallocation_reason) }}</textarea>
            </div>
        </div>

        <!-- Court Info -->
        <div class="form-group" id="court_info_container" style="display: none;">
            <label for="court_case_number">Court Case Number</label>
            <input type="text" class="form-control" id="court_case_number" name="court_case_number" value="{{ old('court_case_number', $caseReview->court_case_number) }}">
        </div>

        <!-- Reason for Closure / Return (moved below Evidence Status) -->
        <div class="form-group" id="reason_for_closure_container" style="display: none;">
            <label for="reason_for_closure_id" id="reason_for_closure_label">Reason for Closure</label>
            <select class="form-control @error('reason_for_closure_id') is-invalid @enderror" id="reason_for_closure_id" name="reason_for_closure_id">
                <option value="">Select a reason</option>
                @foreach($reasonsForClosure as $id => $reason)
                    <option value="{{ $id }}" {{ old('reason_for_closure_id', $caseReview->case->reason_for_closure_id) == $id ? 'selected' : '' }}>{{ $reason }}</option>
                @endforeach
            </select>
            @error('reason_for_closure_id')
                <span class="invalid-feedback" role="alert">
                    <strong>{{ $message }}</strong>
                </span>
            @enderror
        </div>

        <!-- Closure Decision (insufficient evidence only) -->
        <div class="form-group" id="closure_decision_container" style="display: none;">
            <label for="closure_decision">Closure Decision</label>
            <select class="form-control @error('closure_decision') is-invalid @enderror" id="closure_decision" name="closure_decision">
                <option value="">Select a decision</option>
                <option value="nfa" {{ old('closure_decision', $caseReview->closure_decision) == 'nfa' ? 'selected' : '' }}>No Further Action (NFA)</option>
                <option value="nolle_prosequi" {{ old('closure_decision', $caseReview->closure_decision) == 'nolle_prosequi' ? 'selected' : '' }}>Nolle Prosequi</option>
            </select>
            @error('closure_decision')
                <span class="invalid-feedback" role="alert">
                    <strong>{{ $message }}</strong>
                </span>
            @enderror
        </div>

        <!-- Review Notes -->
        <div class="form-group">
            <label for="review_notes">Review Notes</label>
            <textarea class="form-control @error('review_notes') is-invalid @enderror" id="review_notes" name="review_notes" rows="3" required>{{ old('review_notes', $caseReview->review_notes) }}</textarea>
            @error('review_notes')
                <span class="invalid-feedback" role="alert">
                    <strong>{{ $message }}</strong>
                </span>
            @enderror
        </div>

        <!-- Dynamic Offences Group -->
        <div id="offenceGroupsSection" style="display: none;">
            <label>Offences Charged</label>
            <div id="offenceGroupsContainer">
                @forelse($case->offences as $i => $offence)
                    <div class="offence-group row mb-3">
                        <div class="form-group col-md-4">
                            <input type="text" class="form-control" name="offences[{{ $i }}][offence_name]" value="{{ $offence->offence_name }}" placeholder="Offence">
                        </div>

                        <div class="form-group col-md-4">
                            <select class="form-control" name="offences[{{ $i }}][category_id]">
                                <option value="">Select a category</option>
                                @foreach($categories as $id => $name)
                                    <option value="{{ $id }}" {{ $id == $offence->pivot->category_id ? 'selected' : '' }}>{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="form-group col-md-3 d-flex align-items-center">
                            <div class="form-check">
                                <input type="checkbox" class="form-check-input" id="dv_{{ $i }}" name="offences[{{ $i }}][domestic_violence]" value="1" {{ $offence->pivot->is_domestic_violence ? 'checked' : '' }}>
                                <label class="form-check-label" for="dv_{{ $i }}">Domestic Violence</label>
                            </div>
                        </div>

                        <div class="form-group col-md-1 d-flex align-items-end">
                            <button type="button" class="btn btn-danger btn-sm remove-offence-group">&times;</button>
                        </div>

                        <div class="form-group col-md-6">
                            <label class="small mb-1">Statute/Section Reference</label>
                            <input type="text" class="form-control" name="offences[{{ $i }}][statute_reference]" value="{{ $offence->pivot->statute_reference }}" placeholder="e.g. section 135 (1) of the Penal Code, Cap 67">
                        </div>

                        <div class="form-group col-md-6">
                            <label class="small mb-1">Particular of Offence</label>
                            <textarea class="form-control" name="offences[{{ $i }}][particulars]" rows="2" placeholder="Who, when, where, how — the factual narrative for this count">{{ $offence->pivot->particulars }}</textarea>
                        </div>
                    </div>
                @empty
                    <div class="offence-group row mb-3">
                        <div class="form-group col-md-4">
                            <input type="text" class="form-control" name="offences[0][offence_name]" placeholder="Offence">
                        </div>

                        <div class="form-group col-md-4">
                            <select class="form-control" name="offences[0][category_id]">
                                <option value="">Select a category</option>
                                @foreach($categories as $id => $name)
                                    <option value="{{ $id }}">{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="form-group col-md-3 d-flex align-items-center">
                            <div class="form-check">
                                <input type="checkbox" class="form-check-input" id="dv_0" name="offences[0][domestic_violence]" value="1">
                                <label class="form-check-label" for="dv_0">Domestic Violence</label>
                            </div>
                        </div>

                        <div class="form-group col-md-1 d-flex align-items-end">
                            <button type="button" class="btn btn-danger btn-sm remove-offence-group">&times;</button>
                        </div>

                        <div class="form-group col-md-6">
                            <label class="small mb-1">Statute/Section Reference</label>
                            <input type="text" class="form-control" name="offences[0][statute_reference]" placeholder="e.g. section 135 (1) of the Penal Code, Cap 67">
                        </div>

                        <div class="form-group col-md-6">
                            <label class="small mb-1">Particular of Offence</label>
                            <textarea class="form-control" name="offences[0][particulars]" rows="2" placeholder="Who, when, where, how — the factual narrative for this count"></textarea>
                        </div>
                    </div>
                @endforelse
            </div>

            <div class="text-right mb-4">
                <button type="button" class="btn btn-light btn-sm" id="addOffenceGroup">+ Add Offence</button>
            </div>
        </div>

        <!-- Review Date -->
        <div class="form-group">
            <label for="review_date">Review Date</label>
            <input type="datetime-local" class="form-control @error('review_date') is-invalid @enderror" id="review_date" name="review_date" value="{{ old('review_date', $caseReview->review_date ? date('Y-m-d\TH:i', strtotime($caseReview->review_date)) : '') }}" required>
            @error('review_date')
                <span class="invalid-feedback" role="alert">
                    <strong>{{ $message }}</strong>
                </span>
            @enderror
        </div>

        <!-- Hidden Fields for Updated By -->
        <input type="hidden" name="updated_by" value="{{ auth()->id() }}">

        <!-- Submit Button -->
        <button type="submit" class="btn btn-primary btn-block">Update Review</button>
    </form>
</div>

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const actionTypeSelect = document.getElementById('action_type');
        const reallocationContainer = document.getElementById('reallocation_container');
        const courtInfoContainer = document.getElementById('court_info_container');
        const reasonForClosureContainer = document.getElementById('reason_for_closure_container');
        const reasonForClosureLabel = document.getElementById('reason_for_closure_label');
        const closureDecisionContainer = document.getElementById('closure_decision_container');
        const evidenceStatusSelect = document.getElementById('evidence_status');
        const offenceSection = document.getElementById('offenceGroupsSection');

        // Function to toggle display of fields based on selected action and evidence status
        function toggleActionFields() {
            const action = actionTypeSelect.value;
            const evidenceStatus = evidenceStatusSelect.value;

            // Toggle Reallocation Fields
            if (action === 'reallocate') {
                reallocationContainer.style.display = 'block';
            } else {
                reallocationContainer.style.display = 'none';
            }

            // Toggle Court Info Fields
            if (action === 'update_court_info') {
                courtInfoContainer.style.display = 'block';
            } else {
                courtInfoContainer.style.display = 'none';
            }

            // Toggle Reason for Closure Fields based on Evidence Status
            if (evidenceStatus === 'insufficient_evidence') {
                reasonForClosureContainer.style.display = 'block';
                reasonForClosureLabel.innerText = 'Reason for Closure';
            } else {
                reasonForClosureContainer.style.display = 'none';
            }

            // Closure Decision only applies to an actual closure recommendation
            // (insufficient evidence) — finalized once the AG approves it and
            // Registry records the closure.
            closureDecisionContainer.style.display = evidenceStatus === 'insufficient_evidence' ? 'block' : 'none';

            // Toggle Offences Fields based on Evidence Status
            offenceSection.style.display = evidenceStatus === 'sufficient_evidence' ? 'block' : 'none';
        }

        // Initial call to function to set field visibility on page load
        toggleActionFields();

        // Event listeners for dynamic field display
        actionTypeSelect.addEventListener('change', toggleActionFields);
        evidenceStatusSelect.addEventListener('change', toggleActionFields);

        // Dynamic offence groups logic. Each row is keyed by an
        // ever-incrementing index (never reused, even after a row is
        // removed) so offence_name/category_id/domestic_violence stay
        // correlated per row once submitted — an unchecked checkbox simply
        // omits itself from the request instead of shifting later rows out
        // of alignment the way a flat offence_id[]/category_id[] pair would.
        const offenceContainer = document.getElementById('offenceGroupsContainer');
        let nextOffenceRowIndex = {{ max($case->offences->count(), 1) }};

        document.getElementById('addOffenceGroup').addEventListener('click', function () {
            const original = offenceContainer.querySelector('.offence-group');
            const clone = original.cloneNode(true);
            const index = nextOffenceRowIndex++;

            clone.querySelectorAll('select, input[type="text"], textarea').forEach(el => el.value = '');
            clone.querySelectorAll('input[type="checkbox"]').forEach(el => el.checked = false);

            clone.querySelectorAll('[name]').forEach(el => {
                el.name = el.name.replace(/offences\[\d+\]/, `offences[${index}]`);
            });
            clone.querySelectorAll('[id]').forEach(el => {
                el.id = el.id.replace(/_\d+$/, `_${index}`);
            });
            clone.querySelectorAll('label[for]').forEach(el => {
                el.htmlFor = el.htmlFor.replace(/_\d+$/, `_${index}`);
            });

            offenceContainer.appendChild(clone);
        });

        offenceContainer.addEventListener('click', function (e) {
            if (e.target.classList.contains('remove-offence-group')) {
                const groups = offenceContainer.querySelectorAll('.offence-group');
                if (groups.length > 1) {
                    e.target.closest('.offence-group').remove();
                }
            }
        });
    });
</script>
@endpush

@endsection