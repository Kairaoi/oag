<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <!-- CSRF Token -->
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', 'Laravel') }}</title>

    <!-- Fonts -->
    <link rel="dns-prefetch" href="//fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=Nunito" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">

    <!-- Scripts -->
    @vite(['resources/sass/app.scss', 'resources/js/app.js'])
    <style>
        html, body {
            height: 100%;
            margin: 0;
        }
        body {
            display: flex;
            flex-direction: column;
        }
        #app {
            flex: 1;
        }
        footer {
            background-color: #f8f9fa;
            padding: 20px;
            text-align: center;
            border-top: 1px solid #e0e0e0;
        }
        .navbar-utility {
            background: #0a2463 !important;
            font-size: 12.5px;
            padding-top: 6px;
            padding-bottom: 6px;
        }
        .navbar-utility .navbar-brand {
            font-size: 12.5px;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            color: #b9c4e0 !important;
        }
        .navbar-utility .nav-link,
        .navbar-utility .dropdown-toggle {
            color: #d7deee !important;
        }
        .navbar-utility .badge-official {
            color: #7fe3ee;
            font-weight: 600;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            font-size: 11.5px;
        }
    </style>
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
                    <!-- Left Side Of Navbar -->
                    <ul class="navbar-nav me-auto">
                        @auth
                            <li class="nav-item dropdown">
                                <a id="caseManagementDropdown" class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                    Case Management
                                </a>
                                <div class="dropdown-menu" aria-labelledby="caseManagementDropdown">
                                    @unless(auth()->user()->hasRole('staff'))
                                        <a class="dropdown-item" href="{{ route('crime.criminalCase.index') }}">Criminal Case List</a>
                                    @endunless
                                    @canany(['Review:Case', 'RecordClosure:Case', 'ReturnMagistratesReferral:Case'])
                                        <a class="dropdown-item" href="{{ route('crime.CaseReview.index') }}">Case Reviews</a>
                                    @endcanany
                                    @canany(['RecordCourtCase:Case', 'FileCourtCase:Case'])
                                        <a class="dropdown-item" href="{{ route('crime.court-hearings.index') }}">Court Hearings</a>
                                    @endcanany
                                    @canany(['Review:Case', 'DecideAgReview:Case'])
                                        <a class="dropdown-item" href="{{ route('crime.ag-reviews.index') }}">AG Reviews</a>
                                    @endcanany
                                    @canany(['FileCourtCase:Case', 'RecordCourtNotice:Case'])
                                        <a class="dropdown-item" href="{{ route('crime.registry-dispatches.index') }}">Registry Dispatches</a>
                                    @endcanany
                                    @can('RecordCourtNotice:Case')
                                        <a class="dropdown-item" href="{{ route('crime.court-notices.index') }}">Court Notices</a>
                                    @endcan
                                    @canany(['DecideAppealGrounds:Case', 'RecordCourtOfAppeal:Case', 'Allocate:Case', 'AllocateAppeal:Case'])
                                        <a class="dropdown-item" href="{{ route('crime.appeal.index') }}">Appeal Cases</a>
                                    @endcanany
                                    @can('DecideAppealGrounds:Case')
                                        <a class="dropdown-item" href="{{ route('crime.appeal-grounds-reviews.index') }}">Appeal Grounds Reviews</a>
                                    @endcan
                                    @can('RecordCourtOfAppeal:Case')
                                        <a class="dropdown-item" href="{{ route('crime.courtOfAppeal.index') }}">Court of Appeal</a>
                                    @endcan
                                    <div class="dropdown-divider"></div>
                                    <a class="dropdown-item" href="{{ route('civil.boards.index') }}">Civil Case</a>
                                    <a class="dropdown-item" href="{{ route('civil2.cases.index') }}">Civil Case II</a>
                                    <a class="dropdown-item" href="{{ route('legal.boards.index') }}">Legal Advice</a>
                                    <a class="dropdown-item" href="{{ route('draft.boards.index') }}">Drafting</a>
                                </div>
                            </li>
                        @endauth
                    </ul>

                    <span class="badge-official d-none d-lg-inline">Official Government Portal</span>

                    <!-- Right Side Of Navbar -->
                    <ul class="navbar-nav ms-auto">
                        <!-- Authentication Links -->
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
                            <li class="nav-item dropdown" id="notification-bell">
                                <a id="notificationDropdown" class="nav-link dropdown-toggle position-relative" href="#" role="button" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                    <i class="fas fa-bell"></i>
                                    <span id="notification-badge" class="badge rounded-pill bg-danger position-absolute" style="top:0; right:0; font-size:0.6rem; display:none;">0</span>
                                </a>
                                <div class="dropdown-menu dropdown-menu-end shadow" aria-labelledby="notificationDropdown" style="min-width:320px; max-height:400px; overflow-y:auto;">
                                    <div class="d-flex justify-content-between align-items-center px-3 py-1">
                                        <strong class="small">Notifications</strong>
                                        <a href="#" id="notification-mark-all" class="small">Mark all read</a>
                                    </div>
                                    <div class="dropdown-divider"></div>
                                    <div id="notification-list">
                                        <span class="dropdown-item-text text-muted small">Loading&hellip;</span>
                                    </div>
                                </div>
                            </li>
                            <li class="nav-item dropdown">
                                <a id="navbarDropdown" class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false" v-pre>
                                    {{ Auth::user()->name }}
                                </a>

                                <div class="dropdown-menu dropdown-menu-end" aria-labelledby="navbarDropdown">
                                    @role('super_admin')
                                        <a class="dropdown-item" href="{{ route('filament.admin.resources.users.index') }}">Roles Management</a>
                                        <div class="dropdown-divider"></div>
                                    @endrole

                                    <a class="dropdown-item" href="{{ route('logout') }}"
                                       onclick="event.preventDefault();
                                                     document.getElementById('logout-form').submit();">
                                        {{ __('Logout') }}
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
            @yield('content')
        </main>
    </div>

    @auth
        @include('partials.footer')
    @endauth

    @auth
    <script>
        (function () {
            const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
            const list = document.getElementById('notification-list');
            const badge = document.getElementById('notification-badge');
            const bell = document.getElementById('notification-bell');
            const markAllLink = document.getElementById('notification-mark-all');

            function escapeHtml(str) {
                const div = document.createElement('div');
                div.textContent = str;
                return div.innerHTML;
            }

            function render(payload) {
                if (payload.unread_count > 0) {
                    badge.textContent = payload.unread_count > 9 ? '9+' : payload.unread_count;
                    badge.style.display = '';
                } else {
                    badge.style.display = 'none';
                }

                if (!payload.notifications.length) {
                    list.innerHTML = '<span class="dropdown-item-text text-muted small">No notifications yet.</span>';
                    return;
                }

                list.innerHTML = payload.notifications.map(function (n) {
                    const caseUrl = n.case_id ? '{{ url("crime/criminalCase") }}/' + n.case_id : '#';
                    return `<a href="${caseUrl}" class="dropdown-item small py-2 notification-item ${n.read ? '' : 'fw-bold bg-light'}" data-id="${n.id}">
                        ${escapeHtml(n.message)}
                        <div class="text-muted" style="font-size:0.75rem;">${n.created_at}</div>
                    </a>`;
                }).join('');
            }

            function load() {
                fetch('{{ route('notifications.index') }}', { headers: { 'Accept': 'application/json' } })
                    .then(r => r.json())
                    .then(render)
                    .catch(() => {});
            }

            list.addEventListener('click', function (e) {
                const item = e.target.closest('.notification-item');
                if (!item) {
                    return;
                }
                fetch('{{ url("notifications") }}/' + item.dataset.id + '/read', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                }).then(load);
            });

            markAllLink.addEventListener('click', function (e) {
                e.preventDefault();
                fetch('{{ route('notifications.readAll') }}', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                }).then(load);
            });

            bell.addEventListener('show.bs.dropdown', load);

            load();
            setInterval(load, 60000);
        })();
    </script>
    @endauth

    {{-- Scripts from @stack('scripts') --}}
    @stack('scripts')
</body>
</html>
