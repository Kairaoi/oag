@extends('layouts.app')

@section('content')
@include('partials.crime-page-theme')
@include('oag.crime.reports._styles')
<div class="container mt-4 mb-5">
    <nav aria-label="breadcrumb">{{ Breadcrumbs::render() }}</nav>

    <h1 class="page-heading h2 mb-2">Criminal Case Reports</h1>
    <p class="text-muted mb-4">
        Choose a report, then narrow it by date, island or lawyer. Each one can be printed or opened in Excel.
        @if ($ownOnly) Your reports cover your own cases and those not yet allocated. @endif
    </p>

    @include('oag.crime.reports._stats', ['stats' => $headline])

    @foreach ($groups as $group => $reports)
        <h2 class="h5 mt-4 mb-3">{{ $group }}</h2>
        <div class="row g-3">
            @foreach ($reports as $key => [$title, $description, $icon])
                <div class="col-md-6 col-lg-4">
                    <a class="rp-card" href="{{ route('crime.reports.show', $key) }}">
                        <i class="fas {{ $icon }}" aria-hidden="true"></i>
                        <span><strong>{{ $title }}</strong><br><span class="small text-muted">{{ $description }}</span></span>
                    </a>
                </div>
            @endforeach
        </div>
    @endforeach
</div>
@endsection
