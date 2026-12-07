<?php

namespace App\Http\Requests\Oag\Crime;

use App\Repositories\Oag\Crime\CriminalCaseRepository;
use App\Repositories\Oag\Crime\RegistryDispatchRepository;
use Illuminate\Foundation\Http\FormRequest;

class CourtNoticeStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_unless($this->user()->can('RecordCourtNotice:Case'), 403);

        $case = app(CriminalCaseRepository::class)->getById($this->input('case_id'));

        // A missing case is handled by the controller's own abort_if(!$case, 404).
        if (!$case) {
            return true;
        }

        abort_unless(
            app(RegistryDispatchRepository::class)->hasDispatch($case->id),
            403,
            'This case has not yet been filed in Court.'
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
            'notice_type' => 'required|string|max:255',
            'notice_details' => 'nullable|string',
            // A PTC notice carries the date; it goes into the hearings list.
            'hearing_date' => 'exclude_unless:notice_type,PTC|required|date',
            'received_at' => 'required|date',
        ];
    }

    public function attributes(): array
    {
        return ['hearing_date' => 'PTC date'];
    }
}
