<header class="site-header">
    <div class="container d-flex flex-wrap justify-content-between align-items-center gap-3">
        <a href="{{ route('home') }}" class="d-flex align-items-center gap-3 text-decoration-none">
            <img src="{{ asset('images/oag_logo.png') }}" alt="Coat of Arms of the Republic of Kiribati" class="header-crest">
            <div>
                <div class="header-title">Case Management System</div>
                <div class="header-subtitle">Office of the Attorney General</div>
            </div>
        </a>
        <div class="header-breadcrumb d-none d-md-block text-end">
            <div>Office of the Attorney General &middot; South Tarawa</div>
            <div class="small">{{ now('Pacific/Tarawa')->format('l, j F Y') }}</div>
        </div>
    </div>
</header>

@php
    $moduleNav = [
        ['route' => 'home',               'match' => 'home',      'icon' => 'fa-home',          'label' => 'Dashboard'],
        ['route' => 'crime.boards.index', 'match' => 'crime.*',   'icon' => 'fa-gavel',         'label' => 'Criminal'],
        ['route' => 'civil.boards.index', 'match' => 'civil.*',   'icon' => 'fa-balance-scale', 'label' => 'Civil'],
        ['route' => 'civil2.cases.index', 'match' => 'civil2.*',  'icon' => 'fa-folder',        'label' => 'Civil II'],
        ['route' => 'legal.boards.index', 'match' => 'legal.*',   'icon' => 'fa-comments',      'label' => 'Legal Advice'],
        ['route' => 'draft.boards.index', 'match' => 'draft.*',   'icon' => 'fa-pen-nib',       'label' => 'Drafting'],
    ];
    if (! auth()->user() || ! \App\Support\CrimeAccess::allowed(auth()->user())) {
        unset($moduleNav[1]); // Criminal
    }
@endphp

<nav class="module-nav no-print" aria-label="Divisions">
    <div class="container">
        <ul class="nav">
            @foreach ($moduleNav as $item)
                <li class="nav-item">
                    <a href="{{ route($item['route']) }}"
                       class="nav-link {{ request()->routeIs($item['match']) ? 'active' : '' }}"
                       @if (request()->routeIs($item['match'])) aria-current="page" @endif>
                        <i class="fas {{ $item['icon'] }}"></i>{{ $item['label'] }}
                    </a>
                </li>
            @endforeach
            @if (isset($moduleNav[1]))
                {{-- Always in view, so nobody has to hunt for them --}}
                <li class="nav-item ms-auto">
                    <a href="{{ route('crime.reports.index') }}"
                       class="nav-link {{ request()->routeIs('crime.reports.*') ? 'active' : '' }}"
                       @if (request()->routeIs('crime.reports.*')) aria-current="page" @endif>
                        <i class="fas fa-chart-bar"></i>Criminal reports
                    </a>
                </li>
                <li class="nav-item">
                    <a href="{{ route('crime.guide') }}"
                       class="nav-link {{ request()->routeIs('crime.guide') ? 'active' : '' }}"
                       @if (request()->routeIs('crime.guide')) aria-current="page" @endif>
                        <i class="fas fa-route"></i>Criminal guide
                    </a>
                </li>
            @endif
        </ul>
    </div>
</nav>
