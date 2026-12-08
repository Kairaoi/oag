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
}
