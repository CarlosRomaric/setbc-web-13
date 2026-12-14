<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Chargement depuis les achats (sans scan) — coopératives ouvertes
    |--------------------------------------------------------------------------
    |
    | Références (agribusinesses.reference) des coopératives qui peuvent
    | constituer un chargement depuis le web. Les autres sont refusées, même
    | avec la permission CHARGEMENT DEPUIS ACHATS. Après modification en
    | production : php artisan config:cache.
    |
    | Pilote en DR, novembre 2026 (« OPERATEURS POUR TEST SNT EN DR NOV 26 »).
    |
    */

    'depuis_achats_cooperatives' => [
        // ABENGOUROU
        'SC010005', // COOP CA YAWOUBE
        'SC010010', // COOP CA CAPRESSA
        'SC010150', // COOP CA BENKADI
        // ABIDJAN
        'SC020049', // CAYSI SCOOPS
        'SC020045', // SCOOPS CA ESPOIR
        'SC020281', // ECOOPAG COOP-CA
        // ABOISSO
        'SC030039', // COOPRAMA CA
        'SC030059', // KGS COOP-CA
        'SC030166', // SCOOPBA COOP-CA
        // AGBOVILLE
        'SC040318', // SCOOPS-COOBEPA
        'SC040242', // SCOOPS-3A
        'SC040067', // COOPROYA-COOP-CA
        // BONGOUANOU
        'SC050109', // SCOOPS-EK/M'BATTO
        'SC050087', // SCOOPS YA
        'SC050044', // COOP-CA CAEMBA
        // DALOA
        'SC060025', // COOPAAHS
        'SC060095', // COOPATHS
        'SC060241', // CABAG
        // DIVO
        'SC070109', // SCOOPAKAM
        'SC070261', // SOCAHI
        'SC070336', // COOPAGO COOP
        // DUEKOUE
        'SC081665', // COOP CA ECOOPAD
        'SC080019', // COOP CA COOPAWEB
        'SC081530', // COOP CA CAEO
        // GAGNOA
        'SC090729', // SOCAK COOP CA
        'A00320309', // HKF
        'SC090086', // SCANDI COOP-CA
        // MAN
        'SC100470', // SOCAMEA
        'A00811710', // SCCG
        'SC100059', // COOP-CA UDAN
        // SAN PEDRO
        'SC110368', // CAFUGO
        'SC111377', // SCACCS
        'A02790111', // SITAPA
        // SOUBRE
        'SC120104', // ECAM COOP-CA
        'SC120162', // COOP-CA ECAPR
        'SC120092', // ECAGNI COOP-CA
        // YAMOUSSOUKRO
        'SC130019', // ISCCB
        'SC130240', // ECAO
        'SC130151', // SOCAS CI
        // TEST (coopérative de test en production, référence « Exercitation invento »)
        'EXERCITATION INVENTO', // ALYSSA BRIDGES — en majuscules : coopOuverte() compare strtoupper(reference)
    ],

    /*
    |--------------------------------------------------------------------------
    | Vérification des sacs par le magasinier (POST purchase/store-verified)
    |--------------------------------------------------------------------------
    |
    | ⚠️ COUPÉE PAR DÉFAUT DEPUIS LE 12/12/2026. Le mobile renvoie le
    | chargement entier à chaque passage : 14 743 jobs (5,8 M de sacs)
    | s'étaient accumulés depuis le 29/11 sans que personne ne s'en aperçoive.
    | Coupée, l'API répond 200 comme avant mais ne met plus rien en file ;
    | verified_purchases n'est plus alimentée (stock « vérifié », Nova, filtre
    | facultatif du chargement). Rien n'en dépend pour charger un sac.
    | Pour rétablir : PURCHASE_VERIFICATION_ENABLED=true puis config:cache.
    |
    */

    'verification_achats_active' => env('PURCHASE_VERIFICATION_ENABLED', false),

];
