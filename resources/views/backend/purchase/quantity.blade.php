@php
    $speculationName = optional(optional($row->year)->speculation)->speculation_name;
    $speculationKey = strtolower($speculationName ?? '');
    if ($speculationKey === 'cacao') {
        $badgeClass = 'bg-amber-100 text-amber-800';
    } elseif (in_array($speculationKey, ['café', 'cafe'])) {
        $badgeClass = 'bg-green-100 text-green-800';
    } else {
        $badgeClass = 'bg-gray-100 text-gray-700';
    }
@endphp
<div class="flex items-center justify-center gap-2">
    <span class="font-bold uppercase">
        {{ $row->purchaseItems->isEmpty() ? format_amount(app('redis')->exists($row->reference . ':quantity') ? app('redis')->get($row->reference . ':quantity') : 0) : format_amount($row->purchaseItems->sum('weight')) }}
    </span>
    @if ($speculationName)
        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold uppercase {{ $badgeClass }}">
            {{ $speculationName }}
        </span>
    @endif
</div>

