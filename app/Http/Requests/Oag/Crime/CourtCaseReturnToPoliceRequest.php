<?php

namespace App\Http\Requests\Oag\Crime;

use App\Repositories\Oag\Crime\CourtCaseRepository;
use Illuminate\Foundation\Http\FormRequest;

class CourtCaseReturnToPoliceRequest extends FormRequest
{
    /**
     * The Law Clerk records the file's return to Police for a WON case —
     * mirrors CaseReviewReturnToPoliceRequest's closure pattern for the
     * other two tracks (insufficient evidence / Magistrate's Court), just
     * gated on the court_cases record instead of case_reviews.
     */
    public function authorize(): bool
    {
        abort_unless($this->user()->can('RecordCourtCaseClosure:Case'), 403);

        $courtCase = app(CourtCaseRepository::class)->getById($this->route('id'));

        // A missing court case is handled by the controller's own abort_if(!$courtCase, 404).
        if (!$courtCase) {
            return true;
        }

        abort_unless($courtCase->court_outcome === 'win', 403, 'Only a won case can be returned to Police this way.');
        abort_unless($courtCase->judgment_delivered_date !== null, 403, 'This case has not been judged yet.');
        abort_if($courtCase->returned_to_police_at !== null, 403, 'This case has already been returned to Police.');

        return true;
    }

    /**
     * No body fields — recording the return to Police is a plain state
     * transition, same as CaseReviewReturnToPoliceRequest.
     */
    public function rules(): array
    {
        return [];
    }
}
