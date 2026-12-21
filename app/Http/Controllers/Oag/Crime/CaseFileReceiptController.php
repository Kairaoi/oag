<?php

namespace App\Http\Controllers\Oag\Crime;

use App\Http\Controllers\Controller;
use App\Models\OAG\Crime\CaseFileReceipt;
use App\Models\OAG\Crime\CriminalCase;
use App\Support\CaseFileCustody;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * The one manual touch on the derived custody timeline: a light confirmation
 * that the physical file actually reached a given workflow step. It never moves
 * the file — only records that paper and record agree at that point.
 */
class CaseFileReceiptController extends Controller
{
    /** Who may confirm receipt: anyone who handles a case. */
    private const HANDLERS = ['user', 'dpp', 'ag', 'registrar', 'super_admin'];

    public function confirm(Request $request, $caseId)
    {
        abort_unless(Auth::user()->hasAnyRole(self::HANDLERS), 403);
        $case = CriminalCase::findOrFail($caseId);

        $data = $request->validate([
            'step_key' => 'required|string|max:191',
            'notes' => 'nullable|string|max:1000',
        ]);

        // Only confirm a step that really exists on this case's timeline, and
        // only one that invites a physical check.
        $step = collect(CaseFileCustody::timeline($case)['steps'])
            ->firstWhere('key', $data['step_key']);
        abort_if(! $step || empty($step['confirmable']), 404);

        // One receipt per step; a repeat click is harmless.
        CaseFileReceipt::firstOrCreate(
            ['case_id' => $case->id, 'step_key' => $data['step_key']],
            [
                'location' => $step['location'] ?? null,
                'confirmed_by' => Auth::id(),
                'confirmed_at' => now('Pacific/Tarawa')->toDateString(),
                'notes' => $data['notes'] ?? null,
            ]
        );

        return back()->with('success', 'Confirmed the file is physically here.');
    }
}
