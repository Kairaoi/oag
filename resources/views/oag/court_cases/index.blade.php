@extends('layouts.app')

@section('content')
<div class="container mt-5">
    <!-- Breadcrumbs -->
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('crime.court-cases.index') }}">Court Hearings</a></li>
            <li class="breadcrumb-item active" aria-current="page">DataTable</li>
        </ol>
    </nav>
    
    <!-- Heading -->
    <h2 class="text-center mb-4" style="font-family: 'Courier New', Courier, monospace; color: #f8f9fa; text-shadow: 3px 3px 6px rgba(0, 0, 0, 0.4); border-bottom: 4px double #ff6f61; padding-bottom: 20px;">
        Court Hearings DataTable
    </h2>
    
    <!-- Court Cases are always created in the context of a specific,
         charge-filed criminal case — via that case's Workflow dropdown on
         the Criminal Cases list — not from an unscoped entry point here. -->

    <!-- DataTables Table -->
    <div class="table-responsive shadow-lg rounded-3" style="background: linear-gradient(145deg, #f1f1f1, #ffffff); border: 2px solid #007bff; border-radius: 20px;">
        <table class="table table-striped table-hover" id="court-hearing-table" style="border-collapse: separate; border-spacing: 0; border-radius: 20px; overflow: hidden;">
            <thead class="thead-dark" style="background: #343a40; color: #f8f9fa; text-transform: uppercase; letter-spacing: 1px;">
                <tr>
                    <th>ID</th>
                    <th>Case Name</th>
                    <th>Court Outcome</th>
                    <th>Verdict</th>
                    <th>Outcome Date</th>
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

    // The table sits inside a scrollable, overflow-clipped .table-responsive
    // container, which cuts off the Actions dropdown-menu whenever Bootstrap
    // positions it with the default "absolute" Popper strategy. Rendering it
    // with "fixed" strategy instead positions it relative to the viewport,
    // so it floats freely above the table regardless of the container's
    // overflow/scroll clipping.
    function initDropdowns() {
        document.querySelectorAll('#court-hearing-table [data-bs-toggle="dropdown"]').forEach(function (toggleEl) {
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

    $('#court-hearing-table').DataTable({
        processing: true,
        serverSide: true,
        ajax: {
            url: '{{ route('crime.court-cases.datatables') }}',
            dataSrc: 'data', // The key where the table data is located in the response
        },
        columns: [
            { data: 'id', name: 'id' },
            { data: 'case_name', name: 'case_name' },
            { data: 'court_outcome', name: 'court_outcome' },
            { data: 'verdict', name: 'verdict' },
            { data: 'court_outcome_date', name: 'court_outcome_date', render: function(data) {
                return data ? new Date(data).toLocaleDateString() : 'N/A';
            }},
            {
                data: null,
                title: 'Actions',
                render: function(data, type, row) {
                    return `
                        <div class="dropdown">
                            <button class="btn btn-secondary dropdown-toggle" type="button" id="dropdownMenuButton${row.id}" data-bs-toggle="dropdown" aria-expanded="false">
                                Actions
                            </button>
                            <ul class="dropdown-menu" aria-labelledby="dropdownMenuButton${row.id}">
                                <li>
                                    <a class="dropdown-item" href="${"{{ route('crime.court-cases.edit', ':id') }}".replace(':id', row.id)}">Edit</a>
                                </li>
                                <li>
                                    <a class="dropdown-item" href="${"{{ route('crime.court-cases.show', ':id') }}".replace(':id', row.id)}">Show</a>
                                </li>
                                <li>
                                    <a class="dropdown-item text-danger" href="#" onclick="event.preventDefault(); if(confirm('Are you sure you want to delete this item?')) document.getElementById('delete-form-${row.id}').submit();">Delete</a>
                                    <form id="delete-form-${row.id}" action="${"{{ route('crime.court-cases.destroy', ':id') }}".replace(':id', row.id)}" method="POST" class="d-none">
                                        @csrf
                                        @method('DELETE')
                                    </form>
                                </li>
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
                    columns: [0, 1, 2, 3, 4]
                }
            },
            {
                extend: 'excel',
                text: '{{ __("Export to Excel") }}',
                exportOptions: {
                    columns: [0, 1, 2, 3, 4]
                }
            },
            {
                extend: 'pdf',
                text: '{{ __("Export to PDF") }}',
                exportOptions: {
                    columns: [0, 1, 2, 3, 4]
                }
            }
        ],
        drawCallback: function() {
            initDropdowns();
        }
    });
});
</script>
@endpush
@endsection
