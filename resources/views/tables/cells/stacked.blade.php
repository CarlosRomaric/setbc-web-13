{{-- Titre et sous-titre l'un sous l'autre, échappés. $icon : classe Font Awesome facultative. --}}
<div class="flex flex-col items-start">
    <span class="font-medium text-gray-800">@isset($icon)<i class="mr-1 text-gray-500 fa {{ $icon }}"></i>@endisset{{ $title }}</span>
    @if (filled($subtitle ?? null))
        <span class="text-xs text-gray-500 mt-0.5">{{ $subtitle }}</span>
    @endif
</div>
