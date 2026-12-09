@extends('auth.mfa.layout')
@section('title', 'Save your backup codes')

@section('content')
    <h1>Save your backup codes</h1>
    <p class="lead">Use one if you lose your phone. Each code works once. They are shown <strong>only now</strong>.</p>
    <div class="codes">@foreach ($codes as $code)<span>{{ $code }}</span>@endforeach</div>
    <p class="small">Print them or write them down, and keep them in a safe place away from your phone.</p>
    <button type="button" class="btn light no-print" onclick="window.print()">Print</button>
    <form method="POST" action="{{ route('mfa.codes.saved') }}" class="no-print">
        @csrf
        <button type="submit" class="btn">I have saved them</button>
    </form>
@endsection
