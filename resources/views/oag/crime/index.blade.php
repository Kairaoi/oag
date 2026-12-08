@extends('layouts.app')

@section('content')
<div class="container mt-5">
    <!-- Breadcrumbs -->
    <nav aria-label="breadcrumb">
        
        {{ Breadcrumbs::render() }}
        
    </nav>
   
    <!-- Page header -->
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3">
        <div>
            <h1 class="h3 mb-1">Criminal Cases</h1>
            <p class="text-muted mb-0">Every criminal case file, its current stage, and the next step for you.</p>
        </div>
        @hasanyrole('registrar')
            <a href="{{ route('crime.criminalCase.create') }}" class="btn btn-primary">
                <i class="fas fa-plus me-1"></i> Register Case
            </a>
        @endhasanyrole
    </div>

    <div class="card case-list-card">
        <div class="card-body p-0">
            <table class="table table-hover align-middle mb-0 w-100" id="criminal-case-table">
                <thead>
                    <tr>
                        <th>Case</th>
                        <th>Received</th>
                        <th>Island</th>
                        <th>Counsel</th>
                        <th>Parties</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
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
    .case-list-card { border: 1px solid #dfe3ea; border-radius: .75rem; overflow: visible; }
    #criminal-case-table { font-size: .9rem; }
    #criminal-case-table thead th {
        /* background-color, not the background shorthand: the shorthand also
           resets DataTables' sort arrow image settings, tiling the arrow. */
        background-color: #f4f6fa; color: #5d6779; font-size: .75rem; font-weight: 600;
        text-transform: uppercase; letter-spacing: .03em; border-bottom: 1px solid #dfe3ea;
        padding: .75rem 1.75rem .75rem 1rem; white-space: nowrap;
    }
    #criminal-case-table tbody td { padding: .8rem 1rem; border-color: #eef0f4; vertical-align: middle; }
    #criminal-case-table tbody tr:hover { background: #f8f9fc; }
    .case-name { font-weight: 600; color: #1c2434; }
    .case-file { color: #5d6779; font-size: .78rem; }
    .party-label { color: #8a93a3; font-size: .72rem; text-transform: uppercase; letter-spacing: .03em; margin-right: .25rem; }
    .status-badge { font-weight: 500; font-size: .78rem; padding: .4em .65em; white-space: normal; text-align: left; }
    .bg-purple { background-color: #6f42c1 !important; }
    .row-actions .dropdown-toggle { min-width: 7.5rem; }
    .row-actions .dropdown-menu { min-width: 15rem; border: 1px solid #dfe3ea; border-radius: .6rem; box-shadow: 0 10px 25px rgba(16, 24, 40, .12); z-index: 1080; }
    .row-actions .dropdown-header { font-size: .7rem; text-transform: uppercase; letter-spacing: .04em; color: #8a93a3; }
    .row-actions .dropdown-item { display: flex; align-items: center; gap: .6rem; padding: .5rem 1rem; }
    .row-actions .dropdown-item i { width: 1rem; text-align: center; }
    .row-actions .dropdown-item .badge { margin-left: auto; }
    .accept-reject .btn { font-size: .78rem; padding: .25rem .6rem; }

    /* DataTables controls */
    #criminal-case-table_wrapper .dt-top { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: .75rem; padding: .85rem 1rem; border-bottom: 1px solid #eef0f4; }
    #criminal-case-table_wrapper .dt-bottom { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: .75rem; padding: .75rem 1rem; border-top: 1px solid #eef0f4; }
    #criminal-case-table_wrapper .dataTables_filter input { border: 1px solid #dfe3ea; border-radius: .5rem; padding: .35rem .7rem; margin-left: .4rem; }
    #criminal-case-table_wrapper .dataTables_length select { border: 1px solid #dfe3ea; border-radius: .4rem; padding: .2rem .4rem; }
    #criminal-case-table_wrapper .dt-buttons .dt-button { background: #fff; border: 1px solid #dfe3ea; border-radius: .4rem; padding: .3rem .7rem; font-size: .8rem; margin: 0 .25rem 0 0; }
    #criminal-case-table_wrapper .dt-buttons .dt-button:hover { background: #f4f6fa; }
    #criminal-case-table_wrapper .dataTables_paginate .paginate_button { border-radius: .4rem !important; }
    table.dataTable.no-footer { border-bottom: 0; }

    @media (max-width: 992px) {
        #criminal-case-table .col-hide-md { display: none; }
    }
</style>

<script>
    const userRoles = {
        canCaseReview: {{ auth()->user()->hasRole('user') ? 'true' : 'false' }},
        canCourtCase: {{ auth()->user()->can('RecordCourtCase:Case') ? 'true' : 'false' }},
        canReallocate: {{ auth()->user()->can('Reallocate:Case') ? 'true' : 'false' }},
        canAppeal: {{ auth()->user()->hasRole('user') ? 'true' : 'false' }},
        canallocate: {{ auth()->user()->can('Allocate:Case') ? 'true' : 'false' }},
        canSubmitToAg: {{ auth()->user()->hasRole('user') ? 'true' : 'false' }},
        canDispatch: {{ auth()->user()->can('FileCourtCase:Case') ? 'true' : 'false' }},
        // Procedure 5-12: DPP reviews submissions, AG decides, Registry returns files to Police.
        canDppReview: {{ auth()->user()->can('Review:Case') ? 'true' : 'false' }},
        canAgDecide: {{ auth()->user()->can('DecideAgReview:Case') ? 'true' : 'false' }},
        canCloseCase: {{ auth()->user()->can('Close:Case') ? 'true' : 'false' }},
        // Mirrors CriminalCase::canBeEditedBy(): the Registrar is limited by
        // status per row; lawyers cannot edit case details.
        canEditAnyCase: {{ auth()->user()->hasAnyRole(['dpp', 'super_admin']) ? 'true' : 'false' }},
        canEditBeforeAcceptance: {{ auth()->user()->can('Create:Case') ? 'true' : 'false' }},
        registrarEditableStatuses: @json(\App\Models\OAG\Crime\CriminalCase::REGISTRAR_EDITABLE_STATUSES),
        canDeleteCase: {{ \App\Models\OAG\Crime\CriminalCase::canBeDeletedBy(auth()->user()) ? 'true' : 'false' }},
        canViewRelatedRecords: {{ auth()->user()->hasAnyRole(['user', 'dpp', 'super_admin']) ? 'true' : 'false' }},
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
        agReviewShow: @json(route('crime.ag-reviews.show', ':id')),
        agReviewEdit: @json(route('crime.ag-reviews.edit', ':id')),
        policeReturnShow: @json(route('crime.police-returns.show', ':id')),
        policeReturn: @json(route('crime.PoliceReturn.create', ':id')),
        appealNoticeCreate: @json(route('crime.AppealNotice.create', ':id')),
        adviseAppeal: @json(route('crime.appeal-assessments.advise', ':id')),
        appealEdit: @json(route('crime.appeal.edit', ':id')),
        courtOfAppealEdit: @json(route('crime.courtOfAppeal.edit', ':id')),
        findings: @json(route('crime.appeal-assessments.outcome.edit', ':id')),
        assessmentShow: @json(route('crime.appeal-assessments.show', ':id')),
        appealNoticeShow: @json(route('crime.appeal-notices.show', ':id')),
        closeCase: @json(route('crime.criminalCase.close', ':id')),
        registryDispatch: @json(route('crime.RegistryDispatch.create', ':id')),
        destroy: @json(route('crime.criminalCase.destroy', ':id')),
        reviewedCases: @json(route('crime.casereview.reviewed', ':id')),
        courtCases: @json(route('crime.courtcase', ':id')),
        appealCases: @json(route('crime.appealcase', ':id')),
        courtOfAppealCases: @json(route('crime.courtofappealcase', ':id')),
        relatedRecords: @json(route('crime.relatedRecords', ':id'))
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
        order: [[1, 'desc']],
        autoWidth: false,
        columns: [
            {
                // Case: name with the police file number underneath.
                data: 'case_name',
                render: (name, type, row) => `<div class="case-name">${name || ''}</div><div class="case-file">${row.case_file_number || ''}</div>`
            },
            { data: 'date_file_received', className: 'text-nowrap', render: data => data ? new Date(data).toLocaleDateString() : '' },
            { data: 'island_name', className: 'col-hide-md', defaultContent: '' },
            { data: 'lawyer_name', defaultContent: '<span class="text-muted">Not allocated</span>' },
            {
                // Parties: accused and victim, stacked.
                data: 'accused_names',
                orderable: false,
                className: 'col-hide-md',
                render: function (names, type, row) {
                    const accused = names ? names : '<span class="badge bg-danger">None added</span>';
                    const victim = row.victim_names ? row.victim_names : '<span class="text-muted">&mdash;</span>';
                    return `<div><span class="party-label">Accused</span>${accused}</div><div><span class="party-label">Victim</span>${victim}</div>`;
                }
            },
            {
                // Status: the case's stage, plus Accept / Reject for the
                // allocated lawyer while the case is waiting for them.
                data: 'case_status',
                render: function (caseStatus, type, row) {
                    const badgeClasses = {
                        'Completed': 'bg-success',
                        'Judgment Delivered': 'bg-warning',
                        'Judgment — Won': 'bg-success',
                        'Judgment — Lost': 'bg-danger',
                        'Pending in Court': 'bg-primary',
                        'New Trial': 'bg-primary',
                        'Appealed': 'bg-purple',
                        'Court of Appeal': 'bg-danger',
                        'Appeal Withdrawn': 'bg-secondary',
                        'Appeal Decided': 'bg-primary',
                        'Rejected': 'bg-danger',
                        'Under Review': 'bg-info',
                        'Reviewed': 'bg-info',
                        'Allocated': 'bg-primary',
                        'Pending Allocation': 'bg-warning',
                        'Closed — Insufficient Evidence': 'bg-secondary',
                        'With DPP': 'bg-info',
                        'Submitted to AG': 'bg-info',
                        'Returned by AG': 'bg-danger',
                        'Returned for Revision': 'bg-danger',
                        'Approved — Return to Police': 'bg-success',
                        'Returned to Police': 'bg-secondary',
                        'Waiting for Police': 'bg-warning',
                        'Appeal Lodged by Accused': 'bg-danger',
                        'Appeal Allocated': 'bg-warning',
                        'AG Approved': 'bg-success',
                        'Dispatched': 'bg-primary',
                    };
                    let html = `<span class="badge status-badge ${badgeClasses[caseStatus] || 'bg-secondary'}">${caseStatus}</span>`;
                    @if (auth()->user()->hasRole('user'))
                        if (row.status === 'allocated' || row.status === 'reallocated') {
                            html += `
                                <div class="d-flex gap-2 mt-2 accept-reject">
                                    <button class="btn btn-success" onclick="handleCaseAction(${row.id}, 'accept')"><i class="fas fa-check"></i> Accept</button>
                                    <button class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#rejectionModal" data-bs-case-id="${row.id}"><i class="fas fa-times"></i> Reject</button>
                                </div>`;
                        }
                    @endif
                    return html;
                }
            },
            {
                data: null,
                className: 'text-end row-actions',
                orderable: false,
                searchable: false,
                render: function(row) {
                    // Case review is the lawyer's work before submission: once
                    // the file is with the DPP/AG or approved it is finished
                    // (a returned file can be revised again).
                    const canReviewNow = userRoles.canCaseReview && row.status === 'accepted'
                        && (!row.latest_ag_status || ['returned', 'investigated'].includes(row.latest_ag_status));
                    // Court Case requires the Registry dispatch (AG-approved
                    // first — AuthorizesCriminalCase::assertCaseIsDispatched())
                    // and is recorded once; hearings and the judgment are then
                    // kept on that court case.
                    const canCourtCaseNow = userRoles.canCourtCase && row.status === 'accepted' && row.registry_dispatch_count > 0
                        && !row.court_case_count;
                    const canAllocateNow = userRoles.canallocate && row.status === 'pending';
                    const canReallocateNow = userRoles.canReallocate && row.status === 'rejected';
                    // Appeal / Court of Appeal previously showed for any
                    // accepted case, with no link to the case's own progress —
                    // a lawyer could file an "Appeal" before the AG had even
                    // approved the case for court. Now gated the same way as
                    // "Dispatch to Court": the AG must have approved it.
                    // ...and an appeal is against a judgment, so one must have
                    // been delivered (AuthorizesCriminalCase::assertJudgmentDeliveredForAppeal).
                    // Court of Appeal may also follow an earlier appeal's judgment.
                    // Procedure 15(3)/16: after judgment a lawyer appeals only
                    // with AG-confirmed grounds (Republic appeal) or when the
                    // accused's appeal has been allocated (defence appeal).
                    // The list says which court it goes to (lodge_appeal_in).
                    const mayAppeal = userRoles.canAppeal && row.latest_ag_decision === 'approved';
                    const canLodgeNow = mayAppeal && row.lodge_appeal_in;
                    const canTakeFurtherNow = mayAppeal && row.can_take_further;
                    const canRecordResultNow = userRoles.canAppeal && row.status === 'accepted' && (row.open_court_of_appeal_id || row.open_appeal_id);
                    const canRecordFindingsNow = userRoles.canAppeal && row.findings_due_id;
                    // Procedure 16: on a lost case the AG advises an appeal.
                    const lostVerdict = ['not_guilty', 'dismissed'].includes(row.latest_verdict);
                    // Procedure 16: the AG advises an appeal on a lost case;
                    // the DPP then passes the file to the lawyer.
                    const canAdviseAppealNow = userRoles.canAgDecide && row.status === 'accepted' && lostVerdict
                        && row.latest_judged_court_case_id && !row.latest_assessment_id;
                    const canPassAppealNow = userRoles.canDppReview && row.latest_assessment_status === 'advised_by_ag';
                    // HOD closes a finished matter — see CaseClosureController.
                    const canCloseNow = userRoles.canCloseCase && row.can_close;
                    // Procedure 5-12. The lawyer submits a reviewed file (any
                    // evidence finding) to the DPP when nothing is in play or
                    // the last round was returned; the DPP forwards/returns;
                    // the AG decides; on approval the Registry either files
                    // the charge (prosecution) or returns the file to Police.
                    const reviewedFinding = ['sufficient_evidence', 'insufficient_evidence', 'returned_to_police'].includes(row.evidence_status);
                    const canSubmitToAgNow = userRoles.canSubmitToAg && row.status === 'accepted' && reviewedFinding
                        && (!row.latest_ag_status || ['returned', 'investigated'].includes(row.latest_ag_status));
                    const canDppReviewNow = userRoles.canDppReview && ['pending_dpp', 'returned_by_ag'].includes(row.latest_ag_status);
                    const canAgDecideNow = userRoles.canAgDecide && row.latest_ag_status === 'pending_ag';
                    const approvedFor = row.latest_ag_status === 'approved' ? (row.latest_ag_recommendation || 'prosecute') : null;
                    const canDispatchNow = userRoles.canDispatch && approvedFor === 'prosecute' && !row.registry_dispatch_count;
                    // ...or, procedure 15(1), a won case once everything is finished.
                    const canReturnToPoliceNow = userRoles.canDispatch && !row.police_return_count
                        && ((approvedFor && approvedFor !== 'prosecute') || row.can_return_after_judgment);
                    // Further investigation: the Police have sent the file back.
                    const canReceiveBackNow = userRoles.canDispatch && row.awaiting_police_return_id;
                    // Procedure 15(3): the law clerk records an appeal by the
                    // accused; the AG allocates or sends it to the DPP.
                    const canRecordAppealNoticeNow = userRoles.canDispatch && row.status === 'accepted'
                        && row.appealable_by_accused_count > 0 && !row.open_appeal_notice_count && !row.police_return_count;
                    const canAllocateAppealNow = (userRoles.canAgDecide && row.latest_appeal_notice_status === 'with_ag')
                        || (userRoles.canDppReview && row.latest_appeal_notice_status === 'with_dpp');
                    const hasWorkflowItems = canReviewNow || canCourtCaseNow || canAllocateNow || canReallocateNow
                        || canLodgeNow || canTakeFurtherNow || canRecordResultNow || canRecordFindingsNow || canSubmitToAgNow || canDispatchNow || canCloseNow
                        || canDppReviewNow || canAgDecideNow || canReturnToPoliceNow || canReceiveBackNow
                        || canRecordAppealNoticeNow || canAllocateAppealNow 
                        || canAdviseAppealNow || canPassAppealNow;

                    // Record actions dropdown: Edit / Show / Delete only

                    // Show is always offered (except on a rejected case, which
                    // only the DPP / Deputy DPP can move on, via Reallocate);
                    // Edit/Delete only to those allowed to use them.
                    const canEditRow = userRoles.canEditAnyCase
                        || (userRoles.canEditBeforeAcceptance && userRoles.registrarEditableStatuses.includes(row.status));
                    // Record items: Show for everyone (except a rejected case,
                    // which only the DPP moves on via Reallocate); Edit/Delete
                    // only for those allowed to use them.
                    let recordItems = '';
                    if (row.status !== 'rejected') {
                        recordItems += `<li><a class="dropdown-item" href="${routeUrls.show.replace(':id', row.id)}"><i class="fas fa-eye text-info"></i> Show case</a></li>`;
                        if (canEditRow) {
                            recordItems += `<li><a class="dropdown-item" href="${routeUrls.edit.replace(':id', row.id)}"><i class="fas fa-edit text-primary"></i> Edit case</a></li>`;
                        }
                    }
                    if (row.status === 'accepted' && userRoles.canViewRelatedRecords) {
                        recordItems += `<li><a class="dropdown-item" href="${routeUrls.relatedRecords.replace(':id', row.id)}"><i class="fas fa-folder-open text-secondary"></i> Related records</a></li>`;
                    }
                    if (row.status !== 'rejected' && userRoles.canDeleteCase) {
                        recordItems += `<li><hr class="dropdown-divider"></li>
                            <li>
                                <a class="dropdown-item text-danger" href="#" onclick="event.preventDefault(); if(confirm('Delete this case?')) document.getElementById('delete-form-${row.id}').submit();"><i class="fas fa-trash-alt"></i> Delete case</a>
                                <form id="delete-form-${row.id}" action="${routeUrls.destroy.replace(':id', row.id)}" method="POST" class="d-none">@csrf @method('DELETE')</form>
                            </li>`;
                    }

                    // Workflow Actions Dropdown: Case Review / Court Case / Allocate / Reallocate / Appeal / Court of Appeal
                    // Workflow items: only this person's next steps.
                    let wf = '';
                    if (hasWorkflowItems) {

                        if (canReviewNow) {
                            wf += `<li>
                                <a class="dropdown-item d-flex justify-content-between align-items-center" href="${routeUrls.caseReview.replace(':id', row.id)}">
                                    <span><i class="fas fa-clipboard-check text-success"></i> Case Review</span>
                                    ${row.reviewed_count > 0 && row.evidence_status !== 'pending_review' ? '<span class="badge bg-success">✓</span>' : ''}
                                </a>
                            </li>`;
                        }

                        if (canSubmitToAgNow) {
                            wf += `<li>
                                <a class="dropdown-item d-flex justify-content-between align-items-center" href="${routeUrls.agReview.replace(':id', row.id)}">
                                    <span><i class="fas fa-landmark text-info"></i> ${row.latest_ag_status === 'returned' ? 'Resubmit to DPP' : 'Submit to DPP'}</span>
                                </a>
                            </li>`;
                        }

                        if (canDppReviewNow) {
                            wf += `<li>
                                <a class="dropdown-item" href="${routeUrls.agReviewShow.replace(':id', row.latest_ag_review_id)}">
                                    <i class="fas fa-user-tie text-primary"></i> ${row.latest_ag_status === 'returned_by_ag' ? 'AG returned — send to lawyer' : 'DPP Review'}
                                </a>
                            </li>`;
                        }

                        if (canAgDecideNow) {
                            wf += `<li>
                                <a class="dropdown-item" href="${routeUrls.agReviewEdit.replace(':id', row.latest_ag_review_id)}">
                                    <i class="fas fa-stamp text-warning"></i> AG Decision
                                </a>
                            </li>`;
                        }

                        if (canRecordAppealNoticeNow) {
                            wf += `<li>
                                <a class="dropdown-item" href="${routeUrls.appealNoticeCreate.replace(':id', row.id)}">
                                    <i class="fas fa-file-import text-danger"></i> Record Appeal by Accused
                                </a>
                            </li>`;
                        }

                        if (canAllocateAppealNow) {
                            wf += `<li>
                                <a class="dropdown-item" href="${routeUrls.appealNoticeShow.replace(':id', row.latest_appeal_notice_id)}">
                                    <i class="fas fa-user-check text-danger"></i> Allocate Appeal
                                </a>
                            </li>`;
                        }

                        if (canReceiveBackNow) {
                            wf += `<li>
                                <a class="dropdown-item" href="${routeUrls.policeReturnShow.replace(':id', row.awaiting_police_return_id)}">
                                    <i class="fas fa-inbox text-success"></i> File Back from Police
                                </a>
                            </li>`;
                        }

                        if (canReturnToPoliceNow) {
                            wf += `<li>
                                <a class="dropdown-item" href="${routeUrls.policeReturn.replace(':id', row.id)}">
                                    <i class="fas fa-undo-alt text-secondary"></i> Return File to Police
                                </a>
                            </li>`;
                        }

                        if (canDispatchNow) {
                            wf += `<li>
                                <a class="dropdown-item d-flex justify-content-between align-items-center" href="${routeUrls.registryDispatch.replace(':id', row.id)}">
                                    <span><i class="fas fa-paper-plane text-primary"></i> Dispatch to Court</span>
                                    ${row.registry_dispatch_count > 0 ? '<span class="badge bg-primary">✓</span>' : ''}
                                </a>
                            </li>`;
                        }

                        if (canCourtCaseNow) {
                            wf += `<li>
                                <a class="dropdown-item d-flex justify-content-between align-items-center" href="${routeUrls.courtCase.replace(':id', row.id)}">
                                    <span><i class="fas fa-gavel text-warning"></i> Court Case</span>
                                    ${row.court_case_count > 0 ? '<span class="badge bg-warning">✓</span>' : ''}
                                </a>
                            </li>`;
                        }

                        if (canAllocateNow) {
                            wf += `<li><a class="dropdown-item" href="${routeUrls.allocate.replace(':id', row.id)}">
                                <i class="fas fa-user-check text-primary"></i> Case Allocation
                            </a></li>`;
                        }

                        if (canReallocateNow) {
                            wf += `<li><a class="dropdown-item" href="${routeUrls.reallocate.replace(':id', row.id)}">
                                <i class="fas fa-exchange-alt text-info"></i> Case Reallocate
                            </a></li>`;
                        }

                        if (canAdviseAppealNow) {
                            wf += `<li>
                                <a class="dropdown-item" href="${routeUrls.adviseAppeal.replace(':id', row.latest_judged_court_case_id)}">
                                    <i class="fas fa-balance-scale text-primary"></i> Decide on an appeal
                                </a>
                            </li>`;
                        }

                        if (canPassAppealNow) {
                            wf += `<li>
                                <a class="dropdown-item" href="${routeUrls.assessmentShow.replace(':id', row.latest_assessment_id)}">
                                    <i class="fas fa-share text-primary"></i> AG advised appeal — pass to lawyer
                                </a>
                            </li>`;
                        }

                        if (canLodgeNow) {
                            const inHighCourt = row.lodge_appeal_in === 'high_court';
                            wf += `<li>
                                <a class="dropdown-item" href="${(inHighCourt ? routeUrls.appeal : routeUrls.courtOfAppeal).replace(':id', row.id)}">
                                    <i class="fas fa-balance-scale text-danger"></i> ${row.lodge_for_accused ? "Record the accused's appeal" : 'Lodge appeal'} in the ${inHighCourt ? 'High Court' : 'Court of Appeal'}
                                </a>
                            </li>`;
                        }

                        if (canRecordResultNow) {
                            const resultUrl = row.open_court_of_appeal_id
                                ? routeUrls.courtOfAppealEdit.replace(':id', row.open_court_of_appeal_id)
                                : routeUrls.appealEdit.replace(':id', row.open_appeal_id);
                            wf += `<li>
                                <a class="dropdown-item" href="${resultUrl}">
                                    <i class="fas fa-gavel text-primary"></i> Record the appeal result
                                </a>
                            </li>`;
                        }

                        if (canRecordFindingsNow) {
                            wf += `<li>
                                <a class="dropdown-item" href="${routeUrls.findings.replace(':id', row.findings_due_id)}">
                                    <i class="fas fa-list-ol text-primary"></i> Record the court's findings
                                </a>
                            </li>`;
                        }

                        if (canTakeFurtherNow) {
                            wf += `<li>
                                <a class="dropdown-item" href="${routeUrls.courtOfAppeal.replace(':id', row.id)}">
                                    <i class="fas fa-balance-scale text-danger"></i> Take to the Court of Appeal
                                </a>
                            </li>`;
                        }

                        if (canCloseNow && !row.awaiting_ag_appeal) {
                            wf += `<li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-danger" href="${routeUrls.closeCase.replace(':id', row.id)}">
                                <i class="fas fa-lock"></i> ${lostVerdict && !row.appeal_count && !row.court_of_appeal_count ? 'Close case (no appeal)' : 'Close case'}
                            </a></li>`;
                        }

                    }

                    // A lost case is the AG's to decide on first, so closing it is not the DPP's next step.
                    const waitingForAg = canCloseNow && row.awaiting_ag_appeal;
                    if (waitingForAg) {
                        recordItems += `<li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-danger" href="${routeUrls.closeCase.replace(':id', row.id)}">
                                <i class="fas fa-lock"></i> Close case (no appeal)
                            </a></li>`;
                    }


                    // One menu per row: "Next step" when this person has
                    // something to do, otherwise "Open".
                    if (!wf && !recordItems) {
                        return '';
                    }
                    const label = wf ? '<i class="fas fa-arrow-right me-1"></i> Next step' : '<i class="fas fa-ellipsis-h me-1"></i> Open';
                    const actions = `
                        <div class="dropdown d-inline-block">
                            <button class="btn btn-sm ${wf ? 'btn-success' : 'btn-outline-secondary'} dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">${label}</button>
                            <ul class="dropdown-menu dropdown-menu-end">
                                ${waitingForAg && !canAdviseAppealNow ? '<li><span class="dropdown-item-text small text-muted"><i class="fas fa-hourglass-half me-1"></i> Waiting for the AG to decide on an appeal</span></li><li><hr class="dropdown-divider"></li>' : ''}
                                ${wf ? `<li><h6 class="dropdown-header">Your next step</h6></li>${wf}` : ''}
                                ${wf && recordItems ? '<li><hr class="dropdown-divider"></li>' : ''}
                                ${recordItems ? `<li><h6 class="dropdown-header">Case</h6></li>${recordItems}` : ''}
                            </ul>
                        </div>`;

                    return actions;
                }
            }
        ],
        dom: '<"dt-top"<"d-flex align-items-center gap-3"lB>f>rt<"dt-bottom"ip>',
        buttons: [
            { extend: 'csv', text: '<i class="fas fa-file-csv me-1"></i>CSV', exportOptions: { columns: [0, 1, 2, 3, 4, 5] } },
            { extend: 'excel', text: '<i class="fas fa-file-excel me-1"></i>Excel', exportOptions: { columns: [0, 1, 2, 3, 4, 5] } },
            { extend: 'pdf', text: '<i class="fas fa-file-pdf me-1"></i>PDF', exportOptions: { columns: [0, 1, 2, 3, 4, 5] } }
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