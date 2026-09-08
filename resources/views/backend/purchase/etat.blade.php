{{--
    ============================================================================
     COLONNE « ÉTAT » — L'ARGENT EST-IL ARRIVÉ CHEZ LE PRODUCTEUR ?
    ============================================================================

    Toute la règle vit dans Purchase::etatVersement() : cette vue ne fait que
    l'habiller. C'est volontaire — une règle métier écrite dans un template ne
    peut pas être testée, et finit recopiée dans le template suivant.

    Le ton renvoyé par le modèle vaut : ok | attente | alerte | echec | neutre.
    Un seul est vert, et c'est le même parti pris que le badge de Nova : tout ce
    qui n'est pas confirmé doit rester visuellement « en cours » ou « en échec »,
    jamais rassurant.

    Le libellé complet est porté par l'attribut « title » : au survol, l'agent lit
    ce qu'il doit faire sans quitter la liste.
--}}
@php
    $etat = $row->etatVersement();

    $couleurs = [
        'ok'      => 'bg-green-100 text-green-800 border-green-300',
        'attente' => 'bg-yellow-100 text-yellow-800 border-yellow-300',
        'alerte'  => 'bg-orange-100 text-orange-800 border-orange-300',
        'echec'   => 'bg-red-100 text-red-800 border-red-300',
        'neutre'  => 'bg-gray-100 text-gray-700 border-gray-300',
    ];

    $classe = $couleurs[$etat['ton']] ?? $couleurs['neutre'];
@endphp

<span class="inline-block px-2 py-1 text-xs font-semibold border rounded whitespace-nowrap {{ $classe }}"
      title="{{ $etat['detail'] }}">
    {{ $etat['libelle'] }}
</span>

<div class="mt-1 text-xs text-gray-500">
    {{ $row->isMobileMoney() ? 'Mobile Money' : 'Carte / espèces' }}
</div>
