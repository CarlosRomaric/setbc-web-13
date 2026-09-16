@extends('backend.layouts.app')

@section('section-title')
    <b class="text-uppercase">Liste des coopératives</b>
@endsection

@section('content')

    {{--
        ⚠️ LA DÉLÉGATION EST UN FILTRE PRÉSÉLECTIONNÉ, PLUS UN ÉTAT DE SESSION.

        Le titre ne la reprend donc plus : c'est le filtre « Délégation régionale »
        de l'écran qui l'affiche, et lui seul permet de la retirer. Un titre qui
        annonçait une restriction que rien ne permettait de lever, c'était le
        défaut d'avant.
    --}}
    @livewire('agribusiness.index', ['delegationPreselectionnee' => $delegationPreselectionnee])
@endsection
