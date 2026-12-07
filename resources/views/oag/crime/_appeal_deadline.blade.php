{{-- The last day to appeal. Expects $deadline (Carbon) and $lost (then it is the OAG that may appeal). --}}
@php
    $left = \App\Models\OAG\Crime\CourtCase::daysLeft($deadline);
    $when = $left === 0 ? 'today' : $left . ' ' . Str::plural('day', $left) . ' left';
@endphp
<div class="alert {{ $left < 0 ? 'alert-secondary' : ($left <= 7 ? 'alert-danger' : 'alert-warning') }} py-2 px-3 my-3">
    <i class="fas fa-hourglass-half me-1"></i>
    @if ($left < 0)
        The last day to appeal was <strong>{{ $deadline->format('j M Y') }}</strong>.
    @elseif ($lost)
        Last day for the OAG to appeal: <strong>{{ $deadline->format('j M Y') }}</strong> ({{ $when }}).
    @else
        The accused can appeal until <strong>{{ $deadline->format('j M Y') }}</strong> ({{ $when }}).
    @endif
</div>
