<?php

namespace App\Http\Requests\Oag\Crime;

use App\Http\Controllers\Concerns\AuthorizesCriminalCase;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AppealDetailStoreRequest extends FormRequest
{
    use AuthorizesCriminalCase;

    public function authorize(): bool
    {
        // Filing an appeal allocates which lawyer handles it in this same
        // step, rather than the original case lawyer filing one on their
        // own initiative. Normally a DPP action, but the OAG procedure lets
        // the AG allocate a won-and-appealed case's appeal directly too —
        // see AllocateAppeal:Case. Neither role is restricted to cases
        // assigned to them, so assertCanActOnCase doesn't apply.
        abort_unless($this->user()->can('AllocateAppeal:Case'), 403);

        $case = app(CriminalCaseRepository::class)->getById($this->input('case_id'));

        // A missing case is handled by the controller's own abort_if(!$case, 404).
        if (!$case) {
            return true;
        }

        $this->assertCaseIsActionable($case);

        // An appeal can only be filed once there's a judged court case that
        // actually calls for one: the other party appealed a win, or the AG
        // found grounds to appeal a loss. Replaces the old, coarser
        // "AG approved the original submission" gate — true by then anyway,
        // but not the thing that actually authorizes an appeal.
        $courtCase = \App\Models\OAG\Crime\CourtCase::where('case_id', $case->id)
            ->whereNotNull('judgment_delivered_date')
            ->orderByDesc('id')
            ->first();

        abort_unless($courtCase, 403, 'This case has no judged court case to appeal.');

        if ($courtCase->court_outcome === 'win') {
            abort_unless($courtCase->is_appealed, 403, 'The other party has not appealed this judgment.');
        } elseif ($courtCase->court_outcome === 'lose') {
            $groundsDecision = \App\Models\OAG\Crime\AppealGroundsReview::where('court_case_id', $courtCase->id)
                ->orderByDesc('id')
                ->value('ag_decision');
            abort_unless($groundsDecision === 'grounds_exist', 403, 'The AG has not found grounds to appeal this judgment.');
        } else {
            abort(403, 'This court case has no recorded outcome to appeal.');
        }

        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'case_id' => 'required|exists:cases,id',
            'allocated_to' => ['required', 'exists:users,id', new \App\Rules\UserHasRole('user')],
            'high_court_case_number' => 'nullable|string|max:255',
            'magistrate_court_case_number' => 'nullable|string|max:255',
            'appeal_case_number' => [
                'required',
                'string',
                Rule::unique('appeal_details', 'appeal_case_number')->whereNull('deleted_at'),
            ],
            'filing_date_type' => 'required|in:court,defendant',
            'filing_date_value' => 'required|date',
            'court_outcome' => 'required|string',
            'judgment_delivered_date' => 'nullable|date',
            'appeal_status' => 'required|in:pending,appealed,dismissed,withdrawn',
            'decision_principle_established' => 'nullable|string',
        ];
    }
}
