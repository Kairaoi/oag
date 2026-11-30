@extends('layouts.app')

@section('content')
<div class="container" style="max-width: 900px;">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('crime.court-cases.show', $courtCase->id) }}">Court Case</a></li>
            <li class="breadcrumb-item active" aria-current="page">Grounds for Appeal</li>
        </ol>
    </nav>

    <h2 class="h4 mb-4" style="color: #0a2463;">Grounds for appeal assessment</h2>

    <form method="POST" action="{{ route('crime.appeal-assessments.store') }}" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="court_case_id" value="{{ $courtCase->id }}">

        @include('oag.crime.appeal_assessments._form')

        <div class="d-flex justify-content-end gap-2">
            <a href="{{ route('crime.court-cases.show', $courtCase->id) }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">Submit to Head of Department</button>
        </div>
    </form>
</div>
@endsection
