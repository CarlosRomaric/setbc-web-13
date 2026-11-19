<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Reprise des agréments du Conseil (SICOPS / SYDORE)
    |--------------------------------------------------------------------------
    |
    | Une coopérative qui veut entrer dans SETBC remplit un formulaire public où
    | elle ressaisit ce qu'elle a DÉJÀ déposé au Conseil du Café-Cacao : nom,
    | sigle, délégation, adresse, identité du PCA et du gérant, registre de
    | commerce, DFE, pièces d'identité.
    |
    | La commande « ccc:import-agrements » supprime cette double saisie. Quand une
    | coopérative obtient son agrément de campagne (SYDORE), SETBC fabrique tout
    | seul la même demande que le formulaire aurait produite. La validation au
    | back-office, elle, ne change pas d'un iota : c'est toujours un humain qui
    | transforme une demande en coopérative.
    |
    | ⚠️ RAPPEL : n'appelez JAMAIS env() hors d'un fichier de config. En
    | production la config est mise en cache (« php artisan config:cache ») et,
    | à ce moment-là, tout env() en dehors d'ici renvoie null.
    |
    */

    /*
    | L'interrupteur général.
    |
    | À `false`, c'est une implémentation inerte du lecteur qui est injectée : la
    | commande s'exécute, ne lit rien, ne crée rien. C'est la valeur par défaut,
    | et c'est aussi le COUPE-CIRCUIT : en cas de problème en production, poser
    | CCC_IMPORT_ENABLED=false puis « php artisan config:cache » suffit à tout
    | arrêter au prochain passage — sans déploiement, sans modification de code.
    |
    | C'est également ce qui rend la suite de tests et le poste de développement
    | (MySQL, sans VPN) parfaitement silencieux : aucun test ne tentera jamais
    | d'ouvrir une connexion SQL Server.
    */
    'enabled' => (bool) env('CCC_IMPORT_ENABLED', false),

    /*
    | La connexion de base de données qui sait atteindre le serveur lié.
    |
    | Définie dans config/database.php. En production et en qualité, SETBC tourne
    | déjà sur le SQL Server qui héberge la définition du serveur lié : cette
    | connexion vise donc le MÊME serveur, mais avec ses propres identifiants et
    | son propre délai d'attente. La séparer permet de la couper, de la pointer
    | ailleurs, ou de lui donner un compte en lecture seule sans toucher aux
    | variables DB_* de l'application.
    */
    'connexion' => env('CCC_CONNEXION', 'sqlsrv_ccc'),

    /*
    | Le nom du serveur lié, tel que SQL Server le connaît.
    |
    | ⚠️ Il contient des points : il DOIT toujours être écrit entre crochets dans
    | une requête, sans quoi SQL Server le lit comme « serveur.base.schéma ».
    */
    'serveur_lie' => env('CCC_SERVEUR_LIE', 'DATA-VM-2.CAFECACAO.CI'),

    /*
    | La campagne à reprendre, au format du Conseil (ex. 2026 = campagne 2025-2026).
    |
    | POURQUOI UNE VALEUR EXPLICITE, ET NON UNE DÉDUCTION DEPUIS LA TABLE `years`.
    |
    | La tentation serait de lire la campagne en cours dans `years`. C'est un
    | piège : la colonne `years.year` est SALE — certaines lignes contiennent une
    | date complète (« 2025-04-02 ») là où d'autres contiennent une année. Quant
    | à `years.ccc_id`, il vaut « 25 » pour la campagne 2025-2026, alors que
    | SYDORE attend « 2026 » : ce ne sont pas les mêmes identifiants.
    |
    | Se tromper de campagne, ici, ce n'est pas afficher un mauvais libellé :
    | c'est importer le mauvais millier de coopératives. On préfère donc une
    | valeur qu'un humain pose sciemment à chaque ouverture de campagne, et une
    | commande qui REFUSE de tourner si elle n'est pas renseignée.
    */
    'campagne' => env('CCC_CAMPAGNE') ? (int) env('CCC_CAMPAGNE') : null,

    /*
    | Contrôler les numéros de téléphone auprès de Panelys avant de créer.
    |
    | checkCustomerExistsPush() regarde d'abord chez nous, puis interroge Push.
    | C'est exactement le contrôle que subit un humain au formulaire, et il évite
    | de créer un compte sur un numéro déjà attribué à quelqu'un d'autre.
    |
    | À `false` uniquement pour les tests : la suite ne doit jamais sortir sur le
    | réseau.
    */
    'verifier_push' => (bool) env('CCC_VERIFIER_PUSH', true),

    /*
    |--------------------------------------------------------------------------
    | Copie locale du référentiel (développement)
    |--------------------------------------------------------------------------
    |
    | Le référentiel du Conseil n'est joignable que par VPN, à travers un serveur
    | lié qui n'est pas rapide. On en garde donc une copie dans deux bases MySQL
    | locales (voir scripts/ccc-backup/), et ce pilote la lit à la place.
    |
    | POURQUOI CELA VAUT LA PEINE. Les doublures de tests renvoient des données
    | que NOUS avons écrites, donc propres. Elles ne contiennent ni matricule
    | avec un espace en fin de valeur, ni sigle de trente caractères, ni
    | téléphone à huit chiffres — c'est-à-dire exactement ce qui fait échouer le
    | traitement sur le terrain. La copie locale, elle, contient tout cela.
    |
    | ⚠️ C'est un INSTANTANÉ : rien ne le rafraîchit tout seul. À réserver à la
    | mise au point et à la mesure, jamais à une décision de production.
    */
    'copie_locale' => [

        /* À `true`, la copie locale remplace le serveur lié. Jamais en production. */
        'active' => (bool) env('CCC_COPIE_LOCALE', false),

        /* Connexion Laravel qui atteint les deux bases copiées. */
        'connexion' => env('CCC_COPIE_LOCALE_CONNEXION', 'mysql'),

        'sicops' => env('CCC_COPIE_LOCALE_SICOPS', 'sicops'),
        'sydore' => env('CCC_COPIE_LOCALE_SYDORE', 'sydore'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Garde-fous de l'import
    |--------------------------------------------------------------------------
    */
    'import' => [

        /*
        | Nombre maximum de demandes créées en un passage.
        |
        | Même une vague légitime doit être étalée : chaque demande atterrit dans
        | la file du back-office, part en email, et déclenche un appel chez
        | Panelys. Vingt par heure, c'est un rythme qu'une équipe absorbe ; trois
        | cents d'un coup, c'est une file que plus personne ne relit.
        */
        'limite_par_passage' => (int) env('CCC_IMPORT_LIMITE', 20),

        /*
        | Au-delà de ce nombre de candidats sur un seul passage, la commande
        | s'arrête AVANT de rien créer, journalise en critique et prévient
        | l'équipe.
        |
        | Un tel volume ne veut jamais dire « 300 coopératives ont été agréées
        | dans l'heure ». Il veut dire que quelque chose est cassé : table miroir
        | vidée, mauvaise campagne, amorçage oublié. Dans ces cas-là, ne rien
        | faire est de loin le meilleur comportement.
        */
        'seuil_alerte' => (int) env('CCC_IMPORT_SEUIL_ALERTE', 100),

        /*
        | Nombre d'échecs successifs après lequel on cesse de retenter un
        | agrément et on le signale à un humain.
        |
        | Sans ce plafond, une ligne définitivement cassée consommerait la limite
        | par passage à chaque exécution, indéfiniment, en empêchant les demandes
        | saines de passer.
        */
        'max_tentatives' => (int) env('CCC_IMPORT_MAX_TENTATIVES', 3),
    ],

    /*
    |--------------------------------------------------------------------------
    | Récupération des pièces justificatives
    |--------------------------------------------------------------------------
    |
    | SICOPS ne stocke PAS les documents : ses colonnes `chem_rc`, `chem_dfe`,
    | `chem_pi_rect`… ne contiennent que des CHEMINS vers des fichiers posés sur
    | un serveur du Conseil. Il faut donc aller les chercher.
    |
    | ⚠️ Tant que l'accès à ce partage n'est pas confirmé avec l'équipe
    | DATA-VM-2, le pilote reste vide : le récupérateur inerte renvoie toujours
    | « rien », et chaque candidat est ignoré avec le motif
    | « documents_indisponibles ». C'est voulu — mieux vaut une demande NON créée
    | qu'une demande sans registre de commerce, qui serait de toute façon
    | refusée au back-office.
    */
    'documents' => [

        /* '' (inerte) · 'sftp' (serveur du Conseil) · 'filesystem' (partage monté) */
        'driver' => env('CCC_DOCUMENTS_DRIVER', ''),

        /*
        | Le serveur SFTP du Conseil, sur lequel vivent les pièces justificatives.
        |
        | C'est la voie d'accès réelle : ni partage monté, ni service HTTP. Le
        | port n'est pas celui par défaut.
        |
        | `racine` est le dossier de départ une fois connecté ; les chemins tirés
        | de SICOPS y sont recollés après avoir été débarrassés de leur préfixe
        | Windows. À laisser vide si la session s'ouvre déjà au bon endroit.
        */
        'sftp' => [
            'hote' => env('CCC_SFTP_HOTE'),
            'port' => (int) env('CCC_SFTP_PORT', 22),
            'utilisateur' => env('CCC_SFTP_UTILISATEUR'),
            'motdepasse' => env('CCC_SFTP_MOTDEPASSE'),
            'racine' => env('CCC_SFTP_RACINE', ''),
        ],

        /* Racine locale du partage, pour le pilote « filesystem ». */
        'racine' => env('CCC_DOCUMENTS_RACINE'),

        /*
        | Préfixe à retirer des chemins stockés par le Conseil.
        |
        | Les chemins sont écrits du point de vue du serveur du Conseil (ex.
        | « D:\SICOPS\docs\... »). On retire ce préfixe puis on recolle le reste
        | sur `racine` pour obtenir un chemin valide chez nous.
        */
        'prefixe_distant' => env('CCC_DOCUMENTS_PREFIXE_DISTANT', ''),

        /* Base d'URL, pour le pilote « http ». */
        'base_url' => env('CCC_DOCUMENTS_BASE_URL'),
        'jeton' => env('CCC_DOCUMENTS_JETON'),

        /*
        | Taille maximale acceptée, en kilooctets.
        |
        | 2048 n'est pas un chiffre choisi ici : c'est EXACTEMENT la règle du
        | formulaire (« max:2048 » sur photo_dfe, photo_commercial_register et
        | toutes les pièces d'identité). Accepter plus gros par ce chemin
        | créerait des demandes qu'un humain n'aurait jamais pu déposer.
        */
        'taille_max_ko' => (int) env('CCC_DOCUMENTS_TAILLE_MAX_KO', 2048),
    ],

    /*
    |--------------------------------------------------------------------------
    | Adresses email fabriquées
    |--------------------------------------------------------------------------
    |
    | ⚠️ LE CONSEIL NE DÉTIENT AUCUN EMAIL POUR LE PCA. La table OPERATEURS a un
    | REPRESENTANT, une FONCTION et un CONTACT téléphonique — pas d'adresse. Or
    | le formulaire exige un `email_pca`, valide, unique, et différent de celui
    | du gérant.
    |
    | On en fabrique donc une, déterministe à partir du matricule : unique par
    | coopérative, stable d'un passage à l'autre, et forcément différente de
    | celle du gérant.
    |
    | ⚠️ CETTE ADRESSE NE REÇOIT RIEN. C'est acceptable parce que `email_pca`
    | n'est utilisé nulle part en aval : à la validation, ValidateCooperative
    | envoie les identifiants au téléphone du gérant et à SON email à lui. Il
    | reste que le back-office doit corriger cette adresse avant validation —
    | c'est précisément à cela que sert la colonne `origine`.
    |
    | Le domaine doit rester NON ROUTABLE : on ne veut pas qu'un email parte un
    | jour, par erreur, vers un domaine que quelqu'un d'autre pourrait acheter.
    */
    'emails' => [
        'domaine_fabrique' => env('CCC_EMAIL_DOMAINE', 'cooperatives.setbc.invalid'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Éligibilité
    |--------------------------------------------------------------------------
    */
    'eligibilite' => [

        /*
        | Le format de matricule accepté.
        |
        | C'est la MÊME expression que SignupStepOneRequest : ce que le
        | formulaire refuse à un humain, l'automate doit se le refuser aussi.
        |
        | Effet de bord heureux : le préfixe du code porte la nature de
        | l'opérateur. Les traiteurs et exportateurs ont des codes en « T… », qui
        | ne peuvent pas correspondre à « SC + 6 chiffres ». Le filtre des
        | coopératives est donc déjà contenu dans cette règle, sans avoir besoin
        | du référentiel TYPEOP_ID — que notre compte ne peut de toute façon pas
        | lire (voir docs/linked-servers/SICOPS.md § 8).
        */
        'regex_matricule' => env('CCC_REGEX_MATRICULE', '/^(SC\d{6}|A\d{8})$/'),

        /* Matricules à ne jamais reprendre automatiquement, séparés par des virgules. */
        'liste_noire' => array_filter(explode(',', (string) env('CCC_LISTE_NOIRE', ''))),
    ],

    /*
    |--------------------------------------------------------------------------
    | Alignement des statuts sur les agréments
    |--------------------------------------------------------------------------
    |
    | Ce qui suit ne concerne PAS l'import : c'est la commande
    | « cooperatives:aligner-sur-agrements », qui ferme chaque heure les
    | coopératives dont SYDORE ne connaît aucun agrément pour la campagne.
    */
    'alignement' => [

        /*
        | Les matricules que la commande ne fermera JAMAIS, quoi qu'en dise SYDORE.
        |
        | POURQUOI CETTE LISTE EXISTE. SYDORE n'est pas la seule autorité sur le
        | terrain. Une coopérative peut être légitimement ouverte par SETBC alors
        | que agrement_op ne porte encore rien pour elle : agrément accordé mais
        | pas encore saisi, agrément qui ne transite pas par ce canal (les
        | traitants « A… »), dérogation, ou simple retard du référentiel. Sans
        | cette liste, le passage suivant refermerait la coopérative vingt
        | minutes après qu'un agent l'a ouverte — et recommencerait toutes les
        | heures, sans que personne ne comprenne pourquoi.
        |
        | LA DÉCISION HUMAINE L'EMPORTE, ET SEULEMENT DANS CE SENS. Y figurer
        | empêche la FERMETURE ; cela n'ouvre rien tout seul. Une coopérative
        | listée mais fermée reste fermée jusqu'à ce qu'un humain l'ouvre ou que
        | son agrément arrive. La liste protège un statut, elle n'en accorde pas.
        |
        | ⚠️ C'est une liste de DÉROGATIONS, pas un fourre-tout : chaque ligne
        | soustrait une coopérative au contrôle du Conseil pour toute la
        | campagne. On écrit donc le motif et la date en commentaire, et on relit
        | la liste à chaque ouverture de campagne — une dérogation qu'on a
        | oublié de retirer est une coopérative qui achète sans agrément.
        |
        | Format : le matricule tel qu'il est en base (`agribusinesses.reference`),
        | la casse n'a pas d'importance. CCC_NE_JAMAIS_FERMER (séparé par des
        | virgules) s'y AJOUTE, pour parer au plus pressé sans déploiement.
        */
        'ne_jamais_fermer' => array_merge([
            'Exercitation invento',

            // 'SC012345', // motif — demandé par X — 2026-09-01

        ], array_filter(array_map('trim', explode(',', (string) env('CCC_NE_JAMAIS_FERMER', ''))))),
    ],

    /*
    |--------------------------------------------------------------------------
    | Accès au site des coopératives NON AGRÉÉES
    |--------------------------------------------------------------------------
    |
    | Une coopérative fermée faute d'agrément garde l'accès au SITE, en lecture
    | de la campagne précédente (voir App\Services\Cooperative\CooperativeNonAgreee).
    | L'application mobile, elle, lui reste fermée sans exception : une
    | coopérative sans agrément n'achète pas au bord du champ.
    |
    | ⚠️ MAIS PAS À N'IMPORTE QUI. Sans cette liste, la dérogation suivrait la
    | COOPÉRATIVE et profiterait à TOUS ses comptes — 6 670 en production, dont
    | 1 721 ADG et 2 058 magasiniers, alors que l'intention est de laisser les
    | seuls responsables consulter ce qu'ils viennent de vivre. On en compte
    | 2 867 : c'est le périmètre voulu.
    |
    | ⚠️ CETTE LISTE N'ACCORDE RIEN À ELLE SEULE. Elle ne fait qu'AUTORISER la
    | dérogation. Y figurer ne dispense d'aucune autre règle : un compte
    | désactivé (`users.is_active = 0`) reste refusé, et un rôle de terrain
    | reste refusé par ForbiddenRoleRule — y compris porté EN PLUS d'un rôle
    | listé ici, car hasRole() répond « oui » dès qu'un seul rôle correspond.
    |
    | ⚠️ ELLE NE CONCERNE QUE LES COOPÉRATIVES FERMÉES. Elle ne retire rien à
    | personne : le magasinier d'une coopérative AGRÉÉE garde exactement l'accès
    | au site qu'il a aujourd'hui. Pour le lui retirer partout, c'est
    | ForbiddenRoleRule qu'il faudrait modifier — un autre sujet, qui toucherait
    | les coopératives ouvertes.
    |
    | ⚠️ AUCUNE VARIABLE D'ENVIRONNEMENT NE VIENT S'Y AJOUTER, contrairement à
    | `ne_jamais_fermer`. C'est délibéré : élargir qui entre dans le
    | back-office est une décision qui se relit en revue et se déploie avec le
    | code, pas un dépannage qu'on pose dans un .env à trois heures du matin.
    |
    | Les noms doivent correspondre EXACTEMENT à `roles.name`.
    */
    'acces_non_agree' => [

        'roles_autorises' => [
            'ADMIN. COOPERATIVE',
            'ADMIN. COOPERATIVE SUPERVISEUR',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Valeurs par défaut des champs que le Conseil ne détient pas
    |--------------------------------------------------------------------------
    |
    | Le formulaire rend ces champs obligatoires, le Conseil ne les connaît pas.
    | On pose donc une valeur neutre, que le back-office corrigera s'il y a lieu.
    |
    | On aurait pu inventer des valeurs plausibles (« 5 sections », « 10
    | délégués »). C'eût été bien pire : une valeur inventée qui a l'air vraie ne
    | se corrige jamais, parce que personne ne la soupçonne. Un zéro, lui, se
    | remarque.
    */
    'defauts' => [
        'sections_number' => env('CCC_DEFAUT_SECTIONS', '0'),
        'delegue_number' => env('CCC_DEFAUT_DELEGUES', '0'),
        'banque' => env('CCC_DEFAUT_BANQUE', 'AUTRES'),
        'certification' => env('CCC_DEFAUT_CERTIFICATION', 'PAS DE CERTIFICATION CACAO'),
    ],

];
