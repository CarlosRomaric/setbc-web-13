@php
    $speculationName = optional(optional($row->year)->speculation)->speculation_name;
    $speculationKey = strtolower($speculationName ?? '');
    $badgeColor = in_array($speculationKey, ['café', 'cafe']) ? 'rgb(6 56 68)' : '#678635';
@endphp
<div class="flex items-center justify-center gap-2">
    <span class="font-bold uppercase">
        {{ $row->purchaseItems->isEmpty() ? format_amount(app('redis')->exists($row->reference . ':quantity') ? app('redis')->get($row->reference . ':quantity') : 0) : format_amount($row->purchaseItems->sum('weight')) }}
    </span>
    @if ($speculationName)
        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold uppercase text-white" style="background-color: {{ $badgeColor }};">
            {{ $speculationName }}
        </span>
    @endif
</div>

