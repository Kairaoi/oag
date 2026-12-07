@extends('layouts.app')

@php
    $case = $criminalCase;
    $nameOf = fn ($p) => trim($p->first_name.' '.$p->last_name);
    $fmt = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('j M Y') : '—';
    $lightest = $lawyers->first()?->load_total;
    $selected = (string) old('to_lawyer_id', '');
@endphp

@push('styles')
<style>
    .al-card { background: #fff; border: 1px solid #e3e7ef; border-radius: 12px; }
    .al-card > .hd { padding: .85rem 1.25rem; border-bottom: 1px solid #eef1f6; font-weight: 600; color: #0a2463; display: flex; align-items: center; gap: .5rem; }
    .al-card > .bd { padding: 1.1rem 1.25rem; }
    .al-label { color: #8a93a3; font-size: .7rem; text-transform: uppercase; letter-spacing: .04em; }
    .al-value { color: #1c2434; }
    .lawyers { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: .6rem; }
    .lawyer { display: flex; gap: .7rem; align-items: flex-start; border: 1px solid #e3e7ef; border-radius: 10px; padding: .75rem .9rem; cursor: pointer; background: #fff; }
    .lawyer:hover { border-color: #c3ccdf; background: #fafbfd; }
    .lawyer:has(input:checked) { border-color: #0a2463; background: #f4f6fa; box-shadow: 0 0 0 1px #0a2463; }
    .lawyer .avatar { width: 2.2rem; height: 2.2rem; border-radius: 50%; background: #e8edf7; color: #0a2463; font-weight: 700;
        display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .lawyer .nm { font-weight: 600; color: #1c2434; line-height: 1.2; }
    .lawyer .ld { font-size: .8rem; color: #6b7280; }
    .load-bar { height: 5px; border-radius: 3px; background: #eef1f6; margin-top: .35rem; overflow: hidden; }
    .load-bar span { display: block; height: 100%; background: #0a2463; }
</style>
@endpush

@section('content')
<div class="container my-4">
    <nav aria-label="breadcrumb">
        {{ Breadcrumbs::render() }}
    </nav>

    <h1 class="h3 mb-1">Allocate a lawyer</h1>
    <div class="text-muted mb-3"><strong class="text-dark">{{ $case->case_name }}</strong> &middot; {{ $case->case_file_number }}</div>

    @if ($errors->any())
        <div class="alert alert-danger">
            <strong>The case was not allocated.</strong>
            <ul class="mb-0 mt-1">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="row g-4">
        {{-- The file being allocated --}}
        <div class="col-lg-4">
            <div class="al-card">
                <div class="hd"><i class="fas fa-folder"></i> The file</div>
                <div class="bd">
                    <div class="row g-3">
                        <div class="col-6"><div class="al-label">Received</div><div class="al-value">{{ $fmt($case->date_file_received) }}</div></div>
                        <div class="col-6"><div class="al-label">Island</div><div class="al-value">{{ $case->island->island_name ?? '—' }}</div></div>
                        <div class="col-12"><div class="al-label">Accused</div><div class="al-value">{{ $case->accused->map($nameOf)->implode(', ') ?: 'None added' }}</div></div>
                        <div class="col-12"><div class="al-label">Victims</div><div class="al-value">{{ $case->victims->map($nameOf)->implode(', ') ?: 'None recorded' }}</div></div>
                        <div class="col-12"><div class="al-label">Incident</div><div class="al-value">{{ $case->date_of_incident ? $fmt($case->date_of_incident) : 'Date not known' }}</div></div>
                    </div>
                    <div class="small text-muted mt-3">Offences are added by the lawyer in the Case Review.</div>
                    <a href="{{ route('crime.criminalCase.show', $case->id) }}" class="btn btn-outline-secondary btn-sm mt-3 w-100">Open the case</a>
                </div>
            </div>
        </div>

        {{-- Who takes it --}}
        <div class="col-lg-8">
            <form action="{{ route('crime.criminalCase.allocateLawyer', $case->id) }}" method="POST" class="al-card" id="allocate-form">
                @csrf
                <div class="hd"><i class="fas fa-user-tie"></i> Choose the lawyer
                    <span class="ms-auto small text-muted fw-normal">Lightest workload first</span>
                </div>
                <div class="bd">
                    @if ($lawyers->isEmpty())
                        <div class="alert alert-warning mb-0">There are no lawyer accounts to allocate to. Ask the system administrator to give a user the lawyer role.</div>
                    @else
                        @php $maxLoad = max(1, $lawyers->max('load_total')); @endphp
                        <div class="lawyers mb-4">
                            @foreach ($lawyers as $lawyer)
                                <label class="lawyer" for="lawyer_{{ $lawyer->id }}">
                                    <input class="form-check-input mt-1" type="radio" name="to_lawyer_id" id="lawyer_{{ $lawyer->id }}" value="{{ $lawyer->id }}"
                                           data-name="{{ $lawyer->name }}" @checked($selected === (string) $lawyer->id) required>
                                    <span class="avatar">{{ strtoupper(mb_substr($lawyer->name, 0, 1)) }}</span>
                                    <span class="flex-grow-1">
                                        <span class="nm d-block">{{ $lawyer->name }}
                                            @if ($lawyer->load_total === $lightest && $lawyers->count() > 1)<span class="badge bg-success ms-1 fw-normal">Lightest</span>@endif
                                        </span>
                                        <span class="ld d-block">
                                            {{ $lawyer->in_hand }} in hand
                                            @if ($lawyer->awaiting_acceptance) &middot; {{ $lawyer->awaiting_acceptance }} awaiting acceptance @endif
                                        </span>
                                        <span class="load-bar d-block"><span style="width: {{ round($lawyer->load_total / $maxLoad * 100) }}%"></span></span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                        @error('to_lawyer_id')<div class="text-danger small mb-3">{{ $message }}</div>@enderror

                        <div class="row g-3">
                            <div class="col-md-4">
                                <label for="reallocation_date" class="form-label">Date allocated</label>
                                <input type="date" id="reallocation_date" name="reallocation_date" required max="{{ now('Pacific/Tarawa')->format('Y-m-d') }}"
                                       class="form-control @error('reallocation_date') is-invalid @enderror" value="{{ old('reallocation_date', now('Pacific/Tarawa')->format('Y-m-d')) }}">
                                @error('reallocation_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-8">
                                <label for="reallocation_reason" class="form-label">Note for the lawyer <span class="text-muted fw-normal">(optional)</span></label>
                                <input type="text" id="reallocation_reason" name="reallocation_reason" maxlength="1000"
                                       class="form-control @error('reallocation_reason') is-invalid @enderror" value="{{ old('reallocation_reason') }}"
                                       placeholder="e.g. urgent: accused in custody">
                            </div>
                        </div>

                        <div class="d-flex flex-wrap align-items-center gap-2 mt-4">
                            <div class="small text-muted me-auto">It appears on the lawyer's dashboard to accept or reject.</div>
                            <a href="{{ route('crime.criminalCase.show', $case->id) }}" class="btn btn-outline-secondary">Cancel</a>
                            <button type="submit" class="btn btn-primary" id="allocate-submit"><i class="fas fa-user-check me-1"></i> <span id="allocate-text">Allocate</span></button>
                        </div>
                    @endif
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        const form = document.getElementById('allocate-form');
        if (!form) return;
        const text = document.getElementById('allocate-text');
        const sync = () => {
            const picked = form.querySelector('input[name="to_lawyer_id"]:checked');
            if (text) text.textContent = picked ? 'Allocate to ' + picked.dataset.name : 'Allocate';
        };
        form.querySelectorAll('input[name="to_lawyer_id"]').forEach((r) => r.addEventListener('change', sync));
        sync();
        form.addEventListener('submit', function () {
            const btn = document.getElementById('allocate-submit');
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Allocating…';
        });
    })();
</script>
@endpush
