@extends('layouts.app')

@section('content')
<div class="container mt-5">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <h2 class="text-center mb-2">Files Returned to Police</h2>
    <p class="text-center text-muted mb-4">The Registry's record of every criminal case file returned to the Police after AG approval.</p>

    @if (session('success'))
        <div class="alert alert-success" role="status">{{ session('success') }}</div>
    @endif

    <div class="table-responsive shadow-lg rounded-3">
        <table class="table table-striped table-hover" id="police-return-table">
            <thead class="thead-dark">
                <tr>
                    <th>Date Returned</th>
                    <th>File No.</th>
                    <th>Case Name</th>
                    <th>Reason</th>
                    <th>Received By (Police)</th>
                    <th>Recorded By</th>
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
    const showUrl = @json(route('crime.police-returns.show', ':id'));

    $('#police-return-table').DataTable({
        processing: true,
        serverSide: true,
        order: [[0, 'desc']],
        ajax: '{{ route('crime.police-returns.datatables') }}',
        columns: [
            { data: 'date_returned', name: 'police_returns.date_returned', render: data => data ? new Date(data).toLocaleDateString() : '' },
            { data: 'case_file_number', name: 'cases.case_file_number', defaultContent: '' },
            { data: 'case_name', name: 'cases.case_name', defaultContent: '' },
            { data: 'reason_label', orderable: false, searchable: false },
            { data: 'received_by', name: 'police_returns.received_by', defaultContent: '' },
            { data: 'returned_by_name', name: 'registrar.name', defaultContent: '' },
            {
                data: null, orderable: false, searchable: false,
                render: row => `<a href="${showUrl.replace(':id', row.id)}" class="btn btn-sm btn-info">Show</a>`
            }
        ]
    });
});
</script>
@endpush
