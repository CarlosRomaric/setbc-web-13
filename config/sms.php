<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Redirection de tous les SMS vers un numéro unique
    |--------------------------------------------------------------------------
    |
    | Renseignez un numéro pour que TOUS les SMS partent vers lui, quel que soit
    | le destinataire réel. C'est ce qu'on veut en qualité : on teste les
    | parcours sans jamais écrire à de vrais producteurs.
    |
    | Laissez vide en production : les SMS partent alors à leur vrai destinataire.
    |
    | Pourquoi ici plutôt qu'un « if (env('APP_ENV') == 'qa') » dans le code, comme
    | on le trouve ailleurs dans l'application (PurchaseController, Depotvente…) ?
    | Parce que env() ne fonctionne PAS quand la configuration est mise en cache :
    | Laravel saute le chargement du .env dès qu'un « config:cache » a été fait
    | (et « php artisan optimize » le fait). Dans ce cas env('APP_ENV') renvoie
    | null, le test échoue en silence, et la qualité se met à envoyer de vrais SMS
    | à de vrais producteurs. La règle Laravel est stricte : env() ne s'appelle QUE
    | dans les fichiers de config. config() les lit, et fonctionne toujours.
    |
    */

    'redirect_all_to' => env('SMS_REDIRECT_ALL_TO'),

    /*
    | Jeton Bearer de la passerelle SMS ICT4DEV (sms.lorbouor.org), utilisé par
    | Panelys\Sms\Sms (send, sendInJob, balance). Lu ici et non par env() dans la
    | classe, pour la même raison que ci-dessus (configuration mise en cache).
    */

    'ict4dev_token' => env('ICT4DEV_TOKEN'),

];
