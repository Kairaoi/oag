<?php

namespace App\Http\Middleware;

use App\Support\CrimeAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Guards every criminal page (the whole "crime." route group). Outsiders get
 * 403; a lawyer gets 403 for anything belonging to a case that is not theirs.
 * What each person may *do* is still checked by the pages themselves.
 */
class CriminalDivision
{
    /** First part of the address => table whose case_id says which case a record is on. */
    private const RECORDS = [
        'CaseReview' => 'case_reviews',
        'accused' => 'accused',
        'victim' => 'victims',
        'appeal' => 'appeal_details',
        'appeal-assessments' => 'appeal_assessments',
        'appeal-notices' => 'appeal_notices',
        'court-cases' => 'court_cases',
        'court-hearings' => 'court_hearings',
        'court-notices' => 'court_notices',
        'courtOfAppeal' => 'court_of_appeals',
        'police-returns' => 'police_returns',
        'registry-dispatches' => 'registry_dispatches',
    ];

    /** Pages that are not about one case: lookup lists, the reports, and
     *  ag-reviews, which checks for itself (the lawyer who submitted may look). */
    private const NOT_CASES = ['offence', 'category', 'island', 'reason', 'reports', 'ag-reviews'];

    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        abort_unless(CrimeAccess::allowed($user), 403, 'Only the Criminal Division can open this page.');

        if (CrimeAccess::ownOnly($user)) {
            $caseIds = [$this->caseIdFromAddress($request)];
            if (! $request->isMethod('GET')) {
                $caseIds[] = $request->input('case_id');
            }
            foreach (array_filter($caseIds, 'is_numeric') as $caseId) {
                // A case that does not exist is left to the page (404 or a message).
                $case = DB::table('cases')->where('id', $caseId)->first(['lawyer_id']);
                abort_if($case && (int) $case->lawyer_id !== (int) $user->id, 403, 'This case is not allocated to you.');
            }
        }

        return $next($request);
    }

    private function caseIdFromAddress(Request $request)
    {
        $route = $request->route();
        $id = collect($route->parameters())->first();
        $section = explode('/', $route->uri())[1] ?? '';
        if (! is_numeric($id) || in_array($section, self::NOT_CASES, true)) {
            return null;
        }

        // ".../{case}/create" and ".../create/{case}" start a record on a case.
        $startsRecord = preg_match('#/create(/|$)#', $route->uri()) && $section !== 'court-cases';

        return isset(self::RECORDS[$section]) && ! $startsRecord
            ? DB::table(self::RECORDS[$section])->where('id', $id)->value('case_id')
            : $id;
    }
}
