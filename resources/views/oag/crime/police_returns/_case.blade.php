@php
    $names = fn ($people) => $people->map(fn ($p) => trim($p->first_name.' '.$p->last_name))->filter()->implode(', ');
@endphp
<div class="sec">
    <h2 class="sec-title">The case</h2>
    @foreach ([
        'Accused' => $names($case->accused),
        'Assigned lawyer' => $case->lawyer?->name,
        'Island' => $case->island?->island_name,
        'File received from Police' => $case->date_file_received ? \Carbon\Carbon::parse($case->date_file_received)->format('j M Y') : null,
    ] as $label => $value)
        <div class="pr-lbl">{{ $label }}</div>
        <div class="pr-val">{{ $value ?: 'Not recorded' }}</div>
    @endforeach
    <a href="{{ route('crime.criminalCase.show', $case->id) }}">View case</a>
</div>
