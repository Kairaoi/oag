@extends('layouts.app')

@section('content')
<div class="container">
    <h2>Edit Court Hearing</h2>

    <form action="{{ route('crime.court-hearings.update', $hearing->id) }}" method="POST">
        @csrf
        @method('PUT')
        @include('oag.court_hearing._form')
    </form>
</div>
@endsection
