@extends('layouts.app')

@section('content')
<div class="container">
    <h2>Create Court Hearing</h2>

    <form action="{{ route('crime.court-hearings.store') }}" method="POST">
        @csrf
        @include('oag.court_hearing._form')
    </form>
</div>
@endsection
