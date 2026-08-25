@extends('layouts.app')

@section('content')
@include('partials.crime-page-theme')
<div class="container mt-5">
    <!-- Breadcrumbs -->
    <nav aria-label="breadcrumb">

        {{ Breadcrumbs::render() }}

    </nav>

    <!-- Heading -->
    <h2 class="page-heading mb-4">
        Criminal Cases
    </h2>

    <!-- Create Button -->
    @can('Create:Case')
    <div class="mb-3">
        <a href="{{ route('crime.criminalCase.create') }}" class="btn btn-action">
            <i class="fas fa-plus-circle me-2"></i> Create New Criminal Case
        </a>
    </div>
    @endcan

    <!-- Table -->
    <div class="table-responsive shadow-lg rounded-3 page-card">
        <table class="table table-striped table-hover" id="criminal-case-table">
            <thead class="thead-dark">
                <tr>
                    <th>ID</th>
                    <th>Police Case File Number</th>
                    <th>Case Name</th>
                    <th>Date File Received</th>
                    <th>Date of Incident</th>
                    <th>Island</th>
                    <th>Counsel</th>
                    <th>Accused</th>
                    <th>Victim</th>
                    <th>Victim Island</th>
                    <th>Reviewer Action</th>
                    <th>Case Status</th>
                    <th>Charge Filed Date</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</div>

<!-- Rejection Modal -->
<div class="modal fade" id="rejectionModal" tabindex="-1" aria-labelledby="rejectionModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" id="rejectionForm">
            @csrf
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Reject Case</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <label for="rejection_reason">Reason for Rejection:</label>
                    <textarea name="rejection_reason" id="rejection_reason" class="form-control" rows="4" required></textarea>
                    <input type="hidden" name="case_id" id="case_id">
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-danger">Submit Rejection</button>
                </div>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<!-- DataTables Scripts -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.datatables.net/1.10.25/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/buttons/1.7.1/js/dataTables.buttons.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.2.2/jszip.min.js"></script>
<script src="https://cdn.datatables.net/buttons/1.7.1/js/buttons.html5.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.70/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.70/vfs_fonts.js"></script>

<!-- DataTables CSS -->
<link rel="stylesheet" href="https://cdn.datatables.net/1.10.25/css/jquery.dataTables.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/1.7.1/css/buttons.dataTables.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">

<!-- Custom Styles -->
<style>
    /* General table styling */
    #criminal-case-table {
        font-size: 0.9rem;
    }

    /* Narrow, left-aligned column headers — long labels wrap onto stacked
       lines (e.g. "Police" / "Case" / "File" / "Number") instead of forcing
       the column wide, so the whole table takes up less horizontal space. */
    #criminal-case-table thead th {
        white-space: normal;
        text-align: left;
        vertical-align: top;
        max-width: 90px;
        padding: 8px 6px;
    }

    /* Freeze the leftmost (ID) column so it stays visible while the
       table scrolls horizontally through the rest of the columns. */
    #criminal-case-table th:first-child,
    #criminal-case-table td:first-child {
        position: sticky;
        left: 0;
        z-index: 2;
        box-shadow: 2px 0 4px -2px rgba(0,0,0,0.25);
    }

    #criminal-case-table thead th:first-child {
        z-index: 3;
        background-color: #212529;
    }

    #criminal-case-table tbody td:first-child {
        background-color: #fff;
    }

    #criminal-case-table.table-striped tbody tr:nth-of-type(odd) td:first-child {
        background-color: #f2f2f2;
    }

    /* Button Styling */
    .btn-action {
        transition: all 0.3s ease;
        border-radius: 20px;
        font-weight: 500;
        box-shadow: 0 2px 5px rgba(0,0,0,0.15);
        padding: 0.05rem 0.45rem;
        font-size: 0.7rem;
        line-height: 1.3;
    }
    
    .btn-accept {
        background-color: #28a745; 
        color: white; 
    }
    
    .btn-accept:hover {
        background-color: #218838; 
        transform: translateY(-2px); 
        box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2);
    }
    
    .btn-reject {
        background-color: #dc3545; 
        color: white; 
    }
    
    .btn-reject:hover {
        background-color: #c82333; 
        transform: translateY(-2px); 
        box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2);
    }
    
    /* Dropdown styling */
    .dropdown-menu {
        z-index: 9999 !important;
        box-shadow: 0 10px 25px rgba(0,0,0,0.15);
        border: none;
        border-radius: 0.5rem;
    }
    
    .dropdown-item {
        padding: 0.65rem 1.5rem;
        transition: all 0.2s ease;
    }
    
    .dropdown-item:hover {
        background-color: #f8f9fa;
        transform: translateX(5px);
    }
    
    .dropdown-item i {
        margin-right: 0.5rem;
        width: 1rem;
        text-align: center;
    }
    
    .dropdown-divider {
        margin: 0.25rem 0;
    }
    
    .dropdown-header {
        background-color: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        padding: 0.75rem 1rem;
        font-weight: 600;
    }
    
    /* Related Records Button & Panel */
    .btn-related {
        background: linear-gradient(135deg, #4299e1, #3182ce);
        border: none;
        color: white;
        font-weight: 500;
        padding: 0.5rem 1rem;
        border-radius: 0.5rem;
        transition: all 0.3s ease;
        box-shadow: 0 4px 6px rgba(50, 50, 93, 0.11);
    }
    
    .btn-related:hover {
        box-shadow: 0 7px 14px rgba(50, 50, 93, 0.15);
        transform: translateY(-1px);
    }

    .btn-workflow {
        background: linear-gradient(135deg, #38a169, #2f855a);
        border: none;
        color: white;
        font-weight: 500;
        padding: 0.5rem 1rem;
        border-radius: 0.5rem;
        transition: all 0.3s ease;
        box-shadow: 0 4px 6px rgba(50, 50, 93, 0.11);
    }

    .btn-workflow:hover {
        color: white;
        box-shadow: 0 7px 14px rgba(50, 50, 93, 0.15);
        transform: translateY(-1px);
    }

    .btn-actions-compact {
        padding: 0.3rem 0.6rem;
        font-size: 0.85rem;
    }

    .record-item {
        transition: all 0.2s ease;
        border-radius: 0;
        border-left: 3px solid transparent;
    }

    .record-item:hover {
        background-color: #f7fafc;
        border-left-color: #4299e1;
    }

    .icon-wrapper {
        width: 32px;
        height: 32px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 8px;
        flex-shrink: 0;
    }

    /* Badge styling */
    .badge {
        font-weight: normal;
        padding: 0.35em 0.65em;
        border-radius: 10px;
    }
    
    /* Custom badge colors */
    .bg-purple {
        background-color: #6f42c1 !important;
    }
    
    /* Responsive handling */
    @media (max-width: 992px) {
        .dropdown-menu {
            max-width: 100vw;
            min-width: 280px !important;
        }
        
        .table-responsive {
            overflow-x: auto !important;
        }
        
        .action-btn-container {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }
        
        .action-btn-container .btn {
            width: 100%;
        }
    }
    
    /* Fix for dropdown positioning */
    .dropdown-menu-end {
        right: 0;
        left: auto !important;
    }
    
    /* Make table scrollable on small screens */
    @media (max-width: 768px) {
        .table-responsive {
            max-width: 100%;
            overflow-x: auto;
        }
        
        #criminal-case-table {
            min-width: 800px;
        }
    }
    
</style>

<script>
    const userRoles = {
        canCaseReview: {{ auth()->user()->hasRole('user') ? 'true' : 'false' }},
        canCourtCase: {{ auth()->user()->can('RecordCourtCase:Case') ? 'true' : 'false' }},
        canReallocate: {{ auth()->user()->can('Reallocate:Case') ? 'true' : 'false' }},
        // Filing the first Appeal allocates the lawyer who handles it —
        // normally a DPP action, but the AG can also allocate direct for a
        // won-and-appealed case (per the OAG procedure). Court of Appeal
        // remains the lawyer's own escalation of an appeal already
        // allocated to them.
        canAllocateAppeal: {{ auth()->user()->can('AllocateAppeal:Case') ? 'true' : 'false' }},
        canCourtOfAppeal: {{ auth()->user()->can('RecordCourtOfAppeal:Case') ? 'true' : 'false' }},
        canallocate: {{ auth()->user()->can('Allocate:Case') ? 'true' : 'false' }},
        canDppFinalize: {{ auth()->user()->can('Review:Case') ? 'true' : 'false' }},
        canSubmitToAg: {{ auth()->user()->can('Review:Case') ? 'true' : 'false' }},
        canFileAppealGrounds: {{ auth()->user()->can('DecideAppealGrounds:Case') ? 'true' : 'false' }},
        canDispatch: {{ auth()->user()->can('FileCourtCase:Case') ? 'true' : 'false' }},
        canRegistrarReturn: {{ auth()->user()->can('RecordClosure:Case') ? 'true' : 'false' }},
        canLawClerkReturn: {{ auth()->user()->can('ReturnMagistratesReferral:Case') ? 'true' : 'false' }},
        canCourtCaseReturn: {{ auth()->user()->can('RecordCourtCaseClosure:Case') ? 'true' : 'false' }},
        canViewRelatedRecords: {{ (auth()->user()->hasRole('user') || auth()->user()->hasRole('super_admin') || auth()->user()->hasRole('dpp')) ? 'true' : 'false' }},
    };

    // Define route URLs for cleaner code
    const routeUrls = {
        edit: @json(route('crime.criminalCase.edit', ':id')),
        show: @json(route('crime.criminalCase.show', ':id')),
        caseReview: @json(route('crime.CaseReview.create', ':id')),
        courtCase: @json(route('crime.CourtCase.create', ':id')),
        allocate: @json(route('crime.criminalCase.allocateForm', ':id')),
        reallocate: @json(route('crime.criminalCase.showReallocationForm', ':id')),
        appeal: @json(route('crime.appeal.create', ':id')),
        courtOfAppeal: @json(route('crime.courtOfAppeal.create', ':id')),
        agReview: @json(route('crime.AgReview.create', ':id')),
        registryDispatch: @json(route('crime.RegistryDispatch.create', ':id')),
        destroy: @json(route('crime.criminalCase.destroy', ':id')),
        reviewedCases: @json(route('crime.casereview.reviewed', ':id')),
        courtCases: @json(route('crime.courtcase', ':id')),
        appealCases: @json(route('crime.appealcase', ':id')),
        courtOfAppealCases: @json(route('crime.courtofappealcase', ':id')),
        relatedRecords: @json(route('crime.relatedRecords', ':id')),
        dppFinalize: @json(route('crime.CaseReview.dppFinalizeForm', ':id')),
        returnToPolice: @json(route('crime.CaseReview.returnToPolice', ':id')),
        courtCaseReturnToPolice: @json(route('crime.court-cases.returnToPolice', ':id')),
        appealGroundsCreate: @json(route('crime.appeal-grounds-reviews.create', ':courtCaseId')),
    };
</script>

<script>
$(document).ready(function () {
    // The table sits inside a scrollable .table-responsive container, which
    // clips any dropdown-menu positioned with Bootstrap's default "absolute"
    // Popper strategy the moment it would overflow that container's bounds
    // (horizontally or vertically). Rendering the menu with "fixed" strategy
    // instead positions it relative to the viewport, so it floats freely above
    // the table and its scrollbars — Popper also handles flipping it above/below
    // and repositioning on scroll/resize automatically, so no manual dropup
    // class juggling is needed anymore.
    function initDropdowns() {
        document.querySelectorAll('#criminal-case-table [data-bs-toggle="dropdown"]').forEach(function (toggleEl) {
            const existing = bootstrap.Dropdown.getInstance(toggleEl);
            if (existing) {
                existing.dispose();
            }

            new bootstrap.Dropdown(toggleEl, {
                popperConfig: (defaultBsPopperConfig) => ({
                    ...defaultBsPopperConfig,
                    strategy: 'fixed',
                }),
            });
        });
    }

    // DataTable initialization
    const table = $('#criminal-case-table').DataTable({
        processing: true,
        serverSide: true,
        destroy: true,
        ajax: '{{ route('crime.criminalCase.datatables') }}',
        autoWidth: false,
        columns: [
            { data: 'id' },
            { data: 'case_file_number' },
            { data: 'case_name' },
            { data: 'date_file_received', render: data => data ? new Date(data).toLocaleDateString() : '' },
            { data: 'date_of_incident', render: data => data ? new Date(data).toLocaleDateString() : '' },
            { data: 'island_name', defaultContent: '' },
            { data: 'lawyer_name', defaultContent: '' },
            {
                data: 'accused_names',
                render: function(names) {
                    if (!names) {
                        return '<span class="badge bg-danger" title="No accused added yet">None added</span>';
                    }
                    return names;
                }
            },
            {
                data: 'victim_names',
                defaultContent: '<span class="text-muted">&mdash;</span>',
                render: function(names) {
                    return names ? names : '<span class="text-muted">&mdash;</span>';
                }
            },
            {
                data: 'victim_islands',
                defaultContent: '<span class="text-muted">&mdash;</span>',
                render: function(islands) {
                    return islands ? islands : '<span class="text-muted">&mdash;</span>';
                }
            },
            {
                data: null,
                render: function(row) {
                    let statusLabel = '';
                    let actionButtons = '';
                    let status = row.status || '';

                    @if (!auth()->user()->hasRole('user'))
                        if (status === 'accepted') {
                            statusLabel = '<span class="badge bg-success">Accepted</span>';
                        } else if (status === 'rejected') {
                            statusLabel = '<span class="badge bg-danger">Rejected</span>';
                        } else if (status === 'allocated') {
                            statusLabel = '<span class="badge bg-primary">Allocated</span>';
                        } else if (status === 'reallocated') {
                            statusLabel = '<span class="badge bg-info">Reallocated</span>';
                        } else if (status === 'closed') {
                            statusLabel = '<span class="badge bg-secondary">Closed</span>';
                        } else {
                            statusLabel = '<span class="badge bg-warning">Pending</span>';
                        }
                    @else
                        if (status === 'accepted') {
                            statusLabel = '<span class="badge bg-success">Accepted</span>';
                        } else if (status === 'rejected') {
                            statusLabel = '<span class="badge bg-danger">Rejected</span>';
                        } else if (status === 'allocated') {
                            statusLabel = '<span class="badge bg-primary">Allocated</span>';
                        } else if (status === 'reallocated') {
                            statusLabel = '<span class="badge bg-primary">Reallocated</span>';
                        } else if (status === 'closed') {
                            statusLabel = '<span class="badge bg-secondary">Closed</span>';
                        } else {
                            statusLabel = '<span class="badge bg-secondary">N/A</span>';
                        }
                    @endif

                    @if(auth()->user()->can('AcceptReject:Case'))
                        if (status === 'allocated' || status === 'reallocated') {
                            actionButtons = `
                                <div class="d-flex gap-2 mt-2">
                                    <button class="btn btn-action btn-accept" onclick="handleCaseAction(${row.id}, 'accept')">
                                        <i class="fas fa-check"></i> Accept
                                    </button>
                                    <button class="btn btn-action btn-reject" data-bs-toggle="modal" data-bs-target="#rejectionModal" data-bs-case-id="${row.id}">
                                        <i class="fas fa-times"></i> Reject
                                    </button>
                                </div>`;
                        }
                    @endif

                    return statusLabel + actionButtons;
                }
            },
            {
                data: 'case_status',
                render: function(caseStatus) {
                    const badgeClasses = {
                        'Completed': 'bg-success',
                        'Judgment Delivered': 'bg-warning',
                        'Pending in Court': 'bg-primary',
                        'Appealed': 'bg-purple',
                        'Appeal — Pending DPP Filing': 'bg-purple',
                        'Court of Appeal': 'bg-danger',
                        'Appeal Withdrawn': 'bg-secondary',
                        'Pending AG Grounds Review': 'bg-warning',
                        'Rejected': 'bg-danger',
                        'Under Review': 'bg-info',
                        'Brief Submitted — Pending DPP Review': 'bg-info',
                        'Returned by DPP for Revision': 'bg-danger',
                        'Finalized — Pending AG Submission': 'bg-info',
                        'Allocated': 'bg-primary',
                        'Pending Allocation': 'bg-warning',
                        'Returned — Further Action Required': 'bg-warning',
                        'Closed — Insufficient Evidence': 'bg-secondary',
                        'Returned to Police for Magistrate\'s Court Prosecution': 'bg-secondary',
                        'Awaiting AG Decision': 'bg-info',
                        'Returned by AG — Pending DPP': 'bg-danger',
                        'AG Approved Closure — Pending Registry': 'bg-warning',
                        'AG Approved Referral — Pending Law Clerk': 'bg-warning',
                        'Charge Signed — Pending Court Filing': 'bg-success',
                        'Charge Filed in Court': 'bg-primary',
                    };
                    // Hovering the badge explains what this status means and,
                    // where relevant, who's expected to act on it next — the
                    // status text alone (e.g. "Pending AG Grounds Review")
                    // didn't say *who* that was waiting on.
                    const statusExplanations = {
                        'Pending': 'Case has just been created — waiting on DPP to allocate it to a lawyer.',
                        'Allocated': 'Allocated to a lawyer — waiting on them to accept or reject it.',
                        'Rejected': 'The allocated lawyer rejected this case — waiting on DPP to reallocate it.',
                        'Reallocated': 'Reallocated to a new lawyer — waiting on them to accept or reject it.',
                        'Under Review': 'Accepted by the lawyer — they\'re preparing the brief & charge.',
                        'Brief Submitted — Pending DPP Review': 'Lawyer submitted the brief & charge — waiting on DPP to finalize it.',
                        'Returned by DPP for Revision': 'DPP sent it back — waiting on the lawyer to revise and resubmit.',
                        'Finalized — Pending AG Submission': 'DPP finalized the brief — ready for DPP to submit to the AG.',
                        'Awaiting AG Decision': 'Submitted to the AG — waiting on their decision.',
                        'Returned by AG — Pending DPP': 'AG had comments — waiting on DPP to relay them to the lawyer.',
                        'AG Approved Closure — Pending Registry': 'AG approved closing this (insufficient evidence) — waiting on the Registry to record it and return the file to Police.',
                        'AG Approved Referral — Pending Law Clerk': 'AG approved the Magistrate\'s Court referral — waiting on the Law Clerk to record it and return the file to Police.',
                        'Charge Signed — Pending Court Filing': 'AG signed the charge — waiting on the Law Clerk to file it in Court.',
                        'Charge Filed in Court': 'Charge has been filed — waiting on a court hearing and judgment.',
                        'Pending in Court': 'Charge has been filed — waiting on a court hearing and judgment.',
                        'Closed — Insufficient Evidence': 'Closed and returned to Police — insufficient evidence to prosecute.',
                        'Returned to Police for Magistrate\'s Court Prosecution': 'Returned to Police to prosecute in the Magistrate\'s Court.',
                        'Judgment Delivered': 'Court judgment recorded — if won, waiting on the lawyer/Law Clerk to return the file to Police to close it out; if lost, waiting on the AG\'s grounds-for-appeal decision.',
                        'Pending AG Grounds Review': 'Case was lost in court — waiting on the AG to decide whether there are grounds to appeal.',
                        'Appeal — Pending DPP Filing': 'Eligible for appeal (grounds found, or the other party appealed a win) — waiting on DPP to allocate the appeal to a lawyer (AG can also allocate direct for a won-and-appealed case).',
                        'Appealed': 'Appeal allocated to a lawyer — waiting on them to work it.',
                        'Court of Appeal': 'Escalated to the Court of Appeal — waiting on the final outcome.',
                        'Appeal Withdrawn': 'The appeal was withdrawn — no further action.',
                        'Completed': 'This case is closed — no further action needed.',
                    };
                    const badgeClass = badgeClasses[caseStatus] || 'bg-secondary';
                    const explanation = statusExplanations[caseStatus] || caseStatus;
                    return `<span class="badge ${badgeClass}" style="cursor: help;" title="${explanation.replace(/"/g, '&quot;')}">${caseStatus}</span>`;
                }
            },
            {
                data: 'date_dispatched',
                defaultContent: '',
                render: data => data ? new Date(data).toLocaleDateString() : ''
            },
            {
                data: null,
                className: 'position-relative',
                orderable: false,
                searchable: false,
                render: function(row) {
                    const canReviewNow = userRoles.canCaseReview && row.status === 'accepted';
                    // Court Case now also requires the charge to have been
                    // filed in Court by the Law Clerk — see
                    // AuthorizesCriminalCase::assertCaseIsDispatched().
                    const canCourtCaseNow = userRoles.canCourtCase && row.status === 'accepted' && row.registry_dispatch_count > 0;
                    const canAllocateNow = userRoles.canallocate && row.status === 'pending';
                    const canReallocateNow = userRoles.canReallocate && row.status === 'rejected';

                    // DPP finalizes the lawyer's brief & charge (or returns it
                    // for revision) once one has been submitted and is
                    // awaiting DPP review.
                    const canDppFinalizeNow = userRoles.canDppFinalize && row.status === 'accepted'
                        && row.reviewed_count > 0 && row.dpp_status === 'pending';

                    // DPP submits to the AG only once the brief is finalized
                    // and not already submitted (or the last round was
                    // rejected, in which case DPP re-finalizes and resubmits).
                    const canSubmitToAgNow = userRoles.canSubmitToAg && row.status === 'accepted'
                        && row.dpp_status === 'finalized'
                        && (!row.latest_ag_decision || row.latest_ag_decision === 'rejected');

                    // Charge Filing only applies to the sufficient-evidence
                    // track — insufficient evidence / Magistrate's Court cases
                    // never reach Court, they return to Police instead.
                    const canDispatchNow = userRoles.canDispatch && row.latest_ag_decision === 'approved'
                        && row.evidence_status === 'sufficient_evidence' && !row.registry_dispatch_count;

                    // Registry records & returns an AG-approved
                    // insufficient-evidence closure to Police.
                    const canRegistrarReturnNow = userRoles.canRegistrarReturn && row.latest_ag_decision === 'approved'
                        && row.evidence_status === 'insufficient_evidence' && !row.registry_recorded_at;

                    // Law Clerk records & returns an AG-approved Magistrate's
                    // Court referral to Police.
                    const canLawClerkReturnNow = userRoles.canLawClerkReturn && row.latest_ag_decision === 'approved'
                        && row.evidence_status === 'triable_magistrates_court' && !row.registry_recorded_at;

                    // The AG decides whether OAG has grounds to appeal a lost,
                    // judged court case — once, after judgment.
                    const canFileAppealGroundsNow = userRoles.canFileAppealGrounds
                        && row.latest_court_case_outcome === 'lose' && row.latest_judged_court_case_id
                        && !row.latest_grounds_decision;

                    // DPP allocates a lawyer to handle an appeal once one
                    // becomes eligible — the other party appealed OAG's win,
                    // or the AG found grounds to appeal OAG's loss — and it
                    // hasn't been filed yet.
                    const canAllocateAppealNow = userRoles.canAllocateAppeal && !row.appeal_count
                        && ((row.latest_court_case_outcome === 'win' && row.flagged_appealed_court_case_count > 0)
                            || (row.latest_court_case_outcome === 'lose' && row.latest_grounds_decision === 'grounds_exist'));

                    // Court of Appeal remains the lawyer's own escalation of
                    // an appeal already allocated to them.
                    const canCourtOfAppealNow = userRoles.canCourtOfAppeal && row.status === 'accepted' && row.appeal_count > 0;

                    // Law Clerk records & returns a WON, judged case's file to
                    // Police, closing it out — independent of whether the
                    // other party has (or hasn't) appealed.
                    const canCourtCaseReturnNow = userRoles.canCourtCaseReturn
                        && row.latest_court_case_outcome === 'win' && row.latest_judged_court_case_id
                        && !row.court_case_returned_to_police;

                    const hasWorkflowItems = canReviewNow || canCourtCaseNow || canAllocateNow || canReallocateNow
                        || canDppFinalizeNow || canSubmitToAgNow || canDispatchNow || canRegistrarReturnNow
                        || canLawClerkReturnNow || canFileAppealGroundsNow || canAllocateAppealNow || canCourtOfAppealNow
                        || canCourtCaseReturnNow;

                    // Record actions dropdown: Edit / Show / Delete only
                    let actions = `<div class="d-md-flex gap-2">`;

                    // Edit/Show/Delete are hidden until the case is accepted,
                    // matching the Workflow dropdown — nothing here to act on
                    // for a case that's still pending/allocated/rejected.
                    if (row.status === 'accepted') {
                        actions += `
                        <!-- Record Actions Dropdown -->
                        <div class="dropdown mb-2 mb-md-0">
                            <button class="btn btn-primary btn-sm dropdown-toggle btn-actions-compact" type="button" id="actionsDropdown${row.id}" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="fas fa-cog me-1"></i> Actions
                            </button>
                            <ul class="dropdown-menu shadow" aria-labelledby="actionsDropdown${row.id}">
                                <li><a class="dropdown-item" href="${routeUrls.edit.replace(':id', row.id)}">
                                    <i class="fas fa-edit text-primary"></i> Edit
                                </a></li>
                                <li><a class="dropdown-item" href="${routeUrls.show.replace(':id', row.id)}">
                                    <i class="fas fa-eye text-info"></i> Show
                                </a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li>
                                    <a class="dropdown-item text-danger" href="#" onclick="event.preventDefault(); if(confirm('Are you sure?')) document.getElementById('delete-form-${row.id}').submit();">
                                        <i class="fas fa-trash-alt text-danger"></i> Delete
                                    </a>
                                    <form id="delete-form-${row.id}" action="${routeUrls.destroy.replace(':id', row.id)}" method="POST" class="d-none">
                                        @csrf @method('DELETE')
                                    </form>
                                </li>
                            </ul>
                        </div>`;
                    }

                    // Workflow Actions Dropdown: Case Review / Court Case / Allocate / Reallocate / Appeal / Court of Appeal
                    if (hasWorkflowItems) {
                        actions += `
                        <div class="dropdown mb-2 mb-md-0">
                            <button class="btn btn-workflow dropdown-toggle" type="button" id="workflowDropdown${row.id}" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="fas fa-diagram-project me-1"></i> Workflow
                            </button>
                            <ul class="dropdown-menu shadow" aria-labelledby="workflowDropdown${row.id}">`;

                        if (canReviewNow) {
                            actions += `<li>
                                <a class="dropdown-item d-flex justify-content-between align-items-center" href="${routeUrls.caseReview.replace(':id', row.id)}">
                                    <span><i class="fas fa-clipboard-check text-success"></i> Case Review</span>
                                    ${row.reviewed_count > 0 ? '<span class="badge bg-success">✓</span>' : ''}
                                </a>
                            </li>`;
                        }

                        if (canDppFinalizeNow) {
                            actions += `<li>
                                <a class="dropdown-item d-flex justify-content-between align-items-center" href="${routeUrls.dppFinalize.replace(':id', row.review_id)}">
                                    <span><i class="fas fa-user-tie text-info"></i> DPP Review</span>
                                </a>
                            </li>`;
                        }

                        if (canSubmitToAgNow) {
                            actions += `<li>
                                <a class="dropdown-item d-flex justify-content-between align-items-center" href="${routeUrls.agReview.replace(':id', row.id)}">
                                    <span><i class="fas fa-landmark text-info"></i> Submit to AG</span>
                                    ${row.latest_ag_decision ? '<span class="badge bg-info">✓</span>' : ''}
                                </a>
                            </li>`;
                        }

                        if (canDispatchNow) {
                            actions += `<li>
                                <a class="dropdown-item d-flex justify-content-between align-items-center" href="${routeUrls.registryDispatch.replace(':id', row.id)}">
                                    <span><i class="fas fa-paper-plane text-primary"></i> File Charge in Court</span>
                                    ${row.registry_dispatch_count > 0 ? '<span class="badge bg-primary">✓</span>' : ''}
                                </a>
                            </li>`;
                        }

                        if (canRegistrarReturnNow || canLawClerkReturnNow) {
                            actions += `<li>
                                <a class="dropdown-item d-flex justify-content-between align-items-center" href="#"
                                   onclick="event.preventDefault(); if(confirm('Record this case and return the file to Police?')) document.getElementById('return-to-police-form-${row.id}').submit();">
                                    <span><i class="fas fa-undo text-secondary"></i> Return to Police</span>
                                </a>
                                <form id="return-to-police-form-${row.id}" action="${routeUrls.returnToPolice.replace(':id', row.review_id)}" method="POST" class="d-none">
                                    @csrf
                                </form>
                            </li>`;
                        }

                        if (canCourtCaseReturnNow) {
                            actions += `<li>
                                <a class="dropdown-item d-flex justify-content-between align-items-center" href="#"
                                   onclick="event.preventDefault(); if(confirm('Record this won case and return the file to Police?')) document.getElementById('court-case-return-to-police-form-${row.id}').submit();">
                                    <span><i class="fas fa-undo text-secondary"></i> Return to Police</span>
                                </a>
                                <form id="court-case-return-to-police-form-${row.id}" action="${routeUrls.courtCaseReturnToPolice.replace(':id', row.latest_judged_court_case_id)}" method="POST" class="d-none">
                                    @csrf
                                </form>
                            </li>`;
                        }

                        if (canFileAppealGroundsNow) {
                            actions += `<li>
                                <a class="dropdown-item d-flex justify-content-between align-items-center" href="${routeUrls.appealGroundsCreate.replace(':courtCaseId', row.latest_judged_court_case_id)}">
                                    <span><i class="fas fa-balance-scale text-danger"></i> Grounds for Appeal</span>
                                </a>
                            </li>`;
                        }

                        if (canAllocateAppealNow) {
                            actions += `<li>
                                <a class="dropdown-item d-flex justify-content-between align-items-center" href="${routeUrls.appeal.replace(':id', row.id)}">
                                    <span><i class="fas fa-balance-scale text-danger"></i> Allocate Appeal</span>
                                </a>
                            </li>`;
                        }

                        if (canCourtCaseNow) {
                            actions += `<li>
                                <a class="dropdown-item d-flex justify-content-between align-items-center" href="${routeUrls.courtCase.replace(':id', row.id)}">
                                    <span><i class="fas fa-gavel text-warning"></i> Court Case</span>
                                    ${row.court_case_count > 0 ? '<span class="badge bg-warning">✓</span>' : ''}
                                </a>
                            </li>`;
                        }

                        if (canAllocateNow) {
                            actions += `<li><a class="dropdown-item" href="${routeUrls.allocate.replace(':id', row.id)}">
                                <i class="fas fa-user-check text-primary"></i> Case Allocation
                            </a></li>`;
                        }

                        if (canReallocateNow) {
                            actions += `<li><a class="dropdown-item" href="${routeUrls.reallocate.replace(':id', row.id)}">
                                <i class="fas fa-exchange-alt text-info"></i> Case Reallocate
                            </a></li>`;
                        }

                        if (canCourtOfAppealNow) {
                            actions += `<li>
                                <a class="dropdown-item d-flex justify-content-between align-items-center" href="${routeUrls.courtOfAppeal.replace(':id', row.id)}">
                                    <span><i class="fas fa-balance-scale text-danger"></i> Court of Appeal</span>
                                    ${row.court_of_appeal_count > 0 ? '<span class="badge bg-danger">✓</span>' : ''}
                                </a>
                            </li>`;
                        }

                        actions += `
                            </ul>
                        </div>`;
                    }

                    if (row.status === 'accepted' && userRoles.canViewRelatedRecords) {
                        actions += `
                        <a href="${routeUrls.relatedRecords.replace(':id', row.id)}" class="btn btn-related">
                            <i class="fas fa-folder-open me-1"></i> Related Records
                        </a>`;
                    }

                    actions += `</div>`;

                    return actions;
                }
            }
        ],
        dom: 'lBfrtip',
        buttons: [
            {
                extend: 'copy',
                className: 'btn btn-sm btn-secondary'
            },
            {
                extend: 'csv',
                className: 'btn btn-sm btn-secondary'
            },
            {
                extend: 'excel',
                className: 'btn btn-sm btn-secondary'
            },
            {
                extend: 'pdf',
                className: 'btn btn-sm btn-secondary'
            }
        ],
        drawCallback: function() {
            initDropdowns();
        },
        language: {
            processing: '<div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div>'
        }
    });

    // Rejection modal setup
    $('#rejectionModal').on('show.bs.modal', function (event) {
        const button = $(event.relatedTarget);
        const caseId = button.data('bs-case-id');
        $('#case_id').val(caseId);
        $('#rejectionForm').attr('action', "{{ route('crime.criminalCase.reject', ':id') }}".replace(':id', caseId));
    });
    
    // Touch screen optimization
    if ('ontouchstart' in document.documentElement) {
        $('.dropdown-toggle').on('click', function() {
            $('.dropdown-menu').not($(this).siblings('.dropdown-menu')).removeClass('show');
        });
    }
    
});

// Accept action
function handleCaseAction(id, action) {
    if (action === 'accept' && confirm('Accept this case?')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = `{{ route('crime.criminalCase.accept', ':id') }}`.replace(':id', id);
        form.style.display = 'none';

        const token = document.createElement('input');
        token.type = 'hidden';
        token.name = '_token';
        token.value = '{{ csrf_token() }}';
        form.appendChild(token);

        document.body.appendChild(form);
        form.submit();
    }
}

function reallocateCase(caseId) {
    if (confirm('Are you sure you want to reallocate this case?')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = `{{ route('crime.criminalCase.reallocate', ':id') }}`.replace(':id', caseId);
        form.style.display = 'none';

        const token = document.createElement('input');
        token.type = 'hidden';
        token.name = '_token';
        token.value = '{{ csrf_token() }}';

        form.appendChild(token);
        document.body.appendChild(form);
        form.submit();
    }
}
</script>
@endpush