@extends('layouts.app')

@section('content')
@include('partials.crime-page-theme')
<div class="container mt-5">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('crime.court-hearings.index') }}">Court Hearings</a></li>
            <li class="breadcrumb-item active" aria-current="page">Edit</li>
        </ol>
    </nav>

    <h2 class="page-heading mb-4">Edit Court Hearing</h2>

    <form action="{{ route('crime.court-hearings.update', $hearing->id) }}" method="POST" class="p-4 shadow-lg rounded page-card">
        @csrf
        @method('PUT')
        @include('oag.court_hearing._form')
    </form>
</div>
@endsection
