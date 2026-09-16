{{--
    ============================================================================
     BANDEAU : « VOUS CONSULTEZ LA CAMPAGNE PRÉCÉDENTE »
    ============================================================================

    Sans ce bandeau, le repli serait un mensonge par omission. La coopérative
    fermée faute d'agrément verrait des chiffres cohérents, datés, plausibles —
    et n'aurait aucune raison de soupçonner qu'ils ne sont pas ceux de la
    campagne en cours. Elle en tirerait des conclusions fausses, et appellerait
    le support pour un problème qui n'existe pas.

    Le bandeau dit donc trois choses, et rien d'autre : quelle campagne est
    affichée, pourquoi, et ce qui fera revenir la campagne en cours.

    Il ne s'affiche QUE dans la situation qu'il décrit : le prédicat est le MÊME
    que celui qui commande le repli (App\Support\CampagneVisible). Un bandeau
    qui pourrait apparaître sans que le repli ait lieu — ou l'inverse — serait
    pire que pas de bandeau du tout.

    ⚠️ DEUX PIÈGES DE BLADE, PAYÉS TOUS LES DEUX ICI.

    1. Ne JAMAIS écrire le nom d'une directive Blade dans un commentaire comme
       celui-ci. Le compilateur traite les directives AVANT de retirer les
       commentaires : il compilerait la directive citée, insérerait des balises
       PHP au milieu du commentaire, et la page entière tomberait en erreur 500.
       On écrit donc « la condition » et « le bloc PHP », jamais leur écriture.

    2. Ne pas coller une directive au mot qui la précède (« précédente » suivi
       immédiatement de la condition). Blade ne la reconnaît alors pas et la
       laisse telle quelle, mais compile sa fermeture : même résultat. Le
       libellé est donc assemblé plus bas, hors du texte.
--}}
@php
    $replier = \App\Support\CampagneVisible::replier();
    $campagnesAffichees = '';

    if ($replier) {
        $campagnesAffichees = \App\Models\Year::whereIn('id', \App\Support\CampagneVisible::idsPrecedentes())
            ->pluck('name')
            ->unique()
            ->implode(' · ');
    }

    $titre = $campagnesAffichees === ''
        ? 'Vous consultez la campagne précédente.'
        : 'Vous consultez la campagne précédente : ' . $campagnesAffichees . '.';
@endphp

@if($replier)
    <div class="p-4 mt-4 mb-2 border-l-4 border-yellow-500 rounded bg-yellow-50" role="status">
        <p class="font-bold text-yellow-800">{{ $titre }}</p>
        <p class="mt-1 text-sm text-yellow-800">
            Le Conseil du Café-Cacao n'a pas encore enregistré l'agrément de votre
            coopérative pour la campagne en cours. Vos données restent consultables
            et votre historique est intact ; en revanche l'application mobile est
            fermée, et aucun achat ne peut être enregistré sur le terrain.
        </p>
        <p class="mt-1 text-sm text-yellow-800">
            Dès que votre agrément sera enregistré, la campagne en cours réapparaîtra
            d'elle-même, sans démarche de votre part.
        </p>
    </div>
@endif
