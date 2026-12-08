@extends('layouts.app')

@php
    use App\Models\OAG\Crime\AgReview;
    $user = auth()->user();
    $fmt = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('j M Y') : null;
    $daysSince = fn ($d) => $d ? (int) \Carbon\Carbon::parse($d)->startOfDay()->diffInDays(\Carbon\Carbon::parse(now('Pacific/Tarawa')->toDateString())) : null;
    $stageBadges = [
        AgReview::STATUS_PENDING_DPP => 'bg-info text-dark',
        AgReview::STATUS_PENDING_AG => 'bg-warning text-dark',
        AgReview::STATUS_RETURNED_BY_AG => 'bg-danger',
        AgReview::STATUS_RETURNED => 'bg-secondary',
        AgReview::STATUS_APPROVED => 'bg-success',
        AgReview::STATUS_INVESTIGATED => 'bg-secondary',
    ];
    $total = $stageCounts->sum();
@endphp

@push('styles')
<link rel="stylesheet" href="https://cdn.datatables.net/1.10.25/css/jquery.dataTables.min.css">
<style>
    .sb-head h1 { color: #0a2463; }
    .sb-queue { display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: .9rem; }
    .sb-item { background: #fff; border: 1px solid #e3e7ef; border-left: 4px solid #f5a623; border-radius: 12px; padding: 1rem 1.1rem;
        display: flex; flex-direction: column; gap: .35rem; }
    .sb-item.overdue { border-left-color: #dc3545; }
    .sb-item .name { font-weight: 600; color: #1c2434; font-size: 1.02rem; }
    .sb-item .sub { font-size: .82rem; color: #6b7280; }
    .sb-item .rec { font-size: .88rem; color: #1c2434; }
    .sb-item .wait { font-size: .8rem; font-weight: 600; color: #8a5a00; }
    .sb-item.overdue .wait { color: #b02a37; }
    .sb-clear { background: #fff; border: 1px solid #e3e7ef; border-radius: 12px; padding: 1.25rem; color: #5d6779; display: flex; gap: .75rem; align-items: center; }
    .sb-clear i { font-size: 1.6rem; color: #198754; }
    .sb-filters { display: flex; flex-wrap: wrap; gap: .4rem; }
    .sb-filters button { border: 1px solid #d5dbe7; background: #fff; border-radius: 999px; padding: .3rem .8rem; font-size: .85rem; color: #3b4458; }
    .sb-filters button.active { background: #0a2463; border-color: #0a2463; color: #fff; }
    .sb-filters .count { opacity: .7; margin-left: .2rem; }
    .sb-card { background: #fff; border: 1px solid #e3e7ef; border-radius: 12px; padding: 1rem 1.25rem; }
    #ag-review-table { width: 100% !important; }
    #ag-review-table thead th { font-size: .72rem; text-transform: uppercase; letter-spacing: .04em; color: #5d6779; border-bottom: 1px solid #e3e7ef; }
    #ag-review-table tbody td { vertical-align: middle; border-top: 1px solid #f0f2f6; }
    .sb-name { font-weight: 600; color: #1c2434; text-decoration: none; }
    .sb-name:hover { color: #0a2463; text-decoration: underline; }
    .sb-muted { color: #b6bdc9; }
</style>
@endpush

@section('content')
<div class="container my-4">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <div class="sb-head mb-4">
        <h1 class="h3 mb-1">Submissions to the DPP and AG</h1>
        <div class="text-muted">The lawyer submits the brief and charge to the DPP, the DPP forwards it to the AG, and returns come back through the DPP.</div>
    </div>

    {{-- What is waiting on this user --}}
    @if ($queueTitle)
        <div class="d-flex align-items-center gap-2 mb-2">
            <h2 class="h5 mb-0" style="color:#0a2463;">{{ $queueTitle }}</h2>
            <span class="badge rounded-pill {{ $waiting ? 'bg-warning text-dark' : 'bg-light text-muted border' }}">{{ $waiting }}</span>
        </div>
        @if (! $waiting)
            <div class="sb-clear mb-4"><i class="fas fa-check-circle"></i><div><div class="fw-semibold text-dark">All clear</div><div class="small">Nothing is waiting on you.</div></div></div>
        @else
            <div class="sb-queue mb-4">
                @foreach ($accusedAppeals as $notice)
                    @php $days = $daysSince($notice->received_date); @endphp
                    <div class="sb-item {{ $days >= 7 ? 'overdue' : '' }}">
                        <div class="d-flex justify-content-between gap-2">
                            <div class="name">{{ $notice->case->case_name }}</div>
                            <span class="badge bg-primary align-self-start">Appeal by the accused</span>
                        </div>
                        <div class="sub">{{ $notice->case->case_file_number }} &middot; received {{ $fmt($notice->received_date) }}</div>
                        <div class="rec"><i class="fas fa-user-tie me-1 text-muted"></i>Give it to a lawyer{{ $notice->canSendToDpp($user) ? ', or send it to the DPP' : '' }}</div>
                        <div class="wait"><i class="far fa-clock me-1"></i>{{ $days === 0 ? 'Arrived today' : 'Received '.$days.' '.\Illuminate\Support\Str::plural('day', $days).' ago' }}</div>
                        <div class="mt-1">
                            <a href="{{ route('crime.appeal-notices.show', $notice->id) }}" class="btn btn-primary btn-sm"><i class="fas fa-user-check me-1"></i> Allocate</a>
                        </div>
                    </div>
                @endforeach
                @foreach ($lostCases as $row)
                    @php
                        $lastDay = $row->appeal_deadline ? \Carbon\Carbon::parse($row->appeal_deadline) : null;
                        $left = $lastDay ? \App\Models\OAG\Crime\CourtCase::daysLeft($lastDay) : null;
                    @endphp
                    <div class="sb-item {{ $left !== null && $left <= 7 ? 'overdue' : '' }}">
                        <div class="d-flex justify-content-between gap-2">
                            <div class="name">{{ $row->case_name }}</div>
                            <span class="badge bg-danger align-self-start">Case lost</span>
                        </div>
                        <div class="sub">{{ $row->case_file_number }} &middot; judgment {{ $fmt($row->latest_judgment_date) }}</div>
                        <div class="rec"><i class="fas fa-balance-scale me-1 text-muted"></i>Should the OAG appeal?</div>
                        @if ($lastDay)
                            <div class="wait"><i class="far fa-clock me-1"></i>{{ $left < 0 ? 'The last day to appeal was ' . $fmt($lastDay) : 'Last day to appeal: ' . $fmt($lastDay) . ' (' . ($left === 0 ? 'today' : $left . ' ' . \Illuminate\Support\Str::plural('day', $left) . ' left') . ')' }}</div>
                        @endif
                        <div class="mt-1">
                            <a href="{{ route('crime.appeal-assessments.advise', $row->latest_judged_court_case_id) }}" class="btn btn-primary btn-sm"><i class="fas fa-balance-scale me-1"></i> Decide on an appeal</a>
                        </div>
                    </div>
                @endforeach
                @foreach ($queue as $row)
                    @php
                        $since = $row->{$queueSince} ?? $row->submitted_at;
                        $days = $daysSince($since);
                        $overdue = $days !== null && $days >= 7;
                    @endphp
                    <div class="sb-item {{ $overdue ? 'overdue' : '' }}">
                        <div class="d-flex justify-content-between gap-2">
                            <div class="name">{{ $row->case_name }}</div>
                            <span class="badge {{ $stageBadges[$row->stage] ?? 'bg-secondary' }} align-self-start">{{ AgReview::STATUSES[$row->stage] ?? $row->stage }}</span>
                        </div>
                        <div class="sub">{{ $row->case_file_number }} &middot; {{ $row->submitted_by_name }} &middot; submitted {{ $fmt($row->submitted_at) }}</div>
                        <div class="rec"><i class="fas fa-gavel me-1 text-muted"></i>{{ AgReview::RECOMMENDATIONS[$row->recommendation] ?? $row->recommendation }}</div>
                        @if ($days !== null)
                            <div class="wait"><i class="far fa-clock me-1"></i>{{ $days === 0 ? 'Arrived today' : 'Waiting '.$days.' '.\Illuminate\Support\Str::plural('day', $days) }}</div>
                        @endif
                        <div class="mt-1">
                            @if ($user->can('DecideAgReview:Case') && $row->stage === AgReview::STATUS_PENDING_AG)
                                <a href="{{ route('crime.ag-reviews.edit', $row->id) }}" class="btn btn-primary btn-sm"><i class="fas fa-stamp me-1"></i> Review and decide</a>
                            @elseif ($row->stage === AgReview::STATUS_RETURNED)
                                <a href="{{ route('crime.AgReview.create', $row->case_id) }}" class="btn btn-primary btn-sm"><i class="fas fa-redo me-1"></i> Revise and resubmit</a>
                                <a href="{{ route('crime.ag-reviews.show', $row->id) }}" class="btn btn-outline-secondary btn-sm">See comments</a>
                            @else
                                <a href="{{ route('crime.ag-reviews.show', $row->id) }}" class="btn btn-primary btn-sm"><i class="fas fa-user-tie me-1"></i> Review</a>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    @endif

    {{-- Everything, filtered by stage --}}
    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
        <h2 class="h5 mb-0 me-2" style="color:#0a2463;">All submissions</h2>
        <div class="sb-filters" id="stage-filters">
            <button type="button" class="active" data-stage="">All<span class="count">{{ $total }}</span></button>
            @foreach (AgReview::STATUSES as $key => $label)
                @if ($stageCounts->get($key))
                    <button type="button" data-stage="{{ $key }}">{{ $label }}<span class="count">{{ $stageCounts->get($key) }}</span></button>
                @endif
            @endforeach
        </div>
    </div>
    <div class="sb-card">
        <table class="table mb-0" id="ag-review-table">
            <thead>
                <tr>
                    <th>Case</th>
                    <th>Recommendation</th>
                    <th>Lawyer</th>
                    <th>Submitted</th>
                    <th>Stage</th>
                    <th>AG decision</th>
                    <th>Case now</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
        </table>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.datatables.net/1.10.25/js/jquery.dataTables.min.js"></script>
<script>
$(document).ready(function () {
    const routeUrls = {
        edit: @json(route('crime.ag-reviews.edit', ':id')),
        show: @json(route('crime.ag-reviews.show', ':id')),
        destroy: @json(route('crime.ag-reviews.destroy', ':id')),
    };
    // Mirror AgReview::canRecordDecision() / canDppAct() / canBeDeletedBy().
    const isAg = {{ $user->can('DecideAgReview:Case') ? 'true' : 'false' }};
    const isDpp = {{ $user->can('Review:Case') ? 'true' : 'false' }};
    const stages = @json(AgReview::STATUSES);
    const recommendations = @json(AgReview::RECOMMENDATIONS);
    const stageBadges = @json($stageBadges);
    const esc = (v) => $('<div>').text(v == null ? '' : String(v)).html();
    const date = (v) => v ? new Date(v).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : '<span class="sb-muted">—</span>';
    let stageFilter = '';

    const table = $('#ag-review-table').DataTable({
        processing: true,
        serverSide: true,
        order: [],
        ajax: { url: @json(route('crime.ag-reviews.datatables')), data: (d) => { d.stage = stageFilter; } },
        language: { emptyTable: 'No submissions.' },
        columns: [
            { data: 'case_name', render: (d, t, r) => `<a class="sb-name" href="${routeUrls.show.replace(':id', r.id)}">${esc(d)}</a>`
                + (r.case_file_number ? `<div class="small text-muted">${esc(r.case_file_number)}</div>` : '') },
            { data: 'recommendation', render: (d) => esc(recommendations[d] || d || '') },
            { data: 'submitted_by_name', defaultContent: '', render: (d) => esc(d) },
            { data: 'submitted_at', render: (d) => date(d) },
            { data: 'stage', render: (d) => `<span class="badge ${stageBadges[d] || 'bg-secondary'}">${esc(stages[d] || d)}</span>` },
            { data: 'decision_date', render: (d) => date(d) },
            { data: 'case_now', defaultContent: '', searchable: false, render: (d) => d ? `<span class="badge bg-light text-dark border">${esc(d)}</span>` : '<span class="sb-muted">—</span>' },
            {
                data: null, orderable: false, searchable: false, className: 'text-end text-nowrap',
                render: function (row) {
                    const stage = row.stage;
                    let html = `<a href="${routeUrls.show.replace(':id', row.id)}" class="btn btn-sm btn-outline-primary">View</a>`;
                    if (isDpp && (stage === 'pending_dpp' || stage === 'returned_by_ag')) {
                        html += ` <a href="${routeUrls.show.replace(':id', row.id)}" class="btn btn-sm btn-primary">Review</a>`;
                    }
                    if (isAg && stage === 'pending_ag') {
                        html += ` <a href="${routeUrls.edit.replace(':id', row.id)}" class="btn btn-sm btn-primary">Decide</a>`;
                    }
                    if (isDpp && (stage === 'pending_dpp' || stage === 'pending_ag')) {
                        html += ` <button type="button" class="btn btn-sm btn-light border text-danger" title="Withdraw" onclick="deleteAgReview(${row.id})"><i class="fas fa-undo"></i></button>`;
                    }
                    return html;
                }
            }
        ]
    });

    document.querySelectorAll('#stage-filters button').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.querySelectorAll('#stage-filters button').forEach((b) => b.classList.toggle('active', b === btn));
            stageFilter = btn.dataset.stage;
            table.ajax.reload();
        });
    });

    window.deleteAgReview = function (id) {
        if (!confirm('Withdraw this submission? The lawyer will need to submit the file again.')) {
            return;
        }
        $.ajax({
            url: routeUrls.destroy.replace(':id', id),
            method: 'POST',
            data: { _method: 'DELETE', _token: '{{ csrf_token() }}' },
            success: function () { window.location.reload(); },
            error: function () {
                alert('Could not withdraw this submission. Only the DPP can withdraw one, and only before the AG has decided.');
            }
        });
    };
});
</script>
@endpush
