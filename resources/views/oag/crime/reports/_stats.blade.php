{{-- $stats: [[label, value], ...] --}}
<div class="row g-3 mb-4">
    @foreach ($stats as [$label, $value])
        <div class="col-6 col-lg">
            <div class="rp-stat h-100">
                <div class="rp-stat-value">{{ is_int($value) ? number_format($value) : $value }}</div>
                <div class="rp-stat-label">{{ $label }}</div>
            </div>
        </div>
    @endforeach
</div>
