@extends('layouts.app')

{{-- Cases taken to the Court of Appeal, those still awaiting judgment first. --}}
@php
    use App\Models\OAG\Crime\CourtOfAppeal;
    $user = auth()->user();
    $fmt = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('j M Y') : '—';
    $labels = ['waiting' => 'Awaiting judgment'] + CourtOfAppeal::OUTCOMES;
    $badges = ['waiting' => 'bg-warning text-dark', 'win' => 'bg-success', 'lose' => 'bg-danger', 'retrial' => 'bg-primary'];
    $stateOf = fn ($appeal) => $appeal->judgment_delivered_date ? ($appeal->court_outcome ?: 'decided') : 'waiting';
    $counts = $appeals->countBy($stateOf);
@endphp

@push('styles')
@include('oag.crime._list_styles')
@endpush

@section('content')
<div class="container my-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ url('/') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('crime.boards.index') }}">Crime Management</a></li>
            <li class="breadcrumb-item active" aria-current="page">Court of Appeal</li>
        </ol>
    </nav>

    <h1 class="h3 mb-1" style="color:#0a2463;">Court of Appeal</h1>
    <div class="text-muted mb-3">Cases taken to the Court of Appeal, and their results. Won and lost are from the OAG's side.</div>

    <div class="rv-filters mb-3">
        <button type="button" class="active" data-filter="">All<span class="count">{{ $appeals->count() }}</span></button>
        @foreach ($labels as $key => $label)
            <button type="button" data-filter="{{ $key }}">{{ $label }}<span class="count">{{ $counts->get($key, 0) }}</span></button>
        @endforeach
    </div>

    <div class="rv-card table-responsive">
        <table class="table rv-table mb-0">
            <thead>
                <tr>
                    <th>Case</th>
                    <th>Appeal no.</th>
                    <th>Who appealed</th>
                    <th>Filed</th>
                    <th>Judgment</th>
                    <th>Result</th>
                    <th>Principle established</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($appeals as $appeal)
                    @php($state = $stateOf($appeal))
                    <tr data-filter="{{ $state }}">
                        <td>
                            <a class="rv-name" href="{{ route('crime.courtOfAppeal.show', $appeal->id) }}">{{ $appeal->case->case_name ?? 'Unknown case' }}</a>
                            <div class="small text-muted">{{ $appeal->case?->case_file_number }}</div>
                        </td>
                        <td>{{ $appeal->appeal_case_number ?: '—' }}</td>
                        <td>{{ $appeal->partyLabel() ?? '—' }}</td>
                        <td class="text-nowrap" data-order="{{ $appeal->appeal_filing_date }}">{{ $fmt($appeal->appeal_filing_date) }}</td>
                        <td class="text-nowrap" data-order="{{ $appeal->judgment_delivered_date }}">{{ $fmt($appeal->judgment_delivered_date) }}</td>
                        <td><span class="badge {{ $badges[$state] ?? 'bg-secondary' }}">{{ $labels[$state] ?? 'Result not recorded' }}</span></td>
                        <td class="rv-why">{{ Str::limit($appeal->decision_principle_established, 120) ?: '—' }}</td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('crime.courtOfAppeal.show', $appeal->id) }}" class="btn btn-sm btn-outline-primary">View</a>
                            @if ($appeal->canBeEditedBy($user))
                                <a href="{{ route('crime.courtOfAppeal.edit', $appeal->id) }}" class="btn btn-sm btn-outline-secondary">Edit</a>
                            @endif
                            @if ($appeal->canBeDeletedBy($user))
                                <button type="button" class="btn btn-sm btn-light border text-danger delete-appeal" title="Delete" aria-label="Delete"
                                        data-url="{{ route('crime.courtOfAppeal.destroy', $appeal->id) }}"><i class="fas fa-trash"></i></button>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection

@push('scripts')
@include('oag.crime._list_script', ['title' => 'Court of Appeal', 'search' => 'Search appeals', 'empty' => 'No cases have gone to the Court of Appeal.'])
<script>
$('.rv-table').on('click', '.delete-appeal', function () {
    if (!confirm('Delete this Court of Appeal record?')) return;
    $.ajax({ url: this.dataset.url, method: 'POST', data: { _method: 'DELETE', _token: '{{ csrf_token() }}' } })
        .done(() => window.location.reload())
        .fail(() => alert('Could not delete this record.'));
});
</script>
@endpush
