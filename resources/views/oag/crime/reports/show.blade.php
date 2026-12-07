@extends('layouts.app')

@php
    $active = array_filter($filters);
    $nice = fn ($d) => \Carbon\Carbon::parse($d)->format('j M Y');
    $url = fn (array $change) => route('crime.reports.show', ['id' => $key] + array_filter(array_merge($filters, $change)));
    $period = match (true) {
        $filters['from'] && $filters['to'] => $nice($filters['from']) . ' to ' . $nice($filters['to']),
        (bool) $filters['from'] => 'From ' . $nice($filters['from']),
        (bool) $filters['to'] => 'Up to ' . $nice($filters['to']),
        default => 'All dates',
    };
    $scope = collect([$period, $filters['island'], $filters['lawyer'], $filters['state'] ? ucfirst($filters['state']) . ' cases' : null])->filter()->implode(' · ');
    $linked = isset($report['columns']['case']);
@endphp

@section('content')
@include('partials.crime-page-theme')
@include('oag.crime.reports._styles')
<div class="container mt-4 mb-5">
    <nav aria-label="breadcrumb" class="rp-no-print">{{ Breadcrumbs::render() }}</nav>
    <div class="rp-print-only small mb-2">Republic of Kiribati &middot; Office of the Attorney General</div>

    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
        <div>
            <h1 class="h2 mb-1" style="font-family: Georgia, serif; font-weight: 700; color: #0a2463;">{{ $title }}</h1>
            <div class="text-muted">{{ $description }}</div>
            <div class="mt-1"><strong>{{ $scope }}</strong>@if ($ownOnly) <span class="text-muted">&middot; your own and unallocated cases</span>@endif</div>
        </div>
        <div class="d-flex gap-2 rp-no-print">
            <button type="button" class="btn btn-outline-primary" onclick="window.print()"><i class="fas fa-print me-1"></i> Print</button>
            <a class="btn btn-outline-primary" href="{{ $url(['export' => 'csv']) }}"><i class="fas fa-file-excel me-1"></i> Excel (CSV)</a>
        </div>
    </div>

    <form method="GET" action="{{ route('crime.reports.show', $key) }}" class="page-card p-3 mb-4 rp-no-print">
        <div class="d-flex flex-wrap gap-2 mb-3">
            @foreach ($periods as $label => $range)
                @php $on = $filters['from'] === $range['from'] && $filters['to'] === $range['to']; @endphp
                <a href="{{ $url($range) }}" class="btn btn-sm {{ $on ? 'btn-primary' : 'btn-outline-primary' }}" @if ($on) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </div>
        <div class="row g-2 align-items-end">
            <div class="col-6 col-lg-2"><label class="form-label small mb-1" for="from">From</label><input type="date" class="form-control" id="from" name="from" value="{{ $filters['from'] }}"></div>
            <div class="col-6 col-lg-2"><label class="form-label small mb-1" for="to">To</label><input type="date" class="form-control" id="to" name="to" value="{{ $filters['to'] }}"></div>
            <div class="col-6 col-lg-2">
                <label class="form-label small mb-1" for="island">Case island</label>
                <select class="form-select" id="island" name="island"><option value="">All islands</option>@foreach ($options['islands'] as $o)<option @selected($filters['island'] === $o)>{{ $o }}</option>@endforeach</select>
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label small mb-1" for="lawyer">Lawyer</label>
                <select class="form-select" id="lawyer" name="lawyer"><option value="">All lawyers</option>@foreach ($options['lawyers'] as $o)<option @selected($filters['lawyer'] === $o)>{{ $o }}</option>@endforeach</select>
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label small mb-1" for="state">Cases</label>
                <select class="form-select" id="state" name="state"><option value="">Open and closed</option><option value="open" @selected($filters['state'] === 'open')>Open only</option><option value="closed" @selected($filters['state'] === 'closed')>Closed only</option></select>
            </div>
            <div class="col-6 col-lg-2 d-flex gap-2">
                <button class="btn btn-primary flex-grow-1">Show</button>
                @if ($active)<a class="btn btn-outline-secondary" href="{{ route('crime.reports.show', $key) }}">Clear</a>@endif
            </div>
        </div>
        <div class="small text-muted mt-2">Dates filter on the {{ $dateBasis }}.</div>
    </form>

    @if (!$report['rows'])
        <div class="page-card p-5 text-center text-muted">
            <p class="mb-0">{{ $active ? 'Nothing matches these filters.' : 'There is nothing to report yet.' }}</p>
        </div>
    @else
        @include('oag.crime.reports._stats', ['stats' => $report['stats']])
        @isset($report['note'])<p class="small text-muted">{{ $report['note'] }}</p>@endisset

        @if ($report['chart'] && array_sum($report['chart'][1]))
            @php $max = max($report['chart'][1]); @endphp
            <div class="page-card p-3 mb-4">
                <h2 class="h6 mb-3">{{ $report['chart'][0] }}</h2>
                @foreach ($report['chart'][1] as $label => $value)
                    <div class="rp-bar" title="{{ $label }}: {{ $value }}">
                        <div class="rp-bar-label">{{ $label }}</div>
                        <div class="rp-bar-track"><div class="rp-bar-fill" style="width: {{ round(100 * $value / $max, 2) }}%"></div><span class="rp-bar-value">{{ $value }}</span></div>
                    </div>
                @endforeach
            </div>
        @endif

        <div class="page-card p-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2 rp-no-print">
                <span class="text-muted small" id="rp-count" aria-live="polite">{{ count($report['rows']) }} {{ Str::plural('row', count($report['rows'])) }}</span>
                <input type="search" id="rp-search" class="form-control" style="max-width: 260px" placeholder="Find in this table" aria-label="Find in this table">
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle rp-table mb-0" id="rp-table">
                    <thead><tr>@foreach ($report['columns'] as $c => $heading)<th scope="col" class="{{ in_array($c, $report['numeric']) ? 'num' : '' }}"><button type="button">{{ $heading }}</button></th>@endforeach</tr></thead>
                    <tbody>
                        @foreach ($report['rows'] as $i => $row)
                            <tr>
                                @foreach ($report['columns'] as $c => $heading)
                                    @php
                                        $value = $row[$c] ?? '';
                                        $isDate = is_string($value) && preg_match('/^\d{4}-\d\d-\d\d$/', $value);
                                    @endphp
                                    <td class="{{ in_array($c, $report['numeric']) ? 'num' : '' }} {{ $isDate ? 'text-nowrap' : '' }}" data-sort="{{ $c === 'month' ? $i : $value }}">@if ($c === 'case' && $linked)<a href="{{ route('crime.criminalCase.show', $row['_case_id']) }}">{{ $value }}</a>@else{{ $isDate ? $nice($value) : ($value === '' || $value === null ? '—' : $value) }}@endif</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
    <div class="rp-print-only small mt-3">Printed {{ now('Pacific/Tarawa')->format('j M Y, H:i') }} by {{ auth()->user()->name }}</div>
</div>

<script>
(function () {
    const table = document.getElementById('rp-table');
    if (!table) return;
    const body = table.tBodies[0], rows = [...body.rows], heads = [...table.tHead.rows[0].cells];
    const collator = new Intl.Collator('en', { numeric: true, sensitivity: 'base' });

    heads.forEach((th, i) => th.querySelector('button').addEventListener('click', () => {
        const up = th.getAttribute('aria-sort') !== 'ascending';
        heads.forEach(h => h.removeAttribute('aria-sort'));
        th.setAttribute('aria-sort', up ? 'ascending' : 'descending');
        rows.sort((a, b) => (up ? 1 : -1) * collator.compare(a.cells[i].dataset.sort, b.cells[i].dataset.sort));
        body.append(...rows);
    }));

    document.getElementById('rp-search').addEventListener('input', function () {
        const words = this.value.toLowerCase();
        let shown = 0;
        rows.forEach(r => { r.hidden = !r.textContent.toLowerCase().includes(words); shown += !r.hidden; });
        document.getElementById('rp-count').textContent = words ? `${shown} of ${rows.length} rows` : `${rows.length} row${rows.length === 1 ? '' : 's'}`;
    });
})();
</script>
@endsection
