<?php

namespace App\Http\Requests\Oag\Crime;

use App\Repositories\Oag\Crime\AppealGroundsReviewRepository;
use App\Repositories\Oag\Crime\CourtCaseRepository;
use Illuminate\Foundation\Http\FormRequest;

class AppealGroundsReviewStoreRequest extends FormRequest
{
    /**
     * Unlike ag_reviews (lawyer/DPP submits, AG separately decides), the
     * diagram draws this as a single AG decision — "AG advises DPP -
     * grounds for appeal?" — so the AG both creates and decides this record
     * in one step, no separate submission phase.
     */
    public function authorize(): bool
    {
        abort_unless($this->user()->can('DecideAppealGrounds:Case'), 403);

        $courtCase = app(CourtCaseRepository::class)->getById($this->input('court_case_id'));

        // A missing court case is handled by the controller's own abort_if(!$courtCase, 404).
        if (!$courtCase) {
            return true;
        }

        abort_unless(
            $courtCase->court_outcome === 'lose' && $courtCase->judgment_delivered_date,
            403,
            'A grounds-for-appeal review only applies to a lost, judged court case.'
        );

        abort_if(
            app(AppealGroundsReviewRepository::class)->hasSubmission($courtCase->id),
            403,
            'This court case already has a grounds-for-appeal decision on record.'
        );

        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'court_case_id' => 'required|exists:court_cases,id',
            'ag_decision' => 'required|in:grounds_exist,no_grounds',
            'ag_comments' => 'nullable|string',
            'decision_date' => 'required|date',
        ];
    }
}
