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
        abort_unless($this->user()->hasRole('user'), 403);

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
        $document = ['file', 'max:20480', new \App\Rules\CaseDocument];

        return [
            'case_id' => 'required|exists:cases,id',
            'submitted_at' => 'required|date',
            // The briefing the DPP and AG read (procedure step 8).
            'submission_notes' => 'required|string|max:10000',
            'charge_files' => 'nullable|array|max:20',
            'charge_files.*' => $document,
            'brief_files' => 'nullable|array|max:20',
            'brief_files.*' => $document,
            'keep_documents' => 'nullable|array',
            'keep_documents.*' => 'integer',
        ];
    }

    /**
     * Documents from the case's previous round that the lawyer chose to keep.
     * Only charge/brief documents of that same case's latest earlier round.
     */
    public function keptDocuments()
    {
        $ids = array_map('intval', (array) $this->input('keep_documents', []));
        if (!$ids) {
            return collect();
        }
        $previous = app(AgReviewRepository::class)->getLatestForCase((int) $this->input('case_id'));

        return $previous
            ? $previous->documents()->whereIn('type', ['charge', 'brief'])->whereIn('id', $ids)->get()
            : collect();
    }

    /**
     * Procedure step 8: for a prosecution the AG must receive a charge, so at
     * least one draft charge (new or kept) is required.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty() || !$this->caseReview) {
                return;
            }
            if ($this->caseReview->recommendation === 'prosecute'
                && empty($this->file('charge_files'))
                && $this->keptDocuments()->where('type', 'charge')->isEmpty()) {
                $validator->errors()->add('charge_files', 'Attach the draft charge — the AG must receive a charge for a prosecution.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'submission_notes.required' => $this->caseReview?->recommendation === 'further_investigation'
                ? 'Write what the Police should do.'
                : 'Write a short brief for the DPP and AG.',
        ];
    }
}
