<?php

namespace App\Http\Controllers\Oag\Crime;

use App\Http\Controllers\Controller;
use App\Models\OAG\Crime\CourtCase;
use Illuminate\Http\Request;

/**
 * Procedure step 15(2): once judgment is handed down it is copied, one copy
 * each to the AG and the law librarian, and the law clerk records it.
 */
class JudgmentCopyController extends Controller
{
    public function store(Request $request, $id)
    {
        abort_unless(auth()->user()->can('RecordCourtNotice:Case'), 403);

        $courtCase = CourtCase::find($id);
        abort_if(!$courtCase, 404);
        abort_unless($courtCase->judgment_delivered_date, 403, 'No judgment has been delivered on this court case yet.');
        abort_if($courtCase->judgment_copies_distributed_at, 403, 'The judgment copies have already been recorded.');

        $validated = $request->validate([
            'judgment_copies_distributed_at' => 'required|date|before_or_equal:' . now('Pacific/Tarawa')->toDateString(),
        ]);

        $courtCase->update([
            'judgment_copies_distributed_at' => $validated['judgment_copies_distributed_at'],
            'judgment_copies_recorded_by' => auth()->id(),
            'updated_by' => auth()->id(),
        ]);

        return redirect()->route('crime.court-cases.show', $courtCase->id)
            ->with('success', 'Judgment recorded and copies given to the AG and the law librarian.');
    }
}
