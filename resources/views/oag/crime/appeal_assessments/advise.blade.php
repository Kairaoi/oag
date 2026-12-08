@extends('layouts.app')

@section('content')
<div class="container">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('crime.court-cases.show', $courtCase->id) }}">Court Case</a></li>
            <li class="breadcrumb-item active" aria-current="page">Decide on an Appeal</li>
        </ol>
    </nav>

    <h1 class="h3 mb-1">Decide on an appeal</h1>
    <p class="text-muted mb-4">
        {{ $courtCase->case->case_name }} &middot; judgment {{ $courtCase->judgment_delivered_date->format('j M Y') }}
        ({{ str_replace('_', ' ', $courtCase->verdict) }}).
        The case was lost. Should the OAG appeal?
    </p>

    @if ($existing)
        <div class="alert alert-info">You can change the decision not to appeal made on {{ $existing->ag_decided_at->timezone('Pacific/Tarawa')->format('j M Y') }}.</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    @if ($courtCase->lastDayToAppeal())
        @include('oag.crime._appeal_deadline', ['deadline' => $courtCase->lastDayToAppeal(), 'lost' => true])
    @endif

    <form method="POST" action="{{ route('crime.appeal-assessments.advise.store', $courtCase->id) }}" enctype="multipart/form-data" class="card">
        @csrf
        <div class="card-body">
            @php $decision = old('decision', $existing ? 'no_appeal' : null); @endphp
            <div class="row g-3 mb-3">
                @foreach (['appeal' => ['Appeal', 'The DPP passes the file to ' . ($courtCase->case->lawyer->name ?? 'the assigned lawyer') . ' to lodge the appeal.'], 'no_appeal' => ['Do not appeal', 'The DPP is told and can close the case.']] as $value => [$label, $help])
                    <div class="col-md-6">
                        <label class="border rounded p-3 d-flex gap-2 h-100" for="decision_{{ $value }}" style="cursor: pointer;">
                            <input type="radio" class="form-check-input flex-shrink-0" name="decision" id="decision_{{ $value }}" value="{{ $value }}" required @checked($decision === $value)>
                            <span><span class="fw-semibold d-block">{{ $label }}</span><span class="text-muted small">{{ $help }}</span></span>
                        </label>
                    </div>
                @endforeach
            </div>

            <div data-for="no_appeal" @if ($decision !== 'no_appeal') hidden @endif>
                <label for="no_appeal_reason" class="form-label fw-semibold">Reason for not appealing</label>
                <textarea name="no_appeal_reason" id="no_appeal_reason" rows="4" maxlength="5000" class="form-control @error('no_appeal_reason') is-invalid @enderror" placeholder="e.g. The judge's findings on the evidence are unlikely to be overturned.">{{ old('no_appeal_reason', $existing->ag_comments ?? '') }}</textarea>
                @error('no_appeal_reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>

            <div data-for="appeal" @if ($decision !== 'appeal') hidden @endif>
            <label class="form-label fw-semibold">Grounds of appeal</label>
            <div id="grounds">
                @foreach (old('grounds', ['']) as $i => $ground)
                    <div class="input-group mb-2">
                        <span class="input-group-text">{{ $i + 1 }}</span>
                        <textarea name="grounds[]" rows="2" class="form-control" placeholder="Ground of appeal">{{ $ground }}</textarea>
                    </div>
                @endforeach
            </div>
            <button type="button" class="btn btn-sm btn-outline-secondary mb-3" id="add-ground"><i class="fas fa-plus me-1"></i>Add ground</button>

            <label for="ag_comments" class="form-label fw-semibold d-block">Advice to the DPP <span class="text-muted fw-normal">(optional)</span></label>
            <textarea name="ag_comments" id="ag_comments" rows="3" class="form-control mb-3">{{ old('ag_comments') }}</textarea>

            {{-- The appeal is argued from the judgment, not the case file; the transcript may be part of it. --}}
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="judgment_file" class="form-label fw-semibold">Judgment <span class="text-muted fw-normal">(optional; PDF, Word or image, up to 20 MB)</span></label>
                    <input type="file" name="judgment_file" id="judgment_file" class="form-control @error('judgment_file') is-invalid @enderror" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png">
                    @error('judgment_file')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="transcript_file" class="form-label fw-semibold">Transcript <span class="text-muted fw-normal">(optional, if not part of the judgment; up to 20 MB)</span></label>
                    <input type="file" name="transcript_file" id="transcript_file" class="form-control @error('transcript_file') is-invalid @enderror" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png">
                    @error('transcript_file')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
            </div>
        </div>
        <div class="card-footer d-flex gap-2">
            <button type="submit" class="btn btn-primary"><i class="fas fa-balance-scale me-1"></i>Save decision</button>
            <a href="{{ route('crime.court-cases.show', $courtCase->id) }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
</div>

@push('scripts')
<script>
    document.querySelectorAll('input[name="decision"]').forEach(function (radio) {
        radio.addEventListener('change', function () {
            document.querySelectorAll('[data-for]').forEach(function (part) { part.hidden = part.dataset.for !== radio.value; });
        });
    });
    document.getElementById('add-ground').addEventListener('click', function () {
        const list = document.getElementById('grounds');
        const n = list.children.length + 1;
        const row = document.createElement('div');
        row.className = 'input-group mb-2';
        row.innerHTML = `<span class="input-group-text">${n}</span><textarea name="grounds[]" rows="2" class="form-control" placeholder="Ground of appeal"></textarea>`;
        list.appendChild(row);
    });
</script>
@endpush
@endsection
