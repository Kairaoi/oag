{{-- One submission round: lawyer's recommendation + brief, documents, DPP and AG notes. --}}
@php
    $stageColors = [
        'pending_dpp' => 'bg-info', 'pending_ag' => 'bg-warning text-dark', 'returned_by_ag' => 'bg-danger',
        'returned' => 'bg-danger', 'approved' => 'bg-success',
    ];
@endphp
<div class="card shadow-sm mb-4">
    <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
        <span>Lawyer's Submission</span>
        <span class="badge {{ $stageColors[$agReview->stage()] ?? 'bg-secondary' }}">{{ $agReview->stageLabel() }}</span>
    </div>
    <div class="card-body">
        <p class="mb-2"><strong>Recommendation:</strong> {{ $agReview->recommendationLabel() }}</p>
        <p class="mb-2">
            <strong>Submitted:</strong> {{ \Carbon\Carbon::parse($agReview->submitted_at)->format('d M Y') }}
            by {{ $agReview->submittedBy->name ?? 'N/A' }}
        </p>
        <p class="mb-1"><strong>Brief:</strong></p>
        <p class="mb-3" style="white-space: pre-line">{{ $agReview->submission_notes ?: 'None provided' }}</p>

        <p class="mb-1"><strong>Documents:</strong></p>
        @php $docs = $agReview->documents; @endphp
        @if ($docs->isEmpty())
            <p class="text-muted mb-3">None attached (paper file)</p>
        @else
            @foreach (\App\Models\OAG\Crime\AgReview::DOCUMENTS as $type => $label)
                @php $ofType = $docs->where('type', $type); @endphp
                @if ($ofType->isNotEmpty())
                    <div class="small text-muted">{{ $label }}</div>
                    <ul class="mb-2">
                        @foreach ($ofType as $doc)
                            <li>
                                <a href="{{ route('crime.ag-reviews.download', [$agReview->id, $doc->id]) }}">
                                    <i class="fas fa-file-download me-1"></i>{{ $doc->original_name }}
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            @endforeach
        @endif

        @if ($agReview->dpp_decided_at || $agReview->dpp_comments)
            <hr>
            <p class="mb-1">
                <strong>DPP:</strong> {{ $agReview->dpp->name ?? 'N/A' }}
                @if ($agReview->forwarded_to_ag_at)
                    &mdash; forwarded to the AG on {{ $agReview->forwarded_to_ag_at->format('d M Y') }}
                @elseif ($agReview->dpp_decided_at)
                    &mdash; {{ $agReview->dpp_decided_at->format('d M Y') }}
                @endif
            </p>
            @if ($agReview->dpp_comments)
                <p class="mb-0" style="white-space: pre-line">{{ $agReview->dpp_comments }}</p>
            @endif
        @endif

        @if ($agReview->ag_decision !== 'pending')
            <hr>
            <p class="mb-1">
                <strong>AG:</strong>
                {{ $agReview->ag_decision === 'approved' ? 'Approved' : 'Returned to the DPP' }}
                @if ($agReview->decision_date)
                    on {{ \Carbon\Carbon::parse($agReview->decision_date)->format('d M Y') }}
                @endif
                @if ($agReview->charge_signed_at)
                    &mdash; charge signed
                @endif
            </p>
            @if ($agReview->ag_comments)
                <p class="mb-0" style="white-space: pre-line">{{ $agReview->ag_comments }}</p>
            @endif
        @endif
    </div>
</div>
