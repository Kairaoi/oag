@extends('layouts.app')

@section('content')
    @include('oag.crime.ag_reviews._detail', [
        'side' => 'oag.crime.ag_reviews._side_decision',
        'pageLabel' => 'Record AG Decision',
    ])
@endsection
