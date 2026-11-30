@extends('layouts.app')

@section('content')
<div class="container" style="max-width: 900px;">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('crime.court-cases.show', $courtCase->id) }}">Court Case</a></li>
            <li class="breadcrumb-item"><a href="{{ route('crime.appeal-assessments.show', $assessment->id) }}">Grounds for Appeal</a></li>
            <li class="breadcrumb-item active" aria-current="page">Edit</li>
        </ol>
    </nav>

    <h2 class="h4 mb-4" style="color: #0a2463;">Edit grounds for appeal assessment</h2>

    @if ($assessment->status === \App\Models\OAG\Crime\AppealAssessment::STATUS_RETURNED)
        <div class="alert alert-warning">
            <strong>Returned for revision.</strong>
            {{ $assessment->ag_decision === 'returned' ? $assessment->ag_comments : $assessment->hod_comments }}
        </div>
    @endif

    <form method="POST" action="{{ route('crime.appeal-assessments.update', $assessment->id) }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        @include('oag.crime.appeal_assessments._form')

        <div class="d-flex justify-content-end gap-2">
            <a href="{{ route('crime.appeal-assessments.show', $assessment->id) }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">Resubmit to Head of Department</button>
        </div>
    </form>
</div>
@endsection
