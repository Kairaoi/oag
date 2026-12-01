<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <!-- CSRF Token -->
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', 'Laravel') }}</title>

    <!-- Fonts & icons -->
    <link rel="dns-prefetch" href="//fonts.bunny.net">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">

    <!-- Scripts -->
    @vite(['resources/sass/app.scss', 'resources/js/app.js'])

    {{-- Styles from @stack('styles') --}}
    @stack('styles')
</head>
<body>
    <div id="app">
        <nav class="navbar navbar-expand-md navbar-dark navbar-utility">
            <div class="container">
                <a class="navbar-brand" href="{{ url('/') }}">
                    Government of Kiribati &mdash; Office of the Attorney General
                </a>
                <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarSupportedContent" aria-controls="navbarSupportedContent" aria-expanded="false" aria-label="{{ __('Toggle navigation') }}">
                    <span class="navbar-toggler-icon"></span>
                </button>

                <div class="collapse navbar-collapse" id="navbarSupportedContent">
                    <ul class="navbar-nav me-auto"></ul>

                    <span class="badge-official d-none d-lg-inline me-3">Official Government Portal</span>

                    <ul class="navbar-nav ms-auto">
                        @guest
                            @if (Route::has('login'))
                                <li class="nav-item">
                                    <a class="nav-link" href="{{ route('login') }}">{{ __('Login') }}</a>
                                </li>
                            @endif

                            @if (Route::has('register'))
                                <li class="nav-item">
                                    <a class="nav-link" href="{{ route('register') }}">{{ __('Register') }}</a>
                                </li>
                            @endif
                        @else
                            <li class="nav-item dropdown">
                                <a id="navbarDropdown" class="nav-link dropdown-toggle d-flex align-items-center" href="#" role="button" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false" v-pre>
                                    <span class="user-avatar">{{ strtoupper(mb_substr(Auth::user()->name, 0, 1)) }}</span>
                                    {{ Auth::user()->name }}
                                </a>

                                <div class="dropdown-menu dropdown-menu-end" aria-labelledby="navbarDropdown">
                                    <h6 class="dropdown-header">Divisions</h6>
                                    <a class="dropdown-item" href="{{ route('crime.boards.index') }}"><i class="fas fa-gavel fa-fw me-2 text-muted"></i>Criminal Case</a>
                                    <a class="dropdown-item" href="{{ route('civil.boards.index') }}"><i class="fas fa-balance-scale fa-fw me-2 text-muted"></i>Civil Case</a>
                                    <a class="dropdown-item" href="{{ route('civil2.cases.index') }}"><i class="fas fa-folder fa-fw me-2 text-muted"></i>Civil Case II</a>
                                    <a class="dropdown-item" href="{{ route('legal.boards.index') }}"><i class="fas fa-comments fa-fw me-2 text-muted"></i>Legal Advice</a>
                                    <a class="dropdown-item" href="{{ route('draft.boards.index') }}"><i class="fas fa-pen-nib fa-fw me-2 text-muted"></i>Drafting</a>
                                    @role('cm.sysadmin')
                                        <div class="dropdown-divider"></div>
                                        <a class="dropdown-item" href="{{ route('filament.admin.resources.users.index') }}"><i class="fas fa-user-cog fa-fw me-2 text-muted"></i>Roles Management</a>
                                    @endrole

                                    <div class="dropdown-divider"></div>
                                    <a class="dropdown-item" href="{{ route('logout') }}"
                                       onclick="event.preventDefault();
                                                     document.getElementById('logout-form').submit();">
                                        <i class="fas fa-sign-out-alt fa-fw me-2 text-muted"></i>{{ __('Logout') }}
                                    </a>

                                    <form id="logout-form" action="{{ route('logout') }}" method="POST" class="d-none">
                                        @csrf
                                    </form>
                                </div>
                            </li>
                        @endguest
                    </ul>
                </div>
            </div>
        </nav>

        @auth
            @include('partials.header')
        @endauth

        <main class="py-4 flex-fill">
            {{-- Flash messages set by redirects (->with('success'|'error'|'status'|'warning', ...)). --}}
            @foreach (['success' => 'success', 'status' => 'info', 'warning' => 'warning', 'error' => 'danger'] as $flashKey => $flashClass)
                @if (session($flashKey))
                    <div class="container">
                        <div class="alert alert-{{ $flashClass }} alert-dismissible fade show" role="alert">
                            {{ session($flashKey) }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    </div>
                @endif
            @endforeach
            @yield('content')
        </main>
    </div>

    @auth
        @include('partials.footer')
    @endauth

    {{-- Scripts from @stack('scripts') --}}
    @stack('scripts')
</body>
</html>
