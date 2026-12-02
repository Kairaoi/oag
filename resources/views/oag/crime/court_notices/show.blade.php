@extends('layouts.app')

@section('content')
@include('partials.crime-page-theme')
<div class="container mt-5">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <h2 class="page-heading mb-4">Court Notice Details</h2>

    <div class="card shadow-lg rounded-3">
        <div class="card-body">
            <div class="mb-3">
                <strong>Case Name:</strong> {{ $notice->case->case_name ?? 'N/A' }}
            </div>
            <div class="mb-3">
                <strong>Notice Type:</strong> {{ $notice->notice_type }}
            </div>
            <div class="mb-3">
                <strong>Details:</strong> {{ $notice->notice_details ?: 'N/A' }}
            </div>
            <div class="mb-3">
                <strong>Received At:</strong> {{ $notice->received_at->format('d M Y, g:i A') }}
            </div>
            <div class="mb-3">
                <strong>Received By:</strong> {{ $notice->receivedBy->name ?? 'N/A' }}
            </div>
            <hr>
            <div class="mb-3">
                <strong>Given to Lawyer:</strong>
                {{ $notice->given_to_lawyer_at ? $notice->given_to_lawyer_at->format('d M Y, g:i A') . ' by ' . ($notice->givenToLawyerBy->name ?? 'N/A') : 'Not yet given' }}
            </div>
        </div>

        <div class="card-footer text-center">
            <a href="{{ route('crime.court-notices.index') }}" class="btn btn-primary">Back to Court Notices</a>
            @can('RecordCourtNotice:Case')
                @if(!$notice->given_to_lawyer_at)
                    <form action="{{ route('crime.court-notices.givenToLawyer', $notice->id) }}" method="POST" class="d-inline">
                        @csrf
                        <button type="submit" class="btn btn-action" onclick="return confirm('Confirm this notice has been given to the responsible lawyer?')">
                            <i class="fas fa-check"></i> Confirm Given to Lawyer
                        </button>
                    </form>
                @endif
            @endcan
        </div>
    </div>
</div>
@endsection
