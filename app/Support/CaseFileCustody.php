<?php

namespace App\Support;

use App\Models\OAG\Crime\AgReview;
use App\Models\OAG\Crime\CaseFileReceipt;
use App\Models\OAG\Crime\CriminalCase;
use App\Models\OAG\Crime\PoliceReturn;
use App\Models\OAG\Crime\RegistryDispatch;
use Carbon\Carbon;

/**
 * Where a case's physical file is, derived from the workflow the system already
 * records. Every real step is a hand-off of the folder:
 *
 *   register → Registry → lawyer → DPP → AG → Registry → Court → Registry →
 *   lawyer → … → Police
 *
 * Nothing in the timeline is typed by hand, so it can never drift from what the
 * case actually did. The one manual touch is a light "the paper folder reached
 * here" confirmation ({@see CaseFileReceipt}), merged in so the page can flag
 * where paper and record disagree.
 */
class CaseFileCustody
{
    /** Canonical places the physical file can sit. */
    public const LOCATIONS = ['Registry', 'Lawyer', 'DPP', 'AG', 'Court', 'Police'];

    /**
     * The ordered custody timeline for a case, each step carrying its location,
     * date, a short detail, whether a physical receipt applies, and the receipt
     * if one exists. The latest dated step is marked `is_current`.
     *
     * @return array{steps: array<int,array<string,mixed>>, current: ?array<string,mixed>}
     */
    public static function timeline(CriminalCase $case): array
    {
        $steps = [];
        $date = fn ($v) => $v ? Carbon::parse($v) : null;

        // 1. Registered — the Registry opens the file.
        $steps[] = [
            'key' => 'registered',
            'label' => 'Registered',
            'location' => 'Registry',
            'holder' => null,
            'date' => $date($case->created_at),
            'actor' => null,
            'detail' => 'Case registered with the Registry.',
            'confirmable' => false,
        ];

        // 2. Allocated to a lawyer. The lawyer's acceptance is the real receipt,
        //    so no separate physical confirm is needed once accepted.
        if ($case->lawyer_id || $case->date_of_allocation) {
            $accepted = $date($case->accepted_at);
            $steps[] = [
                'key' => 'allocated',
                'label' => 'Allocated to lawyer',
                'location' => 'Lawyer',
                'holder' => optional($case->lawyer)->name,
                'date' => $date($case->date_of_allocation),
                'actor' => optional($case->allocatedBy)->name,
                'detail' => $accepted
                    ? 'Accepted by the lawyer on ' . $accepted->format('j M Y') . '.'
                    : 'Awaiting the lawyer\'s acceptance.',
                'confirmable' => ! $accepted,
            ];
        }

        // 3–5. Each submission to the DPP and on to the AG.
        $reviews = AgReview::where('case_id', $case->id)
            ->orderBy('submitted_at')->orderBy('id')->get();
        foreach ($reviews as $r) {
            if ($r->submitted_at) {
                $steps[] = [
                    'key' => 'submitted_dpp:' . $r->id,
                    'label' => 'Submitted to the DPP',
                    'location' => 'DPP',
                    'holder' => null,
                    'date' => $date($r->submitted_at),
                    'actor' => optional($r->submittedBy)->name,
                    'detail' => 'Brief and charge submitted to the DPP.',
                    'confirmable' => true,
                ];
            }
            if ($r->forwarded_to_ag_at) {
                $steps[] = [
                    'key' => 'forwarded_ag:' . $r->id,
                    'label' => 'Forwarded to the AG',
                    'location' => 'AG',
                    'holder' => null,
                    'date' => $date($r->forwarded_to_ag_at),
                    'actor' => optional($r->dpp)->name,
                    'detail' => 'Forwarded by the DPP to the AG for decision.',
                    'confirmable' => true,
                ];
            }
            if ($r->decision_date && $r->ag_decision) {
                $approved = $r->ag_decision === 'approved';
                $steps[] = [
                    'key' => 'ag_decision:' . $r->id,
                    'label' => $approved ? 'AG approved — returned to Registry' : 'AG returned to the DPP',
                    'location' => $approved ? 'Registry' : 'DPP',
                    'holder' => null,
                    'date' => $date($r->decision_date),
                    'actor' => null,
                    'detail' => $approved
                        ? 'The AG approved the charge; the file goes back to the Registry to file in court.'
                        : 'The AG returned the file to the DPP.',
                    'confirmable' => true,
                ];
            }
        }

        // 6–8. Filing the charge in court, the signed copy coming back, and the
        //       file being handed to the lawyer.
        $dispatches = RegistryDispatch::where('case_id', $case->id)
            ->orderBy('date_dispatched')->orderBy('id')->get();
        foreach ($dispatches as $d) {
            if ($d->date_dispatched) {
                $steps[] = [
                    'key' => 'filed_court:' . $d->id,
                    'label' => 'Charge filed in court',
                    'location' => 'Court',
                    'holder' => $d->dispatched_to,
                    'date' => $date($d->date_dispatched),
                    'actor' => optional($d->dispatchedBy)->name,
                    'detail' => 'The signed charge was filed in court.',
                    'confirmable' => true,
                ];
            }
            if ($d->copy_returned_at) {
                $steps[] = [
                    'key' => 'copy_returned:' . $d->id,
                    'label' => 'Signed copy returned',
                    'location' => 'Registry',
                    'holder' => null,
                    'date' => $date($d->copy_returned_at),
                    'actor' => null,
                    'detail' => 'The court returned the sealed copy to the Registry.',
                    'confirmable' => false,
                ];
            }
            if ($d->given_to_lawyer_at) {
                $steps[] = [
                    'key' => 'given_lawyer:' . $d->id,
                    'label' => 'Handed to the lawyer',
                    'location' => 'Lawyer',
                    'holder' => optional($case->lawyer)->name,
                    'date' => $date($d->given_to_lawyer_at),
                    'actor' => null,
                    'detail' => 'The Registry handed the file back to the lawyer.',
                    'confirmable' => true,
                ];
            }
        }

        // 9. Returned to the police. Their receipt back is the real confirmation.
        $returns = PoliceReturn::where('case_id', $case->id)
            ->orderBy('date_returned')->orderBy('id')->get();
        foreach ($returns as $pr) {
            if ($pr->date_returned) {
                $back = $date($pr->received_back_at);
                $steps[] = [
                    'key' => 'returned_police:' . $pr->id,
                    'label' => 'Returned to the police',
                    'location' => 'Police',
                    'holder' => $pr->received_by,
                    'date' => $date($pr->date_returned),
                    'actor' => optional($pr->returnedBy)->name,
                    'detail' => ($pr->reasonLabel() ? $pr->reasonLabel() . '. ' : '')
                        . ($back ? 'Confirmed received by the police on ' . $back->format('j M Y') . '.' : 'Awaiting the police\'s confirmation.'),
                    'confirmable' => false,
                ];
            }
        }

        // Fill each step's "from" (the previous step's location) and merge in any
        // physical-receipt confirmations.
        $receipts = CaseFileReceipt::where('case_id', $case->id)
            ->with('confirmedBy')->get()->keyBy('step_key');

        $previous = null;
        foreach ($steps as $i => $step) {
            $steps[$i]['from'] = $previous;
            $steps[$i]['receipt'] = $receipts->get($step['key']);
            $steps[$i]['is_current'] = false;
            $previous = $step['location'];
        }

        // The file is wherever the latest dated step put it. Steps are already in
        // workflow order, and dates mix day-only and timestamped values, so
        // compare on the calendar day and let the later workflow step win a tie.
        $currentIndex = null;
        $latest = null;
        foreach ($steps as $i => $step) {
            if (! $step['date']) {
                continue;
            }
            $day = $step['date']->copy()->startOfDay();
            if ($latest === null || $day->greaterThanOrEqualTo($latest)) {
                $latest = $day;
                $currentIndex = $i;
            }
        }
        if ($currentIndex !== null) {
            $steps[$currentIndex]['is_current'] = true;
        }

        return [
            'steps' => $steps,
            'current' => $currentIndex !== null ? $steps[$currentIndex] : null,
        ];
    }
}
