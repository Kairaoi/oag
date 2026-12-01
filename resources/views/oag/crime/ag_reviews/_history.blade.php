{{-- Earlier rounds for the same case, newest first. --}}
@if ($priorSubmissions->isNotEmpty())
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-dark text-white">Previous Rounds</div>
        <div class="card-body">
            @foreach ($priorSubmissions as $prior)
                <div class="mb-3 pb-3 {{ !$loop->last ? 'border-bottom' : '' }}">
                    <p class="mb-1">
                        <strong>{{ \Carbon\Carbon::parse($prior->submitted_at)->format('d M Y') }}</strong>
                        &mdash; {{ $prior->recommendationLabel() }}
                        &mdash; <span class="badge bg-secondary">{{ $prior->stageLabel() }}</span>
                    </p>
                    @if ($prior->dpp_comments)
                        <p class="mb-1"><strong>DPP:</strong> {{ $prior->dpp_comments }}</p>
                    @endif
                    @if ($prior->ag_comments)
                        <p class="mb-0"><strong>AG:</strong> {{ $prior->ag_comments }}</p>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
@endif
