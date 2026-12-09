@extends('auth.mfa.layout')
@section('title', 'Set up your sign-in code')

@section('content')
    <h1>Set up your sign-in code</h1>
    <p class="lead">The administrator has turned on MFA for {{ auth()->user()->name }}. You do this once.</p>
    @if ($ownSetup)
        <p class="small">If you have to start again later, you need this setup code. Write it down: <span class="key">{{ $ownSetup }}</span></p>
    @endif
    <ol>
        <li>On your phone, install <strong>Google Authenticator</strong> or <strong>Microsoft Authenticator</strong>.</li>
        <li>In the app, add an account and scan this code.
            <div class="qr" id="qr" data-uri="{{ $uri }}"></div>
            <details class="small"><summary>Cannot scan it?</summary>Type this key in the phone app, not on this page: <span class="key">{{ implode(' ', str_split($secret, 4)) }}</span></details>
        </li>
        <li>Type the 6-digit code the app shows{{ $ownSetup ? '.' : ', and the setup code the administrator gave you.' }}</li>
    </ol>
    <form method="POST" action="{{ route('mfa.confirm') }}">
        @csrf
        <label for="code">6-digit code</label>
        <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required autofocus>
        @error('code')<div class="error" role="alert">{{ $message }}</div>@enderror
        @unless ($ownSetup)
            <label for="setup_code" style="margin-top:1rem">Setup code from the administrator</label>
            <input id="setup_code" class="text" name="setup_code" autocomplete="off" autocapitalize="none" maxlength="40" placeholder="like abcde-fghjk" required value="{{ old('setup_code') }}">
            @error('setup_code')<div class="error" role="alert">{{ $message }}</div>@enderror
            <div class="small">The administrator gives it to you in person. It is not on this page or in the phone app.</div>
        @endunless
        <button type="submit" class="btn">Continue</button>
    </form>
@endsection

@section('scripts')
    {{-- Drawn on this page, so the key is never sent to another website. --}}
    <script src="{{ asset('js/qrcode-generator.js') }}"></script>
    <script>
        (function () {
            const box = document.getElementById('qr');
            const qr = qrcode(0, 'M');
            qr.addData(box.dataset.uri);
            qr.make();
            box.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 16, scalable: true });
        })();
    </script>
@endsection
