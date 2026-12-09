@forelse ($changes as $change)
    <div style="{{ $loop->first ? '' : 'margin-top:.75rem;padding-top:.75rem;border-top:1px solid rgba(128,128,128,.2);' }}">
        <div style="font-weight:600">{{ $change->what }}</div>
        <div class="text-sm text-gray-500 dark:text-gray-400">
            {{ \Carbon\Carbon::parse($change->at)->timezone('Pacific/Tarawa')->format('j M Y, g:i a') }} by {{ $change->by }}.{{ $change->approval ? ' Approved by: ' . $change->approval : '' }}
        </div>
    </div>
@empty
    <div class="text-sm text-gray-500 dark:text-gray-400">No changes yet.</div>
@endforelse
