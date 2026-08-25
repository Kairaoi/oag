@extends('layouts.app')

@section('content')
@include('partials.crime-page-theme')
<div class="container mt-5">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <h2 class="page-heading mb-4">Appeal Grounds Reviews</h2>

    <div class="table-responsive shadow-lg rounded-3 page-card">
        <table class="table table-striped table-hover" id="appeal-grounds-review-table">
            <thead class="thead-dark">
                <tr>
                    <th>ID</th>
                    <th>Case Name</th>
                    <th>Decision</th>
                    <th>Decision Date</th>
                    <th>Submitted By</th>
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
        show: @json(route('crime.appeal-grounds-reviews.show', ':id')),
    };

    $('#appeal-grounds-review-table').DataTable({
        processing: true,
        serverSide: true,
        ajax: '{{ route('crime.appeal-grounds-reviews.datatables') }}',
        columns: [
            { data: 'id' },
            { data: 'case_name', defaultContent: '' },
            {
                data: 'ag_decision',
                render: function (decision) {
                    const badgeClasses = { pending: 'bg-warning', grounds_exist: 'bg-danger', no_grounds: 'bg-success' };
                    const badgeClass = badgeClasses[decision] || 'bg-secondary';
                    const label = decision ? decision.replace('_', ' ').replace(/\b\w/g, c => c.toUpperCase()) : '';
                    return `<span class="badge ${badgeClass}">${label}</span>`;
                }
            },
            { data: 'decision_date', render: data => data ? new Date(data).toLocaleDateString() : '' },
            { data: 'submitted_by_name', defaultContent: '' },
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
