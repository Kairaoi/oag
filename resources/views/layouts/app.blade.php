<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <!-- CSRF Token -->
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>Case Management System · Office of the Attorney General</title>

    <!-- Fonts & icons -->
    <link rel="dns-prefetch" href="//fonts.bunny.net">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">

    <!-- Scripts -->
    @vite(['resources/sass/app.scss', 'resources/js/app.js'])

    <style>
        /* The module bar below is sticky (z-index 1020); lift the top bar
           above it so its dropdowns (notifications, Case Management, the
           user menu) open over the page instead of behind the bar. */
        .navbar-utility { position: relative; z-index: 1030; }
        .notif-menu { width: 380px; max-width: calc(100vw - 24px); padding: 0; overflow: hidden; }
        .notif-menu .notif-head { display: flex; justify-content: space-between; align-items: center; padding: .65rem 1rem; border-bottom: 1px solid #eef1f6; }
        .notif-menu .notif-list { max-height: 420px; overflow-y: auto; }
        .notif-item { display: flex; gap: .6rem; padding: .7rem 1rem; white-space: normal; border-bottom: 1px solid #f3f4f7; color: #1c2434; font-size: .88rem; line-height: 1.35; }
        .notif-item:last-child { border-bottom: 0; }
        .notif-item:hover { background: #f4f6fa; color: #0a2463; }
        .notif-item.unread { background: #f8faff; }
        .notif-item .dot { width: .5rem; height: .5rem; border-radius: 50%; margin-top: .45rem; flex-shrink: 0; background: transparent; }
        .notif-item.unread .dot { background: #0d6efd; }
        .notif-item.unread .msg { font-weight: 600; }
        .notif-item .when { font-size: .75rem; color: #8a93a3; margin-top: .15rem; }
        /* DataTables draws its sort arrow as a background image: keep it a
           single arrow at the right of the header, whatever a page's own
           header style sets. */
        table.dataTable thead .sorting, table.dataTable thead .sorting_asc, table.dataTable thead .sorting_desc,
        table.dataTable thead .sorting_asc_disabled, table.dataTable thead .sorting_desc_disabled {
            background-repeat: no-repeat !important;
            background-position: center right .4rem !important;
        }
        .notif-empty { padding: 1.5rem 1rem; text-align: center; color: #8a93a3; font-size: .88rem; }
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
                                    @if (\App\Support\CrimeAccess::allowed(auth()->user()))
                                        <a class="dropdown-item" href="{{ route('crime.boards.index') }}">Crime Board</a>
                                        <a class="dropdown-item" href="{{ route('crime.criminalCase.index') }}">Criminal Case List</a>
                                        <a class="dropdown-item" href="{{ route('crime.guide') }}">How a Case Moves (guide)</a>
                                    @endif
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
                                    @if (auth()->user()->hasRole('user') || auth()->user()->canAny(['RecordClosure:Case', 'ReturnMagistratesReferral:Case', 'RecordCourtCaseClosure:Case', 'Review:Case', 'DecideAgReview:Case']))
                                        <a class="dropdown-item" href="{{ route('crime.police-returns.index') }}">Returned to Police</a>
                                    @endif
                                    @if (auth()->user()->hasRole('user') || auth()->user()->canAny(['RecordCourtCase:Case', 'FileCourtCase:Case']))
                                        <a class="dropdown-item" href="{{ route('crime.court-hearings.index') }}">Court Hearings</a>
                                    @endif
                                    @if (auth()->user()->hasRole('user') || auth()->user()->canAny(['RecordCourtNotice:Case', 'DecideAppealGrounds:Case', 'AllocateAppeal:Case', 'Allocate:Case']))
                                        <a class="dropdown-item" href="{{ route('crime.appeal-notices.index') }}">Appeals by the Accused</a>
                                    @endif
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
                                <div class="dropdown-menu dropdown-menu-end shadow notif-menu" aria-labelledby="notificationDropdown">
                                    <div class="notif-head">
                                        <strong>Notifications</strong>
                                        <a href="#" id="notification-mark-all" class="small" style="display:none;">Mark all read</a>
                                    </div>
                                    <div id="notification-list" class="notif-list">
                                        <div class="notif-empty">Loading&hellip;</div>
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

                                    <a class="dropdown-item" href="{{ route('own-password') }}"><i class="fas fa-key fa-fw me-2 text-muted"></i>Change password</a>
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

                markAllLink.style.display = payload.unread_count > 0 ? '' : 'none';

                if (!payload.notifications.length) {
                    list.innerHTML = '<div class="notif-empty"><i class="far fa-bell d-block mb-1" style="font-size:1.4rem;"></i>No notifications yet.</div>';
                    return;
                }

                list.innerHTML = payload.notifications.map(function (n) {
                    const url = n.url || '#';
                    return `<a href="${escapeHtml(url)}" class="dropdown-item notif-item ${n.read ? '' : 'unread'}" data-id="${escapeHtml(n.id)}">
                        <span class="dot"></span>
                        <span><span class="msg d-block">${escapeHtml(n.message)}</span><span class="when d-block">${escapeHtml(n.created_at)}</span></span>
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
                // keepalive: the request still completes while the browser
                // follows the link to the page the notification is about.
                fetch('{{ url("notifications") }}/' + item.dataset.id + '/read', {
                    method: 'POST',
                    keepalive: true,
                    headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                }).then(load).catch(() => {});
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

    {{-- Upload size guard for every form with file inputs. The server
         (Laravel rules) allows 20 MB per document; the whole submission must
         also fit the web server's request limit (nginx client_max_body_size,
         set to 50M), so stop oversized uploads here with a clear message
         instead of the server's bare "413 Request Entity Too Large" page. --}}
    <script>
        (function () {
            const PER_FILE_MB = 20, TOTAL_MB = 45, MB = 1024 * 1024;
            const fmt = (b) => (b / MB).toFixed(1) + ' MB';

            function message(input, text) {
                let el = input.parentElement.querySelector(':scope > .upload-size-msg');
                if (!text) { if (el) el.remove(); input.classList.remove('is-invalid'); return; }
                if (!el) {
                    el = document.createElement('div');
                    el.className = 'upload-size-msg small text-danger mt-1';
                    input.insertAdjacentElement('afterend', el);
                }
                el.textContent = text;
                input.classList.add('is-invalid');
            }

            function checkInput(input) {
                const big = Array.from(input.files || []).filter((f) => f.size > PER_FILE_MB * MB);
                message(input, big.length
                    ? big.map((f) => `${f.name} is ${fmt(f.size)}; files can be up to ${PER_FILE_MB} MB.`).join(' ')
                        + ' Save it as a smaller PDF (or scan at a lower resolution) and attach it again.'
                    : '');
                return !big.length;
            }

            document.addEventListener('change', function (e) {
                if (e.target.matches && e.target.matches('input[type=file]')) checkInput(e.target);
            });

            // Capture phase: runs before a form's own submit handlers (e.g. a
            // "Submitting..." spinner), so a blocked form stays usable.
            document.addEventListener('submit', function (e) {
                const form = e.target;
                const inputs = Array.from(form.querySelectorAll('input[type=file]'));
                if (!inputs.length) return;
                const ok = inputs.map(checkInput).every(Boolean);
                const total = inputs.reduce((sum, i) => sum + Array.from(i.files || []).reduce((s, f) => s + f.size, 0), 0);

                let banner = form.querySelector(':scope > .upload-size-banner');
                if (ok && total <= TOTAL_MB * MB) { if (banner) banner.remove(); return; }

                e.preventDefault();
                e.stopImmediatePropagation();
                if (!banner) {
                    banner = document.createElement('div');
                    banner.className = 'upload-size-banner alert alert-danger';
                    form.insertAdjacentElement('afterbegin', banner);
                }
                banner.textContent = !ok
                    ? `One or more files are larger than ${PER_FILE_MB} MB. Nothing was sent; replace them with smaller copies and try again.`
                    : `These files add up to ${fmt(total)}; one submission can carry up to ${TOTAL_MB} MB. Attach fewer or smaller files and try again.`;
                banner.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }, true);

            // Remember submit buttons as they were, before a form's own
            // handler turns them into a "Submitting..." spinner.
            document.addEventListener('submit', function (e) {
                e.target.querySelectorAll('button[type=submit], button:not([type]), input[type=submit]').forEach(function (b) {
                    b.dataset.uploadOrigHtml = b.innerHTML;
                });
            }, true);

            function restoreButtons(form) {
                form.querySelectorAll('button[type=submit], button:not([type]), input[type=submit]').forEach(function (b) {
                    b.disabled = false;
                    if (b.dataset.uploadOrigHtml !== undefined) b.innerHTML = b.dataset.uploadOrigHtml;
                });
            }

            function warn(form, text) {
                let banner = form.querySelector(':scope > .upload-size-banner');
                if (!banner) {
                    banner = document.createElement('div');
                    banner.className = 'upload-size-banner alert alert-danger';
                    banner.setAttribute('role', 'alert');
                    form.insertAdjacentElement('afterbegin', banner);
                }
                banner.innerHTML = '<strong><i class="fas fa-exclamation-triangle me-1"></i> Not sent.</strong> ';
                banner.appendChild(document.createTextNode(text));
                restoreButtons(form);
                banner.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }

            // Forms with files attached are sent in the background, so that a
            // "too large" refusal from the server (nginx or PHP answer 413
            // before the app sees the request) shows a warning on the form,
            // with everything still filled in, instead of a bare error page.
            // Any other answer is shown exactly as a normal submit would.
            document.addEventListener('submit', function (e) {
                const form = e.target;
                if (e.defaultPrevented || form.hasAttribute('data-native-submit')) return;
                if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') return;
                const hasFiles = Array.from(form.querySelectorAll('input[type=file]')).some((i) => i.files && i.files.length);
                if (!hasFiles || !window.fetch || !window.FormData) return;

                e.preventDefault();
                let body;
                try { body = new FormData(form, e.submitter || undefined); } catch (err) { body = new FormData(form); }

                fetch(form.action, { method: 'POST', body: body, credentials: 'same-origin', headers: { 'Accept': 'text/html' } })
                    .then(function (res) {
                        if (res.status === 413) {
                            warn(form, 'The attached files are larger than the server accepts in one submission, so nothing was saved. '
                                + 'Try smaller files (for example a reduced-size PDF) or fewer at a time. '
                                + 'If this keeps happening, ask the system administrator to raise the upload limit.');
                            return;
                        }
                        return res.text().then(function (html) {
                            // Show the server's page as a normal submit would.
                            document.open();
                            document.write(html);
                            document.close();
                            if (res.url) history.replaceState(null, '', res.url);
                        });
                    })
                    .catch(function () {
                        warn(form, 'The upload could not reach the server (the connection may have dropped). Nothing was saved; please try again.');
                    });
            });
        })();
    </script>

    {{-- Scripts from @stack('scripts') --}}
    @stack('scripts')
</body>
</html>
