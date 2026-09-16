{{--
    ============================================================================
     CELLULE « DÉPARTEMENT / DÉLÉGATION » DE LA LISTE DES PRODUCTEURS
    ============================================================================

    Le département et la délégation DU PRODUCTEUR, lus directement sur la ligne
    (farmers.departement / farmers.delegation). Ces colonnes sont chargées
    explicitement par FarmerListService::requeteDeBase() : sans elles dans le SELECT, on
    lirait null ici sans qu'aucune erreur ne le signale.

    ⚠️ farmers.delegation contient le NOM de la délégation, pas une clé étrangère
    (cf. Farmer::delegationRegional(), qui pointe sur delegations.delegation_name).
    Il n'y a donc rien à joindre pour l'afficher.

    🐞 Cette cellule affichait « N/A » sur toutes les lignes : elle lisait la
    délégation de la COOPÉRATIVE ($row->agribusiness->delegation), alors que
    farmers.agribusiness_id n'est presque jamais renseigné (3 producteurs sur
    248 034 en base de développement). La coopérative sert désormais de repli,
    plus de source principale.

    Le repli passe par des relations PRÉCHARGÉES par baseQuery(). Ne pas y
    ajouter d'autre accès à une relation : cette vue est rendue une fois PAR
    LIGNE, chaque relation non préchargée y deviendrait une requête par ligne.
--}}
@php
    $departement = trim((string) ($row->departement ?? ''));

    // La délégation du producteur d'abord ; celle de sa coopérative en repli.
    $delegation = trim((string) ($row->delegation ?? ''));

    if ($delegation === '' && $row->agribusiness && $row->agribusiness->delegation) {
        $delegation = trim((string) $row->agribusiness->delegation->delegation_name);
    }

    // Département et délégation portent très souvent le même nom (« DIVO » /
    // « DIVO »). Le répéter n'apprend rien et alourdit la ligne : on ne montre la
    // seconde valeur que lorsqu'elle diffère réellement de la première.
    $afficherDelegation = $delegation !== '' && strcasecmp($delegation, $departement) !== 0;
@endphp

<div class="flex flex-row text-center">
    <div class="flex flex-col px-2">
        @if ($departement !== '')
            <div class="text-sm font-bold">{{ $departement }}</div>
        @elseif (! $afficherDelegation)
            {{-- Ni département ni délégation : on le dit, plutôt que d'afficher une case vide. --}}
            <div class="text-sm font-bold">N/A</div>
        @endif

        @if ($afficherDelegation)
            <div class="text-xs text-gray-500" title="Délégation">{{ $delegation }}</div>
        @endif
    </div>
</div>
