@extends('layouts.app')

@section('content')
<div class="container mt-5">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <h1 class="text-center mb-4">Appeal by the Accused</h1>

    <div class="card shadow-sm mb-4">
        <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
            <span>{{ $notice->case->case_name ?? 'Case' }}</span>
            <span class="badge {{ $notice->trashed() ? 'bg-secondary' : ['with_ag' => 'bg-warning text-dark', 'with_dpp' => 'bg-info', 'allocated' => 'bg-success'][$notice->status] ?? 'bg-secondary' }}">{{ $notice->statusLabel() }}</span>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-6 mb-2"><strong>File No.:</strong> {{ $notice->case->case_file_number ?? 'N/A' }}</div>
                <div class="col-md-6 mb-2"><strong>Received:</strong> {{ $notice->received_date->format('d M Y') }}, recorded by {{ $notice->registeredBy->name ?? 'N/A' }}</div>
                @if ($notice->courtCase)
                    <div class="col-md-6 mb-2">
                        <strong>Judgment appealed:</strong>
                        <a href="{{ route('crime.court-cases.show', $notice->courtCase->id) }}">{{ optional($notice->courtCase->judgment_delivered_date)->format('d M Y') }}</a>
                        {{ $notice->courtCase->verdict ? '(' . str_replace('_', ' ', $notice->courtCase->verdict) . ')' : '' }}
                    </div>
                @endif
                <div class="col-md-6 mb-2"><strong>Lawyer on the case:</strong> {{ $notice->case->lawyer->name ?? 'None' }}</div>
                @if ($notice->notes)
                    <div class="col-12 mb-2"><strong>Notes:</strong> <span style="white-space: pre-line">{{ $notice->notes }}</span></div>
                @endif
                @if ($notice->ag_actioned_at)
                    <div class="col-12 mb-2">
                        <strong>AG:</strong> {{ $notice->ag->name ?? 'N/A' }}, {{ $notice->ag_actioned_at->format('d M Y') }}
                        @if ($notice->ag_comments) &mdash; <span style="white-space: pre-line">{{ $notice->ag_comments }}</span> @endif
                    </div>
                @endif
                @if ($notice->allocated_at)
                    <div class="col-12 mb-2">
                        <strong>Allocated to:</strong> {{ $notice->allocatedLawyer->name ?? 'N/A' }}
                        by {{ $notice->allocatedBy->name ?? 'N/A' }} on {{ $notice->allocated_at->format('d M Y') }}.
                        The lawyer records the appeal under Appeal (the accused is the appellant).
                    </div>
                @endif
            </div>
        </div>
    </div>

    @if ($notice->canAllocate(auth()->user()))
        <div class="card shadow-sm mb-4 border-primary">
            <div class="card-header bg-primary text-white">{{ $notice->canSendToDpp(auth()->user()) ? 'AG: allocate, or send to the DPP' : 'DPP: allocate' }}</div>
            <div class="card-body">
                <form method="POST" action="{{ route('crime.appeal-notices.allocate', $notice->id) }}" class="mb-3">
                    @csrf
                    <div class="row g-2 align-items-end">
                        <div class="col-md-6">
                            <label for="allocated_lawyer_id" class="form-label">Allocate to lawyer</label>
                            <select name="allocated_lawyer_id" id="allocated_lawyer_id" class="form-select @error('allocated_lawyer_id') is-invalid @enderror" required>
                                @foreach ($lawyers as $lawyerId => $name)
                                    <option value="{{ $lawyerId }}" {{ (int) old('allocated_lawyer_id', $notice->case->lawyer_id) === (int) $lawyerId ? 'selected' : '' }}>{{ $name }}</option>
                                @endforeach
                            </select>
                            @error('allocated_lawyer_id')
                                <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                            @enderror
                        </div>
                        @if ($notice->canSendToDpp(auth()->user()))
                            <div class="col-md-6">
                                <label for="ag_comments_allocate" class="form-label">Comments (optional)</label>
                                <input type="text" name="ag_comments" id="ag_comments_allocate" class="form-control" value="{{ old('ag_comments') }}">
                            </div>
                        @endif
                        <div class="col-12">
                            <button type="submit" class="btn btn-primary"><i class="fas fa-user-check me-1"></i>Allocate</button>
                        </div>
                    </div>
                </form>

                @if ($notice->canSendToDpp(auth()->user()))
                    <form method="POST" action="{{ route('crime.appeal-notices.send-to-dpp', $notice->id) }}">
                        @csrf
                        <input type="hidden" name="ag_comments" value="">
                        <button type="submit" class="btn btn-outline-primary"><i class="fas fa-share me-1"></i>Send to the DPP for allocation</button>
                    </form>
                @endif
            </div>
        </div>
    @endif

    @if ($notice->canCancel(auth()->user()))
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <h2 class="h5">Recorded by mistake?</h2>
                <p class="text-muted">Cancel it here if the accused has not appealed, or if it was recorded on the wrong case. This is possible only until a lawyer is given the appeal.</p>
                <form method="POST" action="{{ route('crime.appeal-notices.cancel', $notice->id) }}"
                      onsubmit="return confirm('Cancel this appeal? The AG will be told it was recorded by mistake.')">
                    @csrf
                    <label for="cancel_reason" class="form-label">What went wrong?</label>
                    <input type="text" name="cancel_reason" id="cancel_reason" required maxlength="500" placeholder="For example: recorded on the wrong case"
                           class="form-control @error('cancel_reason') is-invalid @enderror" value="{{ old('cancel_reason') }}">
                    @error('cancel_reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <button type="submit" class="btn btn-outline-danger mt-3">Recorded by mistake</button>
                </form>
            </div>
        </div>
    @endif

    <div class="text-center mb-5">
        <a href="{{ route('crime.appeal-notices.index') }}" class="btn btn-primary">Back to Appeals by the Accused</a>
        <a href="{{ route('crime.criminalCase.show', $notice->case_id) }}" class="btn btn-outline-primary">View Case</a>
    </div>
</div>
@endsection
