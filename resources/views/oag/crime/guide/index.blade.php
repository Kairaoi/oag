@extends('layouts.app')

@php
    // Who may do a step right now, from the Permissions page; the administrator is left out.
    $who = function (string $step) {
        $roles = \Spatie\Permission\Models\Role::where('name', '!=', 'super_admin')->where('name', 'not like', 'cm.%')
            ->whereHas('permissions', fn ($p) => $p->where('name', $step))->orderBy('name')->pluck('name')
            ->map(fn ($name) => \App\Filament\Resources\UserResource::roleLabel($name));

        return $roles->isEmpty() ? 'Nobody yet: ask the administrator' : $roles->join(', ', ' or ');
    };
    $lawyer = 'The lawyer on the case';
    $days = config('crime.appeal_days');

    $stages = [
        ['Register', $who('Create:Case'), 'The Police file arrives. Enter the accused, the victims, the offences and the date the file was received.', null],
        ['Allocate', $who('Allocate:Case'), 'Give the case to a lawyer. Blocked lawyers are not offered.', null],
        ['Accept', $lawyer, 'Accept the case, or turn it down.', 'Turned down: the case goes back, marked Rejected, for another lawyer to be chosen.'],
        ['Case review', $lawyer, 'Look at the evidence and record the finding: sufficient evidence, insufficient evidence, or return to the Police for more investigation.', 'Insufficient evidence: the case can be closed. Return to the Police: it waits until the file comes back.'],
        ['DPP review', $who('Review:Case'), 'Check the lawyer\'s review and the draft charges, then send them to the AG.', 'Not ready: returned to the lawyer to revise.'],
        ['AG review', $who('DecideAgReview:Case'), 'Approve and sign the charges.', 'Not ready: returned to the DPP.'],
        ['Registry', $who('FileCourtCase:Case'), 'File the signed charge in court and give the papers to the lawyer. If the decision was to return the file to the Police, send it back to them.', null],
        ['Court', $lawyer, 'Record the hearings and the judgment: won or lost. Reminders of a PTC go out at 7 am, Kiribati time.', 'Court notices and judgment copies are recorded by ' . $who('RecordCourtNotice:Case') . '.'],
        ['Appeal', $lawyer, 'Only when needed. See "Appeals" below.', null],
        ['Close', $who('Close:Case'), 'Close the finished case.', null],
    ];
@endphp

@section('content')
@include('partials.crime-page-theme')
<style>
    .guide-flow { list-style: none; padding: 0; margin: 0; counter-reset: stage; }
    .guide-flow > li { position: relative; padding: 0 0 1.25rem 3.25rem; }
    .guide-flow > li::before { counter-increment: stage; content: counter(stage); position: absolute; left: 0; top: 0; width: 2.25rem; height: 2.25rem; border-radius: 50%; background: #0b1f4b; color: #fff; font-weight: 700; display: flex; align-items: center; justify-content: center; }
    .guide-flow > li:not(:last-child)::after { content: ""; position: absolute; left: 1.08rem; top: 2.4rem; bottom: .2rem; width: 2px; background: #d3d9e6; }
    .guide-flow h3 { font-size: 1.05rem; margin: .35rem 0 .15rem; }
    .guide-who { font-size: .8rem; font-weight: 600; color: #0b1f4b; background: #eef2fa; border-radius: 1rem; padding: .1rem .6rem; margin-left: .4rem; white-space: nowrap; }
    .guide-branch { font-size: .9rem; color: #8a5300; margin-top: .25rem; }
    .guide-branch::before { content: "↳ "; }
    @media print {
        nav, .navbar, footer, .no-print, .breadcrumb { display: none !important; }
        .container { max-width: 100% !important; }
        .card { border: 1px solid #ccc !important; box-shadow: none !important; break-inside: avoid; }
        .guide-flow > li { break-inside: avoid; }
    }
</style>
<div class="container mt-4 mb-5" style="max-width: 900px;">
    <nav aria-label="breadcrumb" class="no-print">{{ Breadcrumbs::render() }}</nav>

    <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
        <div>
            <h1 class="page-heading h2 mb-1">How a criminal case moves</h1>
            <p class="text-muted mb-0">From the Police file to closing the case. In the case list, every open case says who it is <strong>waiting for</strong>.</p>
        </div>
        <button type="button" class="btn btn-outline-secondary no-print" onclick="window.print()"><i class="fas fa-print me-1"></i>Print</button>
    </div>

    <div class="card mb-4"><div class="card-body">
        <ol class="guide-flow">
            @foreach ($stages as [$name, $by, $what, $branch])
                <li>
                    <h3>{{ $name }} <span class="guide-who">{{ $by }}</span></h3>
                    <div>{{ $what }}</div>
                    @if ($branch)<div class="guide-branch">{{ $branch }}</div>@endif
                </li>
            @endforeach
        </ol>
    </div></div>

    <h2 class="h5 mb-3">Appeals</h2>
    <div class="row g-3 mb-4">
        <div class="col-md-6"><div class="card h-100"><div class="card-body">
            <h3 class="h6">We lost and want to appeal</h3>
            <ol class="mb-0 ps-3">
                <li>The lawyer gives the grounds.</li>
                <li>The DPP agrees, or returns them to the lawyer.</li>
                <li>{{ $who('DecideAppealGrounds:Case') }} confirms or advises.</li>
                <li>The lawyer records the appeal, and later the Court of Appeal case.</li>
            </ol>
            <div class="small text-muted mt-2">There are <strong>{{ $days }} days</strong> from the judgment, with reminders as the deadline comes near.</div>
        </div></div></div>
        <div class="col-md-6"><div class="card h-100"><div class="card-body">
            <h3 class="h6">The accused appeals</h3>
            <ol class="mb-0 ps-3">
                <li>{{ $who('RecordCourtNotice:Case') }} records the notice of appeal.</li>
                <li>{{ $who('AllocateAppeal:Case') }} decides who handles it.</li>
                <li>The chosen lawyer works on it.</li>
            </ol>
        </div></div></div>
    </div>

    <h2 class="h5 mb-3">At any time</h2>
    <div class="card mb-4"><div class="card-body p-0">
        <table class="table mb-0">
            <tbody>
                <tr><th class="ps-3" style="width: 38%">A lawyer goes on leave or leaves</th><td>{{ $who('Reallocate:Case') }} changes the lawyer. The new lawyer accepts first.</td></tr>
                <tr><th class="ps-3">The file goes back to the Police</th><td>The case says <em>Waiting for the Police</em> until it comes back, then carries on. Recorded by {{ $who('RecordClosure:Case') }}.</td></tr>
                <tr><th class="ps-3">A case was registered by mistake</th><td>{{ $who('Delete:Case') }} can delete it.</td></tr>
            </tbody>
        </table>
    </div></div>

    <p class="small text-muted">Who does each step follows the administrator's <strong>Permissions</strong> settings, so this page is always up to date. Printed {{ now('Pacific/Tarawa')->format('j F Y') }}.</p>
</div>
@endsection
