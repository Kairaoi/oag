@extends('layouts.app')

@section('content')
<div class="container mt-5">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <h2 class="text-center mb-2">Appeals by the Accused</h2>
    <p class="text-center text-muted mb-4">Registered by the law clerk, allocated by the AG directly or through the DPP.</p>

    <div class="table-responsive shadow-lg rounded-3">
        <table class="table table-striped table-hover" id="appeal-notice-table">
            <thead class="thead-dark">
                <tr>
                    <th>Received</th>
                    <th>File No.</th>
                    <th>Case Name</th>
                    <th>Status</th>
                    <th>Allocated To</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<link rel="stylesheet" href="https://cdn.datatables.net/1.10.25/css/jquery.dataTables.min.css">
<script src="https://cdn.datatables.net/1.10.25/js/jquery.dataTables.min.js"></script>

<script>
$(document).ready(function () {
    const showUrl = @json(route('crime.appeal-notices.show', ':id'));
    const badges = { with_ag: 'bg-warning text-dark', with_dpp: 'bg-info', allocated: 'bg-success' };
    // The AG acts on "with_ag", the DPP on "with_dpp" (AppealNotice::canAllocate()).
    const actsOn = {{ auth()->user()->hasRole('cm.ag') ? "'with_ag'" : (auth()->user()->hasRole('cm.admin') ? "'with_dpp'" : 'null') }};

    $('#appeal-notice-table').DataTable({
        processing: true,
        serverSide: true,
        order: [[0, 'desc']],
        ajax: '{{ route('crime.appeal-notices.datatables') }}',
        columns: [
            { data: 'received_date', name: 'appeal_notices.received_date', render: data => data ? new Date(data).toLocaleDateString() : '' },
            { data: 'case_file_number', name: 'cases.case_file_number', defaultContent: '' },
            { data: 'case_name', name: 'cases.case_name', defaultContent: '' },
            { data: 'status_label', orderable: false, searchable: false, render: (label, t, row) => `<span class="badge ${badges[row.status] || 'bg-secondary'}">${label}</span>` },
            { data: 'allocated_lawyer_name', name: 'lawyer.name', defaultContent: '' },
            {
                data: null, orderable: false, searchable: false,
                render: row => `<a href="${showUrl.replace(':id', row.id)}" class="btn btn-sm ${row.status === actsOn ? 'btn-primary' : 'btn-info'}">${row.status === actsOn ? 'Allocate' : 'Show'}</a>`
            }
        ]
    });
});
</script>
@endpush
