@extends('layouts.app')

@section('content')
@include('partials.crime-page-theme')
<div class="container mt-5">
    <!-- Breadcrumbs -->
    <nav aria-label="breadcrumb">
    {{ Breadcrumbs::render() }}
    </nav>


    <!-- Heading -->
    <h2 class="page-heading mb-4">
        Victim Management
    </h2>

    <!-- Create New Victim Button -->
    @if (auth()->user()->hasAnyRole(['dpp', 'super_admin']) || auth()->user()->can('Create:Case'))
    <div class="mb-3">
        <a href="{{ route('crime.victim.create') }}" class="btn btn-action">
            <i class="fas fa-plus-circle me-2"></i> Create New Victim
        </a>
    </div>
    @endif

    <!-- DataTables Table -->
    <div class="table-responsive shadow-lg rounded-3 overflow-hidden page-card">
        <table class="table table-striped table-hover" id="victim-table">
            <thead class="thead-dark">
                <tr>
                    <th>ID</th>
                    <th>First Name</th>
                    <th>Last Name</th>
                    <th>Gender</th>
                    <th>Date of Birth</th>
                    <th>Age</th>
                    <th>Age Group</th>
                    <th>Created By</th>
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
    if ($.fn.DataTable.isDataTable('#victim-table')) {
        $('#victim-table').DataTable().clear().destroy();
    }

    $('#victim-table').DataTable({
        processing: true,
        serverSide: true,
        ajax: '{{ route('crime.victim.datatables') }}',
        columns: [
            { data: 'id', name: 'id' },
            { data: 'first_name', name: 'first_name' },
            { data: 'last_name', name: 'last_name' },
            { data: 'gender', name: 'gender' },
            { data: 'date_of_birth', name: 'date_of_birth' },
            { data: 'age', name: 'age' },
            { data: 'age_group', name: 'age_group' },
            { data: 'created_by_name', name: 'created_by_name' },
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
                                ${row.can_edit ? `<li>
                                    <a class="dropdown-item" href="${"{{ route('crime.victim.edit', ':id') }}".replace(':id', row.id)}">Edit</a>
                                </li>` : ''}
                                <li>
                                    <a class="dropdown-item" href="${"{{ route('crime.victim.show', ':id') }}".replace(':id', row.id)}">View</a>
                                </li>
                                ${row.can_edit ? `<li>
                                    <form action="${"{{ route('crime.victim.destroy', ':id') }}".replace(':id', row.id)}" method="POST" class="d-inline">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-danger btn-sm" onclick="return confirm('Are you sure?')">Delete</button>
                                    </form>
                                </li>` : ''}
                            </ul>
                        </div>`;
                },
                orderable: false,
                searchable: false
            }
        ],
        language: {
            processing: '<i class="fa fa-spinner fa-spin"></i> Processing...',
            lengthMenu: 'Show _MENU_ entries',
            zeroRecords: 'No matching records found',
            info: 'Showing _START_ to _END_ of _TOTAL_ entries',
            infoEmpty: 'Showing 0 to 0 of 0 entries',
            infoFiltered: '(filtered from _MAX_ total entries)',
            search: 'Search:',
            paginate: {
                first: 'First',
                last: 'Last',
                next: 'Next',
                previous: 'Previous'
            }
        }
    });
});
</script>
@endpush
@endsection
