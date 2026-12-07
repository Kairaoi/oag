@extends('layouts.app')

{{-- Appeals lodged by the accused: who acts next and for how long it has waited. Rows: AppealNoticeController::index(). --}}
@php
    $badges = ['with_ag' => 'bg-warning text-dark', 'with_dpp' => 'bg-info text-dark', 'allocated' => 'bg-success'];
    $labels = ['with_ag' => 'With the AG', 'with_dpp' => 'With the DPP', 'allocated' => 'Allocated'];
    $counts = $rows->countBy(fn ($row) => $row->notice->status);
    $todo = $rows->whereNotNull('todo')->count();
@endphp

@push('styles')
@include('oag.crime._list_styles')
@endpush

@section('content')
<div class="container my-4">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <h1 class="h3 mb-1" style="color:#0a2463;">Appeals by the accused</h1>
    <div class="text-muted mb-3">The Registry records the appeal, the AG or DPP gives it to a lawyer, and the lawyer handles it.</div>

    <div class="rv-filters mb-3">
        <button type="button" class="active" data-filter="">All<span class="count">{{ $rows->count() }}</span></button>
        @if ($todo)
            <button type="button" data-filter="todo"><i class="fas fa-bell me-1"></i>Waiting on you<span class="count">{{ $todo }}</span></button>
        @endif
        @foreach ($labels as $key => $label)
            <button type="button" data-filter="{{ $key }}">{{ $label }}<span class="count">{{ $counts->get($key, 0) }}</span></button>
        @endforeach
    </div>

    <div class="rv-card table-responsive">
        <table class="table rv-table mb-0">
            <thead>
                <tr>
                    <th>Case</th>
                    <th>Received</th>
                    <th>Status</th>
                    <th>Who acts next</th>
                    <th>Waiting</th>
                    <th>Lawyer</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    @php($notice = $row->notice)
                    <tr class="{{ $row->todo ? 'todo' : '' }}" data-filter="{{ $notice->status }}">
                        <td>
                            <a class="rv-name" href="{{ route('crime.appeal-notices.show', $notice->id) }}">{{ $notice->case->case_name }}</a>
                            <div class="small text-muted">{{ $notice->case->case_file_number }}</div>
                        </td>
                        <td class="text-nowrap" data-order="{{ $notice->received_date->format('Y-m-d') }}">{{ $notice->received_date->format('j M Y') }}</td>
                        <td><span class="badge {{ $badges[$notice->status] ?? 'bg-secondary' }}">{{ $labels[$notice->status] ?? $notice->statusLabel() }}</span></td>
                        <td>
                            @if ($row->who)
                                <div class="fw-semibold">{{ $row->who }}</div>
                                <div class="small text-muted">{{ $row->what }}</div>
                            @else
                                <span class="text-muted">{{ $row->what }}</span>
                            @endif
                        </td>
                        <td class="text-nowrap" data-order="{{ $row->days ?? -1 }}">{{ $row->days === null ? '—' : ($row->days === 0 ? 'Since today' : $row->days . ' ' . Str::plural('day', $row->days)) }}</td>
                        <td>{{ $notice->status === 'allocated' ? ($notice->case->lawyer->name ?? '—') : 'Not allocated yet' }}</td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('crime.appeal-notices.show', $notice->id) }}" class="btn btn-sm {{ $row->todo ? 'btn-primary' : 'btn-outline-primary' }}">{{ $row->todo ?? 'View' }}</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection

@push('scripts')
@include('oag.crime._list_script', ['title' => 'Appeals by the accused', 'search' => 'Search appeals', 'empty' => 'No appeals by the accused.'])
@endpush
