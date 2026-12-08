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
        ->select('cr1.case_id', 'cr1.evidence_status', 'cr1.review_date', 'cr1.date_file_closed', 'cr1.reason_for_closure_id', 'cr1.closure_decision')
        ->whereRaw('cr1.review_date = (SELECT MAX(cr2.review_date) FROM case_reviews cr2 WHERE cr2.case_id = cr1.case_id)')
        ->groupBy('cr1.case_id', 'cr1.evidence_status', 'cr1.review_date', 'cr1.date_file_closed', 'cr1.reason_for_closure_id', 'cr1.closure_decision');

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
            'latest_review.evidence_status',
            'latest_review.review_date',
            'latest_review.date_file_closed',
            'latest_review.closure_decision',
            'reasons_for_closure.reason_description',
            DB::raw('(SELECT COUNT(*) FROM case_reviews WHERE case_reviews.case_id = cases.id AND case_reviews.deleted_at IS NULL) as reviewed_count'),
            DB::raw('(SELECT COUNT(*) FROM court_cases WHERE court_cases.case_id = cases.id AND court_cases.deleted_at IS NULL AND court_cases.retrial_id IS NULL) as court_case_count'),
            DB::raw('(SELECT COUNT(*) FROM appeal_details WHERE appeal_details.case_id = cases.id AND appeal_details.deleted_at IS NULL AND appeal_details.retrial_id IS NULL) as appeal_count'),
            DB::raw('(SELECT COUNT(*) FROM court_of_appeals WHERE court_of_appeals.case_id = cases.id AND court_of_appeals.deleted_at IS NULL AND court_of_appeals.retrial_id IS NULL) as court_of_appeal_count'),
            DB::raw('(SELECT COUNT(*) FROM accused WHERE accused.case_id = cases.id AND accused.deleted_at IS NULL) as accused_count'),
            DB::raw("(SELECT GROUP_CONCAT(CONCAT(first_name, ' ', last_name) SEPARATOR ', ') FROM accused WHERE accused.case_id = cases.id AND accused.deleted_at IS NULL) as accused_names"),
            DB::raw("(SELECT GROUP_CONCAT(CONCAT(first_name, ' ', last_name) SEPARATOR ', ') FROM victims WHERE victims.case_id = cases.id AND victims.deleted_at IS NULL) as victim_names"),
            DB::raw('(SELECT COUNT(*) FROM court_cases WHERE court_cases.case_id = cases.id AND court_cases.deleted_at IS NULL AND court_cases.retrial_id IS NULL AND court_cases.judgment_delivered_date IS NULL) as open_court_case_count'),
            DB::raw('(SELECT COUNT(*) FROM court_cases WHERE court_cases.case_id = cases.id AND court_cases.deleted_at IS NULL AND court_cases.retrial_id IS NULL AND court_cases.judgment_delivered_date IS NOT NULL) as judged_court_case_count'),
            // Judgments the accused can appeal: not an acquittal, dismissal or withdrawal.
            DB::raw("(SELECT COUNT(*) FROM court_cases WHERE court_cases.case_id = cases.id AND court_cases.deleted_at IS NULL AND court_cases.retrial_id IS NULL AND court_cases.judgment_delivered_date IS NOT NULL AND (court_cases.verdict IS NULL OR court_cases.verdict NOT IN ('not_guilty','dismissed','withdrawn'))) as appealable_by_accused_count"),
            DB::raw('(SELECT appeal_status FROM appeal_details WHERE appeal_details.case_id = cases.id AND appeal_details.deleted_at IS NULL AND appeal_details.retrial_id IS NULL ORDER BY appeal_details.id DESC LIMIT 1) as latest_appeal_status'),
            DB::raw('(SELECT COUNT(*) FROM appeal_details WHERE appeal_details.case_id = cases.id AND appeal_details.deleted_at IS NULL AND appeal_details.retrial_id IS NULL AND appeal_details.judgment_delivered_date IS NOT NULL) as judged_appeal_count'),
            // For App\Support\CaseResult: did an appeal change the trial's result?
            DB::raw('(SELECT appeal_details.judgment_delivered_date IS NOT NULL FROM appeal_details WHERE appeal_details.case_id = cases.id AND appeal_details.deleted_at IS NULL AND appeal_details.retrial_id IS NULL ORDER BY appeal_details.id DESC LIMIT 1) as latest_appeal_judged'),
            DB::raw('(SELECT appeal_details.court_outcome FROM appeal_details WHERE appeal_details.case_id = cases.id AND appeal_details.deleted_at IS NULL AND appeal_details.retrial_id IS NULL ORDER BY appeal_details.id DESC LIMIT 1) as latest_appeal_outcome'),
            DB::raw('(SELECT court_of_appeals.court_outcome FROM court_of_appeals WHERE court_of_appeals.case_id = cases.id AND court_of_appeals.deleted_at IS NULL AND court_of_appeals.retrial_id IS NULL AND court_of_appeals.judgment_delivered_date IS NOT NULL ORDER BY court_of_appeals.judgment_delivered_date DESC, court_of_appeals.id DESC LIMIT 1) as latest_court_of_appeal_outcome'),
            DB::raw('(SELECT COUNT(*) FROM court_of_appeals WHERE court_of_appeals.case_id = cases.id AND court_of_appeals.deleted_at IS NULL AND court_of_appeals.retrial_id IS NULL AND court_of_appeals.judgment_delivered_date IS NULL) as open_court_of_appeal_count'),
            DB::raw('(SELECT COUNT(*) FROM court_of_appeals WHERE court_of_appeals.case_id = cases.id AND court_of_appeals.deleted_at IS NULL AND court_of_appeals.retrial_id IS NULL AND court_of_appeals.judgment_delivered_date IS NOT NULL) as judged_court_of_appeal_count'),
            DB::raw('(SELECT COUNT(*) FROM court_cases WHERE court_cases.case_id = cases.id AND court_cases.deleted_at IS NULL AND court_cases.retrial_id IS NULL AND court_cases.is_appealed = 1) as flagged_appealed_court_case_count'),
            DB::raw('(SELECT COUNT(*) FROM court_cases WHERE court_cases.case_id = cases.id AND court_cases.deleted_at IS NULL AND court_cases.retrial_id IS NULL AND court_cases.judgment_delivered_date IS NOT NULL AND court_cases.is_appealed = 0) as confirmed_not_appealed_court_case_count'),
            DB::raw('(SELECT ag_decision FROM ag_reviews WHERE ag_reviews.case_id = cases.id AND ag_reviews.deleted_at IS NULL ORDER BY ag_reviews.id DESC LIMIT 1) as latest_ag_decision'),
            // DPP/AG submission round (see AgReview): where the latest one is,
            // and what the lawyer recommended, decide the next step.
            DB::raw('(SELECT ag_reviews.id FROM ag_reviews WHERE ag_reviews.case_id = cases.id AND ag_reviews.deleted_at IS NULL ORDER BY ag_reviews.id DESC LIMIT 1) as latest_ag_review_id'),
            DB::raw('(SELECT ' . \App\Models\OAG\Crime\AgReview::EFFECTIVE_STATUS_SQL . ' FROM ag_reviews WHERE ag_reviews.case_id = cases.id AND ag_reviews.deleted_at IS NULL ORDER BY ag_reviews.id DESC LIMIT 1) as latest_ag_status'),
            DB::raw("(SELECT COALESCE(ag_reviews.recommendation, 'prosecute') FROM ag_reviews WHERE ag_reviews.case_id = cases.id AND ag_reviews.deleted_at IS NULL ORDER BY ag_reviews.id DESC LIMIT 1) as latest_ag_recommendation"),
            // Files the Police have now (not ones they have sent back).
            DB::raw('(SELECT COUNT(*) FROM police_returns WHERE police_returns.case_id = cases.id AND police_returns.deleted_at IS NULL AND police_returns.received_back_at IS NULL) as police_return_count'),
            DB::raw("(SELECT MAX(police_returns.id) FROM police_returns WHERE police_returns.case_id = cases.id AND police_returns.deleted_at IS NULL AND police_returns.received_back_at IS NULL AND police_returns.reason = 'further_investigation') as awaiting_police_return_id"),
            // Procedure 15(1): latest judgment's verdict (guilty = won).
            DB::raw('(SELECT court_cases.verdict FROM court_cases WHERE court_cases.case_id = cases.id AND court_cases.deleted_at IS NULL AND court_cases.retrial_id IS NULL AND court_cases.judgment_delivered_date IS NOT NULL ORDER BY court_cases.judgment_delivered_date DESC, court_cases.id DESC LIMIT 1) as latest_verdict'),
            DB::raw('(SELECT court_cases.judgment_delivered_date FROM court_cases WHERE court_cases.case_id = cases.id AND court_cases.deleted_at IS NULL AND court_cases.retrial_id IS NULL AND court_cases.judgment_delivered_date IS NOT NULL ORDER BY court_cases.judgment_delivered_date DESC, court_cases.id DESC LIMIT 1) as latest_judgment_date'),
            DB::raw('(SELECT court_cases.appeal_deadline FROM court_cases WHERE court_cases.case_id = cases.id AND court_cases.deleted_at IS NULL AND court_cases.retrial_id IS NULL AND court_cases.judgment_delivered_date IS NOT NULL ORDER BY court_cases.judgment_delivered_date DESC, court_cases.id DESC LIMIT 1) as latest_appeal_deadline'),
            // Earlier trials replaced by a new one (App\Support\NewTrial); the rest of this list leaves them out.
            DB::raw('(SELECT COUNT(*) FROM court_cases WHERE court_cases.case_id = cases.id AND court_cases.deleted_at IS NULL AND court_cases.retrial_id IS NOT NULL) as new_trial_count'),
            // Procedure 16: AG-confirmed grounds let the Republic appeal; the
            // latest judged court case is where grounds are assessed.
            DB::raw("(SELECT COUNT(*) FROM appeal_assessments WHERE appeal_assessments.case_id = cases.id AND appeal_assessments.retrial_id IS NULL AND appeal_assessments.status = 'confirmed' AND appeal_assessments.has_grounds = 1) as confirmed_grounds_count"),
            DB::raw('(SELECT court_cases.id FROM court_cases WHERE court_cases.case_id = cases.id AND court_cases.deleted_at IS NULL AND court_cases.retrial_id IS NULL AND court_cases.judgment_delivered_date IS NOT NULL ORDER BY court_cases.judgment_delivered_date DESC, court_cases.id DESC LIMIT 1) as latest_judged_court_case_id'),
            // Appeals waiting for the court, so the lawyer can record the result.
            DB::raw("(SELECT d.id FROM appeal_details d WHERE d.case_id = cases.id AND d.deleted_at IS NULL AND d.retrial_id IS NULL AND d.appeal_status = 'pending' AND d.judgment_delivered_date IS NULL ORDER BY d.id DESC LIMIT 1) as open_appeal_id"),
            DB::raw('(SELECT c.id FROM court_of_appeals c WHERE c.case_id = cases.id AND c.deleted_at IS NULL AND c.retrial_id IS NULL AND c.judgment_delivered_date IS NULL ORDER BY c.id DESC LIMIT 1) as open_court_of_appeal_id'),
            // Which court gave that judgment: see CourtCase::appealCourt().
            DB::raw('(SELECT court_cases.high_court_case_number FROM court_cases WHERE court_cases.case_id = cases.id AND court_cases.deleted_at IS NULL AND court_cases.retrial_id IS NULL AND court_cases.judgment_delivered_date IS NOT NULL ORDER BY court_cases.judgment_delivered_date DESC, court_cases.id DESC LIMIT 1) as latest_high_court_number'),
            DB::raw('(SELECT court_cases.magistrate_court_case_number FROM court_cases WHERE court_cases.case_id = cases.id AND court_cases.deleted_at IS NULL AND court_cases.retrial_id IS NULL AND court_cases.judgment_delivered_date IS NOT NULL ORDER BY court_cases.judgment_delivered_date DESC, court_cases.id DESC LIMIT 1) as latest_magistrate_court_number'),
            DB::raw('(SELECT rd.dispatched_to FROM registry_dispatches rd WHERE rd.case_id = cases.id AND rd.deleted_at IS NULL ORDER BY rd.id DESC LIMIT 1) as latest_dispatched_to'),
            DB::raw('(SELECT appeal_assessments.id FROM appeal_assessments WHERE appeal_assessments.court_case_id = (SELECT cc.id FROM court_cases cc WHERE cc.case_id = cases.id AND cc.deleted_at IS NULL AND cc.retrial_id IS NULL AND cc.judgment_delivered_date IS NOT NULL ORDER BY cc.judgment_delivered_date DESC, cc.id DESC LIMIT 1) LIMIT 1) as latest_assessment_id'),
            DB::raw('(SELECT appeal_assessments.status FROM appeal_assessments WHERE appeal_assessments.court_case_id = (SELECT cc.id FROM court_cases cc WHERE cc.case_id = cases.id AND cc.deleted_at IS NULL AND cc.retrial_id IS NULL AND cc.judgment_delivered_date IS NOT NULL ORDER BY cc.judgment_delivered_date DESC, cc.id DESC LIMIT 1) LIMIT 1) as latest_assessment_status'),
            // Procedure 15(3): appeal lodged by the accused, until allocated
            // and recorded under Appeal (see AuthorizesCriminalCase::hasOpenAppealNotice).
            DB::raw("(SELECT appeal_notices.id FROM appeal_notices WHERE appeal_notices.case_id = cases.id AND appeal_notices.deleted_at IS NULL AND appeal_notices.retrial_id IS NULL ORDER BY appeal_notices.id DESC LIMIT 1) as latest_appeal_notice_id"),
            DB::raw("(SELECT appeal_notices.status FROM appeal_notices WHERE appeal_notices.case_id = cases.id AND appeal_notices.deleted_at IS NULL AND appeal_notices.retrial_id IS NULL ORDER BY appeal_notices.id DESC LIMIT 1) as latest_appeal_notice_status"),
            DB::raw("(SELECT COUNT(*) FROM appeal_notices WHERE appeal_notices.case_id = cases.id AND appeal_notices.deleted_at IS NULL AND appeal_notices.retrial_id IS NULL AND (appeal_notices.status IN ('with_ag','with_dpp') OR NOT EXISTS (SELECT 1 FROM appeal_details d WHERE d.case_id = cases.id AND d.deleted_at IS NULL AND d.retrial_id IS NULL AND d.filing_date_source = 'defendant') AND NOT EXISTS (SELECT 1 FROM court_of_appeals c WHERE c.case_id = cases.id AND c.deleted_at IS NULL AND c.retrial_id IS NULL AND c.filing_date_source = 'defendant'))) as open_appeal_notice_count"),
            DB::raw('(SELECT COUNT(*) FROM registry_dispatches WHERE registry_dispatches.case_id = cases.id AND registry_dispatches.deleted_at IS NULL) as registry_dispatch_count'),
            'cases.closed_at',
            'cases.lawyer_id',
            DB::raw("(SELECT COUNT(*) FROM appeal_details WHERE appeal_details.case_id = cases.id AND appeal_details.deleted_at IS NULL AND appeal_details.retrial_id IS NULL AND appeal_details.appeal_status = 'pending' AND appeal_details.judgment_delivered_date IS NULL) as pending_appeal_count"),
            DB::raw("(SELECT COUNT(*) FROM appeal_assessments WHERE appeal_assessments.case_id = cases.id AND appeal_assessments.retrial_id IS NULL AND appeal_assessments.status IN ('pending_hod','pending_ag','returned','advised_by_ag')) as open_assessment_count"),
        ]);

    // 🔐 A lawyer sees only their own cases; the Criminal Division sees every case.
    \App\Support\CrimeAccess::limit($query, 'cases.id');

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
        // UI hint only — CaseClosureController re-checks via caseClosureBlockers().
        $row->can_close = $row->status === 'accepted'
            && $row->judged_court_case_count > 0
            && $row->open_court_case_count == 0
            && $row->pending_appeal_count == 0
            && $row->open_court_of_appeal_count == 0
            && $row->open_assessment_count == 0
            && $row->open_appeal_notice_count == 0;
        // Procedure 16: the DPP should not close a lost case before the AG has decided on an appeal.
        $row->awaiting_ag_appeal = $row->case_status === 'Judgment — Lost' && $row->status === 'accepted' && ! $row->latest_assessment_id;
        $row->ag_declined_appeal = $row->case_status === 'Judgment — Lost' && $row->latest_assessment_status === 'confirmed' && $row->confirmed_grounds_count == 0;
        // An appeal to lodge: the accused's, once allocated, or the Republic's, on the AG's
        // grounds. It goes to one court only, depending on which court gave the judgment.
        $row->lodge_for_accused = $row->latest_appeal_notice_status === 'allocated' && $row->open_appeal_notice_count > 0;
        $republic = $row->confirmed_grounds_count > 0 && $row->court_of_appeal_count == 0
            && ($row->appeal_count == 0 || $row->latest_appeal_status === 'withdrawn');
        $row->lodge_appeal_in = $row->status === 'accepted' && $row->judged_court_case_count > 0 && ($row->lodge_for_accused || $republic)
            && $row->pending_appeal_count == 0 && $row->open_court_of_appeal_count == 0
            ? \App\Models\OAG\Crime\CourtCase::appealCourt($row->latest_high_court_number, $row->latest_magistrate_court_number, $row->latest_dispatched_to)
            : null;
        // The AG's grounds, once the appeal on them is decided and the findings are missing.
        $row->findings_due_id = $row->status === 'accepted' && $row->confirmed_grounds_count > 0
            && ($row->judged_court_of_appeal_count > 0 || $row->judged_appeal_count > 0 || $row->latest_appeal_status === 'dismissed')
            ? \App\Support\AppealResult::findingsDue((int) $row->id)?->id : null;
        // A decided High Court appeal can be taken further.
        $row->can_take_further = $row->status === 'accepted' && ! $row->lodge_appeal_in && $row->court_of_appeal_count == 0
            && $row->pending_appeal_count == 0
            && ($row->judged_appeal_count > 0 || in_array($row->latest_appeal_status, ['appealed', 'dismissed'], true));
        // Procedure 15(1): a won case's file goes back to the Police via the Registry.
        // Not when the accused won on appeal, or the appeal's result is missing.
        $row->final_result = \App\Support\CaseResult::final($row);
        $row->can_return_after_judgment = $row->can_close
            && $row->latest_verdict === 'guilty'
            && $row->final_result === 'win'
            && $row->police_return_count == 0;
        // Last day to appeal, while a judgment stands, nobody has appealed and the AG has not decided against it.
        $row->appeal_deadline = ! $row->ag_declined_appeal && $row->status === 'accepted' && $row->appeal_count == 0 && $row->latest_verdict !== 'withdrawn'
            && in_array($row->case_status, ['Judgment Delivered', 'Judgment — Won', 'Judgment — Lost'], true)
            ? \App\Models\OAG\Crime\CourtCase::appealDeadline($row->latest_judgment_date, $row->latest_appeal_deadline)?->toDateString()
            : null;
        [$row->status_label, $row->status_note] = \App\Support\CrimeWorkflow::statusText($row);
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
    // Closed by the HOD (matter finished) or by the AG confirming no grounds
    // for appeal. Review closures (insufficient evidence) have no closed_at
    // and keep their more specific label further down.
    // Registry returned the file to the Police (procedure 11-12) — the
    // OAG's file is closed, but say why. For further investigation it stays
    // open until the Police send it back.
    if ($row->awaiting_police_return_id && $row->status !== 'closed') {
        return 'Waiting for Police';
    }
    if ($row->police_return_count > 0) {
        return 'Returned to Police';
    }

    if ($row->status === 'closed' && !empty($row->closed_at)) {
        return 'Closed';
    }

    // The court is done, but the DPP still closes the case (or the Registry returns the file).
    $appealDecided = $row->status === 'closed' ? 'Completed' : 'Appeal Decided';

    if ($row->judged_court_of_appeal_count > 0) {
        return $appealDecided;
    }

    // Procedure 15(3): the accused has appealed; the AG/DPP allocate it.
    if (in_array($row->latest_appeal_notice_status, ['with_ag', 'with_dpp'], true)) {
        return 'Appeal Lodged by Accused';
    }
    if ($row->latest_appeal_notice_status === 'allocated' && $row->open_appeal_notice_count > 0) {
        return 'Appeal Allocated';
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
            return $appealDecided;
        }

        if ($row->latest_appeal_status === 'withdrawn') {
            return 'Appeal Withdrawn';
        }

        return $row->judged_appeal_count > 0 ? $appealDecided : 'Appealed';
    }

    if ($row->flagged_appealed_court_case_count > 0) {
        // The lawyer has flagged the court case as appealed, but no formal
        // appeal_details record has been filed yet — treat it as still active
        // rather than reporting the case as finished.
        return 'Appealed';
    }

    if ($row->judged_court_case_count > 0) {
        // A judgment being delivered doesn't finish the case on its own — the
        // losing side can still appeal. Only report "Completed" once someone
        // has confirmed via the "Not Appealed" checkbox that no appeal is
        // coming; otherwise the case is still awaiting that decision.
        if ($row->confirmed_not_appealed_court_case_count > 0) {
            return 'Completed';
        }

        // Procedure 14-16: say whether the case was won (guilty verdict —
        // file goes back to the Police) or lost (assess grounds for appeal).
        return match ($row->latest_verdict) {
            'guilty' => 'Judgment — Won',
            'not_guilty', 'dismissed' => 'Judgment — Lost',
            default => 'Judgment Delivered',
        };
    }

    if ($row->open_court_case_count > 0) {
        return $row->new_trial_count > 0 ? 'New Trial' : 'Pending in Court';
    }

    // A court case can now only be filed once the case has been dispatched
    // (see AuthorizesCriminalCase::assertCaseIsDispatched()), so a dispatch
    // with no court case yet is a genuine, brief in-between stage.
    if ($row->registry_dispatch_count > 0) {
        return 'Dispatched';
    }

    // Lawyer -> DPP -> AG submission rounds (procedure 5-12). A return by
    // the DPP, or by the AG via the DPP, is not a dead end: the case stays
    // 'accepted' and the lawyer revises and resubmits.
    switch ($row->latest_ag_status) {
        case 'approved':
            return ($row->latest_ag_recommendation ?? 'prosecute') === 'prosecute'
                ? 'AG Approved'
                : 'Approved — Return to Police';
        case 'pending_ag':
            return 'Submitted to AG';
        case 'pending_dpp':
            return 'With DPP';
        case 'returned_by_ag':
            return 'Returned by AG';
        case 'returned':
            return 'Returned for Revision';
    }

    if ($row->status === 'rejected') {
        return 'Rejected';
    }

    if (!empty($row->date_file_closed)) {
        // closure_decision is the newer, more specific signal (Step 8) — fall
        // back to the generic label for older rows that predate it.
        return $row->closure_decision ? 'Closed — Insufficient Evidence' : 'Completed';
    }

    if ($row->status === 'accepted') {
        // Mirrors the "Case Review" checkmark in the workflow dropdown: once a
        // review has been submitted, the case has moved past plain "accepted"
        // even though no court case exists yet. A review saved as "Still
        // reviewing" is not finished.
        return $row->reviewed_count > 0 && $row->evidence_status !== 'pending_review' ? 'Reviewed' : 'Under Review';
    }

    if (in_array($row->status, ['allocated', 'reallocated'], true)) {
        return 'Allocated';
    }

    return 'Pending Allocation';
}




    
    public function pluck(): \Illuminate\Support\Collection
    {
        return \App\Support\CrimeAccess::limit($this->getModelInstance()->newQuery(), 'cases.id')->pluck('case_name', 'id');
    }
  
    /**
 * Get cases that are not appeals and not already on appeal
 * 
 * @return array
 */
public function getNonAppealCases()
{
    return \App\Support\CrimeAccess::limit($this->getModelInstance()->newQuery(), 'cases.id')
        ->where('is_appeal_case', false)
        ->where('is_on_appeal', false)
        ->pluck('case_name', 'id')
        ->toArray();
}

}
