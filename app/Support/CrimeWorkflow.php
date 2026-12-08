<?php

namespace App\Support;

/**
 * The criminal case workflow, as stages a case moves through. Each stage
 * groups the detailed labels CriminalCaseRepository::determineCaseStatus()
 * derives for a case, so the Crime Board and the case list always agree.
 *
 *   Register -> Allocate -> Accept -> Case review -> DPP review -> AG review
 *   -> Registry (file the charge, or return the file to Police) -> Court
 *   -> Appeal -> Closed      (Rejected is a side branch at Accept)
 *
 * The HOD of the Criminal Prosecution Division is the DPP (role dpp).
 */
class CrimeWorkflow
{
    public const STAGES = [
        'allocation' => [
            'label' => 'Awaiting Allocation',
            'who' => 'DPP',
            'icon' => 'fa-inbox',
            'color' => 'secondary',
            'statuses' => ['Pending Allocation'],
        ],
        'acceptance' => [
            'label' => 'Awaiting Acceptance',
            'who' => 'Lawyer',
            'icon' => 'fa-user-check',
            'color' => 'primary',
            'statuses' => ['Allocated'],
        ],
        'review' => [
            'label' => 'Case Review',
            'who' => 'Lawyer',
            'icon' => 'fa-clipboard-list',
            'color' => 'info',
            'statuses' => ['Under Review', 'Reviewed', 'Returned for Revision'],
        ],
        'dpp' => [
            'label' => 'DPP Review',
            'who' => 'DPP',
            'icon' => 'fa-user-tie',
            'color' => 'purple',
            'statuses' => ['With DPP', 'Returned by AG'],
        ],
        'ag' => [
            'label' => 'AG Review',
            'who' => 'AG',
            'icon' => 'fa-stamp',
            'color' => 'warning',
            'statuses' => ['Submitted to AG'],
        ],
        'registry' => [
            'label' => 'Registry',
            'who' => 'Registrar',
            'icon' => 'fa-paper-plane',
            'color' => 'teal',
            'statuses' => ['AG Approved', 'Approved — Return to Police', 'Waiting for Police', 'Dispatched'],
        ],
        'court' => [
            'label' => 'In Court',
            'who' => 'Lawyer',
            'icon' => 'fa-gavel',
            'color' => 'navy',
            'statuses' => ['Pending in Court', 'New Trial', 'Judgment Delivered', 'Judgment — Won', 'Judgment — Lost'],
        ],
        'appeal' => [
            'label' => 'Appeal',
            'who' => 'Lawyer',
            'icon' => 'fa-balance-scale',
            'color' => 'purple',
            'statuses' => ['Appealed', 'Court of Appeal', 'Appeal Decided', 'Appeal Withdrawn', 'Appeal Lodged by Accused', 'Appeal Allocated'],
        ],
        'closed' => [
            'label' => 'Closed',
            'who' => null,
            'icon' => 'fa-lock',
            'color' => 'success',
            'statuses' => ['Closed', 'Closed — Insufficient Evidence', 'Completed', 'Returned to Police'],
        ],
        'rejected' => [
            'label' => 'Rejected',
            'who' => 'DPP',
            'icon' => 'fa-times-circle',
            'color' => 'danger',
            'statuses' => ['Rejected'],
        ],
    ];

    /** Stage key for a derived case status label. */
    public static function stageFor(?string $caseStatus): string
    {
        foreach (self::STAGES as $key => $stage) {
            if (in_array($caseStatus, $stage['statuses'], true)) {
                return $key;
            }
        }

        return 'allocation';
    }

    /**
     * Who acts next on a case, e.g. "the DPP" or the lawyer's name; null when
     * nobody does. $row comes from CriminalCaseRepository::getForDataTable().
     */
    public static function waitingFor(object $row): ?string
    {
        $lawyer = $row->lawyer_name ?: 'the lawyer';

        // A change of lawyer can come at any stage; the new one accepts first.
        if (in_array($row->status, ['allocated', 'reallocated'], true)) {
            return "$lawyer to accept";
        }
        if ($row->status === 'rejected') {
            return 'the DPP to choose another lawyer';
        }
        if ($row->awaiting_police_return_id) {
            return 'the Police';
        }
        if ($row->status === 'closed' || $row->case_status === 'Returned to Police') {
            return null;
        }
        // An appeal to lodge, or the court's findings to record.
        if ($row->lodge_appeal_in || $row->findings_due_id) {
            return $lawyer;
        }

        return match ($row->case_status) {
            'Pending Allocation', 'With DPP', 'Returned by AG' => 'the DPP',
            'Under Review', 'Reviewed', 'Returned for Revision', 'Dispatched', 'Appeal Allocated' => $lawyer,
            'Submitted to AG' => 'the AG',
            'AG Approved', 'Approved — Return to Police' => 'the Registrar',
            'Pending in Court', 'New Trial' => 'the court',
            // Without an open appeal on record, the lawyer still has to enter it.
            'Appealed', 'Court of Appeal' => $row->open_appeal_id || $row->open_court_of_appeal_id ? 'the court' : $lawyer,
            'Appeal Lodged by Accused' => $row->latest_appeal_notice_status === 'with_ag' ? 'the AG' : 'the DPP',
            default => self::waitingForAfterJudgment($row, $lawyer),
        };
    }

    /**
     * A case's status as shown in lists: a closed case says how it ended, an
     * open one who acts next.
     *
     * @return array{0: string, 1: ?string} the label and the note under it
     */
    public static function statusText(object $row): array
    {
        $result = $row->status === 'closed' ? (['win' => 'won', 'lose' => 'lost'][$row->final_result] ?? null) : null;
        $waitingFor = self::waitingFor($row);

        return [
            $row->case_status . ($result && in_array($row->case_status, ['Closed', 'Completed'], true) ? ": $result" : ''),
            match (true) {
                $row->case_status === 'Waiting for Police' && $waitingFor === 'the Police' => null,
                $waitingFor !== null => "Waiting for $waitingFor",
                $result && $row->case_status === 'Returned to Police' => "The case was $result",
                default => null,
            },
        ];
    }

    private static function waitingForAfterJudgment(object $row, string $lawyer): ?string
    {
        return match (true) {
            $row->open_court_case_count > 0 => 'the court',
            // Procedure 16: the AG decides on an appeal, then the DPP passes it on or closes the case.
            $row->awaiting_ag_appeal, $row->latest_assessment_status === 'pending_ag' => 'the AG',
            $row->latest_assessment_status === 'returned' => $lawyer,
            in_array($row->latest_assessment_status, ['pending_hod', 'advised_by_ag'], true) => 'the DPP',
            $row->can_return_after_judgment => 'the Registrar',
            $row->can_close => 'the DPP',
            default => null,
        };
    }
}
