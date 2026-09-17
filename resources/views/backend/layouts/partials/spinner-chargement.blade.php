{{--
    ============================================================================
     L'INDICATEUR D'ATTENTE DES CARTES DE STATISTIQUES
    ============================================================================

    Remplace les « Chargement en cours... » qui s'affichaient le temps que
    public/js/stats.js aille chercher les valeurs. Ce texte posait deux
    problèmes : dans les cartes étroites il passait sur deux ou trois lignes et
    débordait, et il faisait sauter la mise en page au moment où la vraie valeur
    le remplaçait, puisqu'il est bien plus large qu'un nombre. Un disque d'un
    cadratin ne bouge pas, quelle que soit la largeur de la carte.

    ----------------------------------------------------------------------------
     POURQUOI DANS LA MISE EN PAGE, ET NON DANS LE TABLEAU DE BORD
    ----------------------------------------------------------------------------

    ⚠️ stats.js N'EST PAS CHARGÉ QUE PAR LE TABLEAU DE BORD. Deux autres écrans
    l'utilisent : backend/agribusiness/show et backend/purchase/index. Le style
    posé dans le seul gabarit du tableau de bord aurait donc produit, sur ces
    deux pages, un indicateur SANS AUCUN STYLE — c'est-à-dire un espace vide, là
    où un texte s'affichait avant. Une régression invisible en revue de code, et
    qui ne se serait vue qu'en ouvrant ces écrans-là.

    ----------------------------------------------------------------------------
     POURQUOI DU CSS ÉCRIT À LA MAIN
    ----------------------------------------------------------------------------

    ⚠️ Tailwind est PURGÉ dans ce projet (voir tailwind.config.js) : seules les
    classes présentes dans les gabarits au moment de la compilation se retrouvent
    dans public/css/app.css. Une classe Tailwind inédite ajoutée ici resterait
    sans effet tant que « npm run prod » n'a pas été relancé — et le défaut ne se
    verrait ni en revue de code, ni dans les tests.

    « currentColor » : l'indicateur prend la couleur du texte qu'il remplace. Il
    reste donc lisible sur les cartes sombres comme sur les claires, sans qu'on
    ait à le décliner carte par carte.

    ----------------------------------------------------------------------------
     POURQUOI « @@keyframes » ET « @@media » AVEC DEUX ARROBASES
    ----------------------------------------------------------------------------

    Parce que Blade lit « @mot » comme une DIRECTIVE. Écrit avec une seule
    arrobase, « @keyframes » ressortait du compilateur avec une espace en trop
    (« @keyframes  spinner-chargement ») — inoffensif ici, mais c'est Blade qui
    décide, pas nous. « @@ » est la façon documentée d'écrire une arrobase
    littérale : la règle CSS sort alors intacte, caractère pour caractère.
--}}
<style>
    .spinner-chargement {
        display: inline-block;
        width: 1em;
        height: 1em;
        vertical-align: -0.125em;
        border: 2px solid currentColor;
        border-right-color: transparent;
        border-radius: 50%;
        animation: spinner-chargement .7s linear infinite;
    }

    @@keyframes spinner-chargement {
        to { transform: rotate(360deg); }
    }

    /* Une rotation permanente peut gêner, voire déclencher des malaises chez les
       personnes sensibles au mouvement. On ne la supprime pas — il faut bien
       montrer que ça travaille — on la ralentit fortement. */
    @@media (prefers-reduced-motion: reduce) {
        .spinner-chargement { animation-duration: 2.4s; }
    }
</style>
