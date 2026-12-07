@extends('layouts.app')

@section('content')
<div class="container mt-5">
    <!-- Breadcrumbs -->
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('crime.court-hearings.index') }}">Court Hearings</a></li>
            <li class="breadcrumb-item active" aria-current="page">DataTable</li>
        </ol>
    </nav>
    
    <!-- Heading -->
    <h2 class="text-center mb-4" style="font-family: 'Courier New', Courier, monospace; color: #f8f9fa; text-shadow: 3px 3px 6px rgba(0, 0, 0, 0.4); border-bottom: 4px double #ff6f61; padding-bottom: 20px;">
        Court Hearings DataTable
    </h2>
    
    @hasanyrole('cm.user|cm.admin')
    <!-- Create New Court Hearing Button -->
    <div class="text-center mb-3">
        <a href="{{ route('crime.court-hearings.create') }}" class="btn btn-lg px-5" style="background: radial-gradient(circle at top left, #ff6f61, #de1c1c); color: #fff; border-radius: 30px; font-weight: bold; box-shadow: 0 6px 12px rgba(0, 0, 0, 0.3); transition: background 0.4s, transform 0.3s;">
            Create New Court Hearing
        </a>
    </div>
    @endhasanyrole

    <!-- Filter -->
    <div class="d-flex flex-wrap justify-content-center gap-2 mb-3" id="hearing-filters">
        @foreach (['' => 'All hearings', 'upcoming' => 'Upcoming hearings', 'upcoming_ptc' => 'Upcoming PTC', 'ptc' => 'All PTC'] as $key => $label)
            <button type="button" data-filter="{{ $key }}" class="btn {{ $filter === $key ? 'btn-primary active' : 'btn-outline-primary' }}">{{ $label }}</button>
        @endforeach
    </div>

    <!-- DataTables Table -->
    <div class="table-responsive shadow-lg rounded-3 overflow-hidden" style="background: linear-gradient(145deg, #f1f1f1, #ffffff); border: 2px solid #007bff; border-radius: 20px;">
        <table class="table table-striped table-hover" id="court-hearing-table" style="border-collapse: separate; border-spacing: 0; border-radius: 20px; overflow: hidden;">
            <thead class="thead-dark" style="background: #343a40; color: #f8f9fa; text-transform: uppercase; letter-spacing: 1px;">
                <tr>
                    <th>Hearing Date</th>
                    <th>File No.</th>
                    <th>Case Name</th>
                    <th>Hearing Type</th>
                    <th>Completed</th>
                    <th>Verdict</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <!-- Data will be inserted here by DataTables -->
            </tbody>
        </table>
    </div>
</div>

@push('scripts')
<!-- jQuery -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<!-- DataTables JS -->
<script src="https://cdn.datatables.net/1.10.25/js/jquery.dataTables.min.js"></script>
<!-- DataTables Buttons JS -->
<script src="https://cdn.datatables.net/buttons/1.7.1/js/dataTables.buttons.min.js"></script>
<!-- JSZip for CSV export -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.2.2/jszip.min.js"></script>
<!-- DataTables Buttons HTML5 JS -->
<script src="https://cdn.datatables.net/buttons/1.7.1/js/buttons.html5.min.js"></script>
<!-- PDFMake for PDF export -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.70/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.70/vfs_fonts.js"></script>

<!-- DataTables CSS -->
<link rel="stylesheet" href="https://cdn.datatables.net/1.10.25/css/jquery.dataTables.min.css">
<!-- DataTables Buttons CSS -->
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/1.7.1/css/buttons.dataTables.min.css">

<script>
$(document).ready(function() {
    if ($.fn.DataTable.isDataTable('#court-hearing-table')) {
        $('#court-hearing-table').DataTable().clear().destroy();
    }

    const typeLabels = @json(\App\Models\OAG\Crime\CourtHearing::TYPES);
    let filter = @json($filter);
    // Next hearing first for the upcoming lists, newest first otherwise.
    const orderFor = f => [[0, f.startsWith('upcoming') ? 'asc' : 'desc']];

    const table = $('#court-hearing-table').DataTable({
        order: orderFor(filter),
        processing: true,
        serverSide: true,
        ajax: { url: '{{ route('crime.court-hearings.datatables') }}', data: d => { d.filter = filter; } },
        columns: [
            { data: 'hearing_date', name: 'hearing_date', render: (d, type) => type === 'display' && d ? d.split('-').reverse().join('/') : d },
            { data: 'case_file_number', name: 'case_file_number', defaultContent: '' },
            { data: 'case_name', name: 'case_name', defaultContent: '' },
            { data: 'hearing_type', name: 'hearing_type', render: d => typeLabels[d] || d },
            { data: 'is_completed', name: 'is_completed', searchable: false, render: d => Number(d) ? 'Yes' : 'No' },
            { data: 'verdict', name: 'verdict', defaultContent: '', render: d => (d || '').replace('_', ' ') },
            {
                data: null,
                title: 'Actions',
                orderable: false,
                searchable: false,
                render: function(data, type, row) {
                    // Only the assigned lawyer and the DPP may change a hearing.
                    const manage = !row.can_manage ? '' : `
                                <li>
                                    <a class="dropdown-item" href="${"{{ route('crime.court-hearings.edit', ':id') }}".replace(':id', row.id)}">Edit</a>
                                </li>
                                <li>
                                    <a class="dropdown-item text-danger" href="#" onclick="event.preventDefault(); if(confirm('Are you sure you want to delete this item?')) document.getElementById('delete-form-${row.id}').submit();">Delete</a>
                                    <form id="delete-form-${row.id}" action="${"{{ route('crime.court-hearings.destroy', ':id') }}".replace(':id', row.id)}" method="POST" class="d-none">
                                        @csrf
                                        @method('DELETE')
                                    </form>
                                </li>
                    `;
                    return `
                        <div class="dropdown">
                            <button class="btn btn-secondary dropdown-toggle" type="button" id="dropdownMenuButton${row.id}" data-bs-toggle="dropdown" aria-expanded="false">
                                Actions
                            </button>
                            <ul class="dropdown-menu" aria-labelledby="dropdownMenuButton${row.id}">
                                <li>
                                    <a class="dropdown-item" href="${"{{ route('crime.court-hearings.show', ':id') }}".replace(':id', row.id)}">Show</a>
                                </li>
                                ${manage}
                            </ul>
                        </div>
                    `;
                }
            }
        ],
        dom: 'lBfrtip',
        buttons: [
            'copy',
            {
                extend: 'csv',
                text: '{{ __("Export to CSV") }}',
                exportOptions: {
                    columns: [0, 1, 2, 3, 4, 5]
                }
            },
            {
                extend: 'excel',
                text: '{{ __("Export to Excel") }}',
                exportOptions: {
                    columns: [0, 1, 2, 3, 4, 5]
                }
            },
            {
                extend: 'pdf',
                text: '{{ __("Export to PDF") }}',
                exportOptions: {
                    columns: [0, 1, 2, 3, 4, 5]
                }
            }
        ]
    });

    $('#hearing-filters button').on('click', function () {
        filter = $(this).attr('data-filter');
        $('#hearing-filters button').removeClass('btn-primary active').addClass('btn-outline-primary');
        $(this).removeClass('btn-outline-primary').addClass('btn-primary active');
        table.order(orderFor(filter)).ajax.reload();
    });
});
</script>
@endpush
@endsection
