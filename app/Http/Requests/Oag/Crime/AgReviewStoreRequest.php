<?php

namespace App\Http\Requests\Oag\Crime;

use App\Http\Controllers\Concerns\AuthorizesCriminalCase;
use App\Repositories\Oag\Crime\AgReviewRepository;
use App\Repositories\Oag\Crime\CaseReviewRepository;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use App\Models\OAG\Crime\AgReview;
use Illuminate\Foundation\Http\FormRequest;

class AgReviewStoreRequest extends FormRequest
{
    use AuthorizesCriminalCase;

    public function authorize(): bool
    {
        abort_unless($this->user()->hasRole('cm.user'), 403);

        $case = app(CriminalCaseRepository::class)->getById($this->input('case_id'));

        // A missing case is handled by the controller's own abort_if(!$case, 404).
        if (!$case) {
            return true;
        }

        $this->assertCanActOnCase($case, $this->user());
        $this->assertCaseIsActionable($case);

        // Ready once the Case Review is done (any finding: insufficient
        // evidence also goes to the DPP and AG for approval now) and nothing
        // is already with the DPP/AG or approved — mirrors
        // AgReviewController::assertReadyForSubmission(), which gates the form.
        $review = app(CaseReviewRepository::class)->getReviewsByCaseId($case->id)->first();
        abort_unless(
            $review && array_key_exists($review->evidence_status, AgReview::RECOMMENDATIONS_BY_EVIDENCE),
            403,
            'Complete the Case Review (evidence finding) before submitting the file to the DPP.'
        );
        $this->caseReview = $review;

        abort_if(
            app(AgReviewRepository::class)->hasActiveSubmission($case->id),
            403,
            'This file is already with the DPP or the AG, or has been approved.'
        );

        return true;
    }

    private $caseReview = null;

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $allowed = $this->caseReview
            ? AgReview::RECOMMENDATIONS_BY_EVIDENCE[$this->caseReview->evidence_status]
            : array_keys(AgReview::RECOMMENDATIONS);
        $document = 'nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:20480';

        return [
            'case_id' => 'required|exists:cases,id',
            'submitted_at' => 'required|date',
            'recommendation' => 'required|in:' . implode(',', $allowed),
            // The briefing the DPP and AG read (procedure step 8).
            'submission_notes' => 'required|string|max:10000',
            'brief_file' => $document,
            'charge_file' => $document,
        ];
    }

    public function messages(): array
    {
        return [
            'recommendation.in' => 'That recommendation does not match the evidence finding in the Case Review.',
            'submission_notes.required' => 'Write a short brief for the DPP and AG.',
        ];
    }
}
