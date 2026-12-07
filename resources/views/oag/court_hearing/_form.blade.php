{{-- Shared by create and edit. $hearing is null when creating. --}}
@php
    use App\Models\OAG\Crime\CourtHearing;

    $hearing = $hearing ?? null;
    $value = fn ($field, $default = null) => old($field, $hearing->$field ?? $default);
    $day = fn ($field) => old($field, optional($hearing->$field ?? null)->format('Y-m-d'));
    $types = CourtHearing::TYPES;
    if ($hearing && !isset($types[$hearing->hearing_type])) {
        $types = [$hearing->hearing_type => $hearing->hearing_type] + $types;
    }
    $verdicts = ['guilty' => 'Guilty', 'not_guilty' => 'Not Guilty', 'dismissed' => 'Dismissed', 'withdrawn' => 'Withdrawn', 'other' => 'Other'];
@endphp

@if ($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="mb-3">
    <label for="case_id" class="form-label">Case</label>
    <select name="case_id" id="case_id" class="form-control" required>
        <option value="">Select Case</option>
        @foreach ($cases as $id => $case)
            <option value="{{ $id }}" @selected((string) $value('case_id', request('case_id')) === (string) $id)>{{ $case }}</option>
        @endforeach
    </select>
</div>

<div class="mb-3">
    <label for="hearing_type" class="form-label">Hearing Type</label>
    <select name="hearing_type" id="hearing_type" class="form-control" required>
        <option value="">Select Type</option>
        @foreach ($types as $key => $label)
            <option value="{{ $key }}" @selected($value('hearing_type', request('hearing_type')) === $key)>{{ $label }}</option>
        @endforeach
    </select>
</div>

<div class="mb-3">
    <label for="hearing_date" class="form-label">Hearing Date</label>
    <input type="date" name="hearing_date" id="hearing_date" class="form-control" value="{{ $day('hearing_date') }}" required>
</div>

<div class="mb-3">
    <label for="hearing_notes" class="form-label">Hearing Notes</label>
    <textarea name="hearing_notes" id="hearing_notes" rows="4" class="form-control">{{ $value('hearing_notes') }}</textarea>
</div>

<div class="mb-3">
    <label for="is_completed" class="form-label">Is Completed?</label>
    <select name="is_completed" id="is_completed" class="form-control">
        <option value="0">No</option>
        <option value="1" @selected($value('is_completed'))>Yes</option>
    </select>
</div>

<details class="mb-4" @if ($value('has_verdict') || $value('verdict') || $errors->any()) open @endif>
    <summary class="mb-3">Verdict and sentence (leave closed if none was given)</summary>

    <div class="mb-3">
        <label for="has_verdict" class="form-label">Has Verdict?</label>
        <select name="has_verdict" id="has_verdict" class="form-control">
            <option value="0">No</option>
            <option value="1" @selected($value('has_verdict'))>Yes</option>
        </select>
    </div>
    <div class="mb-3">
        <label for="verdict" class="form-label">Verdict</label>
        <select name="verdict" id="verdict" class="form-control">
            <option value="">Select Verdict</option>
            @foreach ($verdicts as $key => $label)
                <option value="{{ $key }}" @selected($value('verdict') === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="mb-3">
        <label for="verdict_details" class="form-label">Verdict Details</label>
        <textarea name="verdict_details" id="verdict_details" class="form-control">{{ $value('verdict_details') }}</textarea>
    </div>
    <div class="mb-3">
        <label for="verdict_date" class="form-label">Verdict Date</label>
        <input type="date" name="verdict_date" id="verdict_date" class="form-control" value="{{ $day('verdict_date') }}">
    </div>
    <div class="mb-3">
        <label for="sentencing_details" class="form-label">Sentencing Details</label>
        <textarea name="sentencing_details" id="sentencing_details" class="form-control">{{ $value('sentencing_details') }}</textarea>
    </div>
</details>

<button type="submit" class="btn btn-action">Save</button>
<a href="{{ route('crime.court-hearings.index') }}" class="btn btn-outline-secondary">Cancel</a>
