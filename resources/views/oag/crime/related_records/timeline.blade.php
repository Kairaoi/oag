@extends('layouts.app')

@section('content')
<div class="container mt-4 mb-5">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    @php
        $docRef = 'CP/' . str_pad($case->id, 4, '0', STR_PAD_LEFT) . '/' . ($case->created_at?->format('Y') ?? now('Pacific/Tarawa')->format('Y'));
        $dated = collect($events)->pluck('date')->filter()->map(fn ($d) => \Carbon\Carbon::parse($d));
        $first = $case->date_file_received ? \Carbon\Carbon::parse($case->date_file_received) : $dated->min();
        $latest = collect($events)->last();
        $daysOpen = $first ? (int) $first->diffInDays(\Carbon\Carbon::parse(now('Pacific/Tarawa')->toDateString())) : null;
        $issuerPosition = match (true) {
            auth()->user()->hasRole('ag') => 'Attorney General',
            auth()->user()->hasRole('dpp') => 'Director of Public Prosecutions',
            auth()->user()->hasRole('registrar') => 'Registrar',
            auth()->user()->hasRole('user') => 'Crown Counsel',
            default => null,
        };
        $dotColor = fn ($c) => in_array($c, ['primary', 'success', 'danger', 'warning', 'info', 'secondary'], true) ? $c : 'secondary';
    @endphp

    @push('styles')
    <style>
        .tl-page { max-width: 1080px; }
        .tl-head { background: #fff; border: 1px solid #e3e7ef; border-radius: 12px; padding: 1.25rem 1.5rem; }
        .tl-meta { display: flex; flex-wrap: wrap; gap: .35rem 1.5rem; color: #5d6779; font-size: .9rem; }
        .tl-meta i { color: #8a93a3; width: 1rem; }
        .tl-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: .5rem; }
        .tl-stat { background: #fff; border: 1px solid #e3e7ef; border-radius: 10px; padding: .7rem .9rem; }
        .tl-stat .k { color: #8a93a3; font-size: .7rem; text-transform: uppercase; letter-spacing: .04em; }
        .tl-stat .v { color: #1c2434; font-weight: 600; }
        .tl-switch .nav-link { border-radius: 999px; padding: .35rem 1rem; color: #5d6779; }
        .tl-switch .nav-link.active { background: #0a2463; color: #fff; }

        .tl-card { background: #fff; border: 1px solid #e3e7ef; border-radius: 12px; padding: 1.25rem 1.5rem; }
        .tl-phase { font-size: .72rem; text-transform: uppercase; letter-spacing: .06em; color: #0a2463; font-weight: 700;
            margin: 1.25rem 0 .5rem 2.75rem; }
        .tl-phase:first-child { margin-top: 0; }
        .tl-list { list-style: none; margin: 0; padding: 0; position: relative; }
        .tl-list::before { content: ''; position: absolute; left: 1.05rem; top: .5rem; bottom: .5rem; width: 2px; background: #e3e7ef; }
        .tl-event { position: relative; padding: 0 0 1rem 2.75rem; }
        .tl-dot { position: absolute; left: 0; top: 0; width: 2.15rem; height: 2.15rem; border-radius: 50%; display: flex;
            align-items: center; justify-content: center; color: #fff; font-size: .8rem; box-shadow: 0 0 0 4px #fff; }
        .tl-body { background: #f8f9fc; border: 1px solid #eef1f6; border-radius: 10px; padding: .6rem .85rem; }
        .tl-event.latest .tl-body { background: #fff; border-color: #0a2463; box-shadow: 0 2px 8px rgba(10, 36, 99, .08); }
        .tl-title { font-weight: 600; color: #1c2434; }
        .tl-date { color: #6b7280; font-size: .82rem; white-space: nowrap; }
        .tl-summary { color: #4b5563; font-size: .9rem; margin-top: .15rem; white-space: pre-line; }

        .tl-check { display: inline-block; margin-left: .35rem; font-size: .7rem; padding: 0 .35rem; border-radius: .25rem;
            background: #fff3cd; color: #7a5a00; font-family: Arial, sans-serif; }
        @media print {
            .tl-check { display: none !important; }
            .tl-screen { display: none !important; }
            #proof-pane { display: block !important; opacity: 1 !important; }
        }
    </style>
    @endpush

    {{-- On screen: header, then the timeline (default) or the certified record. Print always gives the certified record. --}}
    <div class="tl-page mx-auto">
        <div class="tl-head mb-3 tl-screen">
            <div class="d-flex flex-wrap align-items-start gap-3">
                <div class="me-auto">
                    <div class="text-muted small mb-1">Case timeline &middot; Case #{{ $case->id }}@if ($case->case_file_number) &middot; {{ $case->case_file_number }}@endif</div>
                    <h1 class="h3 mb-2">{{ $case->case_name }}</h1>
                    <div class="tl-meta">
                        <span><i class="fas fa-user-tie"></i> {{ $case->lawyer->name ?? 'Unassigned' }}</span>
                        @if ($case->island)<span><i class="fas fa-map-marker-alt"></i> {{ $case->island->island_name }}</span>@endif
                        <span><i class="fas fa-flag"></i> {{ ucfirst(str_replace('_', ' ', $case->status)) }}</span>
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a href="{{ route('crime.relatedRecords', $case->id) }}" class="btn btn-outline-primary btn-sm"><i class="fas fa-layer-group me-1"></i> Related records</a>
                    <button type="button" onclick="window.print()" class="btn btn-outline-secondary btn-sm"><i class="fas fa-print me-1"></i> Print certified record</button>
                </div>
            </div>
        </div>

        <div class="tl-stats mb-3 tl-screen">
            <div class="tl-stat"><div class="k">Latest step</div><div class="v">{{ $latest['stage'] ?? 'None yet' }}</div></div>
            <div class="tl-stat"><div class="k">Since</div><div class="v">{{ $latest && $latest['date'] ? \Carbon\Carbon::parse($latest['date'])->format('j M Y') : '—' }}</div></div>
            <div class="tl-stat"><div class="k">File received</div><div class="v">{{ $first ? $first->format('j M Y') : '—' }}</div></div>
            <div class="tl-stat"><div class="k">Open for</div><div class="v">{{ $daysOpen !== null ? $daysOpen . ' ' . \Illuminate\Support\Str::plural('day', $daysOpen) : '—' }}</div></div>
        </div>

        <ul class="nav tl-switch mb-3 tl-screen" role="tablist">
            <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#timeline-pane" type="button" role="tab"><i class="fas fa-stream me-1"></i> Timeline</button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#proof-pane" type="button" role="tab"><i class="fas fa-file-signature me-1"></i> Certified record (Case Proof)</button></li>
        </ul>

        <div class="tab-content">
            <div class="tab-pane fade show active tl-screen" id="timeline-pane" role="tabpanel">
                @php $suspect = collect($events)->where('date_out_of_order', true)->count(); @endphp
                @if ($suspect)
                    <div class="alert alert-warning d-flex gap-2 align-items-start">
                        <i class="fas fa-exclamation-triangle mt-1"></i>
                        <div>{{ $suspect }} {{ \Illuminate\Support\Str::plural('date', $suspect) }} {{ $suspect === 1 ? 'is' : 'are' }} earlier than a step that came before {{ $suspect === 1 ? 'it' : 'them' }}, which usually means a typing error. Please check and correct {{ $suspect === 1 ? 'it' : 'them' }} before printing the certified record.</div>
                    </div>
                @endif
                <div class="tl-card">
                    @if (count($events) === 0)
                        <p class="text-muted mb-0">No recorded milestones for this case yet.</p>
                    @else
                        @php $phase = null; @endphp
                        @foreach ($events as $i => $event)
                            @if ($event['phase'] !== $phase)
                                @if ($phase !== null)</ul>@endif
                                @php $phase = $event['phase']; @endphp
                                <div class="tl-phase">{{ $phase }}</div>
                                <ul class="tl-list">
                            @endif
                            <li class="tl-event {{ $loop->last ? 'latest' : '' }}">
                                <span class="tl-dot bg-{{ $dotColor($event['color']) }}"><i class="fas {{ $event['icon'] }}"></i></span>
                                <div class="tl-body">
                                    <div class="d-flex flex-wrap justify-content-between gap-2">
                                        <span class="tl-title">{{ $event['stage'] }}@if ($loop->last) <span class="badge bg-primary ms-1">Latest</span>@endif</span>
                                        <span class="tl-date">
                                            {{ $event['date'] ? \Carbon\Carbon::parse($event['date'])->format('j M Y') : 'Date not recorded' }}
                                            @if (!empty($event['date_out_of_order']))
                                                <span class="badge bg-warning text-dark ms-1" title="Earlier than a previous step">Check date</span>
                                            @endif
                                        </span>
                                    </div>
                                    @if ($event['summary'])
                                        <div class="tl-summary">{{ $event['summary'] }}</div>
                                    @endif
                                </div>
                            </li>
                            @if ($loop->last)</ul>@endif
                        @endforeach
                    @endif
                </div>
            </div>

            <div class="tab-pane fade" id="proof-pane" role="tabpanel">
    <x-official-document
        title="Case Proof"
        subtitle="Certified Record of Case Proceedings"
        :doc-ref="$docRef"
        secondary-label="Police Case File Number"
        :secondary-value="$case->case_file_number"
        :issuer-name="auth()->user()->name"
        :issuer-position="$issuerPosition"
        :issued-on="now('Pacific/Tarawa')->format('d F Y')"
    >
        <!-- 1. Particulars of the Case -->
        <div class="doc-section">
            <h2 class="doc-heading">1. Particulars of the Case</h2>
            <table class="doc-table doc-table--kv">
                <tr>
                    <th>Case Name</th>
                    <td>{{ $case->case_name }}</td>
                </tr>
                <tr>
                    <th>Police Case File Number</th>
                    <td>{{ $case->case_file_number }}</td>
                </tr>
                <tr>
                    <th>Present Status</th>
                    <td>{{ ucfirst($case->status) }}</td>
                </tr>
                @if($case->status === 'closed')
                    <tr>
                        <th>Reason for Closure</th>
                        <td>{{ $closureReasonDescription ?? 'Not on record' }}</td>
                    </tr>
                    <tr>
                        <th>Date Closed</th>
                        <td>{{ $dateFileClosed ? \Carbon\Carbon::parse($dateFileClosed)->format('d F Y') : 'Not on record' }}</td>
                    </tr>
                @endif
                <tr>
                    <th>Island</th>
                    <td>{{ $case->island->island_name ?? 'Not on record' }}</td>
                </tr>
                <tr>
                    <th>Counsel Responsible</th>
                    <td>{{ $case->lawyer->name ?? 'Not yet allocated' }}</td>
                </tr>
            </table>
        </div>

        <!-- 2. Particulars of the Incident -->
        <div class="doc-section">
            <h2 class="doc-heading">2. Particulars of the Incident</h2>
            @if($case->incidents->isEmpty())
                @if($case->date_of_incident || $case->island)
                    <table class="doc-table doc-table--kv">
                        @if($case->date_of_incident)
                            <tr>
                                <th>Date of Incident</th>
                                <td>{{ \Carbon\Carbon::parse($case->date_of_incident)->format('d F Y') }}</td>
                            </tr>
                        @endif
                        @if($case->island)
                            <tr>
                                <th>Place of Incident</th>
                                <td>{{ $case->island->island_name }}</td>
                            </tr>
                        @endif
                    </table>
                    <p class="doc-empty mt-2 mb-0">No further incident particulars (specific location or date range) have been recorded.</p>
                @else
                    <p class="doc-empty">No incident details recorded.</p>
                @endif
            @else
                <table class="doc-table">
                    <thead>
                        <tr>
                            <th>When</th>
                            <th>Island</th>
                            <th>Place of Incident</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($case->incidents as $incident)
                            <tr>
                                <td>
                                    @if($incident->date_of_incident_start)
                                        {{ $incident->date_of_incident_start->format('d F Y') }}
                                        @if($incident->date_of_incident_end && !$incident->date_of_incident_end->equalTo($incident->date_of_incident_start))
                                            &ndash; {{ $incident->date_of_incident_end->format('d F Y') }}
                                        @endif
                                    @else
                                        Not on record
                                    @endif
                                </td>
                                <td>{{ $incident->island->island_name ?? 'Not on record' }}</td>
                                <td>{{ $incident->place_of_incident }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        <!-- 3. Particulars of the Accused -->
        <div class="doc-section">
            <h2 class="doc-heading">3. Particulars of the Accused</h2>
            @if($case->accused->isEmpty())
                <p class="doc-empty">No accused persons recorded.</p>
            @else
                <table class="doc-table">
                    <thead>
                        <tr>
                            <th>Full Name</th>
                            <th>Gender</th>
                            <th>Age</th>
                            <th>Island</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($case->accused as $accused)
                            <tr>
                                <td>{{ $accused->first_name }} {{ $accused->last_name }}</td>
                                <td>{{ $accused->gender }}</td>
                                <td>{{ $accused->age }}</td>
                                <td>{{ $accused->island->island_name ?? '' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        <!-- 4. Particulars of the Victim(s) -->
        <div class="doc-section">
            <h2 class="doc-heading">4. Particulars of the Victim(s)</h2>
            @if($case->victims->isEmpty())
                <p class="doc-empty">No victims recorded.</p>
            @else
                <table class="doc-table">
                    <thead>
                        <tr>
                            <th>Full Name</th>
                            <th>Gender</th>
                            <th>Age</th>
                            <th>Age Group</th>
                            <th>Island</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($case->victims as $victim)
                            <tr>
                                <td>{{ $victim->first_name }} {{ $victim->last_name }}</td>
                                <td>{{ $victim->gender }}</td>
                                <td>{{ $victim->age }}</td>
                                <td>{{ $victim->age_group ?? '' }}</td>
                                <td>{{ $victim->island->island_name ?? '' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        <!-- 5. Offence(s) Charged -->
        <div class="doc-section">
            <h2 class="doc-heading">5. Offence(s) Charged</h2>
            @if($case->offences->isEmpty())
                <p class="doc-empty">No offences recorded.</p>
            @else
                <ol class="doc-list">
                    @foreach($case->offences as $offence)
                        <li>{{ $offence->offence_name }}</li>
                    @endforeach
                </ol>
            @endif
        </div>

        <!-- 6. Appeal Proceedings -->
        <div class="doc-section">
            <h2 class="doc-heading">6. Appeal Proceedings</h2>
            @if($appealDetails->isEmpty())
                <p class="doc-empty">No appeal has been filed for this case.</p>
            @else
                @foreach($appealDetails as $appeal)
                    <table class="doc-table doc-table--kv" @if(!$loop->last) style="margin-bottom:18px;" @endif>
                        <tr>
                            <th>Case Name</th>
                            <td>{{ $appeal->case_name }}</td>
                        </tr>
                        <tr>
                            <th>Appeal Reference</th>
                            <td>{{ $appeal->appeal_case_number }}</td>
                        </tr>
                        <tr>
                            <th>Filing Date</th>
                            <td>
                                {{ \Carbon\Carbon::parse($appeal->appeal_filing_date)->format('d F Y') }}
                                @if($appeal->filing_date_source)
                                    ({{ ucfirst($appeal->filing_date_source) }} filing)
                                @endif
                            </td>
                        </tr>
                        <tr>
                            <th>Judgment Delivered</th>
                            <td>{{ $appeal->judgment_delivered_date ? \Carbon\Carbon::parse($appeal->judgment_delivered_date)->format('d F Y') : 'Not on record' }}</td>
                        </tr>
                        <tr>
                            <th>Verdict</th>
                            <td>{{ $appeal->verdict ? ucfirst($appeal->verdict) : 'Not on record' }}</td>
                        </tr>
                        <tr>
                            <th>Court Outcome</th>
                            <td>{{ $appeal->court_outcome ? ucfirst($appeal->court_outcome) : 'Not on record' }}</td>
                        </tr>
                    </table>
                    @if($appeal->decision_principle_established)
                        <p class="doc-quote">{{ $appeal->decision_principle_established }}</p>
                    @endif
                @endforeach
            @endif
        </div>

        <!-- 7. Register of Proceedings -->
        <div class="doc-section">
            <h2 class="doc-heading">7. Register of Proceedings</h2>
            @if(count($events) === 0)
                <p class="doc-empty">No recorded milestones for this case yet.</p>
            @else
                <table class="doc-table doc-table--register">
                    <thead>
                        <tr>
                            <th style="width:6%">No.</th>
                            <th style="width:16%">Date</th>
                            <th style="width:24%">Stage</th>
                            <th>Particulars</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($events as $i => $event)
                            <tr>
                                <td class="text-center">{{ $i + 1 }}</td>
                                <td>
                                    {{ $event['date'] ? \Carbon\Carbon::parse($event['date'])->format('d M Y') : 'N/A' }}
                                    @if (!empty($event['date_out_of_order']))
                                        <span class="tl-check" title="Earlier than a previous step - check this date in the record">check date</span>
                                    @endif
                                </td>
                                <td>{{ $event['stage'] }}</td>
                                <td>{{ $event['summary'] ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </x-official-document>
            </div>
        </div>
    </div>
</div>
@endsection
