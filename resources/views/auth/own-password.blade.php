@extends('auth.mfa.layout')
@section('title', 'Choose your own password')

@section('content')
    <h1>Choose your own password</h1>
    <p class="lead">Someone else knows the password you have now, {{ auth()->user()->name }}. Choose one that only you know.</p>
    <form method="POST" action="{{ route('own-password.save') }}">
        @csrf
        <input type="hidden" name="username" value="{{ auth()->user()->email }}" autocomplete="username">
        <label for="password">New password</label>
        <input id="password" class="text" type="password" name="password" autocomplete="new-password" minlength="10" maxlength="72" required autofocus>
        <div class="small">At least 10 characters. Three or four words together are easy to remember.</div>
        @error('password')<div class="error" role="alert">{{ $message }}</div>@enderror
        <label for="password_confirmation" style="margin-top:1rem">Type it again</label>
        <input id="password_confirmation" class="text" type="password" name="password_confirmation" autocomplete="new-password" maxlength="72" required>
        <button type="submit" class="btn">Save</button>
    </form>
@endsection
