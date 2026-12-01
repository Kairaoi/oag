{{-- Case + evidence finding, so the DPP and AG can judge the file in place. --}}
<div class="card shadow-sm mb-4">
    <div class="card-header bg-dark text-white">Case Summary</div>
    <div class="card-body">
        <div class="row">
            <div class="col-md-6 mb-2"><strong>Case Name:</strong> {{ $agReview->case->case_name ?? 'N/A' }}</div>
            <div class="col-md-6 mb-2"><strong>Police Case File Number:</strong> {{ $agReview->case->case_file_number ?? 'N/A' }}</div>
            <div class="col-md-6 mb-2"><strong>Island:</strong> {{ $agReview->case->island->island_name ?? 'N/A' }}</div>
            <div class="col-md-6 mb-2"><strong>Assigned Lawyer:</strong> {{ $agReview->case->lawyer->name ?? 'N/A' }}</div>
            <div class="col-md-6 mb-2">
                <strong>Accused:</strong>
                {{ $agReview->case->accused->map(fn($a) => "{$a->first_name} {$a->last_name}")->implode(', ') ?: 'None recorded' }}
            </div>
            <div class="col-md-6 mb-2">
                <strong>Victims:</strong>
                {{ $agReview->case->victims->map(fn($v) => "{$v->first_name} {$v->last_name}")->implode(', ') ?: 'None recorded' }}
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-dark text-white">Case Review — Evidence Finding</div>
    <div class="card-body">
        @if ($caseReview)
            <div class="row">
                <div class="col-md-6 mb-2"><strong>Evidence Status:</strong> {{ ucfirst(str_replace('_', ' ', $caseReview->evidence_status)) }}</div>
                <div class="col-md-6 mb-2"><strong>Review Date:</strong> {{ $caseReview->review_date ? \Carbon\Carbon::parse($caseReview->review_date)->format('d M Y') : 'N/A' }}</div>
                <div class="col-md-6 mb-2"><strong>Offences Charged:</strong> {{ $caseReview->offence_names ?: 'None recorded' }}</div>
                <div class="col-md-6 mb-2"><strong>Offence Category:</strong> {{ $caseReview->category_names ?: 'N/A' }}</div>
                <div class="col-12 mb-2"><strong>Offence Particulars:</strong> {{ $caseReview->offence_particulars ?: 'N/A' }}</div>
            </div>
        @else
            <p class="mb-0 text-muted">No case review found for this case.</p>
        @endif
    </div>
</div>
