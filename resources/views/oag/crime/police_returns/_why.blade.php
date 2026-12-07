{{-- Why it goes back, so the Registrar can tell the Police.
     Needs $agReview, $courtCase and $caseReview (null once the review has moved on). --}}
<div class="pr-card mb-4">
    <div class="sec">
        <h2 class="sec-title">Why the file goes back</h2>
        @if ($agReview)
            <div>The AG approved on {{ optional($agReview->decision_date)->format('j M Y') }}: <strong>{{ $agReview->recommendationLabel() }}</strong>.</div>
            @if ($caseReview?->reasonSummary())
                <div class="mt-1">Reason: <strong>{{ $caseReview->reasonSummary() }}</strong></div>
            @endif
        @elseif ($courtCase)
            <div>The case was won: judgment delivered on {{ optional($courtCase->judgment_delivered_date)->format('j M Y') }} (guilty), with no appeal outstanding. The assigned lawyer returns the file to the Registry for the Police.</div>
        @else
            <div>No AG approval or judgment is linked to this return.</div>
        @endif
    </div>
    @if ($agReview)
        <div class="sec">
            @foreach (array_filter(["Lawyer's brief" => $agReview->submission_notes, "DPP's comments" => $agReview->dpp_comments, "AG's comments" => $agReview->ag_comments]) as $title => $text)
                <div class="pr-lbl mb-1 {{ $loop->first ? '' : 'mt-3' }}">{{ $title }}</div>
                <div class="pr-note" tabindex="0">{{ $text }}</div>
            @endforeach
            <a href="{{ route('crime.ag-reviews.show', $agReview->id) }}" class="d-inline-block mt-3">View the full submission and documents</a>
        </div>
    @endif
</div>
