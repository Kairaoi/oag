@extends('layouts.app')

@push('styles')
<link rel="stylesheet" href="https://cdn.datatables.net/1.10.25/css/jquery.dataTables.min.css">
<style>
    .cc-page { max-width: 1180px; }
    .cc-card { background: #fff; border: 1px solid #e3e7ef; border-radius: 12px; padding: 1rem 1.25rem; }
    #court-case-table { width: 100% !important; }
    #court-case-table thead th { font-size: .72rem; text-transform: uppercase; letter-spacing: .04em; color: #5d6779;
        border-bottom: 1px solid #e3e7ef; background-color: #fff; }
    #court-case-table tbody td { vertical-align: middle; border-top: 1px solid #f0f2f6; }
    #court-case-table tbody tr:hover { background: #fafbfd; }
    .cc-name { font-weight: 600; color: #1c2434; text-decoration: none; }
    .cc-name:hover { color: #0a2463; text-decoration: underline; }
    .cc-sub { font-size: .78rem; color: #8a93a3; }
    .cc-muted { color: #b6bdc9; }
    .dataTables_wrapper .dataTables_filter input { border: 1px solid #ced4da; border-radius: .4rem; padding: .3rem .6rem; margin-left: .4rem; }
    .dataTables_wrapper .dataTables_length select { border: 1px solid #ced4da; border-radius: .4rem; padding: .2rem .4rem; }
</style>
@endpush

@section('content')
<div class="container cc-page my-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
            <li class="breadcrumb-item active" aria-current="page">Court Cases</li>
        </ol>
    </nav>

    <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-3">
        <div>
            <h1 class="h3 mb-1">Court cases</h1>
            <div class="text-muted">
                {{ $ownOnly ? 'Court cases on files allocated to you.' : 'Every criminal case filed in court, with its verdict and outcome.' }}
                A court case is recorded from its criminal case once the charge has been filed.
            </div>
        </div>
    </div>

    <div class="cc-card">
        <table class="table mb-0" id="court-case-table">
            <thead>
                <tr>
                    <th>Case</th>
                    <th>High Court no.</th>
                    <th>Charge filed</th>
                    <th>Judgment</th>
                    <th>Verdict</th>
                    <th>Outcome</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
        </table>
    </div>
</div>

@push('scripts')
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.datatables.net/1.10.25/js/jquery.dataTables.min.js"></script>
<script>
$(function () {
    const showUrl = @json(route('crime.court-cases.show', ':id'));
    const editUrl = @json(route('crime.court-cases.edit', ':id'));
    const deleteUrl = @json(route('crime.court-cases.destroy', ':id'));
    const csrf = @json(csrf_token());

    const esc = (v) => $('<div>').text(v == null ? '' : String(v)).html();
    const date = (v) => v ? new Date(v).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : '<span class="cc-muted">—</span>';
    const verdictClass = { guilty: 'bg-success', not_guilty: 'bg-danger', dismissed: 'bg-danger', withdrawn: 'bg-secondary', other: 'bg-secondary' };
    const outcomeClass = { win: 'bg-success', lose: 'bg-danger' };

    $('#court-case-table').DataTable({
        processing: true,
        serverSide: true,
        ajax: { url: @json(route('crime.court-cases.datatables')), dataSrc: 'data' },
        order: [],
        language: { emptyTable: 'No court cases recorded yet.', search: 'Search:' },
        columns: [
            { data: 'case_name', render: (d, t, r) =>
                `<a class="cc-name" href="${showUrl.replace(':id', r.id)}">${esc(d)}</a>` +
                (r.case_file_number ? `<div class="cc-sub">${esc(r.case_file_number)}</div>` : '') },
            { data: 'high_court_case_number', render: (d) => d ? esc(d) : '<span class="cc-muted">—</span>' },
            { data: 'charge_file_dated', render: (d) => date(d) },
            { data: 'judgment_delivered_date', render: (d) => d ? date(d) : '<span class="cc-muted">Pending</span>' },
            { data: 'verdict', render: (d, t, r) => d
                ? `<span class="badge ${verdictClass[d] || 'bg-secondary'}">${esc(r.verdict_label)}</span>`
                : '<span class="cc-muted">Pending</span>' },
            { data: 'court_outcome', render: (d, t, r) => d
                ? `<span class="badge ${outcomeClass[d] || 'bg-secondary'}">${esc(r.outcome_label)}</span>`
                : '<span class="cc-muted">—</span>' },
            { data: null, orderable: false, searchable: false, className: 'text-end text-nowrap', render: (d, t, r) => {
                let html = `<a class="btn btn-sm btn-outline-primary" href="${showUrl.replace(':id', r.id)}">View</a>`;
                if (r.can_edit) {
                    html += ` <a class="btn btn-sm btn-light border" href="${editUrl.replace(':id', r.id)}"><i class="fas fa-edit"></i><span class="visually-hidden">Edit</span></a>`;
                }
                if (r.can_delete) {
                    html += ` <form method="POST" action="${deleteUrl.replace(':id', r.id)}" class="d-inline" onsubmit="return confirm('Delete this court case? This cannot be undone.');">
                        <input type="hidden" name="_token" value="${csrf}"><input type="hidden" name="_method" value="DELETE">
                        <button class="btn btn-sm btn-light border text-danger" title="Delete"><i class="fas fa-trash-alt"></i></button></form>`;
                }
                return html;
            } },
        ],
    });
});
</script>
@endpush
@endsection
