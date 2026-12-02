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
                    <!-- Left Side Of Navbar -->
                    <ul class="navbar-nav me-auto">
                        @auth
                            <li class="nav-item dropdown">
                                <a id="caseManagementDropdown" class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                    Case Management
                                </a>
                                <div class="dropdown-menu" aria-labelledby="caseManagementDropdown">
                                    @unless(auth()->user()->hasRole('staff'))
                                        <a class="dropdown-item" href="{{ route('crime.boards.index') }}">Crime Board</a>
                                        <a class="dropdown-item" href="{{ route('crime.criminalCase.index') }}">Criminal Case List</a>
                                    @endunless
                                    @if (auth()->user()->hasRole('user') || auth()->user()->can('Review:Case'))
                                        <a class="dropdown-item" href="{{ route('crime.CaseReview.index') }}">Case Reviews</a>
                                    @endif
                                    @if (auth()->user()->hasRole('user') || auth()->user()->canAny(['Review:Case', 'DecideAgReview:Case']))
                                        <a class="dropdown-item" href="{{ route('crime.ag-reviews.index') }}">DPP &amp; AG Submissions</a>
                                    @endif
                                    @canany(['FileCourtCase:Case', 'RecordCourtNotice:Case'])
                                        <a class="dropdown-item" href="{{ route('crime.registry-dispatches.index') }}">Registry Dispatches</a>
                                    @endcanany
                                    @can('RecordCourtNotice:Case')
                                        <a class="dropdown-item" href="{{ route('crime.court-notices.index') }}">Court Notices</a>
                                    @endcan
                                    @canany(['RecordClosure:Case', 'ReturnMagistratesReferral:Case', 'RecordCourtCaseClosure:Case', 'Review:Case', 'DecideAgReview:Case'])
                                        <a class="dropdown-item" href="{{ route('crime.police-returns.index') }}">Returned to Police</a>
                                    @endcanany
                                    @if (auth()->user()->hasRole('user') || auth()->user()->canAny(['RecordCourtCase:Case', 'FileCourtCase:Case']))
                                        <a class="dropdown-item" href="{{ route('crime.court-hearings.index') }}">Court Hearings</a>
                                    @endif
                                    @canany(['RecordCourtNotice:Case', 'DecideAppealGrounds:Case', 'AllocateAppeal:Case'])
                                        <a class="dropdown-item" href="{{ route('crime.appeal-notices.index') }}">Appeals by the Accused</a>
                                    @endcanany
                                    @if (auth()->user()->hasRole('user') || auth()->user()->canAny(['Allocate:Case', 'AllocateAppeal:Case']))
                                        <a class="dropdown-item" href="{{ route('crime.appeal.index') }}">Appeal Cases</a>
                                    @endif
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
                                <a id="navbarDropdown" class="nav-link dropdown-toggle d-flex align-items-center" href="#" role="button" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false" v-pre>
                                    <span class="user-avatar">{{ strtoupper(mb_substr(Auth::user()->name, 0, 1)) }}</span>
                                    {{ Auth::user()->name }}
                                </a>

                                <div class="dropdown-menu dropdown-menu-end" aria-labelledby="navbarDropdown">
                                    @role('super_admin')
                                        <a class="dropdown-item" href="{{ route('filament.admin.resources.users.index') }}"><i class="fas fa-user-cog fa-fw me-2 text-muted"></i>Roles Management</a>
                                        <div class="dropdown-divider"></div>
                                    @endrole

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
