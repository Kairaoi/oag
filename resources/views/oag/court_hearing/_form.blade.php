{{-- The add and edit pages. $hearing is null when adding. What happened at a
     hearing is recorded on its own page, and a judgment on the court case. --}}
@php
    use App\Models\OAG\Crime\CourtHearing;

    $hearing = $hearing ?? null;
    $value = fn ($field, $default = null) => old($field, $hearing->$field ?? $default);
    $day = fn ($field) => old($field, optional($hearing->$field ?? null)->format('Y-m-d'));
    $types = CourtHearing::TYPES;
    if ($hearing && !isset($types[$hearing->hearing_type])) {
        $types = [$hearing->hearing_type => $hearing->hearing_type] + $types;
    }
    $verdicts = ['guilty' => 'Guilty', 'not_guilty' => 'Not guilty', 'dismissed' => 'Dismissed', 'withdrawn' => 'Withdrawn', 'other' => 'Other'];
    $caseId = (string) $value('case_id', request('case_id'));
    $back = $hearing ? route('crime.court-hearings.show', $hearing->id)
        : ($cases->has($caseId) ? route('crime.criminalCase.show', $caseId) : route('crime.court-hearings.index'));
@endphp

@push('styles')
<style>
    .hf-page { max-width: 760px; }
    .hf-form { background: #fff; border: 1px solid #e3e7ef; border-radius: 12px; }
    .hf-form .sec { padding: 1.1rem 1.5rem; border-top: 1px solid #eef1f6; }
    .hf-form .sec:first-of-type { border-top: 0; }
    .hf-form .sec-title { font-weight: 600; color: #0a2463; margin-bottom: .75rem; }
    .hf-form .form-label { font-weight: 500; }
</style>
@endpush

@if ($errors->any())
    <div class="alert alert-danger">
        <strong>The hearing was not saved.</strong>
        <ul class="mb-0 mt-1">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif

<form action="{{ $hearing ? route('crime.court-hearings.update', $hearing->id) : route('crime.court-hearings.store') }}" method="POST" class="hf-form mb-4">
    @csrf
    @if ($hearing) @method('PUT') @endif

    <div class="sec">
        <div class="row g-3">
            <div class="col-12">
                <label for="case_id" class="form-label">Case</label>
                <select name="case_id" id="case_id" class="form-select @error('case_id') is-invalid @enderror" required>
                    <option value="">Choose a case</option>
                    @foreach ($cases as $id => $label)
                        <option value="{{ $id }}" @selected($caseId === (string) $id)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-7">
                <label for="hearing_type" class="form-label">Type of hearing</label>
                <select name="hearing_type" id="hearing_type" class="form-select @error('hearing_type') is-invalid @enderror" required>
                    <option value="">Choose a type</option>
                    @foreach ($types as $key => $label)
                        <option value="{{ $key }}" @selected($value('hearing_type', request('hearing_type')) === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-5">
                <label for="hearing_date" class="form-label">Date</label>
                <input type="date" name="hearing_date" id="hearing_date" class="form-control @error('hearing_date') is-invalid @enderror" value="{{ $day('hearing_date') }}" required>
            </div>
            <div class="col-12">
                <label for="hearing_notes" class="form-label">Notes <span class="text-muted fw-normal">(optional)</span></label>
                <textarea name="hearing_notes" id="hearing_notes" rows="{{ $hearing?->is_completed ? 7 : 3 }}" class="form-control @error('hearing_notes') is-invalid @enderror"
                          placeholder="For example: Betio High Court, 9 am. Bring the witness list.">{{ $value('hearing_notes') }}</textarea>
                @unless ($hearing?->is_completed)
                    <div class="form-text">If the hearing has already taken place, save it first. You can then record what happened.</div>
                @endunless
            </div>
            @if ($hearing?->is_completed)
                <div class="col-12">
                    <input type="hidden" name="is_completed" value="0">
                    <div class="form-check">
                        <input type="checkbox" name="is_completed" id="is_completed" value="1" class="form-check-input" @checked($value('is_completed'))>
                        <label for="is_completed" class="form-check-label">This hearing is completed</label>
                    </div>
                    <div class="form-text">Untick it only if it was marked as completed by mistake.</div>
                </div>
            @endif
        </div>
    </div>

    {{-- Only for hearings that already hold a verdict from before. --}}
    @if ($hearing?->holdsVerdict())
        <div class="sec">
            <div class="sec-title">Verdict and sentence</div>
            <p class="small text-muted">Recorded on this hearing earlier. The case follows the judgment on the court case, not this one.</p>
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="verdict" class="form-label">Verdict</label>
                    <select name="verdict" id="verdict" class="form-select">
                        <option value="">None</option>
                        @foreach ($verdicts as $key => $label)
                            <option value="{{ $key }}" @selected($value('verdict') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label for="verdict_date" class="form-label">Verdict date</label>
                    <input type="date" name="verdict_date" id="verdict_date" class="form-control" value="{{ $day('verdict_date') }}">
                </div>
                <div class="col-12">
                    <label for="verdict_details" class="form-label">Verdict details</label>
                    <textarea name="verdict_details" id="verdict_details" rows="2" class="form-control">{{ $value('verdict_details') }}</textarea>
                </div>
                <div class="col-12">
                    <label for="sentencing_details" class="form-label">Sentence</label>
                    <textarea name="sentencing_details" id="sentencing_details" rows="2" class="form-control">{{ $value('sentencing_details') }}</textarea>
                </div>
            </div>
        </div>
    @endif

    <div class="sec d-flex justify-content-end gap-2">
        <a href="{{ $back }}" class="btn btn-outline-secondary">Cancel</a>
        <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i> {{ $hearing ? 'Save changes' : 'Save hearing' }}</button>
    </div>
</form>
