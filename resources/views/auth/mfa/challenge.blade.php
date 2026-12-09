@extends('auth.mfa.layout')
@section('title', 'Enter your code')

@section('content')
    <h1>Enter your code</h1>
    <p class="lead">Open the authenticator app on your phone and type the 6-digit code for OAG Case System.</p>
    <form method="POST" action="{{ route('mfa.verify') }}">
        @csrf
        <label for="code">Code</label>
        <input id="code" name="code" autocomplete="one-time-code" autocapitalize="none" maxlength="20" required autofocus>
        @error('code')<div class="error" role="alert">{{ $message }}</div>@enderror
        <button type="submit" class="btn">Sign in</button>
    </form>
    <p class="small" style="text-align:center">No phone? Type one of your backup codes instead, or ask the administrator to reset your MFA.</p>
@endsection
