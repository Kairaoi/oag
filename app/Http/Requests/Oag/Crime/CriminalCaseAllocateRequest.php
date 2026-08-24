<?php

namespace App\Http\Requests\Oag\Crime;

use App\Http\Controllers\Concerns\AuthorizesCriminalCase;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use Illuminate\Foundation\Http\FormRequest;

class CriminalCaseAllocateRequest extends FormRequest
{
    use AuthorizesCriminalCase;

    public function authorize(): bool
    {
        // Allocation is a DPP action under the new workflow (DPP allocates
        // the file to a lawyer for perusal) — super_admin no longer
        // allocates cases directly in the Crime module.
        abort_unless($this->user()->can('Allocate:Case'), 403);

        $case = app(CriminalCaseRepository::class)->getById($this->route('id'));

        if (!$case) {
            return true;
        }

        $this->assertCaseIsActionable($case);

        return true;
    }

    public function rules(): array
    {
        return [
            'to_lawyer_id' => ['required', 'exists:users,id', new \App\Rules\UserHasRole('user')],
            'reallocation_reason' => 'nullable|string|max:1000',
            'reallocation_date' => 'required|date',
        ];
    }
}
