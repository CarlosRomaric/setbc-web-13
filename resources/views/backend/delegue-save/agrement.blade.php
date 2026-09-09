{{--
    L'état d'agrément de la coopérative auprès du Conseil.

    Toute la règle vit dans DelegueSave::etatAgrement(), qui délègue lui-même le
    critère à CccAgrementState — la seule définition de « agréé » du projet.
    Cette vue ne fait que l'habiller.

    Un seul ton est vert. Une coopérative « pas encore agréée » et une
    coopérative « inconnue de l'import » se ressemblent à l'écran mais
    n'appellent pas la même action : la première attend le Conseil, la seconde
    signale un import en panne ou une référence qui ne correspond à rien.
    Le détail, au survol, dit laquelle.
--}}
@php
    $etat = $row->etatAgrement();

    $couleurs = [
        'ok'      => 'bg-green-100 text-green-800 border-green-300',
        'attente' => 'bg-yellow-100 text-yellow-800 border-yellow-300',
        'neutre'  => 'bg-gray-100 text-gray-600 border-gray-300',
    ];

    $classe = $couleurs[$etat['ton']] ?? $couleurs['neutre'];
@endphp

<span class="inline-block px-2 py-1 text-xs font-semibold border rounded whitespace-nowrap cursor-help {{ $classe }}"
      title="{{ $etat['detail'] }}">
    {{ $etat['libelle'] }}
</span>
