<?php

namespace App\Http\Controllers\Oag\Crime;

use App\Http\Controllers\Concerns\AuthorizesCriminalCase;
use App\Http\Controllers\Controller;
use App\Models\OAG\Crime\CriminalCase;
use Illuminate\Http\Request;

/**
 * HOD closes a criminal case once the matter has run its course (judgment
 * delivered, no appeal or assessment still running). See
 * AuthorizesCriminalCase::caseClosureBlockers() for the exact rule.
 */
class CaseClosureController extends Controller
{
    use AuthorizesCriminalCase;

    public function create($id)
    {
        abort_unless(auth()->user()->can('Close:Case'), 403, 'Only the DPP can close a case.');

        $case = CriminalCase::findOrFail($id);

        return view('oag.crime.close', [
            'case' => $case,
            'judgment' => $this->judgmentStillAppealable($case),
            'blockers' => $this->caseClosureBlockers($case),
        ]);
    }

    public function store(Request $request, $id)
    {
        abort_unless(auth()->user()->can('Close:Case'), 403, 'Only the DPP can close a case.');

        $case = CriminalCase::findOrFail($id);

        $data = $request->validate([
            'closed_at' => 'required|date|before_or_equal:' . now('Pacific/Tarawa')->toDateString(),
            'closure_notes' => 'required|string|max:5000',
        ], [
            'closure_notes.required' => 'Please record why the case is being closed.',
        ]);

        $blockers = $this->caseClosureBlockers($case);
        if ($blockers) {
            return redirect()->route('crime.criminalCase.close', $case->id)
                ->withErrors(['case' => $blockers])
                ->withInput();
        }

        $case->update([
            'status' => 'closed',
            'closed_at' => $data['closed_at'],
            'closed_by' => auth()->id(),
            'closure_notes' => $data['closure_notes'],
            'updated_by' => auth()->id(),
        ]);

        return redirect()->route('crime.criminalCase.index')
            ->with('success', "Case {$case->case_file_number} closed.");
    }
}
