@extends('layouts.app')

@section('content')
@if(session('caseid'))
    @php
        $caseid = session('caseid');
    @endphp
@endif

@include('partials.crime-page-theme')
<style>
        /* Status badges */
        .status-badge {
            padding: 6px 12px;
            border-radius: 30px;
            font-weight: bold;
            display: inline-block;
            text-align: center;
        }
        
        .status-pending {
            background-color: #ffc107;
            color: #212529;
        }
        
        .status-sufficient {
            background-color: #28a745;
            color: white;
        }
        
        .status-insufficient {
            background-color: #dc3545;
            color: white;
        }
        
        .status-returned {
            background-color: #6c757d;
            color: white;
        }
        
        /* Action type badges */
        .action-badge {
            padding: 6px 12px;
            border-radius: 30px;
            font-weight: bold;
            display: inline-block;
        }
        
        .action-review {
            background-color: #17a2b8;
            color: white;
        }
        
        .action-reallocate {
            background-color: #fd7e14;
            color: white;
        }
        
        .action-court {
            background-color: #6610f2;
            color: white;
        }
    </style>
<div class="container mt-5">
    <!-- Breadcrumbs -->
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ url('/') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('crime.CaseReview.index') }}">Case Reviews</a></li>
            <li class="breadcrumb-item active" aria-current="page">Case Review DataTable</li>
        </ol>
    </nav>

    <!-- Heading -->
    <h2 class="page-heading mb-4">
        Case Reviews
    </h2>

    <!-- DataTable -->
    <div class="table-responsive shadow-lg rounded-3 overflow-hidden page-card">
        <table class="table table-striped table-hover" id="case-review-table">
            <thead class="thead-dark">
                <tr>
                    <th>ID</th>
                    <th>Case Name</th>
                    <th>Current Lawyer</th>
                    <th>Evidence Status</th>
                 
                    <th>Particulars</th>
                    <!-- <th>Review Date</th> -->
                    <th>Reallocation Details</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</div>
@endsection

@push('scripts')
<!-- DataTables and Export Dependencies -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.datatables.net/1.10.25/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/buttons/1.7.1/js/dataTables.buttons.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.2.2/jszip.min.js"></script>
<script src="https://cdn.datatables.net/buttons/1.7.1/js/buttons.html5.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.70/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.70/vfs_fonts.js"></script>

<link rel="stylesheet" href="https://cdn.datatables.net/1.10.25/css/jquery.dataTables.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/1.7.1/css/buttons.dataTables.min.css">

<script>
$(document).ready(function() {
    $('#case-review-table').DataTable({
        processing: true,
        serverSide: true,
        destroy: true,
        ajax: '{{ route('crime.CaseReview.datatables') }}',
        dom: 'Bfrtip',
        buttons: ['copyHtml5', 'excelHtml5', 'csvHtml5', 'pdfHtml5'],
        columns: [
            { data: 'id', name: 'id' },
            {
                data: 'case_name', name: 'case_name',
                render: function(data, type, row) {
                    if (row.case && row.case.court_case_number) {
                        return `<strong>${data}</strong><br><small class="text-muted">Court Case #: ${row.case.court_case_number}</small>`;
                    }
                    return data;
                }
            },
            {
                data: null, name: 'current_lawyer',
                render: function(data, type, row) {
                    if (row.action_type === 'reallocate' && row.new_lawyer_name) {
                        return `<span class="text-success">${row.new_lawyer_name}</span><br><small class="text-muted">Reassigned from: ${row.created_by.name || 'N/A'}</small>`;
                    }
                    return row.created_by.name || 'N/A';
                }
            },
            {
                data: 'evidence_status', name: 'evidence_status',
                render: function(data) {
                    const statuses = {
                        pending_review: 'status-pending',
                        sufficient_evidence: 'status-sufficient',
                        insufficient_evidence: 'status-insufficient',
                        returned_to_police: 'status-returned'
                    };
                    const label = {
                        pending_review: 'Pending Review',
                        sufficient_evidence: 'Sufficient Evidence',
                        insufficient_evidence: 'Insufficient Evidence',
                        returned_to_police: 'Returned to Police'
                    };
                    return `<span class="status-badge ${statuses[data] || ''}">${label[data] || data}</span>`;
                }
            },
           
            {
                data: 'offence_particulars', name: 'offence_particulars',
                render: function(data) {
                    return data && data.length > 50 ? data.substring(0, 50) + '...' : (data || 'No particulars');
                }
            },
            // {
            //     data: 'review_date', name: 'review_date',
            //     render: function(data) {
            //         const date = new Date(data);
            //         return `${date.toLocaleDateString()} ${date.toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'})}`;
            //     }
            // },
            {
                data: 'reallocation_details', name: 'reallocation_details',
                render: function(data) {
                    return data || '<span class="text-muted">None</span>';
                }
            },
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
                                        <a class="dropdown-item" href="${"{{ route('crime.CaseReview.edit', ':id') }}".replace(':id', row.id)}">Edit</a>
                                    </li>
                                    <li>
                                        <a class="dropdown-item" href="${"{{ route('crime.CaseReview.show', ':id') }}".replace(':id', row.id)}">Show</a>
                                    </li>
                                    <li>
                                        <a class="dropdown-item text-danger" href="#" onclick="event.preventDefault(); if(confirm('Are you sure you want to delete this item?')) document.getElementById('delete-form-${row.id}').submit();">Delete</a>
                                        <form id="delete-form-${row.id}" action="${"{{ route('crime.CaseReview.destroy', ':id') }}".replace(':id', row.id)}" method="POST" class="d-none">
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
                        columns: [0, 1, 2, 3, 4, 5, 6, 7]
                    }
                },
                {
                    extend: 'excel',
                    text: '{{ __("Export to Excel") }}',
                    exportOptions: {
                        columns: [0, 1, 2, 3, 4, 5, 6, 7]
                    }
                },
                {
                    extend: 'pdf',
                    text: '{{ __("Export to PDF") }}',
                    exportOptions: {
                        columns: [0, 1, 2, 3, 4, 5, 6, 7]
                    }
                }
            ],
        });
    });
    </script>
    @endpush
