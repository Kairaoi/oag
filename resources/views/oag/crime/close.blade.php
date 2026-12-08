@extends('layouts.app')

@section('content')
<div class="container">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('crime.criminalCase.index') }}">Criminal Cases</a></li>
            <li class="breadcrumb-item active" aria-current="page">Close Case</li>
        </ol>
    </nav>

    <h2 class="h4 mb-1" style="color: #0a2463;">Close case</h2>
    <p class="text-muted mb-4">{{ $case->case_name }} &middot; {{ $case->case_file_number }}</p>

    @if ($errors->has('case'))
        <div class="alert alert-danger">
            <strong>This case can't be closed yet:</strong>
            <ul class="mb-0 mt-1">@foreach ($errors->get('case') as $msg)<li>{{ $msg }}</li>@endforeach</ul>
        </div>
    @endif

    @if ($blockers)
        <div class="alert alert-warning">
            <strong>This case can't be closed yet:</strong>
            <ul class="mb-0 mt-1">@foreach ($blockers as $msg)<li>{{ $msg }}</li>@endforeach</ul>
        </div>
        <a href="{{ route('crime.criminalCase.index') }}" class="btn btn-outline-secondary">Back to cases</a>
    @else
        @if ($judgment?->lastDayToAppeal() && ! ($lost && $noAppeal))
            @include('oag.crime._appeal_deadline', ['deadline' => $judgment->lastDayToAppeal(), 'lost' => in_array($judgment->verdict, ['not_guilty', 'dismissed'], true)])
        @endif
        <div class="card">
            <div class="card-body">
                <p class="text-muted small">
                    Judgment has been delivered and no appeal or grounds-for-appeal assessment is still running.
                    Closing marks the matter as finished; it will no longer appear with workflow actions.
                </p>
                <form method="POST" action="{{ route('crime.criminalCase.close.store', $case->id) }}">
                    @csrf
                    <div class="mb-3">
                        <label for="closed_at" class="form-label">Date closed</label>
                        <input type="date" name="closed_at" id="closed_at" max="{{ now('Pacific/Tarawa')->toDateString() }}"
                               class="form-control @error('closed_at') is-invalid @enderror"
                               value="{{ old('closed_at', now('Pacific/Tarawa')->toDateString()) }}" required>
                        @error('closed_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label for="closure_notes" class="form-label">Reason / final outcome</label>
                        <textarea name="closure_notes" id="closure_notes" rows="4" required
                                  class="form-control @error('closure_notes') is-invalid @enderror"
                                  placeholder="{{ $lost ? 'e.g. Found not guilty; the AG decided not to appeal.' : 'e.g. Convicted and sentenced; no appeal lodged within time.' }}">{{ old('closure_notes') }}</textarea>
                        @error('closure_notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    @if ($lost && $noAppeal)
                        <div class="alert alert-success">
                            <strong>The AG decided not to appeal</strong> ({{ $noAppeal->ag->name ?? 'AG' }}, {{ $noAppeal->ag_decided_at->timezone('Pacific/Tarawa')->format('j M Y') }}).
                            <div class="mt-1" style="white-space: pre-line;">{{ $noAppeal->ag_comments }}</div>
                        </div>
                    @elseif ($lost)
                        <div class="alert alert-warning">
                            <p class="mb-2">This case was lost, and the AG has not recorded a decision on an appeal. Tick the box only if the AG has told you there will be no appeal.</p>
                            <div class="form-check">
                                <input type="checkbox" name="no_appeal" id="no_appeal" value="1" required class="form-check-input @error('no_appeal') is-invalid @enderror" @checked(old('no_appeal'))>
                                <label for="no_appeal" class="form-check-label fw-semibold">The AG has decided not to appeal</label>
                                @error('no_appeal')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        </div>
                    @endif
                    <div class="d-flex justify-content-end gap-2">
                        <a href="{{ route('crime.criminalCase.index') }}" class="btn btn-outline-secondary">Cancel</a>
                        <button type="submit" class="btn btn-danger" onclick="return confirm('Close this case?');">
                            <i class="fas fa-lock me-1"></i>{{ $lost ? 'Close case (no appeal)' : 'Close case' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
@endsection
