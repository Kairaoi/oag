{{-- Where the physical case file is, built from the workflow itself (register,
     allocate, submit, forward, decide, file in court, return…). Nothing here is
     typed by hand; the only action is a light "confirm the file is physically
     here" on the current step, to catch where paper and record disagree.
     Needs: $case, $custody (['steps'=>..., 'current'=>...]), $canConfirmReceipt. --}}
@php
    $steps = $custody['steps'];
    $current = $custody['current'];
    $fmt = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('j M Y') : '—';
@endphp
<div class="card mb-4">
    <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span><i class="fas fa-folder-open me-1 text-primary"></i> Case file — where it is</span>
        @if ($current)
            <span class="badge bg-primary">
                With {{ $current['location'] }}@if (! empty($current['holder'])) ({{ $current['holder'] }})@endif
            </span>
        @else
            <span class="badge bg-secondary">Not tracked yet</span>
        @endif
    </div>
    <div class="card-body">
        <p class="small text-muted mb-3">
            This timeline follows the file through the case automatically. Each step is a real hand-off recorded by the system.
        </p>
        <ol class="list-unstyled mb-0">
            @foreach ($steps as $step)
                <li class="d-flex justify-content-between align-items-start gap-3 border-bottom py-2 {{ $step['is_current'] ? 'bg-light rounded px-2' : '' }}">
                    <div>
                        <span class="fw-semibold">
                            @if (! empty($step['from'])){{ $step['from'] }} &rarr; @endif{{ $step['label'] }}
                        </span>
                        @if ($step['is_current'])
                            <span class="badge bg-primary ms-1">Current</span>
                        @endif
                        <div class="small text-muted">
                            {{ $fmt($step['date']) }}@if (! empty($step['actor'])) &middot; {{ $step['actor'] }}@endif@if (! empty($step['detail'])) &middot; {{ $step['detail'] }}@endif
                        </div>
                        @if ($step['receipt'])
                            <div class="small text-success">
                                <i class="fas fa-check me-1"></i>File physically confirmed here on {{ $fmt($step['receipt']->confirmed_at) }}@if ($step['receipt']->confirmedBy) by {{ $step['receipt']->confirmedBy->name }}@endif
                            </div>
                        @elseif ($step['confirmable'] && $step['is_current'])
                            <div class="small text-warning"><i class="fas fa-hourglass-half me-1"></i>Physical receipt not yet confirmed.</div>
                        @endif
                    </div>
                    @if ($step['confirmable'] && ! $step['receipt'] && $step['is_current'] && $canConfirmReceipt)
                        <form method="POST" action="{{ route('crime.file-receipts.confirm', $case->id) }}">
                            @csrf
                            <input type="hidden" name="step_key" value="{{ $step['key'] }}">
                            <button class="btn btn-sm btn-outline-success">
                                <i class="fas fa-check me-1"></i>Confirm file received
                            </button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ol>
    </div>
</div>
