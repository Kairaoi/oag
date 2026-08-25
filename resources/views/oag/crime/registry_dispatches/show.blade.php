@extends('layouts.app')

@section('content')
@include('partials.crime-page-theme')
<div class="container mt-5">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <h2 class="page-heading mb-4">
        Registry Dispatch Details
    </h2>

    <div class="card shadow-lg rounded-3">
        <div class="card-body">
            <div class="mb-3">
                <strong>Case Name:</strong> {{ $dispatch->case->case_name ?? 'N/A' }}
            </div>
            <div class="mb-3">
                <strong>Date Dispatched:</strong> {{ \Carbon\Carbon::parse($dispatch->date_dispatched)->format('d M Y') }}
            </div>
            <div class="mb-3">
                <strong>Dispatched To:</strong> {{ $dispatch->dispatched_to }}
            </div>
            <div class="mb-3">
                <strong>Dispatched By:</strong> {{ $dispatch->dispatchedBy->name ?? 'N/A' }}
            </div>
            <hr>
            <div class="mb-3">
                <strong>Signed Charge Copy Received from Court:</strong>
                {{ $dispatch->copy_returned_at ? $dispatch->copy_returned_at->format('d M Y, g:i A') : 'Not yet received' }}
            </div>
            <div class="mb-3">
                <strong>Given to Lawyer ({{ $dispatch->case->lawyer->name ?? 'N/A' }}):</strong>
                {{ $dispatch->given_to_lawyer_at ? $dispatch->given_to_lawyer_at->format('d M Y, g:i A') : 'Not yet given' }}
            </div>
        </div>

        <div class="card-footer text-center">
            <a href="{{ route('crime.registry-dispatches.index') }}" class="btn btn-primary">Back to Registry Dispatches</a>
            <a href="{{ route('crime.registry-dispatches.certificate', $dispatch->id) }}" class="btn btn-outline-dark">
                <i class="fas fa-file-alt"></i> View / Print Certificate
            </a>
            @can('RecordCourtNotice:Case')
                @if(!$dispatch->copy_returned_at)
                    <form action="{{ route('crime.registry-dispatches.copyReceived', $dispatch->id) }}" method="POST" class="d-inline">
                        @csrf
                        <button type="submit" class="btn btn-action" onclick="return confirm('Confirm the signed charge copy has been received from Court and given to the lawyer?')">
                            <i class="fas fa-check"></i> Confirm Copy Received &amp; Given to Lawyer
                        </button>
                    </form>
                @endif
                <a href="{{ route('crime.court-notices.create', $dispatch->case_id) }}" class="btn btn-outline-primary">
                    <i class="fas fa-envelope"></i> Log Court Notice (PTC / Pigeon Hole)
                </a>
            @endcan
        </div>
    </div>
</div>
@endsection
