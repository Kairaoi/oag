@extends('layouts.app')

@section('content')
<div class="container hf-page my-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('crime.court-hearings.index') }}">Court Hearings</a></li>
            <li class="breadcrumb-item active" aria-current="page">Add</li>
        </ol>
    </nav>

    <h1 class="h3 mb-1">Add a court hearing</h1>
    <div class="text-muted mb-3">A court date or pre-trial conference (PTC) on a case.</div>

    @include('oag.court_hearing._form')
</div>
@endsection
