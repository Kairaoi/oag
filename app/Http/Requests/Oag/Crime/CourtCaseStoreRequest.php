<?php

namespace App\Http\Requests\Oag\Crime;

use App\Http\Controllers\Concerns\AuthorizesCriminalCase;
use App\Http\Requests\Concerns\ValidatesJudgment;
use App\Models\OAG\Crime\RegistryDispatch;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;

class CourtCaseStoreRequest extends FormRequest
{
    use AuthorizesCriminalCase, ValidatesJudgment;

    public function authorize(): bool
    {
        abort_unless($this->user()->can('RecordCourtCase:Case'), 403);

        $case = app(CriminalCaseRepository::class)->getById($this->input('case_id'));

        // A missing case is handled by the controller's own abort_if(!$case, 404).
        if (!$case) {
            return true;
        }

        $this->assertCanActOnCase($case, $this->user());
        $this->assertCaseIsActionable($case);
        $this->assertCaseIsDispatched($case);

        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        // The charge date comes from the Registry's record, not the request.
        $filed = RegistryDispatch::where('case_id', $this->input('case_id'))->orderBy('id')->value('date_dispatched');

        return $this->judgmentRules($filed ? Carbon::parse($filed)->toDateString() : 'charge_file_dated') + [
            'case_id' => 'required|exists:cases,id',
            'charge_file_dated' => 'required|date',
            'high_court_case_number' => 'nullable|string|max:255',
            'magistrate_court_case_number' => 'nullable|string|max:255',
            'decision_principle_established' => 'nullable|string',
            'is_appealed' => 'nullable|boolean',
        ];
    }
}
