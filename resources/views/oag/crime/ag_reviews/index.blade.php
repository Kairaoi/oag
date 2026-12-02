@extends('layouts.app')

@section('content')
<div class="container mt-5">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <h2 class="text-center mb-2">DPP &amp; AG Submissions</h2>
    <p class="text-center text-muted mb-4">The lawyer submits to the DPP, the DPP forwards to the AG, and returns come back through the DPP.</p>

    <div class="table-responsive shadow-lg rounded-3">
        <table class="table table-striped table-hover" id="ag-review-table">
            <thead class="thead-dark">
                <tr>
                    <th>ID</th>
                    <th>Case Name</th>
                    <th>Recommendation</th>
                    <th>Submitted</th>
                    <th>Lawyer</th>
                    <th>Stage</th>
                    <th>AG Decision Date</th>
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
    const routeUrls = {
        edit: @json(route('crime.ag-reviews.edit', ':id')),
        show: @json(route('crime.ag-reviews.show', ':id')),
        destroy: @json(route('crime.ag-reviews.destroy', ':id')),
    };
    // Mirror AgReview::canRecordDecision() / canDppAct() / canBeDeletedBy().
    const isAg = {{ auth()->user()->can('DecideAgReview:Case') ? 'true' : 'false' }};
    const isDpp = {{ auth()->user()->can('Review:Case') ? 'true' : 'false' }};
    const stages = @json(\App\Models\OAG\Crime\AgReview::STATUSES);
    const recommendations = @json(\App\Models\OAG\Crime\AgReview::RECOMMENDATIONS);
    const stageBadges = { pending_dpp: 'bg-info', pending_ag: 'bg-warning text-dark', returned_by_ag: 'bg-danger', returned: 'bg-secondary', approved: 'bg-success' };

    const table = $('#ag-review-table').DataTable({
        processing: true,
        serverSide: true,
        ajax: '{{ route('crime.ag-reviews.datatables') }}',
        columns: [
            { data: 'id' },
            { data: 'case_name', defaultContent: '' },
            { data: 'recommendation', render: data => recommendations[data] || data || '' },
            { data: 'submitted_at', render: data => data ? new Date(data).toLocaleDateString() : '' },
            { data: 'submitted_by_name', defaultContent: '' },
            { data: 'stage', render: data => `<span class="badge ${stageBadges[data] || 'bg-secondary'}">${stages[data] || data}</span>` },
            { data: 'decision_date', render: data => data ? new Date(data).toLocaleDateString() : '' },
            {
                data: null,
                orderable: false,
                searchable: false,
                render: function (row) {
                    const stage = row.stage;
                    let html = `<a href="${routeUrls.show.replace(':id', row.id)}" class="btn btn-sm btn-info">Show</a>`;
                    if (isDpp && (stage === 'pending_dpp' || stage === 'returned_by_ag')) {
                        html += ` <a href="${routeUrls.show.replace(':id', row.id)}" class="btn btn-sm btn-primary">DPP Review</a>`;
                    }
                    if (isAg && stage === 'pending_ag') {
                        html += ` <a href="${routeUrls.edit.replace(':id', row.id)}" class="btn btn-sm btn-primary">Record Decision</a>`;
                    }
                    if (isDpp && (stage === 'pending_dpp' || stage === 'pending_ag')) {
                        html += ` <button type="button" class="btn btn-sm btn-outline-danger" onclick="deleteAgReview(${row.id})">Withdraw</button>`;
                    }
                    return html;
                }
            }
        ]
    });

    window.deleteAgReview = function (id) {
        if (!confirm('Withdraw this submission? The lawyer will need to submit the file again.')) {
            return;
        }

        $.ajax({
            url: routeUrls.destroy.replace(':id', id),
            method: 'POST',
            data: { _method: 'DELETE', _token: '{{ csrf_token() }}' },
            success: function () {
                table.ajax.reload(null, false);
            },
            error: function () {
                alert('Could not withdraw this submission. Only the DPP can withdraw one, and only before the AG has decided.');
            }
        });
    };
});
</script>
@endpush
