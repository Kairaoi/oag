@extends('layouts.app')

@push('styles')
<style>
    .stage-secondary { --stage: #6c757d; }
    .stage-primary   { --stage: #0a2463; }
    .stage-info      { --stage: #17a2b8; }
    .stage-warning   { --stage: #d48806; }
    .stage-teal      { --stage: #0f8b8d; }
    .stage-navy      { --stage: #3a4f8f; }
    .stage-purple    { --stage: #6f42c1; }
    .stage-success   { --stage: #198754; }
    .stage-danger    { --stage: #dc3545; }

    .pipeline { display: flex; gap: 0.5rem; overflow-x: auto; padding-bottom: 0.25rem; }
    .pipeline-step {
        flex: 1 0 118px; position: relative; display: block; text-decoration: none; color: inherit;
        background: #fff; border: 1px solid #dfe3ea; border-top: 3px solid var(--stage);
        border-radius: 6px; padding: 0.75rem 0.85rem; transition: box-shadow .15s, transform .15s;
    }
    .pipeline-step:hover { box-shadow: 0 6px 18px rgba(10, 36, 99, .10); transform: translateY(-1px); color: inherit; }
    .pipeline-step.active { background: var(--stage); color: #fff; }
    .pipeline-step.active .step-who, .pipeline-step.active .step-icon { color: rgba(255,255,255,.8); }
    .pipeline-step .step-num { font-size: 0.68rem; font-weight: 700; letter-spacing: 1px; opacity: .6; }
    .pipeline-step .step-icon { color: var(--stage); }
    .pipeline-step .step-count { font-size: 1.6rem; font-weight: 700; line-height: 1.1; }
    .pipeline-step .step-label { font-size: 0.8rem; font-weight: 600; }
    .pipeline-step .step-who { font-size: 0.7rem; color: #5d6779; }
    .pipeline-step:not(:last-child)::after {
        content: '\f054'; font-family: 'Font Awesome 5 Free'; font-weight: 900; font-size: .6rem;
        position: absolute; right: -0.45rem; top: 50%; transform: translateY(-50%); color: #b5bdcc; z-index: 1;
    }

    .stage-badge { background: var(--stage); color: #fff; font-weight: 500; }
    .attention-item { display: flex; align-items: center; gap: .75rem; padding: .7rem 1rem; text-decoration: none; color: inherit; border-bottom: 1px solid #eef0f4; }
    .attention-item:last-child { border-bottom: 0; }
    .attention-item:hover { background: #f4f6fa; color: inherit; }
    .attention-item .att-icon { width: 34px; height: 34px; border-radius: 50%; background: #eef2fb; color: #0a2463; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .quick-btn { display: flex; flex-direction: column; align-items: center; gap: .35rem; padding: .9rem .5rem; font-size: .85rem; }
</style>
@endpush

@section('content')
<div class="container">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
            <li class="breadcrumb-item active" aria-current="page">Crime Board</li>
        </ol>
    </nav>

    <!-- Header + quick search -->
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
        <div>
            <h1 class="h3 fw-bold mb-0" style="color: #0a2463;">Crime Board</h1>
            <div class="text-muted">
                {{ $totalCount }} {{ \Illuminate\Support\Str::plural('case', $totalCount) }}
                @if ($scopedToOwn) assigned to you or unassigned @else across the office @endif
                &middot; {{ $lawyerCount }} {{ \Illuminate\Support\Str::plural('lawyer', $lawyerCount) }}
            </div>
        </div>
        <form method="GET" action="{{ route('crime.boards.index') }}" class="d-flex gap-2" role="search" style="min-width: min(100%, 380px);">
            <div class="input-group">
                <span class="input-group-text bg-white"><i class="fas fa-search text-muted"></i></span>
                <input type="search" name="q" value="{{ $q }}" class="form-control" placeholder="Case number, case name, accused or victim" aria-label="Quick search">
            </div>
            <button type="submit" class="btn btn-primary">Search</button>
        </form>
    </div>

    <!-- Search results -->
    @if ($q !== '')
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Search results for “{{ $q }}”</span>
                <a href="{{ route('crime.boards.index', array_filter(['stage' => $activeStage])) }}" class="btn btn-sm btn-outline-secondary">Clear</a>
            </div>
            <div class="card-body">
                @if (! $search)
                    <p class="text-muted mb-0">Type at least 2 characters.</p>
                @elseif ($search['cases']->isEmpty() && $search['accused']->isEmpty() && $search['victims']->isEmpty())
                    <p class="text-muted mb-0">No matching cases, accused or victims.</p>
                @else
                    <div class="row g-4">
                        <div class="col-md-4">
                            <h6 class="fw-semibold">Cases ({{ $search['cases']->count() }})</h6>
                            <ul class="list-unstyled mb-0 small">
                                @forelse ($search['cases'] as $c)
                                    <li class="mb-1"><a href="{{ route('crime.criminalCase.show', $c->id) }}">{{ $c->case_file_number }}</a> &middot; {{ $c->case_name }}</li>
                                @empty
                                    <li class="text-muted">None</li>
                                @endforelse
                            </ul>
                        </div>
                        <div class="col-md-4">
                            <h6 class="fw-semibold">Accused ({{ $search['accused']->count() }})</h6>
                            <ul class="list-unstyled mb-0 small">
                                @forelse ($search['accused'] as $p)
                                    <li class="mb-1"><a href="{{ route('crime.accused.show', $p->id) }}">{{ $p->first_name }} {{ $p->last_name }}</a> <span class="text-muted">&middot; {{ $search['caseNames'][$p->case_id] ?? '' }}</span></li>
                                @empty
                                    <li class="text-muted">None</li>
                                @endforelse
                            </ul>
                        </div>
                        <div class="col-md-4">
                            <h6 class="fw-semibold">Victims ({{ $search['victims']->count() }})</h6>
                            <ul class="list-unstyled mb-0 small">
                                @forelse ($search['victims'] as $p)
                                    <li class="mb-1"><a href="{{ route('crime.victim.show', $p->id) }}">{{ $p->first_name }} {{ $p->last_name }}</a> <span class="text-muted">&middot; {{ $search['caseNames'][$p->case_id] ?? '' }}</span></li>
                                @empty
                                    <li class="text-muted">None</li>
                                @endforelse
                            </ul>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    @endif

    <!-- Workflow pipeline -->
    <div class="d-flex justify-content-between align-items-center mb-2">
        <h2 class="h6 text-uppercase text-muted fw-semibold mb-0" style="letter-spacing: 1px;">Case workflow</h2>
        @if ($stageCounts['rejected'] > 0)
            <a href="{{ route('crime.boards.index', ['stage' => 'rejected']) }}" class="small text-danger text-decoration-none">
                <i class="fas fa-times-circle me-1"></i>{{ $stageCounts['rejected'] }} rejected, awaiting reallocation
            </a>
        @endif
    </div>
    <div class="pipeline mb-4">
        @foreach ($stages as $key => $stage)
            @continue($key === 'rejected')
            <a href="{{ route('crime.boards.index', $activeStage === $key ? [] : ['stage' => $key]) }}"
               class="pipeline-step stage-{{ $stage['color'] }} {{ $activeStage === $key ? 'active' : '' }}"
               title="{{ $activeStage === $key ? 'Show all cases' : 'Show cases at this stage' }}">
                <div class="d-flex justify-content-between align-items-start">
                    <span class="step-num">{{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                    <i class="fas {{ $stage['icon'] }} step-icon"></i>
                </div>
                <div class="step-count">{{ $stageCounts[$key] }}</div>
                <div class="step-label">{{ $stage['label'] }}</div>
                <div class="step-who">{{ $stage['who'] ? 'Action: ' . $stage['who'] : 'Finished' }}</div>
            </a>
        @endforeach
    </div>

    <!-- Section links -->
    <ul class="nav nav-pills small mb-4 gap-1">
        <li class="nav-item"><a class="nav-link" href="{{ route('crime.criminalCase.index') }}"><i class="fas fa-briefcase me-1"></i>All Cases</a></li>
        <li class="nav-item"><a class="nav-link" href="{{ route('crime.accused.index') }}"><i class="fas fa-user-shield me-1"></i>Accused</a></li>
        <li class="nav-item"><a class="nav-link" href="{{ route('crime.victim.index') }}"><i class="fas fa-user-injured me-1"></i>Victims</a></li>
        <li class="nav-item"><a class="nav-link" href="{{ route('crime.incident.index') }}"><i class="fas fa-exclamation-triangle me-1"></i>Incidents</a></li>
        <li class="nav-item"><a class="nav-link" href="{{ route('crime.reports.index') }}"><i class="fas fa-chart-bar me-1"></i>Reports</a></li>
        <li class="nav-item dropdown">
            <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="fas fa-book me-1"></i>References</a>
            <ul class="dropdown-menu shadow">
                <li><a class="dropdown-item" href="{{ route('crime.offence.index') }}">Offences</a></li>
                <li><a class="dropdown-item" href="{{ route('crime.reason.index') }}">Reasons for Closure</a></li>
                <li><a class="dropdown-item" href="{{ route('crime.category.index') }}">Categories</a></li>
                <li><a class="dropdown-item" href="{{ route('crime.island.index') }}">Islands</a></li>
            </ul>
        </li>
    </ul>

    <div class="row g-4">
        <!-- Cases at stage -->
        <div class="col-lg-8">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>
                        @if ($activeOutcome)
                            {{ $activeOutcome === 'won' ? 'Won cases' : 'Lost cases' }}
                            <span class="text-muted fw-normal small">({{ $outcomeCounts[$activeOutcome] }})</span>
                        @elseif ($activeStage)
                            {{ $stages[$activeStage]['label'] }}
                            <span class="text-muted fw-normal small">({{ $stageCounts[$activeStage] }})</span>
                        @else
                            Recent cases
                        @endif
                    </span>
                    <span class="d-flex gap-2">
                        <a href="{{ route('crime.boards.index', $activeOutcome === 'won' ? [] : ['outcome' => 'won']) }}"
                           class="btn btn-sm {{ $activeOutcome === 'won' ? 'btn-success' : 'btn-outline-success' }}">
                            <i class="fas fa-trophy me-1"></i>Won <span class="badge bg-light text-dark ms-1">{{ $outcomeCounts['won'] }}</span>
                        </a>
                        <a href="{{ route('crime.boards.index', $activeOutcome === 'lost' ? [] : ['outcome' => 'lost']) }}"
                           class="btn btn-sm {{ $activeOutcome === 'lost' ? 'btn-danger' : 'btn-outline-danger' }}">
                            Lost <span class="badge bg-light text-dark ms-1">{{ $outcomeCounts['lost'] }}</span>
                        </a>
                        @if ($activeStage || $activeOutcome)
                            <a href="{{ route('crime.boards.index') }}" class="btn btn-sm btn-outline-secondary">Show all</a>
                        @endif
                    </span>
                </div>
                <div class="card-body p-0">
                    @if ($recent->isEmpty())
                        <p class="text-muted text-center py-5 mb-0">
                            {{ $activeOutcome ? 'No ' . $activeOutcome . ' cases yet.' : ($activeStage ? 'No cases at this stage.' : 'No cases yet.') }}
                        </p>
                    @else
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th class="ps-3">Case file</th>
                                        <th>Case name</th>
                                        <th>Counsel</th>
                                        <th>Received</th>
                                        <th>Status</th>
                                        <th class="pe-3"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($recent as $row)
                                        @php $st = $stages[$row->stage]; @endphp
                                        <tr>
                                            <td class="ps-3 fw-semibold">{{ $row->case_file_number }}</td>
                                            <td>{{ $row->case_name }}</td>
                                            <td>{{ $row->lawyer_name ?? '—' }}</td>
                                            <td class="text-nowrap">{{ $row->date_file_received ? \Carbon\Carbon::parse($row->date_file_received)->format('j M Y') : '—' }}</td>
                                            <td><span class="badge stage-badge stage-{{ $st['color'] }}">{{ $row->case_status }}</span></td>
                                            <td class="pe-3 text-end">
                                                @if ($row->status === 'rejected')
                                                    @hasanyrole('cm.admin|cm.allocator')
                                                        <a href="{{ route('crime.criminalCase.showReallocationForm', $row->id) }}" class="btn btn-sm btn-outline-danger">Reallocate</a>
                                                    @endhasanyrole
                                                @else
                                                    <a href="{{ route('crime.criminalCase.show', $row->id) }}" class="btn btn-sm btn-outline-primary">View</a>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
                <div class="card-footer bg-white text-end">
                    <a href="{{ route('crime.criminalCase.index') }}" class="btn btn-sm btn-primary">Open case list &amp; workflow actions &rarr;</a>
                </div>
            </div>
        </div>

        <!-- Right column -->
        <div class="col-lg-4 d-flex flex-column gap-4">
            <!-- Needs your attention -->
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="fas fa-bell me-2"></i>Needs your attention</span>
                    @if (count($attention))<span class="badge bg-danger rounded-pill">{{ collect($attention)->sum('count') }}</span>@endif
                </div>
                <div class="card-body p-0">
                    @forelse ($attention as $item)
                        <a href="{{ $item['url'] }}" class="attention-item">
                            <span class="att-icon"><i class="fas {{ $item['icon'] }}"></i></span>
                            <span class="flex-grow-1 small">{{ $item['label'] }}</span>
                            <span class="badge bg-primary rounded-pill">{{ $item['count'] }}</span>
                        </a>
                    @empty
                        <p class="text-muted small text-center py-4 mb-0"><i class="fas fa-check-circle text-success me-1"></i>Nothing waiting on you right now.</p>
                    @endforelse
                </div>
            </div>

            <!-- Quick actions -->
            <div class="card">
                <div class="card-header">Quick actions</div>
                <div class="card-body">
                    <div class="row g-2">
                        @hasanyrole('cm.registrar|cm.admin|cm.user')
                            <div class="col-6">
                                <a href="{{ route('crime.criminalCase.create') }}" class="btn btn-outline-primary w-100 quick-btn"><i class="fas fa-plus-circle"></i>Register case</a>
                            </div>
                        @endhasanyrole
                        @hasanyrole('cm.ag|cm.admin')
                            <div class="col-6">
                                <a href="{{ route('crime.ag-reviews.index') }}" class="btn btn-outline-primary w-100 quick-btn"><i class="fas fa-stamp"></i>DPP &amp; AG submissions</a>
                            </div>
                        @endhasanyrole
                        @role('cm.registrar')
                            <div class="col-6">
                                <a href="{{ route('crime.registry-dispatches.index') }}" class="btn btn-outline-primary w-100 quick-btn"><i class="fas fa-paper-plane"></i>Dispatches</a>
                            </div>
                        @endrole
                        @hasanyrole('cm.registrar|cm.ag|cm.admin')
                            <div class="col-6">
                                <a href="{{ route('crime.police-returns.index') }}" class="btn btn-outline-primary w-100 quick-btn"><i class="fas fa-undo-alt"></i>Returned to Police</a>
                            </div>
                            <div class="col-6">
                                <a href="{{ route('crime.appeal-notices.index') }}" class="btn btn-outline-primary w-100 quick-btn"><i class="fas fa-file-import"></i>Appeals by accused</a>
                            </div>
                        @endhasanyrole
                        @hasanyrole('cm.user|cm.admin')
                            <div class="col-6">
                                <a href="{{ route('crime.court-hearings.index') }}" class="btn btn-outline-primary w-100 quick-btn"><i class="fas fa-calendar-alt"></i>Court hearings</a>
                            </div>
                        @endhasanyrole
                        <div class="col-6">
                            <a href="{{ route('crime.reports.index') }}" class="btn btn-outline-primary w-100 quick-btn"><i class="fas fa-chart-bar"></i>Reports</a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Stage distribution -->
            @if ($totalCount > 0)
                <div class="card">
                    <div class="card-header">Cases by stage</div>
                    <div class="card-body">
                        <div class="progress mb-3" style="height: 12px;" role="img" aria-label="Cases by workflow stage">
                            @foreach ($stages as $key => $stage)
                                @if ($stageCounts[$key] > 0)
                                    <div class="progress-bar stage-{{ $stage['color'] }}" style="width: {{ $stageCounts[$key] / $totalCount * 100 }}%; background: var(--stage);"
                                         title="{{ $stage['label'] }}: {{ $stageCounts[$key] }}"></div>
                                @endif
                            @endforeach
                        </div>
                        <ul class="list-unstyled small mb-0">
                            @foreach ($stages as $key => $stage)
                                @continue($stageCounts[$key] === 0)
                                <li class="d-flex justify-content-between mb-1 stage-{{ $stage['color'] }}">
                                    <span><span class="d-inline-block rounded-circle me-2" style="width: 9px; height: 9px; background: var(--stage);"></span>{{ $stage['label'] }}</span>
                                    <span class="fw-semibold">{{ $stageCounts[$key] }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
