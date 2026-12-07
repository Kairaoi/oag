<?php

namespace App\Http\Controllers\Oag\Crime;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\AuthorizesCriminalCase;
use App\Models\OAG\Crime\AgReview;
use App\Models\OAG\Crime\CriminalCase;
use App\Models\OAG\Crime\PoliceReturn;
use App\Repositories\Oag\Crime\AgReviewRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use DataTables;

/**
 * Procedure steps 11-12: once the AG approves returning a file to the Police
 * (further investigation, closure, or for the Police to prosecute in the
 * Magistrate's Court), the Registry records the return and hands the file
 * back. Step 15(1): a won case's file is returned the same way after
 * judgment. "The registry must record all the criminal case files returned."
 */
class PoliceReturnController extends Controller
{
    use AuthorizesCriminalCase;

    public function __construct(private AgReviewRepository $agReviewRepository)
    {
    }

    public function index()
    {
        return view('oag.crime.police_returns.index');
    }

    public function getDataTables(Request $request)
    {
        $query = PoliceReturn::query()
            ->join('cases', 'police_returns.case_id', '=', 'cases.id')
            ->join('users as registrar', 'police_returns.returned_by', '=', 'registrar.id')
            ->select([
                'police_returns.id',
                'police_returns.case_id',
                'police_returns.reason',
                'police_returns.date_returned',
                'police_returns.received_by',
                'cases.case_file_number',
                'cases.case_name',
                'registrar.name as returned_by_name',
            ])
            ->orderByDesc('police_returns.date_returned');

        return DataTables::of($query)
            ->addColumn('reason_label', fn ($row) => PoliceReturn::REASONS[$row->reason] ?? $row->reason)
            ->make(true);
    }

    public function create($caseId)
    {
        abort_unless(auth()->user()->canAny(PoliceReturn::PERMISSIONS), 403);

        $case = CriminalCase::find($caseId);
        abort_if(!$case, 404);
        $source = $this->assertReadyForReturn($case);

        return view('oag.crime.police_returns.create', ['case' => $case] + $source);
    }

    public function store(Request $request)
    {
        abort_unless(auth()->user()->canAny(PoliceReturn::PERMISSIONS), 403);

        $validated = $request->validate([
            'case_id' => 'required|exists:cases,id',
            'date_returned' => 'required|date|before_or_equal:' . now('Pacific/Tarawa')->toDateString(),
            'received_by' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:5000',
        ]);

        $case = CriminalCase::findOrFail($validated['case_id']);
        ['agReview' => $agReview, 'courtCase' => $courtCase, 'reason' => $reason] = $this->assertReadyForReturn($case);
        abort_unless(auth()->user()->can(PoliceReturn::PERMISSION_BY_REASON[$reason] ?? 'RecordClosure:Case'), 403);

        DB::transaction(function () use ($validated, $case, $agReview, $courtCase, $reason) {
            PoliceReturn::create([
                'case_id' => $case->id,
                'ag_review_id' => $agReview?->id,
                'court_case_id' => $courtCase?->id,
                'reason' => $reason,
                'date_returned' => $validated['date_returned'],
                'received_by' => $validated['received_by'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'returned_by' => auth()->id(),
                'created_by' => auth()->id(),
            ]);

            // The file has left the OAG: it is closed here.
            $case->update([
                'status' => 'closed',
                'closed_at' => $validated['date_returned'],
                'closed_by' => auth()->id(),
                'closure_notes' => 'Returned to the Police: ' . (PoliceReturn::REASONS[$reason] ?? $reason) . '.',
                'updated_by' => auth()->id(),
            ]);
        });

        return redirect()->route('crime.police-returns.index')
            ->with('success', 'Return to the Police recorded. The file is now closed at the OAG.');
    }

    public function show($id)
    {
        $return = PoliceReturn::with(['case.lawyer', 'agReview', 'courtCase', 'returnedBy'])->find($id);
        abort_if(!$return, 404);

        return view('oag.crime.police_returns.show', ['policeReturn' => $return]);
    }

    /**
     * Either the AG approved a non-prosecution recommendation (steps 11-12)
     * or the case was won and nothing is still running (step 15(1)); not yet
     * recorded. Returns ['agReview', 'courtCase', 'reason'].
     */
    private function assertReadyForReturn(CriminalCase $case): array
    {
        abort_if(
            PoliceReturn::where('case_id', $case->id)->exists(),
            403,
            'The return of this file to the Police has already been recorded.'
        );

        $agReview = $this->agReviewRepository->getLatestForCase($case->id);
        if ($agReview && $agReview->stage() === AgReview::STATUS_APPROVED && !$agReview->isProsecution()) {
            return ['agReview' => $agReview, 'courtCase' => null, 'reason' => $agReview->recommendationKey()];
        }

        $courtCase = $this->wonCourtCaseReadyForReturn($case);
        abort_unless(
            $courtCase,
            403,
            'This file is not ready to return to the Police: the AG has not approved a return, '
                . 'and there is no won judgment with everything else finished.'
        );

        return ['agReview' => null, 'courtCase' => $courtCase, 'reason' => 'judgment_won'];
    }
}
