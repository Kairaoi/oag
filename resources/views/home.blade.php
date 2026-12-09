@extends('layouts.app')

{{-- Dashboard: what is waiting on the signed-in user, a case search, and
     shortcuts to only the pages their role uses (HomeController). --}}
@php
    $hour = now('Pacific/Tarawa')->hour;
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    $waiting = array_sum(array_column($attention, 'count'));
@endphp

@push('styles')
<style>
    .dash { max-width: 1080px; }
    .dash-hello h1 { color: #0a2463; }
    .dash-role { display: inline-block; font-size: .72rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase;
        color: #0a2463; background: #e8edf7; border-radius: 999px; padding: .2rem .65rem; }

    .dash-search { background: linear-gradient(160deg, #0a2463 0%, #071a4a 100%); border-bottom: 4px solid #f5a623;
        border-radius: 12px; padding: 1.25rem 1.5rem; color: #fff; }
    .dash-search label { color: #c3ccdf; font-size: .85rem; }
    .dash-search .form-control { border: 0; padding: .7rem 1rem; }
    .dash-search .btn { background: #f5a623; border-color: #f5a623; color: #0a2463; font-weight: 600; padding-left: 1.25rem; padding-right: 1.25rem; }
    .dash-search .btn:hover { background: #e0951a; border-color: #e0951a; }

    .dash-card { background: #fff; border: 1px solid #e3e7ef; border-radius: 12px; }
    .dash-card > .head { display: flex; align-items: center; gap: .6rem; padding: 1rem 1.25rem; border-bottom: 1px solid #eef1f6; }
    .dash-card > .head h2 { font-size: 1.05rem; margin: 0; color: #0a2463; }
    .todo { display: flex; align-items: center; gap: .85rem; padding: .8rem 1.25rem; border-top: 1px solid #f0f2f6;
        color: #1c2434; text-decoration: none; }
    .todo:first-child { border-top: 0; }
    .todo:hover { background: #f8f9fc; color: #0a2463; }
    .todo .ico { width: 2.1rem; height: 2.1rem; border-radius: 50%; background: #e8edf7; color: #0a2463; display: inline-flex;
        align-items: center; justify-content: center; flex-shrink: 0; }
    .todo .count { margin-left: auto; min-width: 2rem; text-align: center; font-weight: 700; background: #f5a623; color: #0a2463;
        border-radius: 999px; padding: .1rem .55rem; }
    .todo .fa-chevron-right { color: #b6bdc9; font-size: .8rem; }
    .all-clear { text-align: center; color: #5d6779; }
    .all-clear i { font-size: 1.75rem; color: #198754; }

    .shortcuts { display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: .6rem; }
    .shortcut { display: flex; align-items: center; gap: .75rem; padding: .85rem 1rem; background: #fff; border: 1px solid #e3e7ef;
        border-radius: 10px; color: #1c2434; text-decoration: none; transition: border-color .15s, box-shadow .15s; }
    .shortcut:hover { border-color: #0a2463; box-shadow: 0 4px 14px rgba(10, 36, 99, .08); color: #0a2463; }
    .shortcut .ico { width: 2.4rem; height: 2.4rem; border-radius: 8px; background: #0a2463; color: #fff; display: inline-flex;
        align-items: center; justify-content: center; flex-shrink: 0; }
    .shortcut.primary { border-color: #f5a623; }
    .shortcut.primary .ico { background: #f5a623; color: #0a2463; }
    .shortcut .t { font-weight: 600; line-height: 1.2; }
    .shortcut .h { font-size: .78rem; color: #6b7280; }
    .section-label { font-size: .72rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: #8a93a3; margin-bottom: .6rem; }

    .case-row { display: flex; align-items: center; gap: .75rem; padding: .7rem 1.25rem; border-top: 1px solid #f0f2f6;
        color: #1c2434; text-decoration: none; }
    .case-row:first-child { border-top: 0; }
    .case-row:hover { background: #f8f9fc; color: #0a2463; }
    .case-row .name { font-weight: 600; line-height: 1.2; }
    .case-row .num { font-size: .78rem; color: #8a93a3; }
    .case-row .badge { margin-left: auto; font-weight: 500; white-space: nowrap; }
    .dash-card .foot { display: block; padding: .65rem 1.25rem; border-top: 1px solid #eef1f6; font-size: .88rem; text-decoration: none; }
    .all-clear { padding: 1.25rem; }
</style>
@endpush

@section('content')
<div class="container dash my-4">

    {{-- Greeting --}}
    <div class="dash-hello d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
        <div>
            @if ($roleLabel)<span class="dash-role mb-2">{{ $roleLabel }}</span>@endif
            <h1 class="h3 mb-1">{{ $greeting }}, {{ Auth::user()->name }}</h1>
            @if ($inCrime)
                <div class="text-muted">
                    @if ($waiting)
                        You have <strong>{{ $waiting }}</strong> {{ Str::plural('item', $waiting) }} waiting on you.
                    @else
                        Nothing is waiting on you right now.
                    @endif
                    @if ($myCaseCount !== null)
                        &middot; {{ $myCaseCount }} {{ Str::plural('case', $myCaseCount) }} allocated to you.
                    @endif
                </div>
            @endif
        </div>
        <div class="text-muted small"><i class="far fa-calendar-alt me-1"></i>{{ now('Pacific/Tarawa')->format('l, j F Y') }}</div>
    </div>

    @if (auth()->user()->passwordExpiresSoon())
        @php($runsOut = auth()->user()->passwordExpiresAt())
        <div class="alert alert-warning">
            <i class="fas fa-key me-1"></i>
            {{ $runsOut->isPast() ? 'Your password has run out. You will have to choose a new one next time you sign in.' : 'Your password runs out on ' . $runsOut->timezone('Pacific/Tarawa')->format('j F Y \a\t g:i a') . '.' }}
            <a href="{{ route('own-password') }}" class="alert-link">Change it now</a>
        </div>
    @endif

    {{-- DPP and administrator only --}}
    @if ($pendingUpdates)
        <div class="alert alert-warning">
            <strong><i class="fas fa-exclamation-triangle me-1"></i> Database needs an update.</strong>
            Ask the server person to back up the database, then run <code>php artisan migrate --force</code> on the server.
            <div class="small mt-1">Waiting: {{ implode(', ', $pendingUpdates) }}</div>
        </div>
    @elseif ($pendingUpdates === [])
        <div class="small text-success mb-3"><i class="fas fa-check-circle me-1"></i> Database is up to date</div>
    @endif

    @if ($inCrime)
        {{-- Find a case --}}
        <form class="dash-search mb-4" action="{{ route('crime.boards.index') }}" method="GET" role="search">
            <label for="dash-q" class="d-block mb-2"><i class="fas fa-search me-1"></i> Find a case by file number, case name, accused or victim</label>
            <div class="input-group">
                <input type="search" name="q" id="dash-q" class="form-control" placeholder="e.g. Republic vs Peter Wong" minlength="2" required>
                <button class="btn" type="submit">Search</button>
            </div>
        </form>

        {{-- Shortcuts for this role only --}}
        <div class="section-label">Go to</div>
        <div class="shortcuts mb-4">
            @foreach ($shortcuts as $s)
                <a class="shortcut {{ $s['icon'] === 'fa-plus-circle' ? 'primary' : '' }}" href="{{ $s['url'] }}">
                    <span class="ico"><i class="fas {{ $s['icon'] }}"></i></span>
                    <span><span class="t d-block">{{ $s['label'] }}</span><span class="h">{{ $s['hint'] }}</span></span>
                </a>
            @endforeach
        </div>

        <div class="row g-4 align-items-start">
            {{-- What is waiting on you --}}
            <div class="col-lg-6">
                <div class="dash-card">
                    <div class="head"><i class="fas fa-tasks text-primary"></i><h2>Waiting on you</h2>
                        @if ($waiting)<span class="ms-auto small text-muted">{{ $waiting }} in total</span>@endif
                    </div>
                    @forelse ($attention as $item)
                        <a class="todo" href="{{ $item['url'] }}">
                            <span class="ico"><i class="fas {{ $item['icon'] }}"></i></span>
                            <span>{{ $item['label'] }}</span>
                            <span class="count">{{ $item['count'] }}</span>
                            <i class="fas fa-chevron-right"></i>
                        </a>
                    @empty
                        <div class="all-clear">
                            <i class="fas fa-check-circle d-block mb-2"></i>
                            <div class="fw-semibold text-dark">All clear</div>
                            <div class="small">New work for you will appear here.</div>
                        </div>
                    @endforelse
                </div>
            </div>

            {{-- The user's cases (lawyer) or the latest registered (others) --}}
            <div class="col-lg-6">
                <div class="dash-card">
                    <div class="head"><i class="fas fa-folder-open text-primary"></i><h2>{{ $casesTitle }}</h2></div>
                    @forelse ($recentCases as $row)
                        <a class="case-row" href="{{ route('crime.criminalCase.show', $row->id) }}">
                            <span>
                                <span class="name d-block">{{ $row->case_name }}</span>
                                <span class="num">{{ $row->case_file_number }}</span>
                            </span>
                            <span class="badge bg-{{ $row->stage_color }} {{ in_array($row->stage_color, ['warning', 'info', 'light'], true) ? 'text-dark' : '' }}">{{ $row->case_status }}</span>
                        </a>
                    @empty
                        <div class="all-clear">
                            <i class="far fa-folder-open d-block mb-2 text-muted"></i>
                            <div class="small">No cases yet.</div>
                        </div>
                    @endforelse
                    @if ($recentCases->isNotEmpty())
                        <a class="foot" href="{{ route('crime.criminalCase.index') }}">See all cases <i class="fas fa-arrow-right ms-1"></i></a>
                    @endif
                </div>
            </div>
        </div>
    @else
        <div class="dash-card p-4 text-center text-muted">
            <i class="fas fa-compass fa-2x mb-2 text-primary"></i>
            <div class="fw-semibold text-dark">Use the menu above to open your section.</div>
            <div class="small">Civil, Civil II, Legal Advice and Drafting are in the blue bar.</div>
        </div>
    @endif
</div>
@endsection
