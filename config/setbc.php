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
    | Où atterrissent les documents déposés depuis l'écran « Guide utilisateur ».
    |
    | ⚠️ PAR DÉFAUT « local », ET CE N'EST PAS UN DÉTAIL. Le disque « public »
    | expose ses fichiers par simple URL, SANS aucune vérification : n'importe qui
    | connaissant l'adresse téléchargerait le PDF, permission ou pas. Tout le
    | travail des permissions MANUEL UTILISATEUR serait contourné par un lien
    | copié-collé. Sur « local », rien n'est joignable directement : le seul chemin
    | vers le fichier passe par la route de téléchargement, qui vérifie le droit.
    |
    | Pour passer sur s3 : SETBC_USER_MANUAL_DISK=s3 dans le .env, sans
    | redéploiement. Les documents DÉJÀ déposés continuent d'être servis depuis
    | leur disque d'origine — chaque ligne s'en souvient (colonne « disk »).
    |
    */

    'user_manuals' => [

        'disk' => env('SETBC_USER_MANUAL_DISK', 'local'),

        /*
        | Taille maximale d'un PDF, en kilo-octets (5 Mo par défaut).
        |
        | 5 Mo est un choix MÉTIER, pas une contrainte technique : un manuel
        | illustré dépasse facilement 2 Mo, mais au-delà de 5 le téléchargement
        | devient pénible pour un utilisateur en brousse, sur une connexion
        | mobile — et c'est précisément le public de ces guides.
        |
        | ⚠️ CE RÉGLAGE DIT CE QU'ON VOUDRAIT ACCEPTER, PAS CE QUI PASSE. Deux
        | autres plafonds se superposent, et c'est le PLUS BAS qui décide :
        |
        |   - Livewire, pour ses fichiers temporaires : 12 Mo par défaut
        |     (config/livewire.php, temporary_file_upload) ;
        |   - PHP lui-même : upload_max_filesize et post_max_size, dans le
        |     php.ini du SERVEUR — souvent 2 Mo sur une installation par défaut.
        |
        | Le second n'est pas de notre ressort et change d'un environnement à
        | l'autre. Relever la valeur ci-dessous ne sert donc à RIEN tant que le
        | php.ini reste plus bas : le fichier est rejeté avant même d'arriver à
        | l'application. C'est arrivé, avec un PDF de plus de 2 Mo, et le
        | formulaire répondait « Choisissez le fichier PDF à déposer ».
        |
        | App\Support\UploadLimit calcule la limite RÉELLE à l'exécution, et
        | c'est elle que l'écran annonce.
        */
        'max_size_kb' => (int) env('SETBC_USER_MANUAL_MAX_SIZE_KB', 5120),

    ],

];
