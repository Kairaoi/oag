{{-- One count (offence) on the Case Review. $i is the row key ("__N__" in the
     template "Add another count" copies); $row holds values sent back after
     a failed save. Field names match CaseReviewStoreRequest. --}}
@php
    $err = fn ($field) => $errors->first("offences.$i.$field");
    $val = fn ($field) => $row[$field] ?? '';
@endphp
<div class="cr-count">
    <div class="cr-count-head">
        <span class="num">1</span>
        <span class="title">Count <span class="count-no">1</span></span>
        <button type="button" class="btn btn-link btn-sm text-danger ms-auto p-0 remove-count"><i class="fas fa-times me-1"></i>Remove</button>
    </div>
    <div class="row g-3">
        <div class="col-md-5">
            <label class="form-label" for="off_{{ $i }}_name">Offence</label>
            <input type="text" id="off_{{ $i }}_name" name="offences[{{ $i }}][offence_name]" maxlength="255"
                   class="form-control {{ $err('offence_name') ? 'is-invalid' : '' }}" value="{{ $val('offence_name') }}" placeholder="e.g. Sexual intercourse with a girl under 15">
            @if ($err('offence_name'))<div class="invalid-feedback">{{ $err('offence_name') }}</div>@endif
        </div>
        <div class="col-md-4">
            <label class="form-label" for="off_{{ $i }}_category">Category</label>
            <select id="off_{{ $i }}_category" name="offences[{{ $i }}][category_id]" class="form-select {{ $err('category_id') ? 'is-invalid' : '' }}">
                <option value="">Choose…</option>
                @foreach ($categories as $id => $category)
                    <option value="{{ $id }}" @selected((string) $val('category_id') === (string) $id)>{{ $category }}</option>
                @endforeach
            </select>
            @if ($err('category_id'))<div class="invalid-feedback">{{ $err('category_id') }}</div>@endif
        </div>
        <div class="col-md-3 d-flex align-items-end">
            <div class="form-check mb-2">
                <input type="checkbox" class="form-check-input" id="off_{{ $i }}_dv" name="offences[{{ $i }}][domestic_violence]" value="1" @checked($val('domestic_violence'))>
                <label class="form-check-label" for="off_{{ $i }}_dv">Domestic violence</label>
            </div>
        </div>
        <div class="col-md-5">
            <label class="form-label" for="off_{{ $i }}_statute">Statement of offence: contrary to</label>
            <input type="text" id="off_{{ $i }}_statute" name="offences[{{ $i }}][statute_reference]" maxlength="255"
                   class="form-control" value="{{ $val('statute_reference') }}" placeholder="e.g. section 135 (1) of the Penal Code, Cap 67">
        </div>
        <div class="col-md-7">
            <label class="form-label" for="off_{{ $i }}_particulars">Particulars of offence</label>
            <textarea id="off_{{ $i }}_particulars" name="offences[{{ $i }}][particulars]" rows="2" class="form-control"
                      placeholder="Who, when, where and how, as it will read on the charge">{{ $val('particulars') }}</textarea>
        </div>
    </div>
</div>
