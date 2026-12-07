{{-- One victim on the Add the victims form. $i is the row key ("__N__" in
     the template the "Add another victim" button copies); $row holds the
     values sent back after a failed save. --}}
@php
    $err = fn ($field) => $errors->first("victims.$i.$field");
    $val = fn ($field, $default = '') => $row[$field] ?? $default;
@endphp
<div class="vc-person">
    <div class="vc-person-head">
        <span class="num">1</span>
        <span class="title">Victim</span>
        <button type="button" class="btn btn-link btn-sm text-danger ms-auto p-0 remove-person"><i class="fas fa-times me-1"></i>Remove</button>
    </div>
    <div class="row g-3">
        <div class="col-md-3">
            <label class="form-label" for="victims_{{ $i }}_first_name">First name</label>
            <input type="text" id="victims_{{ $i }}_first_name" name="victims[{{ $i }}][first_name]" maxlength="255" required
                   class="form-control {{ $err('first_name') ? 'is-invalid' : '' }}" value="{{ $val('first_name') }}">
            @if ($err('first_name'))<div class="invalid-feedback">{{ $err('first_name') }}</div>@endif
        </div>
        <div class="col-md-3">
            <label class="form-label" for="victims_{{ $i }}_last_name">Last name</label>
            <input type="text" id="victims_{{ $i }}_last_name" name="victims[{{ $i }}][last_name]" maxlength="255" required
                   class="form-control {{ $err('last_name') ? 'is-invalid' : '' }}" value="{{ $val('last_name') }}">
            @if ($err('last_name'))<div class="invalid-feedback">{{ $err('last_name') }}</div>@endif
        </div>
        <div class="col-md-2">
            <label class="form-label" for="victims_{{ $i }}_gender">Gender</label>
            <select id="victims_{{ $i }}_gender" name="victims[{{ $i }}][gender]" required class="form-select {{ $err('gender') ? 'is-invalid' : '' }}">
                <option value="">Choose…</option>
                @foreach (['Male', 'Female', 'Other'] as $g)
                    <option value="{{ $g }}" @selected($val('gender') === $g)>{{ $g }}</option>
                @endforeach
            </select>
            @if ($err('gender'))<div class="invalid-feedback">{{ $err('gender') }}</div>@endif
        </div>
        <div class="col-md-2">
            <label class="form-label" for="victims_{{ $i }}_date_of_birth">Date of birth</label>
            <input type="date" id="victims_{{ $i }}_date_of_birth" name="victims[{{ $i }}][date_of_birth]" required max="{{ now('Pacific/Tarawa')->format('Y-m-d') }}"
                   class="form-control dob {{ $err('date_of_birth') ? 'is-invalid' : '' }}" value="{{ $val('date_of_birth') }}">
            <div class="vc-hint age-hint"></div>
            @if ($err('date_of_birth'))<div class="invalid-feedback">{{ $err('date_of_birth') }}</div>@endif
        </div>
        <div class="col-md-2">
            <label class="form-label" for="victims_{{ $i }}_island_id">Home island</label>
            <select id="victims_{{ $i }}_island_id" name="victims[{{ $i }}][island_id]" required class="form-select {{ $err('island_id') ? 'is-invalid' : '' }}">
                <option value="">Choose…</option>
                @foreach ($islands as $id => $name)
                    <option value="{{ $id }}" @selected((string) $val('island_id', $defaultIsland) === (string) $id)>{{ $name }}</option>
                @endforeach
            </select>
            @if ($err('island_id'))<div class="invalid-feedback">{{ $err('island_id') }}</div>@endif
        </div>
    </div>
    <details @if ($val('phone') || $val('contact') || $val('address')) open @endif>
        <summary>Contact details (optional)</summary>
        <div class="row g-3 mt-0">
            <div class="col-md-3">
                <label class="form-label" for="victims_{{ $i }}_phone">Phone</label>
                <input type="text" id="victims_{{ $i }}_phone" name="victims[{{ $i }}][phone]" maxlength="20" class="form-control" value="{{ $val('phone') }}">
            </div>
            <div class="col-md-4">
                <label class="form-label" for="victims_{{ $i }}_contact">Other contact</label>
                <input type="text" id="victims_{{ $i }}_contact" name="victims[{{ $i }}][contact]" maxlength="255" placeholder="e.g. a parent or guardian to contact" class="form-control" value="{{ $val('contact') }}">
            </div>
            <div class="col-md-5">
                <label class="form-label" for="victims_{{ $i }}_address">Address</label>
                <input type="text" id="victims_{{ $i }}_address" name="victims[{{ $i }}][address]" class="form-control" value="{{ $val('address') }}">
            </div>
        </div>
    </details>
</div>
