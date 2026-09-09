{{--
    Le matricule de la coopérative qui a déposé la demande.

    La relation est préchargée par DelegueSaveTable — surtout pas lue ligne par
    ligne. Le nom vient en second, en petit : c'est le matricule qu'on recherche
    et qu'on recopie, le nom ne sert qu'à confirmer qu'on tient la bonne.
--}}
@php
    $cooperative = $row->agribusiness;
@endphp

@if ($cooperative)
    <div class="font-bold text-md">{{ $cooperative->reference }}</div>
    <div class="text-xs text-gray-500">{{ $cooperative->name }}</div>
@else
    <div class="text-md text-gray-400">—</div>
@endif
