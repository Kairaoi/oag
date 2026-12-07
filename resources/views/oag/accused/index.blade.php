@extends('layouts.app')

@section('content')
@include('partials.crime-page-theme')
<div class="container mt-5">
       <!-- Breadcrumbs -->
       <!-- Breadcrumbs -->
    <nav aria-label="breadcrumb">
    {{ Breadcrumbs::render() }}
    </nav>

    <!-- Heading -->
    <h2 class="page-heading mb-4">
        Accused DataTable
    </h2>
    
    <!-- Create New Accused Button -->
    @if (auth()->user()->hasAnyRole(['dpp', 'super_admin']) || auth()->user()->can('Create:Case'))
    <div class="mb-3">
        <a href="{{ route('crime.accused.create') }}" class="btn btn-action">
            <i class="fas fa-plus-circle me-2"></i> Create New Accused
        </a>
    </div>
    @endif

    <!-- DataTables Table -->
    <div class="table-responsive shadow-lg rounded-3 overflow-hidden page-card">
        <table class="table table-striped table-hover" id="accused-table">
            <thead class="thead-dark">
                <tr>
                    <th>ID</th>
                    <th>First Name</th>
                    <th>Last Name</th>
                    <th>Gender</th>
                    <th>Date of Birth</th>
                    <th>Age</th>
                    
                    
                    <th>Offence Name</th>
                    <th>Offence Category</th>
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
    if ($.fn.DataTable.isDataTable('#accused-table')) {
        $('#accused-table').DataTable().clear().destroy();
    }

    $('#accused-table').DataTable({
        processing: true,
        serverSide: true,
        ajax: '{{ route('crime.accused.datatables') }}',
        columns: [
            { data: 'id', name: 'id' },
            { data: 'first_name', name: 'first_name' },
            { data: 'last_name', name: 'last_name' },
            { data: 'gender', name: 'gender' },
            { data: 'date_of_birth', name: 'date_of_birth' },
            { 
            data: 'date_of_birth', 
            name: 'date_of_birth',
            render: function(data, type, row) {
                // Calculate the age from date_of_birth
                if (data) {
                    var dob = new Date(data);
                    var today = new Date();
                    var age = today.getFullYear() - dob.getFullYear();
                    var month = today.getMonth() - dob.getMonth();
                    if (month < 0 || (month === 0 && today.getDate() < dob.getDate())) {
                        age--;
                    }
                    return age;
                }
                return '';
            }
        },
           
            
            { data: 'offence_name', name: 'offence_name' },
            { data: 'category_name', name: 'category_name' },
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
                                    <a class="dropdown-item" href="${"{{ route('crime.accused.edit', ':id') }}".replace(':id', row.id)}">Edit</a>
                                </li>` : ''}
                                <li>
                                    <a class="dropdown-item" href="${"{{ route('crime.accused.show', ':id') }}".replace(':id', row.id)}">Show</a>
                                </li>
                                ${row.can_edit ? `<li>
                                    <a class="dropdown-item text-danger" href="#" onclick="event.preventDefault(); if(confirm('Are you sure you want to delete this item?')) document.getElementById('delete-form-${row.id}').submit();">Delete</a>
                                    <form id="delete-form-${row.id}" action="${"{{ route('crime.accused.destroy', ':id') }}".replace(':id', row.id)}" method="POST" class="d-none">
                                        @csrf
                                        @method('DELETE')
                                    </form>
                                </li>` : ''}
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
                    columns: [1, 2, 3, 4,5,6,7,8]
                }
            },
            {
                extend: 'excel',
                text: '{{ __("Export to Excel") }}',
                exportOptions: {
                    columns: [1, 2, 3, 4,5,6,7,8]
                }
            },
            {
                extend: 'pdf',
                text: '{{ __("Export to PDF") }}',
                exportOptions: {
                    columns: [1, 2, 3, 4,5,6,7,8]
                }
            }
        ]
    });
});

</script>
@endpush
@endsection
