<?php

namespace App\Repositories\Oag\Crime;

use App\Models\OAG\Crime\CriminalCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Collection;
use App\Repositories\CustomBaseRepository;

use DB;

class CriminalCaseRepository extends CustomBaseRepository
{
    /**
     * Return the model class name.
     *
     * @return string
     */
    public function model()
    {
        return CriminalCase::class;
    }

    

    /**
     * Count the number of specified model records in the database.
     *
     * @return int
     */
    public function count(): int
    {
        return parent::count();
    }

   /**
 * Create a new model record in the database.
 *
 * @param array $data
 *
 * @return \Illuminate\Database\Eloquent\Model
 */
public function create(array $data): Model
{
    return parent::create($data);
}

public function update(int $id, array $data): Model
{
    $model = $this->getModelInstance()->find($id);

    if (!$model) {
        throw new \Exception("Model not found.");
    }

    $model->update($data); // <- This line is doing the update

    return $model;
}

    

public function getForDataTable($search = '', $order_by = '', $sort = 'asc', $trashed = false)
{
    $user = auth()->user();

    // Subquery to get the latest case_review for each case
    $latestReviewSubquery = DB::table('case_reviews as cr1')
        ->select('cr1.id as review_id', 'cr1.case_id', 'cr1.evidence_status', 'cr1.review_date', 'cr1.date_file_closed', 'cr1.reason_for_closure_id', 'cr1.closure_decision', 'cr1.dpp_status', 'cr1.registry_recorded_at')
        ->whereRaw('cr1.review_date = (SELECT MAX(cr2.review_date) FROM case_reviews cr2 WHERE cr2.case_id = cr1.case_id)')
        ->groupBy('cr1.id', 'cr1.case_id', 'cr1.evidence_status', 'cr1.review_date', 'cr1.date_file_closed', 'cr1.reason_for_closure_id', 'cr1.closure_decision', 'cr1.dpp_status', 'cr1.registry_recorded_at');

    $query = $this->getModelInstance()->newQuery()
        ->leftJoin('users', 'cases.lawyer_id', '=', 'users.id')
        ->leftJoin('islands', 'cases.island_id', '=', 'islands.id')
        ->leftJoinSub($latestReviewSubquery, 'latest_review', 'latest_review.case_id', '=', 'cases.id')
        ->leftJoin('reasons_for_closure', 'latest_review.reason_for_closure_id', '=', 'reasons_for_closure.id')
        ->select([
            'cases.id as id',
            'cases.case_file_number',
            'cases.case_name',
            'cases.status',
            'cases.date_file_received',
            'cases.date_of_incident',
            'cases.deleted_at',
            'users.name as lawyer_name',
            'islands.island_name',
            'latest_review.review_id',
            'latest_review.evidence_status',
            'latest_review.review_date',
            'latest_review.date_file_closed',
            'latest_review.closure_decision',
            'latest_review.dpp_status',
            'latest_review.registry_recorded_at',
            'reasons_for_closure.reason_description',
            DB::raw('(SELECT COUNT(*) FROM case_reviews WHERE case_reviews.case_id = cases.id AND case_reviews.deleted_at IS NULL) as reviewed_count'),
            DB::raw('(SELECT COUNT(*) FROM court_cases WHERE court_cases.case_id = cases.id AND court_cases.deleted_at IS NULL) as court_case_count'),
            DB::raw('(SELECT COUNT(*) FROM appeal_details WHERE appeal_details.case_id = cases.id AND appeal_details.deleted_at IS NULL) as appeal_count'),
            DB::raw('(SELECT COUNT(*) FROM court_of_appeals WHERE court_of_appeals.case_id = cases.id AND court_of_appeals.deleted_at IS NULL) as court_of_appeal_count'),
            DB::raw('(SELECT COUNT(*) FROM accused WHERE accused.case_id = cases.id AND accused.deleted_at IS NULL) as accused_count'),
            DB::raw("(SELECT GROUP_CONCAT(CONCAT(first_name, ' ', last_name) SEPARATOR ', ') FROM accused WHERE accused.case_id = cases.id AND accused.deleted_at IS NULL) as accused_names"),
            DB::raw("(SELECT GROUP_CONCAT(CONCAT(first_name, ' ', last_name) SEPARATOR ', ') FROM victims WHERE victims.case_id = cases.id AND victims.deleted_at IS NULL) as victim_names"),
            DB::raw("(SELECT GROUP_CONCAT(DISTINCT victim_islands.island_name SEPARATOR ', ') FROM victims LEFT JOIN islands AS victim_islands ON victim_islands.id = victims.island_id WHERE victims.case_id = cases.id AND victims.deleted_at IS NULL) as victim_islands"),
            DB::raw('(SELECT COUNT(*) FROM court_cases WHERE court_cases.case_id = cases.id AND court_cases.deleted_at IS NULL AND court_cases.judgment_delivered_date IS NULL) as open_court_case_count'),
            DB::raw('(SELECT COUNT(*) FROM court_cases WHERE court_cases.case_id = cases.id AND court_cases.deleted_at IS NULL AND court_cases.judgment_delivered_date IS NOT NULL) as judged_court_case_count'),
            DB::raw('(SELECT appeal_status FROM appeal_details WHERE appeal_details.case_id = cases.id AND appeal_details.deleted_at IS NULL ORDER BY appeal_details.id DESC LIMIT 1) as latest_appeal_status'),
            DB::raw('(SELECT COUNT(*) FROM appeal_details WHERE appeal_details.case_id = cases.id AND appeal_details.deleted_at IS NULL AND appeal_details.judgment_delivered_date IS NOT NULL) as judged_appeal_count'),
            DB::raw('(SELECT COUNT(*) FROM court_of_appeals WHERE court_of_appeals.case_id = cases.id AND court_of_appeals.deleted_at IS NULL AND court_of_appeals.judgment_delivered_date IS NULL) as open_court_of_appeal_count'),
            DB::raw('(SELECT COUNT(*) FROM court_of_appeals WHERE court_of_appeals.case_id = cases.id AND court_of_appeals.deleted_at IS NULL AND court_of_appeals.judgment_delivered_date IS NOT NULL) as judged_court_of_appeal_count'),
            DB::raw('(SELECT COUNT(*) FROM court_cases WHERE court_cases.case_id = cases.id AND court_cases.deleted_at IS NULL AND court_cases.is_appealed = 1) as flagged_appealed_court_case_count'),
            DB::raw('(SELECT COUNT(*) FROM court_cases WHERE court_cases.case_id = cases.id AND court_cases.deleted_at IS NULL AND court_cases.judgment_delivered_date IS NOT NULL AND court_cases.is_appealed = 0) as confirmed_not_appealed_court_case_count'),
            DB::raw('(SELECT ag_decision FROM ag_reviews WHERE ag_reviews.case_id = cases.id AND ag_reviews.deleted_at IS NULL ORDER BY ag_reviews.id DESC LIMIT 1) as latest_ag_decision'),
            DB::raw('(SELECT COUNT(*) FROM registry_dispatches WHERE registry_dispatches.case_id = cases.id AND registry_dispatches.deleted_at IS NULL) as registry_dispatch_count'),
            DB::raw('(SELECT date_dispatched FROM registry_dispatches WHERE registry_dispatches.case_id = cases.id AND registry_dispatches.deleted_at IS NULL ORDER BY registry_dispatches.id DESC LIMIT 1) as date_dispatched'),
            // The most recently judged court case's own outcome — win/lose
            // routes appeal eligibility through two different gates (the
            // other party appealing vs. the AG finding grounds), so the
            // generic judged_court_case_count above isn't enough on its own.
            DB::raw('(SELECT court_outcome FROM court_cases WHERE court_cases.case_id = cases.id AND court_cases.deleted_at IS NULL AND court_cases.judgment_delivered_date IS NOT NULL ORDER BY court_cases.id DESC LIMIT 1) as latest_court_case_outcome'),
            // Law Clerk's recorded return-to-Police for a WON case — the
            // actual close-out trigger for that track (see determineCaseStatus()).
            DB::raw('(SELECT returned_to_police_at FROM court_cases WHERE court_cases.case_id = cases.id AND court_cases.deleted_at IS NULL ORDER BY court_cases.id DESC LIMIT 1) as court_case_returned_to_police'),
            DB::raw('(SELECT id FROM court_cases WHERE court_cases.case_id = cases.id AND court_cases.deleted_at IS NULL AND court_cases.judgment_delivered_date IS NOT NULL ORDER BY court_cases.id DESC LIMIT 1) as latest_judged_court_case_id'),
            // The AG's grounds-for-appeal decision on that same latest
            // judged (and lost) court case.
            DB::raw('(SELECT agr.ag_decision FROM appeal_grounds_reviews agr
                WHERE agr.court_case_id = (
                    SELECT id FROM court_cases
                    WHERE court_cases.case_id = cases.id AND court_cases.deleted_at IS NULL AND court_cases.judgment_delivered_date IS NOT NULL
                    ORDER BY court_cases.id DESC LIMIT 1
                ) AND agr.deleted_at IS NULL
                ORDER BY agr.id DESC LIMIT 1) as latest_grounds_decision'),
        ]);

    // 🔐 Role-based filtering: a plain lawyer (user role) can see only unassigned +
    // self-assigned cases. super_admin accounts (even if they also hold the
    // user role) always see every case.
    if ($user->hasRole('user') && !$user->hasRole('super_admin')) {
        $query->where(function ($q) use ($user) {
            $q->whereNull('cases.lawyer_id')
              ->orWhere('cases.lawyer_id', $user->id);
        });
    }

    // 🔍 Search functionality
    if (!empty($search)) {
        $search = '%' . strtolower($search) . '%';
        $query->where(function ($q) use ($search) {
            $q->whereRaw('LOWER(cases.case_file_number) LIKE ?', [$search])
              ->orWhereRaw('LOWER(cases.case_name) LIKE ?', [$search])
              ->orWhereRaw('LOWER(cases.date_file_received) LIKE ?', [$search])
              ->orWhereRaw('LOWER(cases.date_of_incident) LIKE ?', [$search])
              ->orWhereRaw('LOWER(users.name) LIKE ?', [$search])
              ->orWhereRaw('LOWER(islands.island_name) LIKE ?', [$search])
              ->orWhereRaw('LOWER(latest_review.evidence_status) LIKE ?', [$search])
              ->orWhereRaw('LOWER(reasons_for_closure.reason_description) LIKE ?', [$search]);
        });
    }

    if ($trashed) {
        $query->withTrashed();
    }

    // Sorting
    if (!empty($order_by)) {
        $query->orderBy($order_by, $sort);
    } else {
        $query->orderBy('cases.id', 'desc');
    }

    $query->distinct();

    return $query->get()->map(function ($row) {
        $row->case_status = $this->determineCaseStatus($row);
        return $row;
    });
}

/**
 * Roll a case's court/appeal/review activity up into a single
 * human-readable status, most-advanced stage first: a court of appeal
 * judgment outranks a court judgment, which outranks a case_reviews
 * closure, etc.
 */
private function determineCaseStatus($row): string
{
    if ($row->judged_court_of_appeal_count > 0) {
        return 'Completed';
    }

    if ($row->open_court_of_appeal_count > 0) {
        // Escalated beyond the ordinary Appeal stage — give it its own label
        // so the status visibly advances as the case moves through the
        // workflow instead of staying stuck on the same "Pending" text.
        return 'Court of Appeal';
    }

    if ($row->appeal_count > 0) {
        // appeal_status is the authoritative signal once someone has set it:
        // "appealed" means the appeal itself has been escalated to the Court
        // of Appeal (no formal record there yet), "dismissed" and "withdrawn"
        // are terminal outcomes at this level. Only when it's still sitting at
        // "pending" (or unset) does the judgment date matter, to distinguish
        // "awaiting a hearing" from "judged, awaiting a status update".
        if ($row->latest_appeal_status === 'appealed') {
            return 'Court of Appeal';
        }

        if ($row->latest_appeal_status === 'dismissed') {
            return 'Completed';
        }

        if ($row->latest_appeal_status === 'withdrawn') {
            return 'Appeal Withdrawn';
        }

        return $row->judged_appeal_count > 0 ? 'Judgment Delivered' : 'Appealed';
    }

    // An appeal is now always DPP-filed-and-allocated in the same step (see
    // AppealDetailController::store()), so appeal_count > 0 already implies
    // an allocated lawyer — nothing extra to check there. What's new is the
    // gap *before* DPP has filed it: the other party appealed OAG's win, or
    // the AG found grounds to appeal OAG's loss.
    if ($row->flagged_appealed_court_case_count > 0) {
        return 'Appeal — Pending DPP Filing';
    }

    if ($row->latest_grounds_decision === 'grounds_exist') {
        return 'Appeal — Pending DPP Filing';
    }

    if ($row->judged_court_case_count > 0) {
        if ($row->latest_court_case_outcome === 'lose') {
            // A loss needs the AG's grounds-for-appeal decision before it can
            // be called finished — "no grounds" closes it out; "grounds
            // exist" was already caught above; pending/unset just waits.
            return $row->latest_grounds_decision === 'no_grounds' ? 'Completed' : 'Pending AG Grounds Review';
        }

        // A win (or a legacy row with no outcome recorded). Only report
        // "Completed" once the Law Clerk has recorded the file's return to
        // Police (see CourtCaseController::returnToPolice()) — matches the
        // "Lawyer returns file to law clerk to return to police" / "Case
        // closed by OAG" steps from the diagram this module was built from.
        return $row->court_case_returned_to_police ? 'Completed' : 'Judgment Delivered';
    }

    if ($row->open_court_case_count > 0) {
        return 'Pending in Court';
    }

    // A court case can now only be filed once the charge has been filed in
    // Court by the Law Clerk (see AuthorizesCriminalCase::assertCaseIsDispatched()),
    // so a filing with no court case yet is a genuine, brief in-between stage.
    if ($row->registry_dispatch_count > 0) {
        return 'Charge Filed in Court';
    }

    // Once Registry/Law Clerk has recorded the case and returned the file to
    // Police, that's the terminal state for the insufficient-evidence and
    // Magistrate's Court tracks — checked before the AG-decision branches
    // below since it's a more advanced stage than "AG approved, pending
    // return to Police".
    if (!empty($row->registry_recorded_at)) {
        return $row->evidence_status === 'triable_magistrates_court'
            ? 'Returned to Police for Magistrate\'s Court Prosecution'
            : 'Closed — Insufficient Evidence';
    }

    if ($row->latest_ag_decision === 'approved') {
        if ($row->evidence_status === 'insufficient_evidence') {
            return 'AG Approved Closure — Pending Registry';
        }

        if ($row->evidence_status === 'triable_magistrates_court') {
            return 'AG Approved Referral — Pending Law Clerk';
        }

        return 'Charge Signed — Pending Court Filing';
    }

    if ($row->latest_ag_decision === 'pending') {
        return 'Awaiting AG Decision';
    }

    if ($row->latest_ag_decision === 'rejected') {
        // Not a dead end — the case stays 'accepted' and the brief goes back
        // through DPP (who relays it to the lawyer, or re-finalizes and
        // resubmits directly) rather than straight back to the lawyer.
        return 'Returned by AG — Pending DPP';
    }

    if ($row->status === 'rejected') {
        return 'Rejected';
    }

    // Legacy fallback: rows closed before this migration (which didn't
    // backfill registry_recorded_at for already-closed cases) still show
    // correctly via the older date_file_closed signal.
    if (!empty($row->date_file_closed)) {
        return $row->closure_decision ? 'Closed — Insufficient Evidence' : 'Completed';
    }

    // Legacy value — the new UI no longer offers "Returned to Police" as a
    // lawyer-facing classification, but historical rows may still carry it.
    if ($row->evidence_status === 'returned_to_police') {
        return 'Returned — Further Action Required';
    }

    if ($row->dpp_status === 'returned_for_revision') {
        return 'Returned by DPP for Revision';
    }

    if ($row->dpp_status === 'finalized') {
        // Finalized but DPP hasn't submitted it to the AG yet — a brief,
        // genuine in-between stage (Submit to AG is a separate DPP action).
        return 'Finalized — Pending AG Submission';
    }

    if ($row->status === 'accepted') {
        // Mirrors the "Case Review" checkmark in the workflow dropdown: once
        // a brief has been submitted, the case has moved past plain
        // "accepted" even though DPP/AG haven't acted on it yet.
        return $row->reviewed_count > 0 ? 'Brief Submitted — Pending DPP Review' : 'Under Review';
    }

    if (in_array($row->status, ['allocated', 'reallocated'], true)) {
        return 'Allocated';
    }

    return 'Pending Allocation';
}




    
    public function pluck(): \Illuminate\Support\Collection
    {
        return $this->getModelInstance()->pluck('case_name', 'id');
    }
  
    /**
 * Get cases that are not appeals and not already on appeal
 * 
 * @return array
 */
public function getNonAppealCases()
{
    return $this->model
        ->where('is_appeal_case', false)
        ->where('is_on_appeal', false)
        ->pluck('case_name', 'id')
        ->toArray();
}

}
