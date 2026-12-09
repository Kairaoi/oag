@extends('auth.mfa.layout')
@section('title', 'Choose your own password')

@section('content')
    <h1>{{ $forced && ! $expired ? 'Choose your own password' : 'Choose a new password' }}</h1>
    <p class="lead">@if ($expired)
        {{ auth()->user()->name }}, your password has run out. Choose a new one that only you know.
    @elseif ($forced)
        Someone else knows the password you have now, {{ auth()->user()->name }}. Choose one that only you know.
    @else
        For {{ auth()->user()->name }}. Choose one that only you know.
    @endif</p>
    <form method="POST" action="{{ route('own-password.save') }}">
        @csrf
        <input type="hidden" name="username" value="{{ auth()->user()->email }}" autocomplete="username">
        @unless ($forced)
            <label for="current_password">The password you have now</label>
            <input id="current_password" class="text" type="password" name="current_password" autocomplete="current-password" required autofocus style="margin-bottom:1rem">
            @error('current_password')<div class="error" role="alert" style="margin:-.6rem 0 1rem">{{ $message }}</div>@enderror
        @endunless
        <label for="password">New password</label>
        <input id="password" class="text" type="password" name="password" autocomplete="new-password" minlength="10" maxlength="72" required @if ($forced) autofocus @endif>
        <div class="small">At least 10 characters. Three or four words together are easy to remember.</div>
        @error('password')<div class="error" role="alert">{{ $message }}</div>@enderror
        <label for="password_confirmation" style="margin-top:1rem">Type it again</label>
        <input id="password_confirmation" class="text" type="password" name="password_confirmation" autocomplete="new-password" maxlength="72" required>
        <button type="submit" class="btn">Save</button>
    </form>
    @unless ($forced)
        <a class="link" style="text-align:center" href="{{ route('home') }}">Back</a>
    @endunless
@endsection
