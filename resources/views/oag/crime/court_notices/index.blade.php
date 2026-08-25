@extends('layouts.app')

@section('content')
@include('partials.crime-page-theme')
<div class="container mt-5">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <h2 class="page-heading mb-4">Court Notices</h2>
    <p class="text-muted">Notices (PTC dates, hearing notices, etc.) collected from the pigeon hole at the High Court.</p>

    <div class="table-responsive shadow-lg rounded-3 page-card">
        <table class="table table-striped table-hover" id="court-notice-table">
            <thead class="thead-dark">
                <tr>
                    <th>ID</th>
                    <th>Case Name</th>
                    <th>Notice Type</th>
                    <th>Received At</th>
                    <th>Received By</th>
                    <th>Given to Lawyer</th>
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
<script src="https://cdn.datatables.net/1.10.25/js/jquery.dataTables.min.js"></script>

<script>
$(document).ready(function () {
    const routeUrls = {
        show: @json(route('crime.court-notices.show', ':id')),
    };

    $('#court-notice-table').DataTable({
        processing: true,
        serverSide: true,
        ajax: '{{ route('crime.court-notices.datatables') }}',
        columns: [
            { data: 'id' },
            { data: 'case_name', defaultContent: '' },
            { data: 'notice_type', defaultContent: '' },
            { data: 'received_at', render: data => data ? new Date(data).toLocaleString() : '' },
            { data: 'received_by_name', defaultContent: '' },
            {
                data: 'given_to_lawyer_at',
                render: data => data
                    ? `<span class="badge bg-success">${new Date(data).toLocaleDateString()}</span>`
                    : '<span class="badge bg-warning">Pending</span>'
            },
            {
                data: null,
                orderable: false,
                searchable: false,
                render: function (row) {
                    return `<a href="${routeUrls.show.replace(':id', row.id)}" class="btn btn-sm btn-info">Show</a>`;
                }
            }
        ]
    });
});
</script>
@endpush
