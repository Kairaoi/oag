@extends('layouts.app')

@section('content')
<div class="container mt-5">
    <!-- Breadcrumbs -->
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('crime.court-hearings.index') }}">Court Hearings</a></li>
            <li class="breadcrumb-item active" aria-current="page">Show Court Hearing</li>
        </ol>
    </nav>

    <!-- Heading -->
    <h2 class="text-center mb-4" style="font-family: 'Courier New', Courier, monospace; color: #f8f9fa; text-shadow: 3px 3px 6px rgba(0, 0, 0, 0.4); border-bottom: 4px double #ff6f61; padding-bottom: 20px;">
        Court Hearing Details
    </h2>

    <div class="card shadow-lg rounded-3">
        <div class="card-body">
            <div class="mb-4">
                <strong>Case Name:</strong> {{ $courtCase->case->case_name }}
            </div>
            <div class="mb-4">
                <strong>Charge File Dated:</strong> {{ \Carbon\Carbon::parse($courtCase->charge_file_dated)->format('M d, Y') }}
            </div>
            <div class="mb-4">
                <strong>High Court Case Number:</strong> {{ $courtCase->high_court_case_number ?? 'N/A' }}
            </div>
            <div class="mb-4">
                <strong>Magistrate Court Case Number:</strong> {{ $courtCase->magistrate_court_case_number ?? 'N/A' }}
            </div>
            <div class="mb-4">
                <strong>Court Outcome:</strong> {{ ucfirst($courtCase->court_outcome) ?? 'N/A' }}
            </div>
            <div class="mb-4">
                <strong>Court Outcome Details:</strong>
                <p>{{ $courtCase->court_outcome_details ?? 'N/A' }}</p>
            </div>
            <div class="mb-4">
                <strong>Court Outcome Date:</strong> 
                {{ $courtCase->court_outcome_date ? \Carbon\Carbon::parse($courtCase->court_outcome_date)->format('M d, Y') : 'N/A' }}
            </div>
            <div class="mb-4">
                <strong>Judgment Delivered Date:</strong> 
                {{ $courtCase->judgment_delivered_date ? \Carbon\Carbon::parse($courtCase->judgment_delivered_date)->format('M d, Y') : 'N/A' }}
            </div>
            <div class="mb-4">
                <strong>Verdict:</strong> {{ ucfirst($courtCase->verdict) ?? 'N/A' }}
            </div>
            <div class="mb-4">
                <strong>Decision Principle Established:</strong>
                <p>{{ $courtCase->decision_principle_established ?? 'N/A' }}</p>
            </div>
            <div class="mb-4">
                <strong>Appeal Status:</strong>
                {{ $courtCase->is_appealed === null ? 'N/A' : ($courtCase->is_appealed ? 'Appealed' : 'Not Appealed') }}
            </div>
            <div class="mb-4">
                <strong>Created By:</strong> {{ $courtCase->createdBy->name ?? 'N/A' }}
            </div>
            <div class="mb-4">
                <strong>Updated By:</strong> {{ $courtCase->updatedBy->name ?? 'N/A' }}
            </div>
            <div class="mb-4">
                <strong>Created At:</strong> {{ \Carbon\Carbon::parse($courtCase->created_at)->format('M d, Y h:i A') }}
            </div>
            <div class="mb-4">
                <strong>Updated At:</strong> {{ $courtCase->updated_at ? \Carbon\Carbon::parse($courtCase->updated_at)->format('M d, Y h:i A') : 'N/A' }}
            </div>
            <div class="mb-4">
                <strong>Deleted At:</strong> {{ $courtCase->deleted_at ? \Carbon\Carbon::parse($courtCase->deleted_at)->format('M d, Y') : 'N/A' }}
            </div>
        </div>

        <!-- Actions -->
        <div class="card-footer text-center">
            <a href="{{ route('crime.court-hearings.index') }}" class="btn btn-primary">Back to Court Hearings</a>
            <a href="{{ route('crime.court-hearings.edit', $courtCase->id) }}" class="btn btn-warning">Edit</a>
        </div>
    </div>

    <!-- Judgment copies to the AG and law librarian (procedure 15(2)) -->
    @if ($courtCase->judgment_delivered_date)
        <div class="card mt-4" id="judgment-copies">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="fas fa-copy me-2"></i>Judgment copies</span>
                @if ($courtCase->judgment_copies_distributed_at)
                    <span class="badge bg-success">Recorded</span>
                @else
                    <span class="badge bg-warning text-dark">Not yet recorded</span>
                @endif
            </div>
            <div class="card-body">
                @if ($courtCase->judgment_copies_distributed_at)
                    <p class="mb-0">
                        Copies given to the AG and the law librarian, and recorded by the law clerk on
                        {{ $courtCase->judgment_copies_distributed_at->format('d M Y') }}
                        @php $recorder = \App\Models\User::find($courtCase->judgment_copies_recorded_by); @endphp
                        @if ($recorder) ({{ $recorder->name }}) @endif.
                    </p>
                @elseif (auth()->user()->hasRole('cm.registrar'))
                    <p class="text-muted">Copy the judgment for the AG and the law librarian, then record it here.</p>
                    <form method="POST" action="{{ route('crime.court-cases.judgment-copies', $courtCase->id) }}" class="row g-2 align-items-end">
                        @csrf
                        <div class="col-sm-6 col-md-4">
                            <label for="judgment_copies_distributed_at" class="form-label">Date copies given</label>
                            <input type="date" name="judgment_copies_distributed_at" id="judgment_copies_distributed_at" required
                                   class="form-control @error('judgment_copies_distributed_at') is-invalid @enderror"
                                   value="{{ old('judgment_copies_distributed_at', now()->format('Y-m-d')) }}" max="{{ now()->format('Y-m-d') }}">
                            @error('judgment_copies_distributed_at')
                                <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                            @enderror
                        </div>
                        <div class="col-auto">
                            <button type="submit" class="btn btn-primary"><i class="fas fa-check me-1"></i>Record judgment copies</button>
                        </div>
                    </form>
                @else
                    <p class="text-muted mb-0">The law clerk records the judgment and gives copies to the AG and the law librarian.</p>
                @endif
            </div>
        </div>
    @endif

    <!-- Grounds for appeal (after judgment) -->
    @php $appealAssessment = $courtCase->appealAssessment; @endphp
    <div class="card mt-4" id="grounds-for-appeal">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span><i class="fas fa-balance-scale me-2"></i>Grounds for appeal</span>
            @if ($appealAssessment)
                <span class="badge bg-secondary">{{ $appealAssessment->status_label }}</span>
            @endif
        </div>
        <div class="card-body">
            @if (session('error'))
                <div class="alert alert-warning">{{ session('error') }}</div>
            @endif

            @if ($appealAssessment)
                <p class="mb-3">
                    {{ $appealAssessment->has_grounds ? 'The lawyer has identified grounds for appeal' : 'The lawyer found no grounds for appeal' }}
                    @if ($appealAssessment->has_grounds) ({{ $appealAssessment->grounds()->count() }} ground(s)) @endif.
                </p>
                <a href="{{ route('crime.appeal-assessments.show', $appealAssessment->id) }}" class="btn btn-primary">View assessment</a>
            @elseif (! $courtCase->judgment_delivered_date)
                <p class="text-muted mb-0">Once the judgment or ruling is issued (record the judgment delivered date), the responsible lawyer can assess whether there are grounds for appeal.</p>
            @elseif (auth()->user()->hasRole('cm.ag') && in_array($courtCase->verdict, ['not_guilty', 'dismissed'], true))
                {{-- Procedure 16(1): the AG advises the DPP to lodge an appeal on a lost case. --}}
                <p class="text-muted">The case was lost. If there are grounds, advise the DPP to lodge an appeal; the DPP passes the file to the assigned lawyer.</p>
                <a href="{{ route('crime.appeal-assessments.advise', $courtCase->id) }}" class="btn btn-primary"><i class="fas fa-balance-scale me-1"></i>Advise appeal</a>
            @elseif (auth()->user()->hasAnyRole(['cm.user', 'cm.admin']))
                <p class="text-muted">Judgment has been delivered. The AG may advise an appeal, or the responsible lawyer can study the judgment, with a senior lawyer, and record whether there are grounds to appeal for DPP review and AG confirmation.</p>
                <a href="{{ route('crime.appeal-assessments.create', $courtCase->id) }}" class="btn btn-primary"><i class="fas fa-plus me-1"></i>Assess grounds for appeal</a>
            @else
                <p class="text-muted mb-0">No grounds-for-appeal assessment has been recorded yet.</p>
            @endif
        </div>
    </div>
</div>
@endsection
