{{--
    Le matricule de la coopérative qui a déposé la demande, et rien d'autre.

    La relation est préchargée par DelegueSaveTable — surtout pas lue ligne par
    ligne.
--}}
@php
    $cooperative = $row->agribusiness;
@endphp

<div class="font-bold text-md">
    {{ $cooperative ? $cooperative->reference : '—' }}
</div>
