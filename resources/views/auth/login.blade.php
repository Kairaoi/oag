@extends('layouts.app')

@section('content')
<div class="auth-wrapper">
    <div class="auth-card">
        <div class="auth-aside d-none d-md-flex">
            <img src="{{ asset('images/oag_logo.png') }}" alt="Coat of Arms of the Republic of Kiribati" class="auth-crest">
            <div class="auth-aside-label">Republic of Kiribati</div>
            <h2 class="auth-aside-title">Office of the<br>Attorney General</h2>
            <p class="auth-aside-text">Case Management System for criminal, civil, legal advice and drafting matters.</p>
            <div class="auth-aside-foot"><i class="fas fa-lock me-2"></i>Authorised personnel only</div>
        </div>

        <div class="auth-main">
            <div class="d-md-none text-center mb-3">
                <img src="{{ asset('images/oag_logo.png') }}" alt="Coat of Arms of the Republic of Kiribati" style="height: 56px;">
            </div>
            <div class="auth-form-header">
                <h1>Staff sign in</h1>
                <p>Use your OAG account to continue.</p>
            </div>

            <form method="POST" action="{{ route('login') }}">
                @csrf

                <div class="mb-3">
                    <label for="email" class="form-label">Email address</label>
                    <div class="input-group has-validation">
                        <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                        <input id="email" type="email" class="form-control @error('email') is-invalid @enderror" name="email" value="{{ old('email') }}" required autocomplete="email" autofocus placeholder="name@ag.gov.ki">
                        @error('email')
                            <div class="invalid-feedback">
                                <strong>{{ $message }}</strong>
                            </div>
                        @enderror
                    </div>
                </div>

                <div class="mb-3">
                    <label for="password" class="form-label">Password</label>
                    <div class="input-group has-validation">
                        <span class="input-group-text"><i class="fas fa-key"></i></span>
                        <input id="password" type="password" class="form-control @error('password') is-invalid @enderror" name="password" required autocomplete="current-password">
                        @error('password')
                            <div class="invalid-feedback">
                                <strong>{{ $message }}</strong>
                            </div>
                        @enderror
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" name="remember" id="remember" {{ old('remember') ? 'checked' : '' }}>
                        <label class="form-check-label" for="remember">Remember me</label>
                    </div>
                    @if (Route::has('password.request'))
                        <a class="small text-decoration-none" href="{{ route('password.request') }}">Forgot password?</a>
                    @endif
                </div>

                <button type="submit" class="btn btn-primary btn-lg w-100">
                    Sign in <i class="fas fa-arrow-right ms-2"></i>
                </button>
            </form>
        </div>
    </div>
</div>
@endsection

@push('styles')
<style>
    .auth-wrapper {
        min-height: 100%;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 1rem;
    }

    .auth-card {
        display: flex;
        width: 100%;
        max-width: 860px;
        background: #fff;
        border: 1px solid #dfe3ea;
        border-radius: 0.75rem;
        overflow: hidden;
        box-shadow: 0 12px 40px rgba(10, 36, 99, 0.12);
    }

    .auth-aside {
        flex: 0 0 42%;
        flex-direction: column;
        justify-content: center;
        padding: 2.5rem;
        color: #fff;
        background:
            radial-gradient(circle at 15% 10%, rgba(127, 227, 238, 0.18), transparent 45%),
            linear-gradient(160deg, #0a2463 0%, #071a4a 100%);
        border-right: 4px solid #f5a623;
    }

    .auth-crest {
        height: 72px;
        width: auto;
        align-self: flex-start;
        margin-bottom: 1.5rem;
        background: #fff;
        border-radius: 50%;
        padding: 6px;
    }

    .auth-aside-label {
        font-size: 11px;
        font-weight: 700;
        letter-spacing: 1.5px;
        text-transform: uppercase;
        color: #7fe3ee;
        margin-bottom: 0.5rem;
    }

    .auth-aside-title {
        font-family: Georgia, 'Times New Roman', serif;
        font-size: 1.85rem;
        font-weight: 700;
        line-height: 1.2;
        margin-bottom: 1rem;
    }

    .auth-aside-text {
        color: #c3ccdf;
        margin-bottom: 2rem;
    }

    .auth-aside-foot {
        margin-top: auto;
        font-size: 12px;
        color: #8b98b8;
    }

    .auth-main {
        flex: 1;
        padding: 2.5rem;
    }

    .auth-form-header {
        margin-bottom: 1.75rem;
    }

    .auth-form-header h1 {
        font-size: 1.6rem;
        color: #0a2463;
        margin-bottom: 0.25rem;
    }

    .auth-form-header p {
        color: #5d6779;
        margin: 0;
    }

    .auth-main .input-group-text {
        background: #f4f6fa;
        color: #8b98b8;
        min-width: 42px;
        justify-content: center;
    }

    .auth-main .form-control {
        padding-top: 0.6rem;
        padding-bottom: 0.6rem;
    }

    @media (max-width: 575.98px) {
        .auth-main {
            padding: 1.5rem;
        }
    }
</style>
@endpush
