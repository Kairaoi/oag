<?php

namespace App\Http\Requests\Oag\Crime;

use App\Http\Controllers\Concerns\AuthorizesCriminalCase;
use App\Repositories\Oag\Crime\AgReviewRepository;
use App\Repositories\Oag\Crime\CaseReviewRepository;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use Illuminate\Foundation\Http\FormRequest;

class AgReviewStoreRequest extends FormRequest
{
    use AuthorizesCriminalCase;

    public function authorize(): bool
    {
        // Submitting to the AG is a DPP action ("DPP submits file to
        // Attorney-General") — DPP isn't restricted to cases assigned to
        // them the way a lawyer is, so assertCanActOnCase doesn't apply.
        abort_unless($this->user()->can('Review:Case'), 403);

        $case = app(CriminalCaseRepository::class)->getById($this->input('case_id'));

        // A missing case is handled by the controller's own abort_if(!$case, 404).
        if (!$case) {
            return true;
        }

        $this->assertCaseIsActionable($case);

        // A case is only ready for AG submission once its brief & charge has
        // been classified (any of the 3 tracks) and finalized by DPP —
        // mirrors AgReviewController::assertReadyForAgReview(), duplicated
        // here since that method is controller-private and this same rule
        // also gates the GET create() form.
        $review = app(CaseReviewRepository::class)->getReviewsByCaseId($case->id)->first();
        abort_unless(
            $review && in_array($review->evidence_status, ['sufficient_evidence', 'insufficient_evidence', 'triable_magistrates_court'], true),
            403,
            'This case must have a classified brief & charge before it can be submitted to the AG.'
        );

        $this->assertBriefIsFinalized($review);

        abort_if(
            app(AgReviewRepository::class)->hasActiveSubmission($case->id),
            403,
            'This case already has an AG review pending or approved.'
        );

        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'case_id' => 'required|exists:cases,id',
            'submitted_at' => 'required|date',
            'submission_notes' => 'nullable|string',
        ];
    }
}
