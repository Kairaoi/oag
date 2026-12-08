@extends('layouts.app')

{{-- Every case that has, or needs, a lawyer's review: the finding, where the
     file is now, and the next step for its lawyer. Rows: CaseReviewController::reviewRows(). --}}
@php
    use App\Models\OAG\Crime\CaseReview;
    $user = auth()->user();
    $findingBadges = [
        'sufficient_evidence' => 'bg-success',
        'insufficient_evidence' => 'bg-danger',
        'returned_to_police' => 'bg-warning text-dark',
        'pending_review' => 'bg-info text-dark',
        'none' => 'bg-light text-dark border',
    ];
    $findingLabels = ['none' => 'Not started'] + CaseReview::FINDINGS;
    $todo = $rows->whereNotNull('next')->count();
    $counts = $rows->countBy('finding');
@endphp

@push('styles')
@include('oag.crime._list_styles')
@endpush

@section('content')
<div class="container my-4">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <h1 class="h3 mb-1" style="color:#0a2463;">Case reviews</h1>
    <div class="text-muted mb-3">The lawyer's finding on each case, where the file is now, and what to do next.</div>

    <div class="rv-filters mb-3" id="review-filters">
        <button type="button" class="active" data-filter="">All<span class="count">{{ $rows->count() }}</span></button>
        @if ($todo)
            <button type="button" data-filter="todo"><i class="fas fa-bell me-1"></i>Waiting on you<span class="count">{{ $todo }}</span></button>
        @endif
        @foreach ($findingLabels as $key => $label)
            @if ($counts->get($key))
                <button type="button" data-filter="{{ $key }}">{{ $label }}<span class="count">{{ $counts->get($key) }}</span></button>
            @endif
        @endforeach
    </div>

    <div class="rv-card table-responsive">
        <table class="table rv-table mb-0" id="case-review-table">
            <thead>
                <tr>
                    <th>Case</th>
                    <th>Lawyer</th>
                    <th>Finding</th>
                    <th>Reason or charges</th>
                    <th>Review date</th>
                    <th>Where it is now</th>
                    <th class="text-end">Next step</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr class="{{ $row->next ? 'todo' : '' }}" data-finding="{{ $row->finding }}">
                        <td>
                            <a class="rv-name" href="{{ route('crime.criminalCase.show', $row->case_id) }}">{{ $row->case_name }}</a>
                            <div class="small text-muted">{{ $row->case_file_number }}</div>
                        </td>
                        <td>{{ $row->lawyer_name ?? '—' }}</td>
                        <td><span class="badge {{ $findingBadges[$row->finding] ?? 'bg-secondary' }}">{{ $findingLabels[$row->finding] ?? CaseReview::findingLabel($row->finding) }}</span></td>
                        <td class="rv-why">
                            {{ $row->why ?? '—' }}
                            @if ($row->problem)
                                <div class="small text-danger"><i class="fas fa-exclamation-triangle me-1"></i>{{ $row->problem }}</div>
                            @endif
                        </td>
                        <td class="text-nowrap" data-order="{{ $row->review_date?->format('Y-m-d H:i') }}">{{ $row->review_date?->format('j M Y') ?? '—' }}</td>
                        <td>
                            {{ $row->case_status }}
                            @if ($row->status_note)
                                <div class="small text-muted">{{ $row->status_note }}</div>
                            @endif
                        </td>
                        <td class="text-end text-nowrap">
                            @if ($row->next)
                                <a href="{{ $row->next['url'] }}" class="btn btn-sm btn-primary">{{ $row->next['label'] }}</a>
                            @endif
                            @if ($row->can_edit)
                                <a href="{{ route('crime.CaseReview.edit', $row->review_id) }}" class="btn btn-sm btn-outline-secondary">Edit</a>
                            @endif
                            @if ($row->can_view)
                                <a href="{{ route('crime.CaseReview.show', $row->review_id) }}" class="btn btn-sm btn-outline-primary">View</a>
                            @endif
                            @if ($row->can_reallocate)
                                <a href="{{ route('crime.criminalCase.showReallocationForm', $row->case_id) }}" class="btn btn-sm btn-outline-secondary">Change lawyer</a>
                            @endif
                            @if ($row->review_id && $user->hasRole('super_admin'))
                                <button type="button" class="btn btn-sm btn-light border text-danger delete-review" title="Delete review" aria-label="Delete review"
                                        data-url="{{ route('crime.CaseReview.destroy', $row->review_id) }}"><i class="fas fa-trash"></i></button>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.datatables.net/1.10.25/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/buttons/1.7.1/js/dataTables.buttons.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.2.2/jszip.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.70/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.70/vfs_fonts.js"></script>
<script src="https://cdn.datatables.net/buttons/1.7.1/js/buttons.html5.min.js"></script>
<script>
$(function () {
    let filter = '';
    $.fn.dataTable.ext.search.push(function (settings, data, index) {
        const row = settings.aoData[index].nTr;
        return !filter || (filter === 'todo' ? row.classList.contains('todo') : row.dataset.finding === filter);
    });

    // Everything except the buttons column.
    const exportOptions = { columns: [0, 1, 2, 3, 4, 5] };
    const table = $('#case-review-table').DataTable({
        order: [], // the server puts what is waiting on you first
        pageLength: 25,
        dom: 'frtipB',
        columnDefs: [{ targets: 6, orderable: false, searchable: false }],
        language: { search: '', searchPlaceholder: 'Search reviews', emptyTable: 'No case reviews yet.', zeroRecords: 'No matching reviews.' },
        buttons: [
            { extend: 'copy', exportOptions },
            { extend: 'csv', text: 'CSV', title: 'Case reviews', exportOptions },
            { extend: 'excel', text: 'Excel', title: 'Case reviews', exportOptions },
            { extend: 'pdf', text: 'PDF', title: 'Case reviews', orientation: 'landscape', exportOptions },
        ],
    });

    $('#review-filters button').on('click', function () {
        $('#review-filters button').removeClass('active');
        $(this).addClass('active');
        filter = this.dataset.filter;
        table.draw();
    });

    $('#case-review-table').on('click', '.delete-review', function () {
        if (!confirm('Delete this case review?')) return;
        $.ajax({ url: this.dataset.url, method: 'POST', data: { _method: 'DELETE', _token: '{{ csrf_token() }}' } })
            .done(() => window.location.reload())
            .fail(() => alert('Could not delete this review.'));
    });
});
</script>
@endpush
