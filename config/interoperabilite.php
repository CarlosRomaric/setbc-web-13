<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Achat interopérabilité (Mobile Money) — coopératives ouvertes
    |--------------------------------------------------------------------------
    |
    | Références (agribusinesses.reference) des coopératives dont les délégués
    | peuvent payer un producteur en Mobile Money (purchase/store avec
    | gateway « MOBILE MONEY », et POST farmer-payouts). Les autres sont
    | refusées (400, error_code INTEROP_COOP_FERMEE). Même principe que
    | config/chargement.php pour le chargement sans scan. Voir
    | App\Support\InteroperabiliteAccess.
    |
    | ⚠️ ABSENTE DE LA LISTE = PAS DE MOBILE MONEY, dès le déploiement
    | (décision du tech lead). Liste vide = aucune coopérative autorisée.
    |
    | Liste de départ : les coopératives du pilote chargement sans scan
    | (config/chargement.php, « OPERATEURS POUR TEST SNT EN DR NOV 26 »),
    | recopiées. ⚠️ Les deux listes sont INDÉPENDANTES : retirer une
    | coopérative de l'une ne la retire pas de l'autre.
    |
    | Les références sont comparées sans tenir compte des majuscules ni des
    | espaces autour (les deux côtés sont normalisés).
    |
    | Jamais bloqués, même pour une coopérative absente de la liste : l'achat
    | direct, les relances (payment-retry, farmer-payouts/{id}/retry) et la
    | confirmation de numéro par code SMS. Un compte sans coopérative (PARTNER,
    | PANELYS) n'est pas concerné.
    |
    | Après modification en QA ou en production : php artisan config:cache.
    |
    */

    'cooperatives_ouvertes' => [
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
        'SC124538', // ⚠️ introuvable dans agribusinesses au 2026-11-30 : vérifier la référence
        // YAMOUSSOUKRO
        'SC130019', // ISCCB
        'SC130240', // ECAO
        'SC130151', // SOCAS CI
        // TEST (coopérative de test en production, référence « Exercitation invento »)
        'EXERCITATION INVENTO', // ALYSSA BRIDGES
        // TEST QA (coopérative de test sur l'environnement de QA)
        'SC019999', // ALYSSA BRIDGES (QA)
    ],

];
