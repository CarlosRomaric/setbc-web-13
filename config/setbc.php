<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Destinataires des notifications internes
    |--------------------------------------------------------------------------
    |
    | Ces adresses étaient écrites EN DUR dans le code des contrôleurs, à trois
    | endroits différents. Poser ici trois problèmes :
    |
    |   1. Faire entrer ou sortir un collègue de la liste imposait de modifier du
    |      code, donc de repasser par une relecture et une mise en production.
    |   2. Les listes avaient déjà divergé entre elles (l'une comptait 2 adresses,
    |      l'autre 4) sans que ce soit un choix délibéré.
    |   3. En test, ces adresses réelles se retrouvaient dans le code exécuté.
    |
    | On peut désormais les surcharger par variable d'environnement (fichier .env),
    | sans toucher au code : c'est le rôle de la fonction env() ci-dessous. Le
    | second argument est la valeur utilisée quand la variable n'est pas définie.
    |
    | ⚠️ RAPPEL IMPORTANT : n'appelez JAMAIS env() ailleurs que dans un fichier de
    | config. En production, la config est mise en cache (« php artisan
    | config:cache ») et, à ce moment-là, tous les env() en dehors d'ici renvoient
    | null. Partout dans le code, on lit donc config('setbc....'), jamais env().
    |
    */

    'notifications' => [

        // Prévenus quand une coopérative dépose une demande d'inscription.
        'cooperative_signup' => explode(',', env(
            'SETBC_MAIL_COOPERATIVE_SIGNUP',
            'a.nadou@panelys.com,e.botcheme@panelys.com,i.fleifel@panelys.com,c.nguetta@panelys.com'
        )),

        // Prévenus quand une demande d'inscription est rejetée (pièces non conformes).
        // La coopérative concernée est ajoutée à cette liste au moment de l'envoi.
        'cooperative_reject' => explode(',', env(
            'SETBC_MAIL_COOPERATIVE_REJECT',
            'e.botcheme@panelys.com,i.fleifel@panelys.com'
        )),

    ],

];
