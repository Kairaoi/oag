{{-- One accused on the Add the accused form. $i is the row key ("__N__" in
     the template the "Add another accused" button copies); $row holds the
     values sent back after a failed save. --}}
@php
    $err = fn ($field) => $errors->first("accused.$i.$field");
    $val = fn ($field, $default = '') => $row[$field] ?? $default;
@endphp
<div class="ac-person">
    <div class="ac-person-head">
        <span class="num">1</span>
        <span class="title">Accused</span>
        <button type="button" class="btn btn-link btn-sm text-danger ms-auto p-0 remove-person"><i class="fas fa-times me-1"></i>Remove</button>
    </div>
    <div class="row g-3">
        <div class="col-md-6">
            <label class="form-label" for="accused_{{ $i }}_first_name">First name</label>
            <input type="text" id="accused_{{ $i }}_first_name" name="accused[{{ $i }}][first_name]" maxlength="255" required
                   class="form-control first-name {{ $err('first_name') ? 'is-invalid' : '' }}" value="{{ $val('first_name') }}">
            @if ($err('first_name'))<div class="invalid-feedback">{{ $err('first_name') }}</div>@endif
        </div>
        <div class="col-md-6">
            <label class="form-label" for="accused_{{ $i }}_last_name">Last name</label>
            <input type="text" id="accused_{{ $i }}_last_name" name="accused[{{ $i }}][last_name]" maxlength="255" required
                   class="form-control last-name {{ $err('last_name') ? 'is-invalid' : '' }}" value="{{ $val('last_name') }}">
            @if ($err('last_name'))<div class="invalid-feedback">{{ $err('last_name') }}</div>@endif
        </div>
        <div class="col-12 ac-hint name-hint" style="display:none;"><i class="fas fa-magic me-1"></i> Filled in from the case name; change it if needed.</div>
        <div class="col-md-4">
            <label class="form-label" for="accused_{{ $i }}_gender">Gender</label>
            <select id="accused_{{ $i }}_gender" name="accused[{{ $i }}][gender]" required class="form-select {{ $err('gender') ? 'is-invalid' : '' }}">
                <option value="">Choose…</option>
                @foreach (['Male', 'Female', 'Other'] as $g)
                    <option value="{{ $g }}" @selected($val('gender') === $g)>{{ $g }}</option>
                @endforeach
            </select>
            @if ($err('gender'))<div class="invalid-feedback">{{ $err('gender') }}</div>@endif
        </div>
        <div class="col-md-4">
            <label class="form-label" for="accused_{{ $i }}_date_of_birth">Date of birth</label>
            <input type="date" id="accused_{{ $i }}_date_of_birth" name="accused[{{ $i }}][date_of_birth]" required max="{{ now('Pacific/Tarawa')->format('Y-m-d') }}"
                   class="form-control dob {{ $err('date_of_birth') ? 'is-invalid' : '' }}" value="{{ $val('date_of_birth') }}">
            <div class="ac-hint age-hint"></div>
            @if ($err('date_of_birth'))<div class="invalid-feedback">{{ $err('date_of_birth') }}</div>@endif
        </div>
        <div class="col-md-4">
            <label class="form-label" for="accused_{{ $i }}_island_id">Home island</label>
            <select id="accused_{{ $i }}_island_id" name="accused[{{ $i }}][island_id]" required class="form-select {{ $err('island_id') ? 'is-invalid' : '' }}">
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
            <div class="col-md-6">
                <label class="form-label" for="accused_{{ $i }}_phone">Phone</label>
                <input type="text" id="accused_{{ $i }}_phone" name="accused[{{ $i }}][phone]" maxlength="20" class="form-control" value="{{ $val('phone') }}">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="accused_{{ $i }}_contact">Other contact</label>
                <input type="text" id="accused_{{ $i }}_contact" name="accused[{{ $i }}][contact]" maxlength="255" placeholder="e.g. email, or a relative to contact" class="form-control" value="{{ $val('contact') }}">
            </div>
            <div class="col-12">
                <label class="form-label" for="accused_{{ $i }}_address">Address</label>
                <textarea id="accused_{{ $i }}_address" name="accused[{{ $i }}][address]" rows="2" class="form-control">{{ $val('address') }}</textarea>
            </div>
        </div>
    </details>
</div>
