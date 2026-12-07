@extends('layouts.app')

@section('content')
<div class="container" style="max-width: 960px;">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('crime.court-cases.show', $courtCase->id) }}">Court Case</a></li>
            <li class="breadcrumb-item active" aria-current="page">Advise Appeal</li>
        </ol>
    </nav>

    <h1 class="h3 mb-1">Advise an appeal</h1>
    <p class="text-muted mb-4">
        {{ $courtCase->case->case_name }} &middot; judgment {{ $courtCase->judgment_delivered_date->format('j M Y') }}
        ({{ str_replace('_', ' ', $courtCase->verdict) }}).
        Set out the grounds of appeal. The DPP then passes the file to {{ optional($courtCase->case->lawyer)->name ?? 'the assigned lawyer' }} to lodge the appeal.
    </p>

    @if ($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    @if ($courtCase->lastDayToAppeal())
        @include('oag.crime._appeal_deadline', ['deadline' => $courtCase->lastDayToAppeal(), 'lost' => true])
    @endif

    <form method="POST" action="{{ route('crime.appeal-assessments.advise.store', $courtCase->id) }}" enctype="multipart/form-data" class="card">
        @csrf
        <div class="card-body">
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
        <div class="card-footer d-flex gap-2">
            <button type="submit" class="btn btn-primary"><i class="fas fa-balance-scale me-1"></i>Advise appeal</button>
            <a href="{{ route('crime.court-cases.show', $courtCase->id) }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
</div>

@push('scripts')
<script>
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
