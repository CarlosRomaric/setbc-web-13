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

        // Rapport quotidien des scellés créés à l'usage (carnets dont le lot
        // reste à créer) et des scellés inconnus non conformes.
        'scelles_auto_crees' => explode(',', env(
            'SETBC_MAIL_SCELLES_AUTO_CREES',
            'i.fleifel@panelys.com,g.mian@panelys.com,c.nguetta@panelys.com'
        )),

        // Équipe Push, prévenue quand un TPE a une horloge déréglée (plus de
        // 25 minutes d'écart avec le serveur). Une alerte par TPE et par jour :
        // voir API\PushController::alerterSiHeureDecalee().
        'tpe_heure_non_synchronisee' => explode(',', env(
            'SETBC_MAIL_TPE_HEURE_NON_SYNCHRONISEE',
            'i.fleifel@push-ci.com,s.ehui@push-ci.com,e.botcheme@push-ci.com,a.nadou@push-ci.com'
        )),

        // Prévenus quand un disque du serveur dépasse le seuil d'alerte
        // (commande « disque:surveiller », voir « surveillance_disque » plus bas).
        'disque_presque_plein' => explode(',', env(
            'SETBC_MAIL_DISQUE_PRESQUE_PLEIN',
            'c.nguetta@push-ci.com,agbozia@push-ci.com,a.nadou@push-ci.com,i.fleifel@push-ci.com'
        )),

    ],

    /*
    |--------------------------------------------------------------------------
    | Surveillance de l'espace disque
    |--------------------------------------------------------------------------
    |
    | Un disque plein arrête les sessions (déconnexions, erreurs 419), le cache
    | et donc les tâches planifiées (statuts des paiements producteurs), la
    | compilation des vues, les exports, les ZIP et les journaux. La commande
    | « disque:surveiller » (toutes les 30 minutes) prévient avant.
    |
    | Une alerte par jour tant que le disque reste au-dessus du seuil, et une
    | immédiate à chaque nouveau palier de 5 % (90, 95, 100).
    |
    */

    'surveillance_disque' => [
        // ⚠️ Pas de (float) ni de (int) ici : « 9O » deviendrait 9 et « abc » 0
        // sans que personne ne le voie. La valeur brute est vérifiée par la
        // commande, qui refuse tout ce qui n'est pas un nombre propre.
        'seuil' => env('SETBC_DISQUE_SEUIL_ALERTE', 90),
        'rappel_heures' => env('SETBC_DISQUE_RAPPEL_HEURES', 24),
        // Un seul mail par disque physique, même si plusieurs dossiers y sont.
        'chemins' => [base_path(), storage_path()],
    ],

    /*
    |--------------------------------------------------------------------------
    | Extractions Excel
    |--------------------------------------------------------------------------
    |
    | ⚠️ POURQUOI UN PLAFOND EN LIGNES, ET NON EN JOURS
    |
    | L'extraction des achats imposait une période de SEPT JOURS, non modifiable
    | (le champ « date de fin » était en lecture seule). C'était fastidieux, et
    | surtout c'était un mauvais garde-fou : borner en jours ne dit rien du VOLUME
    | réellement demandé.
    |
    | Une délégation de trois coopératives sur six mois, c'est quelques centaines
    | de lignes. Le Conseil sur trois mois à l'échelle nationale, c'est des dizaines
    | de milliers. La même limite en jours brime les uns et protège mal les autres.
    |
    | On compte donc les lignes AVANT de lancer l'extraction, et on refuse en
    | expliquant. L'utilisateur lit « votre sélection représente 120 000 achats »
    | et sait quoi faire — au lieu d'attendre un mail qui n'arrivera jamais.
    |
    */

    'exports' => [

        /*
        | Nombre maximum de lignes acceptées pour une extraction d'achats.
        |
        | Repère de calibrage, mesuré en local (MySQL, 3 sacs par achat) :
        |
        |       5 000 lignes -> 2,5 s      15 000 -> 10 s      30 000 -> 21 s
        |
        | soit environ 0,7 ms par ligne. À ce rythme, 100 000 lignes demandent
        | ~70 s ; le worker d'export dispose de 600 s (voir config/horizon.php,
        | superviseur « supervisor-exports »), ce qui laisse de la marge même si la
        | production — SQL Server, et un purchase_items autrement plus gros — se
        | révèle plusieurs fois plus lente.
        |
        | ⚠️ La mémoire n'entre PAS dans ce calcul : depuis l'écriture en flux
        | (StreamingXlsxWriter), elle est constante quel que soit le volume. Le seul
        | facteur limitant est désormais le TEMPS.
        |
        | Ajustable sans toucher au code, par le fichier .env.
        */
        'purchase_max_rows' => (int) env('SETBC_EXPORT_PURCHASE_MAX_ROWS', 100000),

    ],

    /*
    |--------------------------------------------------------------------------
    | Guides utilisateur (PDF)
    |--------------------------------------------------------------------------
    |
    | Les manuels ne sont PAS envoyés depuis le navigateur : ils sont déposés
    | directement dans un dossier du serveur, par SFTP ou au déploiement. Le
    | dossier EST la liste — y poser un fichier le publie, l'en retirer le
    | dépublie.
    |
    | POURQUOI. Ces documents pèsent plusieurs mégaoctets. Les faire passer par
    | le navigateur imposait de relever les plafonds d'envoi de PHP et du serveur
    | web sur chaque environnement — une intervention technique, à refaire à
    | chaque nouveau serveur, pour un contenu qui change deux fois par an.
    |
    | ⚠️ LE DOSSIER EST DANS LA RACINE WEB, DONC LES PDF SONT PUBLICS. Le
    | navigateur va droit au fichier sans passer par l'application : qui connaît
    | l'adresse le télécharge SANS ÊTRE CONNECTÉ. La permission MANUEL
    | UTILISATEUR CONSULTATION masque le LIEN, pas le DOCUMENT. Ce dossier
    | convient donc à de la documentation destinée à être largement diffusée ;
    | il ne convient PAS à un document réservé à certains rôles.
    |
    | Le chemin est RELATIF à public/ : on ne veut pas qu'une faute de frappe
    | dans un .env fasse lister un dossier système.
    |
    */

    'user_manuals' => [

        'directory' => env('SETBC_USER_MANUAL_DIRECTORY', 'guides'),

    ],

];
