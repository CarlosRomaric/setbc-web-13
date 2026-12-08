<?php

/**
 * ============================================================================
 *  ÉTAT DU PAIEMENT PRODUCTEUR (reçu de Push)
 * ============================================================================
 *
 * Ce fichier ne contient PAS l'état. L'état vit en base, dans les tables
 * « producer_payout_status » et « producer_payout_operators », parce qu'il est
 * décidé par Panelys depuis le back-office Push et poussé jusqu'ici par
 * l'événement webhook `producer_payout.availability_changed`.
 *
 * Ne reste ici que ce qui relève de la technique.
 */
return [

    /*
    |--------------------------------------------------------------------------
    | Le code du service de paiement producteur chez Push
    |--------------------------------------------------------------------------
    |
    | S0088 = « Transfert Push vers MoMo (Producteur) ».
    |
    | ⚠️ Doit correspondre à la propriété `farmerpayout.momo-service-code` de
    | partner-api-gateway. Si les deux divergent, on affichera au délégué la
    | disponibilité d'un service pendant qu'un autre exécutera le versement.
    |
    */
    'service_code' => env('PRODUCER_PAYOUT_SERVICE_CODE', 'S0088'),

    /*
    |--------------------------------------------------------------------------
    | Durée de mise en cache de l'état, en secondes
    |--------------------------------------------------------------------------
    |
    | Le cache est vidé dès qu'un instantané est appliqué (voir les modèles) :
    | cette durée n'est qu'un filet de sécurité.
    |
    */
    'cache_seconds' => env('PRODUCER_PAYOUT_CACHE_SECONDS', 900),

    /*
    |--------------------------------------------------------------------------
    | Au-delà de quel âge l'état est-il relu chez Push, en secondes
    |--------------------------------------------------------------------------
    |
    | La livraison webhook de Push part en « fire-and-forget » : personne
    | n'attend d'accusé de réception, donc un message PEUT se perdre sans que ni
    | Push ni nous ne le sachions. Passé ce délai sans nouvelle, on va relire
    | l'état à la source plutôt que de servir une copie dont on ne sait plus si
    | elle est à jour.
    |
    */
    'stale_seconds' => env('PRODUCER_PAYOUT_STALE_SECONDS', 900),

    /*
    |--------------------------------------------------------------------------
    | Vérification de la signature des webhooks
    |--------------------------------------------------------------------------
    |
    | Push signe chaque webhook (en-têtes X-Webhook-Signature et
    | X-Webhook-Timestamp). Le secret est celui enregistré dans `t_webhook.secret`
    | côté Push.
    |
    | ⚠️ DÉPLOYER D'ABORD AVEC verify = false : le middleware journalise alors les
    | écarts sans rien rejeter. On ne bascule à true qu'après avoir constaté des
    | journaux propres — sinon un secret mal recopié coupe TOUS les événements
    | d'un coup, silencieusement.
    |
    | ⚠️ Le secret ne peut pas être changé via l'API de Push (le PATCH refuse tout
    | corps contenant « secret ») : une rotation impose une écriture directe en
    | base côté Push, ou la suppression puis la recréation du webhook.
    |
    */
    'webhook_secret' => env('PANELYS_PUSH_WEBHOOK_SECRET', ''),
    'webhook_verify' => env('PANELYS_PUSH_WEBHOOK_VERIFY', false),

    /*
    | Écart maximal toléré entre l'horodatage signé et l'heure locale, en
    | secondes. Protège contre le rejeu d'un message capté.
    */
    'webhook_tolerance' => env('PANELYS_PUSH_WEBHOOK_TOLERANCE', 300),

    /*
    |--------------------------------------------------------------------------
    | Relance du seul volet Mobile Money
    |--------------------------------------------------------------------------
    |
    | L'application et Nova appellent POST /api/partner/momo-payout/retry et
    | lisent le champ « retryable ». ⚠️ Ni l'un ni l'autre n'existent encore sur
    | partner-api-gateway (vérifié sur la version de production 58.11.1) : la
    | relance répondrait 404. Elle reste donc COUPÉE jusqu'à la livraison de
    | Panelys ; les opérations en échec sont suivies par la réconciliation.
    |
    */
    'retry_enabled' => env('PRODUCER_PAYOUT_RETRY_ENABLED', false),

];
