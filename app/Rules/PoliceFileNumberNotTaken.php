<?php

namespace App\Rules;

use App\Models\OAG\Crime\CriminalCase;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * "c/n3", "c/n 3" and "C/N 3" are the same Police file number. The database
 * only refuses an exact repeat, so look-alikes are refused here.
 */
class PoliceFileNumberNotTaken implements ValidationRule
{
    /** @param int|string|null $caseId the case being edited, if any */
    public function __construct(private $caseId = null)
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Look-alikes registered before this rule existed can still have
        // their other details edited.
        if ($this->caseId && CriminalCase::whereKey($this->caseId)->value('case_file_number') === $value) {
            return;
        }

        $other = CriminalCase::query()
            ->when($this->caseId, fn ($query) => $query->whereKeyNot($this->caseId))
            ->whereRaw("LOWER(REPLACE(case_file_number, ' ', '')) = ?", [mb_strtolower(preg_replace('/\s+/u', '', $value))])
            ->first(['id', 'case_name', 'case_file_number']);

        if ($other) {
            $fail("This looks like the same Police file number as \"{$other->case_file_number}\" ({$other->case_name}). Check the paper file.");
        }
    }
}
