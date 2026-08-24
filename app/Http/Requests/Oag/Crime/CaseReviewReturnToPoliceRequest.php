<?php

namespace App\Http\Requests\Oag\Crime;

use App\Models\OAG\Crime\AgReview;
use App\Repositories\Oag\Crime\CaseReviewRepository;
use Illuminate\Foundation\Http\FormRequest;

class CaseReviewReturnToPoliceRequest extends FormRequest
{
    /**
     * Who performs this action depends on which track the brief took:
     * Registry records and returns an AG-approved insufficient-evidence
     * closure; Law Clerk records and returns an AG-approved Magistrate's
     * Court referral. Both share the same registry_recorded and
     * returned_to_police columns on case_reviews (see the migration).
     */
    public function authorize(): bool
    {
        $review = app(CaseReviewRepository::class)->getById($this->route('id'));

        // A missing review is handled by the controller's own abort_if(!$review, 404).
        if (!$review) {
            return true;
        }

        if ($review->evidence_status === 'insufficient_evidence') {
            abort_unless($this->user()->can('RecordClosure:Case'), 403);
        } elseif ($review->evidence_status === 'triable_magistrates_court') {
            abort_unless($this->user()->can('ReturnMagistratesReferral:Case'), 403);
        } else {
            abort(403, 'This brief is not in a state that can be returned to Police.');
        }

        abort_unless($review->dpp_status === 'finalized', 403, 'This brief must be finalized by the DPP first.');
        abort_if($review->registry_recorded_at !== null, 403, 'This case has already been recorded and returned to Police.');

        $latestAgDecision = AgReview::where('case_id', $review->case_id)->orderByDesc('id')->value('ag_decision');
        abort_unless($latestAgDecision === 'approved', 403, "This case must be approved by the Attorney General before it can be returned to Police.");

        return true;
    }

    public function rules(): array
    {
        return [];
    }
}
