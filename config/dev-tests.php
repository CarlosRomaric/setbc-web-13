<?php

/*
|--------------------------------------------------------------------------
| CATALOGUE DES TESTS — page « Lanceur de tests » de l'espace développeur
|--------------------------------------------------------------------------
|
| Ce fichier est la SOURCE DE VÉRITÉ de la page /developer/tests. Chaque test
| écrit dans tests/ doit y être inscrit, avec une explication en français de ce
| qu'il protège concrètement.
|
| ⚠️ RÔLE DE SÉCURITÉ, EN PLUS DE LA DOCUMENTATION :
| la page web ne lance JAMAIS un filtre PHPUnit fourni par le navigateur. Elle
| n'accepte qu'une CLÉ présente dans ce catalogue, et va y chercher elle-même le
| filtre correspondant. C'est ce qu'on appelle une « liste blanche » : sans elle,
| n'importe qui pourrait faire exécuter la commande de son choix au serveur.
|
| POUR AJOUTER UN TEST : ajoutez une entrée dans le bon groupe, avec une clé unique.
| Deux façons de désigner ce qu'il faut exécuter — l'une OU l'autre :
|
|   'filter' => 'LoginTest'          => lance « php artisan test --filter LoginTest »
|   'path'   => 'tests/Feature/Stats'=> lance « php artisan test tests/Feature/Stats »
|
| Le « filter » est une expression régulière appliquée au NOM DES CLASSES de test.
| Il ne sait donc pas viser un dossier entier : pour ça, utilisez « path ».
|
*/

return [

    /*
    |--------------------------------------------------------------------------
    | Exécutable PHP utilisé pour lancer les tests
    |--------------------------------------------------------------------------
    |
    | Laissez vide : la page détecte php.exe toute seule dans la quasi-totalité
    | des cas.
    |
    | À quoi ça sert alors ? Quand ce code tourne dans une page web, il est exécuté
    | par php-cgi.exe (ou php-fpm) — la version « serveur » de PHP, qui NE SAIT PAS
    | lancer un script. Il faut donc retrouver php.exe, la version « ligne de
    | commande ». La détection automatique va la chercher dans le même dossier.
    |
    | Si votre installation range php.exe ailleurs (deux versions de PHP côte à
    | côte, par exemple), renseignez son chemin complet dans le .env :
    |
    |     DEV_TESTS_PHP_BINARY="C:\tools\php83\php.exe"
    |
    | Symptôme d'un mauvais exécutable : la page annonce « 0 test exécuté ».
    |
    */

    'php_binary' => env('DEV_TESTS_PHP_BINARY'),

    'groups' => [

        // ====================================================================
        'auth' => [
            'label' => 'Connexion & mots de passe',
            'icon' => 'fa-lock',
            'summary' => "Le chantier T6 : décomposition de LoginController (1021 lignes, 4 métiers mélangés) "
                . "vers des services testables. Ces tests ont été écrits AVANT le refactor pour figer le "
                . "comportement existant, puis ont servi de filet pendant tout le déménagement.",
            'tests' => [

                'login' => [
                    'name' => 'Connexion à l\'espace d\'administration',
                    'file' => 'tests/Feature/Auth/LoginTest.php',
                    'filter' => 'LoginTest',
                    'type' => 'feature',
                    'count' => 14,
                    'what' => "Les 6 chemins possibles d'une tentative de connexion : succès, première "
                        . "activation, coopérative désactivée, compte désactivé, rôle interdit, mauvais "
                        . "identifiants. Plus le compteur de tentatives et le blocage au bout de 5 échecs.",
                    'why' => "C'est la porte d'entrée de toute l'application. Une régression ici, et plus "
                        . "personne ne se connecte — ou pire, quelqu'un entre alors qu'il ne devrait pas.",
                    'guards' => [
                        "Le compteur d'échecs est propre à CHAQUE compte (bug corrigé : il était commun à toute une adresse IP, donc épuiser son propre quota bloquait ses collègues).",
                        "Un délégué / pisteur / partenaire est bien renvoyé au formulaire avec son message (bug corrigé : il était redirigé vers le tableau de bord, sans explication).",
                        "Le champ de connexion accepte indifféremment téléphone, e-mail ou nom d'utilisateur.",
                    ],
                ],

                'password' => [
                    'name' => 'Mots de passe (changement, oubli, réinitialisation)',
                    'file' => 'tests/Feature/Auth/PasswordTest.php',
                    'filter' => 'PasswordTest',
                    'type' => 'feature',
                    'count' => 13,
                    'what' => "Les 3 parcours : changer son mot de passe en étant connecté, demander un lien "
                        . "de réinitialisation par e-mail, et utiliser ce lien pour en choisir un nouveau.",
                    'why' => "Filet posé avant de sortir ces méthodes de LoginController vers PasswordController. "
                        . "Ils vérifient aussi qu'un jeton expiré (plus de 24 h) ou déjà utilisé ne fonctionne pas.",
                    'guards' => [
                        "Un jeton de réinitialisation ne peut PAS resservir une deuxième fois.",
                        "Un jeton de plus de 24 h est refusé.",
                        "« Mot de passe oublié » répond EXACTEMENT la même chose que l'adresse existe ou non (protection contre l'énumération de comptes).",
                    ],
                ],

                'forgot-password-flow' => [
                    'name' => 'Mot de passe oublié — web et code SMS mobile',
                    'file' => 'tests/Feature/Auth/ForgotPasswordFlowTest.php',
                    'filter' => 'ForgotPasswordFlowTest',
                    'type' => 'feature',
                    'count' => 35,
                    'what' => "Le lien reçu par e-mail (ouverture, rejeu, nouvelle demande, limite de débit) et la réinitialisation "
                        . "par code SMS de l'API mobile, qui n'avait aucun test.",
                    'why' => "Recette du 09/11/2026. Ces tests sont verts : s'ils passent au rouge, c'est une régression.",
                    'guards' => [
                        "Une nouvelle demande rend l'ancien lien inutilisable.",
                        "Un lien ou un code SMS ne sert qu'une seule fois.",
                        "Le code SMS d'un utilisateur ne permet pas de changer le mot de passe d'un autre.",
                        "⚠️ Force brute : 5 codes faux détruisent le code, sur verify comme sur reset, et les demandes de code sont plafonnées à 5 par numéro.",
                        "Le blocage d'un numéro ne touche pas les autres agents derrière la même IP.",
                        "L'empreinte du mot de passe ne voyage pas dans la file Redis visible depuis Horizon.",
                        "password/forgot et phone-code/{phone} répondent pareil pour un compte connu ou inconnu, blocage compris.",
                    ],
                ],

                'forgot-password-sessions' => [
                    'name' => 'Mot de passe oublié — coupure des accès',
                    'file' => 'tests/Feature/Auth/ForgotPasswordSessionsTest.php',
                    'filter' => 'ForgotPasswordSessionsTest',
                    'type' => 'feature',
                    'count' => 10,
                    'what' => "Après une réinitialisation, les sessions web, les jetons de l'API et le cookie "
                        . "« se souvenir de moi » ne donnent plus accès au compte.",
                    'why' => "Un voleur de mot de passe gardait sa session et ses jetons, même après la réinitialisation.",
                    'guards' => [
                        "Les trois chemins de réinitialisation révoquent tous les jetons du compte, et seulement les siens.",
                        "Un code SMS faux ne déconnecte personne.",
                        "Une session ouverte avant le changement renvoie à la connexion du back-office.",
                        "Changer son mot de passe en étant connecté ne déconnecte pas de la session en cours.",
                    ],
                ],

                'password-enforcement' => [
                    'name' => 'Où la politique de mot de passe s\'applique — et où pas',
                    'file' => 'tests/Feature/Auth/PasswordPolicyEnforcementTest.php',
                    'filter' => 'PasswordPolicyEnforcementTest',
                    'type' => 'feature',
                    'count' => 9,
                    'what' => "L'application offre SEPT façons de fixer un mot de passe. Ce test vérifie que "
                        . "les CINQ chemins WEB refusent tous le même mot de passe faible en interrogeant la "
                        . "même classe (PasswordPolicy), et que les DEUX endpoints de l'API MOBILE restent "
                        . "volontairement permissifs (min:4).",
                    'why' => "Chaque chemin avait sa propre règle : strict / 8 caractères quelconques / "
                        . "4 caractères / AUCUNE vérification. Verrouiller un seul chemin ne protégeait rien "
                        . "— il suffisait de passer par « Mon profil », qui acceptait « a ».",
                    'guards' => [
                        "Une règle de sécurité appliquée sur certains chemins seulement n'est pas une demi-sécurité : c'est une illusion de sécurité.",
                        "⚠️ L'API mobile est une EXCEPTION ASSUMÉE, pas un oubli : durcir le serveur sans durcir l'application mobile bloquerait les agents sur le terrain. Un test verrouille cette décision — il devient rouge si on y touche.",
                        "L'écran « Accès » lisait sa longueur minimale dans un champ CACHÉ du formulaire (char=8) : la règle de sécurité était dictée par le navigateur. Un test la repousse maintenant à 0, comme le ferait un attaquant.",
                        "Un jeton n'est PAS consommé quand le mot de passe est refusé : l'utilisateur peut réessayer sans redemander un lien.",
                    ],
                ],

                'password-policy' => [
                    'name' => 'PasswordPolicy — la règle unique de solidité',
                    'file' => 'tests/Unit/Auth/PasswordPolicyTest.php',
                    'filter' => 'PasswordPolicyTest',
                    'type' => 'unit',
                    'count' => 12,
                    'what' => "Majuscule + minuscule + chiffre + 8 caractères minimum. Une seule classe décide, "
                        . "et les 4 chemins l'appellent.",
                    'why' => "Test unitaire pur : une douzaine de cas limites couverts en quelques "
                        . "millisecondes, là où les mêmes vérifications passées par un formulaire web "
                        . "prendraient plusieurs secondes.",
                    'guards' => [
                        "La frontière EXACTE est testée : 7 caractères refusés, 8 acceptés. C'est là que se logent les erreurs de type « < » écrit à la place de « <= ».",
                    ],
                ],

                'dashboard-stats-cache' => [
                    'name' => 'Tableau de bord — stats.js ne doit pas rester en cache',
                    'file' => 'tests/Feature/Dashboard/StatsScriptCacheBustingTest.php',
                    'filter' => 'StatsScriptCacheBustingTest',
                    'type' => 'feature',
                    'count' => 1,
                    'what' => "public/js/stats.js est servi avec une version qui change quand le "
                        . "fichier change (?v=<date de modification>).",
                    'why' => "Sans version, un navigateur garde sa copie et n'exécute pas les appels "
                        . "ajoutés depuis : les cartes concernées restent indéfiniment sur "
                        . "« Chargement en cours... ». C'est arrivé sur « Total chargé du jour » "
                        . "et « du mois ».",
                    'guards' => [
                        "Panne très difficile à diagnostiquer : le serveur n'est JAMAIS appelé, ses journaux sont donc vides, la page ne montre aucune erreur, et le problème disparaît chez qui vide son cache.",
                        "⚠️ Le reste du site utilise « ?asset_version= », qui ne protège de RIEN : cette valeur est la chaîne vide, car « ASSET_VERSION= » figure dans le .env et un défaut ne s'applique que si la clé est ABSENTE.",
                        "L'assertion exige des chiffres après « ?v= » : un paramètre présent mais vide serait constant, donc aussi inutile que pas de paramètre.",
                    ],
                ],

                'signup-echec-brouillon-etape-1' => [
                    'name' => "Inscription — pas de passage à l'étape 2 sans brouillon",
                    'file' => 'tests/Feature/Auth/EchecBrouillonEtapeUnTest.php',
                    'filter' => 'EchecBrouillonEtapeUnTest',
                    'type' => 'feature',
                    'count' => 3,
                    'what' => "Un brouillon qui n'a pas pu être rangé produit un HTTP 500 avec un message "
                        . "exploitable, et le chemin normal reste accepté.",
                    'why' => "Le contrôleur répondait 200 avec « oops ». Le gestionnaire « success » ne lit "
                        . "pas le message : il partait vers l'étape 2, qui ne trouvait aucun brouillon et "
                        . "renvoyait aussitôt à l'étape 1. Aller-retour muet, saisie perdue, aucune "
                        . "explication.",
                    'guards' => [
                        "Arrive quand Redis est indisponible : rare, mais c'est le moment où un message clair compte le plus.",
                        "Le double de dépôt n'échoue pas bruyamment : il accepte save() et répond false à exists(), exactement comme une façade tolérante devant un Redis injoignable.",
                        "Le troisième test empêche de faire passer les deux autres en répondant 500 à tout le monde.",
                    ],
                ],

                'signup-echec-signale' => [
                    'name' => 'Inscription — un enregistrement qui échoue doit le dire',
                    'file' => 'tests/Feature/Auth/EchecEnregistrementSignaleTest.php',
                    'filter' => 'EchecEnregistrementSignaleTest',
                    'type' => 'feature',
                    'count' => 4,
                    'what' => "Un échec d'écriture renvoie un HTTP 500 avec un message exploitable, "
                        . "et le brouillon de l'étape 1 survit pour que l'utilisateur puisse réessayer.",
                    'why' => "Le contrôleur répondait 200 avec « oops ! une erreur s'est produite ». "
                        . "jQuery traite tout 2xx comme une réussite : la page annonçait « La demande "
                        . "a bien été enregistrée » et redirigeait vers le site du Conseil alors que "
                        . "RIEN n'avait été écrit.",
                    'guards' => [
                        "⚠️ QueryException hérite de PDOException, qui hérite de RuntimeException : N'IMPORTE QUELLE erreur de base de données tombait dans ce piège. Un test fixe cette chaîne d'héritage.",
                        "D'autant plus sérieux que QA et PROD sont sous SQL Server : les erreurs qui ne se produisent QUE là-bas étaient justement celles que ce chemin faisait disparaître en silence.",
                        "L'exception est désormais journalisée : elle était avalée sans laisser la moindre trace à analyser.",
                        "Le test du brouillon est la contrepartie du message « vous pouvez réessayer » : l'inviter à recommencer après avoir effacé sa saisie serait une seconde tromperie.",
                    ],
                ],

                'signup-champs-etape-2' => [
                    'name' => 'Inscription — la 2e partie affiche tous ses champs',
                    'file' => 'tests/Feature/Auth/ChampsFormulaireEtapeDeuxTest.php',
                    'filter' => 'ChampsFormulaireEtapeDeuxTest',
                    'type' => 'feature',
                    'count' => 2,
                    'what' => "Tout champ exigé par SignupStepTwoRequest existe bien dans la page, et la "
                        . "section « Point focal » ne revient pas a l'écran sans ses règles.",
                    'why' => "Écrit lors du retrait de 410 lignes de code mort de la vue. Emporter au "
                        . "passage un champ vivant ne produirait AUCUNE erreur : la page s'afficherait, "
                        . "le formulaire partirait, et le serveur refuserait une donnée que l'écran ne "
                        . "demande plus.",
                    'guards' => [
                        "La liste des champs n'est pas recopiée : elle est LUE dans les règles de validation. Une nouvelle regle obligatoire sans champ correspondant rend le test rouge tout seul.",
                        "Les deux listes comparées viennent de deux endroits différents (les règles / le rendu reel) : c'est ce qui donne sa valeur à la comparaison.",
                        "Ne dit rien de l'apparence : un champ peut être présent et illisible.",
                    ],
                ],

                'dashboard-indicateur-chargement' => [
                    'name' => "Tableau de bord — l'indicateur d'attente des cartes",
                    'file' => 'tests/Feature/Dashboard/IndicateurChargementTest.php',
                    'filter' => 'IndicateurChargementTest',
                    'type' => 'feature',
                    'count' => 4,
                    'what' => "Les cartes affichent un disque qui tourne au lieu de « Chargement en "
                        . "cours... », le style accompagne la page, et stats.js pose l'indicateur "
                        . "au lieu de réécrire du texte.",
                    'why' => "Le texte était bien plus large qu'un nombre : il débordait des cartes "
                        . "étroites et faisait sauter la mise en page à l'instant où la valeur le "
                        . "remplaçait.",
                    'guards' => [
                        "⚠️ Tailwind est PURGÉ : un indicateur sans style n'est pas dégradé, c'est un ESPACE VIDE. Le style est donc écrit à la main, et un test vérifie qu'il accompagne bien la page.",
                        "Le style est servi depuis la MISE EN PAGE : stats.js est aussi chargé par agribusiness/show et purchase/index, qui auraient eu des trous.",
                        "stats.js réécrivait l'attente avant CHAQUE appel, à 26 endroits : changer le gabarit seul n'aurait rien donné à l'écran tout en paraissant complet dans le code.",
                        "Le texte reste pour les lecteurs d'écran (sr-only) : un disque qui tourne ne dit rien à qui ne voit pas l'écran.",
                    ],
                ],

                'dashboard-bornes-chargement' => [
                    'name' => 'Tableau de bord — bornes de date de « Total chargé du jour / du mois »',
                    'file' => 'tests/Feature/Dashboard/BornesChargementSqlServerTest.php',
                    'filter' => 'BornesChargementSqlServerTest',
                    'type' => 'feature',
                    'count' => 3,
                    'what' => "Les bornes de date envoyées au moteur partent au format ISO 8601 "
                        . "(« 2026-09-17T00:00:00 »), et désignent bien le même instant qu'avant.",
                    'why' => "Écrites avec une espace, elles faisaient échouer la requête en recette : "
                        . "SQLSTATE[22007], « valeur hors limites ». SQL Server convertit le texte en "
                        . "datetime selon la LANGUE DE LA SESSION ; nos serveurs sont en français, donc "
                        . "en jour-mois-année, et lisaient « 2026 » comme un numéro de jour.",
                    'guards' => [
                        "⚠️ Le défaut est INVISIBLE en local : MySQL accepte les deux écritures. C'est pour cela qu'il était parti en recette sans être arrêté.",
                        "On teste donc la CAUSE (la forme de la borne, observée via DB::listen) et non le symptôme : un test sur la valeur retournée serait vert dans les deux cas.",
                        "Un second test compte les mêmes lignes avec les deux écritures : la correction doit rendre la requête calculable, pas changer les chiffres.",
                    ],
                ],

                'dashboard-montants-règles' => [
                    'name' => 'Tableau de bord — la carte « Montants »',
                    'file' => 'tests/Feature/Dashboard/MontantsReglesCarteTest.php',
                    'filter' => 'MontantsReglesCarteTest',
                    'type' => 'feature',
                    'count' => 7,
                    'what' => "Espèces, Push et dépôt-vente tiennent dans une seule carte, disposée comme "
                        . "la carte « Coopératives ». Les six emplacements que remplit "
                        . "public/js/stats.js sont toujours là.",
                    'why' => "Ces montants ne sont PAS rendus par le serveur : le gabarit pose des "
                        . "emplacements vides et le JavaScript les remplit par AJAX. Renommer une "
                        . "classe en réorganisant la carte laisserait le montant bloqué sur "
                        . "« Chargement... », sans erreur PHP, sans erreur JS, sans rien dans les "
                        . "journaux.",
                    'guards' => [
                        "L'assertion exige que le nom de classe soit SUIVI d'un guillemet ou d'une espace. Une simple recherche de sous-chaîne se laissait berner : « ...-cash-v2 » la contenait toujours, et le test restait vert. Vérifié en cassant la vue exprès.",
                        "⚠️ Ce test ne voit PAS la mise en page : il protège le contrat avec le JavaScript, pas l'apparence. L'aspect visuel se vérifie à l'écran.",
                        "Les mêmes noms de classes servent à un second bloc du même fichier, destiné à un autre profil : le JavaScript les remplit par sélecteur de classe, donc les deux à la fois.",
                    ],
                ],

                'asterisque-verso' => [
                    'name' => 'Inscription coopérative — l’astérisque du verso de la pièce',
                    'file' => 'tests/Feature/Auth/AsterisqueVersoPieceTest.php',
                    'filter' => 'AsterisqueVersoPieceTest',
                    'type' => 'feature',
                    'count' => 6,
                    'what' => "À l'ouverture de la partie 2, le verso de la pièce du PCA et du "
                        . "gérant porte son astérisque — et la règle serveur le justifie.",
                    'why' => "L'astérisque était écrit avec « display:none » et n'apparaissait qu'au "
                        . "premier changement du menu « Type de pièce ». Ce menu étant vide à "
                        . "l'ouverture, et une valeur vide n'étant pas « passeport », le serveur "
                        . "exigeait le verso pendant que l'écran le présentait comme facultatif.",
                    'guards' => [
                        "Même défaut que la sous-préfecture, mais dans l'autre sens : là un astérisque sans règle derrière, ici une règle sans astérisque devant. Les deux font mentir l'écran, et ne se voient qu'au moment de valider.",
                        "Quatre cas relient l'astérisque à la règle : rendre le verso facultatif par défaut rend le test rouge et rappelle qu'il faut alors retirer l'astérisque.",
                        "⚠️ Le basculement au choix d'un passeport est fait en JavaScript : aucun test PHP ne l'exécute, il se vérifie à l'écran.",
                    ],
                ],

                'inscription-ouverte' => [
                    'name' => 'Inscription coopérative — le formulaire est ouvert',
                    'file' => 'tests/Feature/Auth/InscriptionOuverteTest.php',
                    'filter' => 'InscriptionOuverteTest',
                    'type' => 'feature',
                    'count' => 5,
                    'what' => "Les quatre points d'entrée du formulaire public répondent : les deux "
                        . "pages s'affichent, et les deux soumissions sont VALIDÉES (422) au lieu "
                        . "d'être refusées (403). La page d'indisponibilité reste servie.",
                    'why' => "Le formulaire a été fermé puis rouvert. Les tests de la fermeture, eux, "
                        . "étaient restés : ils échouaient en permanence en annonçant une fermeture "
                        . "qui n'existait plus. Un test rouge en continu n'apprend qu'une chose à "
                        . "l'équipe : ignorer le rouge.",
                    'guards' => [
                        "Ce formulaire crée des comptes SANS authentification préalable : ouvert ou fermé n'est pas un détail, et la décision a déjà changé deux fois. Ces tests disent dans quel état il est aujourd'hui.",
                        "Les QUATRE points d'entrée sont couverts, pas seulement les deux pages : fermer les GET en laissant les POST ouverts ne ferme rien — il suffit de rejouer la requête AJAX.",
                        "⚠️ Le jour où le formulaire sera refermé, c'est ce fichier qu'il faudra remplacer par son miroir, et non le laisser échouer.",
                    ],
                ],

                'inscription-recette' => [
                    'name' => 'Inscription coopérative — recette des saisies limites',
                    'file' => 'tests/Feature/Auth/InscriptionRecetteTest.php',
                    'filter' => 'InscriptionRecetteTest',
                    'type' => 'feature',
                    // 13 depuis la fusion de quality_assurance : on y a gardé la version
                    // du contrôle des noms écrite côté develop2 (App\Rules\NomPersonne)
                    // et ses tests, à la place des six tests de la branche de test.
                    'count' => 13,
                    'what' => "Le parcours complet étape 1 + étape 2 jusqu'en base, puis les saisies "
                        . "qu'un utilisateur réel peut faire : matricule mal formé, effectif non "
                        . "numérique, sigle avec tiret, téléphone avec lettres, nom trop long, "
                        . "nom ou prénom avec des chiffres (PCA et gérant, accents et N' acceptés), "
                        . "Panelys en panne, retour à l'étape 1 pour corriger, reprise du "
                        . "brouillon d'une autre coopérative.",
                    'why' => "Recette de la réouverture du formulaire. Les autres tests disent que le "
                        . "formulaire marche ; ceux-ci cherchent ce qui casse. Chaque test décrit le "
                        . "comportement ATTENDU : un rouge ici est une anomalie, pas un test faux.",
                    'guards' => [
                        "Le contrôle JavaScript masque plusieurs de ces défauts à l'écran : un test vert dans le navigateur ne prouve pas que le serveur refuse. Ici, on appelle le serveur directement.",
                        "Panelys en panne : on repart d'un client HTTP neuf (Http::swap) — un second Http::fake() s'ajoute au premier au lieu de le remplacer, et le test passerait pour une mauvaise raison.",
                        "⚠️ Le dernier test DÉCRIT la reprise libre d'un brouillon par son matricule. Il devra être réécrit le jour où cette reprise sera protégée.",
                    ],
                ],

                'pages-publiques-assets-locaux' => [
                    'name' => 'Pages publiques — aucune dépendance à jsdelivr',
                    'file' => 'tests/Feature/Auth/AssetsLocauxPagesPubliquesTest.php',
                    'filter' => 'AssetsLocauxPagesPubliquesTest',
                    'type' => 'feature',
                    'count' => 3,
                    'what' => "Les SIX vues accessibles sans authentification — connexion, mot de "
                        . "passe oublié, changement de mot de passe, inscription indisponible, et les "
                        . "deux étapes du formulaire d'inscription — ne chargent plus rien depuis "
                        . "cdn.jsdelivr.net ; chaque chemin asset() qu'elles référencent existe bien "
                        . "sous public/ ; et chacune référence encore les bibliothèques dont ELLE a "
                        . "besoin (Bootstrap partout, Select2 et SweetAlert2 en plus sur l'inscription).",
                    'why' => "🐞 Le 21/09/2026, /inscription s'affichait en HTML brut sur le réseau de "
                        . "l'entreprise. Le serveur n'y était pour rien : le réseau coupe la connexion "
                        . "TLS vers cdn.jsdelivr.net (net::ERR_CONNECTION_CLOSED), et cinq fichiers "
                        . "manquaient — dont Bootstrap, sans lequel il ne reste AUCUNE mise en page. "
                        . "Les fichiers sont désormais servis depuis public/assets/vendor/.",
                    'guards' => [
                        "🔴 /login AVAIT EXACTEMENT LE MÊME DÉFAUT — même fichier Bootstrap, même "
                            . "domaine bloqué. C'est ce qui a fait élargir ce test : le périmètre utile "
                            . "n'est pas le formulaire d'inscription mais TOUTES les pages qu'on atteint "
                            . "sans être connecté. Une page de connexion cassée ferme l'application à "
                            . "tout le monde.",
                        "🔴 /inscription EST UNE PAGE PUBLIQUE, remplie par des coopératives depuis des "
                            . "connexions quelconques. Ouvrir jsdelivr sur le réseau interne n'aurait "
                            . "rien changé pour elles : c'est ce qui a fait préférer le rapatriement à "
                            . "une demande à la DSI.",
                        "⚠️ LA RÉGRESSION EST INVISIBLE POUR CELUI QUI L'INTRODUIT. Recopier une balise "
                            . "script depuis la documentation d'une bibliothèque est le geste le plus "
                            . "naturel du monde, et sur le poste d'un développeur — souvent hors du "
                            . "réseau filtré — la page s'affichera parfaitement. Le défaut ne "
                            . "ressortirait qu'en QA, ou chez une coopérative.",
                        "⚠️ UN CHEMIN ERRONÉ NE LÈVE AUCUNE ERREUR : le navigateur reçoit un 404 et la "
                            . "page est aussi cassée qu'avant, sans rien côté serveur. D'où le deuxième "
                            . "test, qui vérifie l'existence de chaque fichier référencé.",
                        "⚠️ reCAPTCHA N'EST PAS DANS LA LISTE DES HÔTES INTERDITS, et c'est délibéré : "
                            . "on ne peut pas l'héberger. Si le filtrage s'étend un jour à Google, le "
                            . "formulaire cessera d'être soumettable et aucun correctif de code n'y "
                            . "changera rien. cdnjs et code.jquery.com non plus : ils passent "
                            . "aujourd'hui, et 31 et 25 vues en dépendent encore.",
                        "⚠️ sign-up.blade.php RESTE SUR jsdelivr, volontairement : ses deux routes "
                            . "sont commentées et la vue appelle route('backend.auth.sign-up'), un nom "
                            . "qui n'existe plus — elle lèverait une exception si on l'affichait. C'est "
                            . "l'ancêtre des vues en deux étapes, à supprimer plutôt qu'à maintenir.",
                        "⚠️ CE TEST NE REND PAS LA PAGE, il lit le source des vues. La rendre exigerait "
                            . "une session, des campagnes ouvertes et un formulaire ouvert — trois "
                            . "conditions sans rapport avec ce qu'on vérifie.",
                    ],
                ],

                'gabarit-admin-assets-locaux' => [
                    'name' => "Gabarit de l'administration — Select2 et SweetAlert servis en local",
                    'file' => 'tests/Feature/Layout/AssetsLocauxGabaritAdministrationTest.php',
                    'filter' => 'AssetsLocauxGabaritAdministrationTest',
                    'type' => 'feature',
                    'count' => 4,
                    'what' => "Le gabarit de toutes les pages connectées (backend/layouts/app.blade.php) ne "
                        . "charge plus rien depuis cdn.jsdelivr.net ; il référence Select2 et SweetAlert2 "
                        . "sous public/assets/vendor/ ; chaque fichier référencé existe ; et la copie de "
                        . "SweetAlert définit bien l'objet Swal.",
                    'why' => "Le 29/10/2026 en QA : « on ouvre le modal de rechargement d'un délégué, on "
                        . "lance le rechargement, rien ne se passe ». Le code n'avait pas bougé : le réseau "
                        . "de l'entreprise coupe jsdelivr, donc SweetAlert ne se chargeait pas. Or "
                        . "RechargerDelegue::save() ne recharge rien, il demande seulement la popup de "
                        . "confirmation, et denied() — le vrai rechargement — n'est appelé que quand cette "
                        . "popup renvoie « Confirmer ». Sans popup, rien ne part.",
                    'guards' => [
                        "TOUTES LES ALERTES LIVEWIRE DE L'ADMINISTRATION ÉTAIENT TOUCHÉES, pas seulement "
                            . "le rechargement : livewire-alert appelle Swal.fire() sans vérifier que Swal "
                            . "existe. L'erreur reste dans la console, l'utilisateur ne voit aucune réaction.",
                        "PIÈGE DE DIAGNOSTIC : un curl vers jsdelivr répond 200 depuis le même poste "
                            . "alors que le navigateur est coupé (net::ERR_CONNECTION_CLOSED). Seule la "
                            . "console du navigateur fait foi.",
                        "Supprimer la balise SweetAlert passerait le test « pas de jsdelivr » et "
                            . "laisserait les popups aussi muettes qu'avant : d'où le test qui exige la "
                            . "référence locale.",
                        "cdnjs, code.jquery.com et unpkg.com (IMask, sans version figée) restent "
                            . "chargés depuis l'extérieur : ils passent aujourd'hui, leur rapatriement est "
                            . "un chantier à part.",
                    ],
                ],

                'signup' => [
                    'name' => 'Inscription coopérative — accès à l\'étape 2',
                    'file' => 'tests/Feature/Auth/SignupStepTwoAccessTest.php',
                    'filter' => 'SignupStepTwoAccessTest',
                    'type' => 'feature',
                    'count' => 5,
                    'what' => "Le garde qui empêche une coopérative déjà inscrite (ou déjà en attente de "
                        . "validation) de remplir à nouveau le formulaire.",
                    'why' => "Ce garde était INOPÉRANT : le formulaire envoyait la clé Redis « formCoop:CI-1234 » "
                        . "en guise de matricule, donc la recherche en base ne pouvait jamais correspondre. "
                        . "Une coopérative déjà inscrite passait quand même.",
                    'guards' => [
                        "Ces tests tournent SANS serveur Redis : le brouillon est injecté en mémoire. C'est tout l'intérêt d'être passé par une interface (SignupDraftRepository).",
                    ],
                ],

                'signup-step-1' => [
                    'name' => 'Inscription coopérative — champs obligatoires de l’étape 1',
                    'file' => 'tests/Feature/Auth/SignupStepOneValidationTest.php',
                    'filter' => 'SignupStepOneValidationTest',
                    'type' => 'feature',
                    'count' => 5,
                    'what' => "La sous-préfecture du siège est réellement exigée avant de passer "
                        . "à l’étape 2 : absente, vide ou trop longue, la requête est refusée "
                        . "et aucun brouillon n’est créé.",
                    'why' => "Le libellé portait un astérisque rouge, mais SignupStepOneRequest n’avait "
                        . "AUCUNE règle pour ce champ : on passait à l’étape suivante en le laissant "
                        . "vide. À l’écran, tout disait le contraire.",
                    'guards' => [
                        "Un astérisque dans une vue n’est PAS une validation : seule la règle serveur l’est. Le test passe par HTTP, comme le ferait quelqu’un qui contourne le formulaire.",
                        "Le test du cas nominal est là pour prouver que la nouvelle règle ne bloque pas une saisie légitime.",
                        "La sous-préfecture saisie est désormais écrite en base (colonne agribusiness_signs.sub_prefecture). Elle transitait auparavant par le brouillon puis disparaissait, faute de colonne de la bonne nature.",
                    ],
                ],

                'signup-pca-gerant' => [
                    'name' => 'Inscription coopérative — « PCA et Gérant à la fois »',
                    'file' => 'tests/Feature/Auth/SignupSameAsPcaTest.php',
                    'filter' => 'SignupSameAsPcaTest',
                    'type' => 'feature',
                    'count' => 7,
                    'what' => "Quand le président est aussi le gérant, sa pièce d'identité déjà "
                        . "téléversée est réutilisée au lieu d'être redemandée, et ses "
                        . "informations sont reportées jusqu'à l'enregistrement.",
                    'why' => "La case ne recopiait que le nom et les prénoms, à l'écran seulement. La "
                        . "même personne devait téléverser deux fois la même carte d'identité.",
                    'guards' => [
                        "Un fichier ne se recopie PAS en JavaScript : aucun navigateur n'autorise un script à remplir un <input file>. La reprise se fait donc côté serveur — c'est ce que ces tests vérifient.",
                        "Trois tests sur six sont des garde-fous : sans la case, la pièce du gérant reste obligatoire. L'assouplissement ne doit jamais déborder sur le cas général.",
                        "Le selfie du gérant reste exigé même case cochée : le PCA n'en fournit aucun, il n'y a rien à reprendre.",
                        "⚠️ L'e-mail n'est volontairement PAS reporté : celui du gérant est l'e-mail de la COOPÉRATIVE, et la validation exige qu'il diffère de celui du PCA.",
                        "Un 7e test couvre un sujet voisin : la sous-préfecture du siège, saisie à l'étape 1, arrive désormais jusqu'à la demande. Il vit ici parce que c'est le seul harnais qui joue un envoi complet de l'étape 2.",
                    ],
                ],

                'reject' => [
                    'name' => 'Rejet d\'une demande d\'inscription',
                    'file' => 'tests/Feature/Auth/RejectCooperativeTest.php',
                    'filter' => 'RejectCooperativeTest',
                    'type' => 'feature',
                    'count' => 3,
                    'what' => "L'action de rejet supprime une demande et envoie un e-mail. Ces tests vérifient "
                        . "qu'elle n'est plus accessible en GET, et qu'elle exige un rôle d'administration.",
                    'why' => "Elle était en GET (donc sans protection CSRF) et ouverte à TOUT utilisateur "
                        . "connecté : une simple balise <img src=\"...\"> glissée dans une page suffisait à "
                        . "faire supprimer une coopérative par un administrateur, à son insu.",
                    'guards' => [
                        "La route répond 405 (méthode non autorisée) si on tente un GET.",
                        "Un utilisateur sans rôle d'administration reçoit un 403.",
                    ],
                ],

                'login-guard' => [
                    'name' => 'LoginGuard — le « videur » de la connexion',
                    'file' => 'tests/Unit/Auth/LoginGuardTest.php',
                    'filter' => 'LoginGuardTest',
                    'type' => 'unit',
                    'count' => 3,
                    'what' => "Le garde parcourt une liste de règles et s'arrête au PREMIER refus rencontré.",
                    'why' => "Test unitaire PUR : aucune base de données, aucune requête HTTP. On lui injecte "
                        . "de fausses règles (« refuse toujours », « accepte toujours ») et on observe. "
                        . "Il s'exécute en quelques millisecondes.",
                    'guards' => [
                        "Ajouter un nouveau motif de refus = 1 classe + 1 ligne dans AppServiceProvider. Ni le garde ni le contrôleur ne bougent.",
                    ],
                ],

                'credentials' => [
                    'name' => 'CredentialResolver — téléphone / e-mail / nom d\'utilisateur',
                    'file' => 'tests/Unit/Auth/CredentialResolverTest.php',
                    'filter' => 'CredentialResolverTest',
                    'type' => 'unit',
                    'count' => 4,
                    'what' => "Le formulaire n'a qu'un seul champ « login ». Cette classe devine si l'utilisateur "
                        . "y a mis un numéro, une adresse e-mail ou un nom d'utilisateur.",
                    'why' => "Test unitaire pur également. La classe ne dépend d'aucune requête HTTP : on lui "
                        . "passe deux chaînes, on regarde le tableau qu'elle produit.",
                    'guards' => [
                        "Une adresse malformée (« jean@@exemple ») retombe bien sur « nom d'utilisateur », et n'est pas prise pour un e-mail.",
                    ],
                ],
            ],
        ],

        // ====================================================================
        'stats' => [
            'label' => 'Statistiques (chantier T5)',
            'icon' => 'fa-chart-column',
            'summary' => "La god-class StatsController (2 614 lignes) a été décomposée en 25 tranches vers "
                . "StatsService. Chaque tranche a eu son test de caractérisation, vert AVANT et APRÈS "
                . "l'extraction. C'est ce qui a permis de bouger 2 000 lignes sans rien casser.",
            'tests' => [
                'stats-all' => [
                    'name' => 'Toutes les statistiques (25 fichiers)',
                    'file' => 'tests/Feature/Stats/',
                    // Un dossier entier : on passe par « path », car --filter ne sait
                    // viser que des noms de CLASSES, pas un répertoire.
                    'path' => 'tests/Feature/Stats',
                    'type' => 'feature',
                    'count' => 71,
                    'what' => "Comptages d'achats, poids (jour / mois / campagne / tonnes), sacs, cash payé, "
                        . "paiements en attente et échoués, dépôt-vente, cartes délégués, taux d'achat "
                        . "attendu, producteurs impactés, coopératives actives, stock et chargements.",
                    'why' => "Ces calculs alimentent le tableau de bord. Une erreur ici se voit directement "
                        . "dans les chiffres présentés à la direction.",
                    'guards' => [
                        "Un vrai bug trouvé au passage : pour une coopérative, le nombre d'achats d'une campagne PASSÉE comptait en réalité la campagne EN COURS.",
                        "Second bug corrigé : « Stock chargé » et le terme soustrait du « Stock réel » additionnaient les chargements de TOUS les statuts. Seuls les « Terminé » comptent — un chargement « Démarré », « En attente » ou « En pause » n'est pas parti, sa marchandise est encore au magasin. Le stock chargé était surévalué, le stock réel sous-évalué.",
                        "La card « Nombre de sacs » des profils coopérative (admin coop, superviseur, ADG) cumulait tous les exercices au lieu de la seule campagne en cours. Le chemin ADG, rendu côté serveur, en dupliquait le calcul et affichait en plus 0 sac dès que « TOUT » était sélectionné : il comparait speculation_id à la chaîne littérale 'tout'. Il délègue désormais au service, une seule implémentation pour les deux cards. Le périmètre campagne a aussi été aligné pour un CONSEIL ou une DELEGATION consultant la fiche d'une coopérative.",
                        "La card « Stock réel » cumulait tout l'historique : à l'ouverture d'une campagne elle continuait d'afficher les chiffres des exercices précédents au lieu de repartir de zéro. Ses deux termes portent désormais sur la campagne en cours, comme les autres cards de stock.",
                        "Troisième bug corrigé : la card « Total acheté du mois » affichait 0 en permanence aux profils nationaux CONSEIL et AUTRES. Ils tombaient dans une branche qui exécute sa requête sans jamais en affecter le résultat ; ils ont désormais le périmètre global, comme ADMIN.",
                        "Valide aussi que la fonction SQL ROW_NUMBER() se comporte comme attendu.",
                    ],
                ],
                'dashboard-poids-jour-mois-performance' => [
                    'name' => 'Poids du jour et du mois : une seule requête, des bornes indexables',
                    // Deux fichiers : le filtre lance les deux classes.
                    'file' => 'tests/Feature/Stats/PurchaseWeightDayStatsTest.php + PurchaseWeightMonthStatsTest.php',
                    'filter' => 'PurchaseWeightDayStatsTest|PurchaseWeightMonthStatsTest',
                    'type' => 'feature',
                    'count' => 13,
                    'what' => "Les cards « Poids du jour » et « Total acheté du mois » rendent les mêmes "
                        . "chiffres qu'avant pour chaque profil (admin, délégation, coopérative, CONSEIL, "
                        . "AUTRES), avec un nombre de requêtes qui ne dépend plus du nombre d'achats.",
                    'why' => "⚠️ LENTEUR DU TABLEAU DE BORD. « Poids du jour » chargeait en mémoire tous "
                        . "les achats du jour puis lançait une requête PAR ACHAT pour lire ses sacs : des "
                        . "milliers de requêtes un jour de pleine campagne, à chaque ouverture de la page. "
                        . "« Total acheté du mois » filtrait avec YEAR()/MONTH() sur created_at, ce qui "
                        . "empêche la base d'utiliser l'index et l'oblige à lire tous les achats de la "
                        . "campagne.",
                    'guards' => [
                        "Garde-fou de performance : le test compare 1 achat et 15 achats, pour CHAQUE "
                            . "branche (admin, DELEGATION, coopérative) — le nombre de requêtes doit être "
                            . "IDENTIQUE. Réintroduire une boucle PHP dans n'importe laquelle le fait casser.",
                        "🐞 CONSEIL et AUTRES (profils nationaux, sans coopérative) faisaient planter la "
                            . "carte « Poids du jour » : erreur 500, la carte lisait l'identifiant d'une "
                            . "coopérative qu'ils n'ont pas. Ils lisent désormais le total national, via "
                            . "limiterAuPerimetre() — le même cloisonnement que les cartes financières.",
                        "Pour un profil national, la requête du jour ne joint PAS la table users : "
                            . "aucun filtre ne s'y applique, la jointure ne serait qu'un coût sur le plus "
                            . "gros agrégat du tableau de bord.",
                        "Les deux cards passent par le même cloisonnement que les cartes financières "
                            . "(limiterAuPerimetre). « Total acheté du mois » garde, pour une DELEGATION, le "
                            . "filtre sur les seuls achats des délégués : un test fige cette décision métier.",
                        "Le profil n'est examiné qu'UNE fois par card : chaque test de rôle est une requête "
                            . "sur la table des rôles, et le double examen en coûtait six au lieu de trois.",
                        "L'horloge est FIGÉE (15/03/2026 10:00) dans les deux fichiers : plus d'échec au "
                            . "passage de minuit ou d'un mois à l'autre. Les bornes jour et mois du service "
                            . "lisent now() et non date() : avec date(), 9 de ces tests échouent.",
                        "Le périmètre DELEGATION est vérifié avec une coopérative d'une autre délégation "
                            . "en bruit : la réécriture en SQL ne doit pas élargir le périmètre.",
                        "Bornes du mois exactes : le tout premier instant du mois est compté, la "
                            . "dernière seconde du mois précédent ne l'est pas. Les bornes sont en ISO 8601 "
                            . "avec « T », seul format lu pareil par SQL Server (QA/PROD) quelle que soit la "
                            . "langue de la session.",
                    ],
                ],
                'cooperatives-actives' => [
                    'name' => 'Coopératives actives (requête ROW_NUMBER)',
                    'file' => 'tests/Feature/Stats/ActiveCooperativesQueryTest.php',
                    'filter' => 'ActiveCooperativesQueryTest',
                    'type' => 'feature',
                    'count' => 4,
                    'what' => "Une coopérative est « active » si elle a au moins un achat sur la campagne en cours.",
                    'why' => "Requête SQL complexe (jointure + fonction fenêtre ROW_NUMBER). La production "
                        . "tourne sur SQL Server, le développement sur MySQL : ce test vérifie que la "
                        . "requête se comporte pareil des deux côtés.",
                    'guards' => [],
                ],
            ],
        ],

        // ====================================================================
        'domain' => [
            'label' => 'Métier & API mobile',
            'icon' => 'fa-mobile-screen',
            'summary' => "Les briques critiques du cœur métier : campagnes, scellés (traçabilité du cacao), "
                . "scoring des coopératives, et les points d'entrée utilisés par l'application mobile.",
            'tests' => [
                'farmer-sync-integrite' => [
                    'name' => 'Synchro des producteurs pré-enregistrés — intégrité du lot',
                    'file' => 'tests/Feature/Api/FarmerSyncIntegriteTest.php',
                    'filter' => 'FarmerSyncIntegriteTest',
                    'type' => 'feature',
                    'count' => 9,
                    'what' => "La route mobile « farmers-synchronisation » (FarmerController::syncFarmer) : "
                        . "qui a le droit d'écrire, quels producteurs sont créés, mis à jour ou écartés, "
                        . "et ce qui part en SMS.",
                    'why' => "La revue du 2026-10-30 y a trouvé six défauts critiques : un délégué pouvait "
                        . "écrire au nom d'un autre (user_id lu dans la requête), s'approprier les "
                        . "producteurs d'une autre coopérative et remettre leur KYC à -2 ; la mise à jour "
                        . "n'arrivait presque jamais (le producteur était son propre doublon) ; un champ "
                        . "absent ou une 2e mise à jour annulait tout le lot ; le SMS partait avant "
                        . "l'enregistrement, avec des accents perdus.",
                    'guards' => [
                        "Le délégué est celui du jeton : un user_id différent est refusé (403).",
                        "Un producteur d'une autre coopérative n'est ni modifié ni réaffecté : il revient dans « conflicts ».",
                        "Une mise à jour ne touche jamais au KYC.",
                        "Un producteur re-synchronisé avec son propre numéro est mis à jour, pas classé en doublon.",
                        "Deux mises à jour successives réussissent (upsert sur l'index unique de farmer_syncs).",
                        "Un producteur sans date de naissance, ou un identifiant répété dans le lot, n'annule pas les autres.",
                        "Le SMS contient « a été effectué avec succès » sans caractère « � ».",
                        "⚠️ Aucune requête ne dépasse 2100 paramètres sur un lot de 600 producteurs. On mesure la CAUSE via DB::listen : MySQL accepte 2400 paramètres, seul SQL Server (QA/PROD) les refuse, un test sur le résultat serait donc vert en local.",
                    ],
                ],

                'farmer-sync-recette' => [
                    'name' => 'Synchro des producteurs pré-enregistrés — recette par la route HTTP',
                    'file' => 'tests/Feature/Api/FarmerSyncRecetteTest.php',
                    'filter' => 'FarmerSyncRecetteTest',
                    'type' => 'feature',
                    'count' => 16,
                    'what' => "Les parcours du mobile sur POST /api/v1/farmers-synchronisation, avec le vrai "
                        . "middleware auth:api : accès, création, rejeu du même lot, doublons, mises à jour, "
                        . "validation et panne de la base.",
                    'why' => "Le mobile renvoie un lot quand le réseau coupe avant la réponse : ce rejeu ne "
                        . "doit ni recréer de producteurs ni renvoyer de SMS. Une panne en plein lot ne doit "
                        . "laisser aucun producteur à moitié écrit ni envoyer de SMS « enregistrement effectué ».",
                    'guards' => [
                        "Sans jeton : 401. Sans user_id : le délégué du jeton est utilisé (compatibilité mobile).",
                        "Rejeu du même lot : 0 création, 0 doublon, aucun SMS supplémentaire.",
                        "Panne SQL : 500 sans message SQL ni fichier dans la réponse, rien d'écrit, aucun SMS.",
                        "Doublon de numéro : la clé Redis « Farmer:sync:{identifier} » relue par PurchaseController::storeFromSms est posée.",
                        "Le second numéro (other_phone) est contrôlé comme le premier.",
                        "Producteur sans coopérative : rattaché, KYC conservé. Champ omis : la valeur connue n'est pas effacée.",
                        "Accents (« Aïcha Hélène », « Méagui ») conservés en base et dans le SMS.",
                        "Vérifié par mutation le 2026-10-30 : KYC écrasé, champ omis effacé, SMS avant le commit et prise d'un producteur d'une autre coopérative font tous échouer au moins un test.",
                    ],
                ],

                'farmer-sync-delegation' => [
                    'name' => 'Synchro des producteurs pré-enregistrés — DR de la coopérative',
                    'file' => 'tests/Feature/Api/FarmerSyncDelegationTest.php',
                    'filter' => 'FarmerSyncDelegationTest',
                    'type' => 'feature',
                    'count' => 2,
                    'what' => "Le producteur synchronisé reçoit la DR de la coopérative du délégué, et une "
                        . "coopérative dont la DR est introuvable est refusée.",
                    'why' => "Quand agribusinesses.delegation_id ne pointait sur aucune DR, l'API écrivait "
                        . "une DR vide sur chaque producteur, en silence.",
                    'guards' => [
                        "farmers.delegation = nom de la DR de la coopérative, jamais une valeur vide.",
                        "DR introuvable : réponse 400 et aucun producteur écrit.",
                    ],
                ],

                'farmer-preregistration-quota' => [
                    'name' => 'Limite de 10 producteurs pré-enregistrés par coopérative',
                    'file' => 'tests/Feature/Api/FarmerPreRegistrationQuotaTest.php',
                    'filter' => 'FarmerPreRegistrationQuotaTest',
                    'type' => 'feature',
                    'count' => 21,
                    'what' => "La limite config('cooperatives.prefarmer_limit') (10) est comparée au nombre de "
                        . "pré-enregistrés (kyc '-2') de la coopérative, tous délégués confondus : total ≥ limite = "
                        . "« farmers-synchronisation » refuse les nouveaux. GET /api/v1/farmers/pre-registrations "
                        . "renvoie le total, la limite et les places restantes de la coopérative du délégué.",
                    'why' => "Demande du 11/11/2026, revue par le tech lead le 12/11/2026 : plus de compteur "
                        . "agribusinesses.count_prefarmers, une limite de configuration comparée au total réel.",
                    'guards' => [
                        "Limite par défaut 10 ; la colonne count_prefarmers n'existe plus.",
                        "COOPERATIVE_PREFARMER_LIMIT vide, non numérique, négative ou décimale : la limite retombe sur 10, jamais 0 ; « 0 » reste possible volontairement.",
                        "Lot trop grand : les premiers sont créés, les suivants renvoyés dans « quota_exceeded », sans SMS ni trace farmer_syncs.",
                        "Coopérative déjà à la limite ou au-dessus (pré-enregistrés d'avant) : plus rien n'est créé, restant à 0, jamais négatif.",
                        "Un pré-enregistré qui passe au KYC libère une place.",
                        "Les délégués d'une même coopérative partagent les places ; une autre coopérative ne compte pas.",
                        "La mise à jour d'un producteur connu passe même à la limite.",
                        "L'API suit la limite configurée, ne compte que la coopérative du jeton, refuse un compte sans coopérative (400) et exige un jeton (401).",
                    ],
                ],

                'farmer-preregistration-quota-recette' => [
                    'name' => 'Recette QA de la limite de pré-enregistrement (requêtes HTTP réelles)',
                    'file' => 'tests/Feature/Api/FarmerPreRegistrationQuotaRecetteTest.php',
                    'filter' => 'FarmerPreRegistrationQuotaRecetteTest',
                    'type' => 'feature',
                    'count' => 10,
                    'what' => "Les cas de bord de la limite de pré-enregistrement, joués comme le mobile (route, "
                        . "jeton Passport, JSON) : lot égal aux places, rejeu, doublon, invalide, panne base, limite "
                        . "relevée, coopérative au-dessus de la limite, lecture d'une autre coopérative.",
                    'why' => "Les places restantes sont recomptées à chaque synchro : chaque chemin qui pourrait "
                        . "créer un pré-enregistré à tort (rejeu, rejet, panne) doit être verrouillé.",
                    'guards' => [
                        "Rejeu du même lot : aucune place prise la 2e fois.",
                        "Doublon de numéro ou producteur invalide : aucune place prise.",
                        "Panne base après l'insertion : rollback, aucun producteur ni SMS, places intactes.",
                        "Coopérative au-dessus de la limite : 0 place, rien n'est créé.",
                        "Un paramètre agribusiness_id ne permet pas de lire le quota d'une autre coopérative.",
                    ],
                ],

                'farmer-phone-list' => [
                    'name' => 'Liste des numéros de tous les producteurs de la plateforme',
                    'file' => 'tests/Feature/Api/FarmerPhoneListTest.php',
                    'filter' => 'FarmerPhoneListTest',
                    'type' => 'feature',
                    'count' => 15,
                    'what' => "GET /api/v1/farmers/phones/archive sert aux TPE un zip (farmer-phones.json) des "
                        . "numéros de TOUS les producteurs de la plateforme, quelle que soit la DR, sans doublon, "
                        . "préparé toutes les heures par « zip:farmer-phones ».",
                    'why' => "Nouvelle API exposant des données personnelles : son contenu et son accès "
                        . "(jeton obligatoire) doivent être verrouillés dès le premier jour.",
                    'guards' => [
                        "Toute la plateforme, y compris les autres départements et DR (décision métier du 2026-11-10).",
                        "Un seul fichier farmer-phones.json ; fiches bloquées (« 99… ») et fiches sans numéro exclues ; un numéro partagé par deux fiches n'apparaît qu'une fois.",
                        "Aucun numéro perdu ni répété à la jonction de deux paquets de lecture (5001 numéros).",
                        "401 sans jeton, application/zip + Last-Modified avec jeton, 404 tant qu'il n'a pas été généré.",
                        "L'ancienne liste paginée GET /api/v1/farmers/phones n'existe plus (404).",
                        "If-Modified-Since = Last-Modified : 304 sans contenu ; date plus ancienne : 200 et le zip.",
                        "Chaque génération publie une nouvelle version ; seules les 2 plus récentes restent, sans .tmp résiduel.",
                        "Recette du 2026-11-10 : une régénération pendant un téléchargement en cours réussit (échouait sous Windows).",
                        "Recette du 2026-11-10 : une version effacée pendant son téléchargement ne fait plus répondre 500 à tous les TPE.",
                        "Les .tmp d'une génération interrompue (plus d'une heure) sont effacés ; un .tmp récent (génération en cours) est conservé.",
                        "Erreurs en français, forme {success:false, message} : 401, 404, 429 (avec Retry-After), 500 sans détail technique en QA/PROD.",
                        "401 en JSON même sans en-tête Accept (avant : redirection 302 vers une page HTML).",
                        "Le reste de l'API garde le message Laravel d'origine (« Unauthenticated. »).",
                    ],
                ],

                'alerte-heure-tpe' => [
                    'name' => 'Alerte « heure du TPE non synchronisée » — une par TPE et par jour',
                    'file' => 'tests/Feature/Api/AlerteHeureTpeTest.php',
                    'filter' => 'AlerteHeureTpeTest',
                    'type' => 'feature',
                    'count' => 8,
                    'what' => "La demande de solde d'un TPE à l'horloge déréglée (plus de 25 minutes) "
                        . "prévient l'équipe Push UNE fois par TPE et par jour, en file d'attente. Le "
                        . "solde répond toujours, même si l'alerte échoue ou si l'heure du TPE est "
                        . "illisible, et le mail se rend sans utilisateur connecté.",
                    'why' => "Incident PROD de novembre 2026 : l'alerte partait à CHAQUE demande de solde "
                        . "(~95 % des mails de SNT, ~900 par heure). AWS SES saturait (454 Throttling "
                        . "failure) et refusait les autres mails, dont les extractions Excel ; un refus "
                        . "faisait aussi échouer la demande de solde du TPE.",
                    'guards' => [
                        "50 demandes de solde du même TPE déréglé → exactement 1 alerte ; le lendemain, "
                            . "une nouvelle part.",
                        "L'ancien gabarit lisait auth()->user() : dans la file d'attente, personne n'est "
                            . "connecté. Le mail transporte lui-même numéro et coopérative.",
                        "7 tests sur 8 sont rouges sur le code d'avant le correctif.",
                        "Les destinataires sont dans config/setbc.php (SETBC_MAIL_TPE_HEURE_NON_SYNCHRONISEE).",
                    ],
                ],

                'alerte-disque-plein' => [
                    'name' => 'Alerte mail « disque du serveur presque plein » (90 %)',
                    'file' => 'tests/Feature/Console/SurveillerDisqueTest.php',
                    'filter' => 'SurveillerDisqueTest',
                    'type' => 'feature',
                    'count' => 24,
                    'what' => "La commande disque:surveiller (toutes les 30 minutes) envoie un mail quand "
                        . "un disque du serveur dépasse 90 % : une fois, puis à chaque palier de 5 % et "
                        . "chaque jour tant qu'il reste plein. Le mail part même si le cache est en panne.",
                    'why' => "Novembre 2026 : le disque de PROD était à 86 % sans que personne ne soit prévenu. "
                        . "Plein, il arrête les sessions (déconnexions, 419), le cache et donc les tâches "
                        . "planifiées (statuts des paiements producteurs), les vues, les exports et les journaux.",
                    'guards' => [
                        "Sous 90 % rien ne part ; à 92,5 % un mail part avec l'espace libre restant.",
                        "Pas de mail à chaque passage : 91 % puis 94 % → 1 seul mail ; 95 % → un second.",
                        "Rappel après 24 h si le disque reste plein ; ménage fait puis nouveau dépassement → alerte immédiate.",
                        "Le code et storage/ sur le même disque ne font qu'une ligne dans le mail.",
                        "Cache illisible (No space left on device) : le mail part quand même.",
                        "Mail sans file d'attente ni vue Blade : Redis et la compilation des vues tombent avec le disque.",
                        "Planifiée sans withoutOverlapping() (son verrou vit dans le cache) et en arrière-plan, "
                            . "pour ne pas attendre les tâches lentes de :00 et :30.",
                        "Un seuil invalide (« abc », 0, 150), en option ou dans le .env, est refusé au lieu de "
                            . "tomber à 0 % et d'alerter sur tout.",
                        "Un envoi raté ou une mesure impossible passe par report() (Telescope, APM) : "
                            . "une surveillance en panne ne reste plus muette.",
                        "Recette du 2026-11-26 (ANO-02) : « 9O » dans le .env devenait un seuil de 9 % et "
                            . "« abc » un rappel de 0 h (un mail toutes les 30 min). config/setbc.php ne convertit "
                            . "plus : la commande refuse la valeur et l'affiche telle quelle.",
                        "Recette du 2026-11-26 (ANO-01) : sur téléphone, le tableau du mail cachait l'espace "
                            . "libre. Le pourcentage et l'espace libre passent avant le chemin, qui va à la ligne.",
                        "Seuil, rappel et destinataires dans config/setbc.php (SETBC_DISQUE_SEUIL_ALERTE, "
                            . "SETBC_DISQUE_RAPPEL_HEURES, SETBC_MAIL_DISQUE_PRESQUE_PLEIN).",
                    ],
                ],

                'nova-liens-cooperative' => [
                    'name' => "Liens Nova : définition des champs qui effaçaient des données",
                    'file' => 'tests/Feature/Nova/NovaLiensCooperativeTest.php',
                    'filter' => 'NovaLiensCooperativeTest',
                    'type' => 'feature',
                    'count' => 4,
                    'what' => "La définition des liens BelongsTo des formulaires Nova, sans base ni requête : "
                        . "mode recherche, liens obligatoires, délégation du producteur hors formulaire, "
                        . "recherches plafonnées. La validation est testée sur les vraies routes par "
                        . "« Fiches Nova : enregistrement réel ».",
                    'why' => "Un lien Nova sans « searchable() » charge toute la table avant de retenir la "
                        . "valeur actuelle : un enregistrement rapide (un changement de mot de passe) part "
                        . "VIDE et « nullable() » l'accepte. Le journal Nova de PROD en montre 23 sur des "
                        . "fiches utilisateur (des directeurs se retrouvaient avec des listes vides) et 9 sur "
                        . "des fiches producteur (délégation effacée).",
                    'guards' => [
                        "Les liens User→coopérative, Magasin→coopérative, Dépôt-vente→coopérative, producteur "
                            . "et achat, Activité→coopérative restent en searchable().",
                        "Dépôt-vente→coopérative, producteur, achat et Achat→campagne ne redeviennent pas "
                            . "nullable() : un champ vide est refusé au lieu d'effacer le lien.",
                        "La délégation du producteur reste dans le formulaire (le support s'en sert : 541 "
                            . "saisies en PROD), en recherche, et un enregistrement vide ne l'efface plus.",
                        "Les recherches sur les achats et les coopératives sont plafonnées : sans plafond, "
                            . "taper « 1 » ramenait des dizaines de milliers d'achats au navigateur.",
                    ],
                ],
                'nova-enregistrement-cooperative' => [
                    'name' => "Fiches Nova utilisateur et magasin : enregistrement réel",
                    'file' => 'tests/Feature/Nova/NovaEnregistrementCooperativeTest.php',
                    'filter' => 'NovaEnregistrementCooperativeTest',
                    'type' => 'feature',
                    'count' => 10,
                    'what' => "Le formulaire Nova envoyé comme le navigateur, sur les vraies routes "
                        . "PUT /nova-api/users/{id} et PUT /nova-api/storages/{id} : Nova valide et enregistre "
                        . "lui-même, et le test vérifie la BASE après coup.",
                    'why' => "C'est la preuve de bout en bout du verrou : un test qui reconstruirait les règles "
                        . "à la main resterait vert si la règle changeait de place ou si Nova changeait sa façon "
                        . "de les fusionner. Retirer le verrou, la normalisation du type ou le repli sur le type "
                        . "enregistré fait échouer ce test — c'est vérifié.",
                    'guards' => [
                        "Un délégué envoyé avec une coopérative vide reçoit une 422 et garde sa coopérative EN BASE.",
                        "Changer un mot de passe en renvoyant la coopérative passe et la conserve — le geste "
                            . "réel du support.",
                        "CHAQUE type de User::TYPES_RATTACHES_A_UNE_COOPERATIVE est refusé sans coopérative ; "
                            . "CONSEIL, DELEGATION, AUTRES et PANELYS s'enregistrent sans.",
                        "« Delegue », « delegue » ou « DELEGUE » entouré d'espaces ne contournent pas le "
                            . "verrou : Type est un champ texte libre.",
                        "Une requête qui n'envoie pas « type » se rabat sur le type ENREGISTRÉ du compte, au "
                            . "lieu de désactiver le verrou.",
                        "Un magasin envoyé avec une coopérative vide reçoit une 422 et garde la sienne ; le "
                            . "magasin d'un ACHETEUR, lui, s'enregistre sans coopérative.",
                        "🐞 TROUVÉ EN ÉCRIVANT CES TESTS : Rule::requiredIf() passé SEUL à ->rules() n'était "
                            . "jamais appliqué. Nova n'enveloppe dans un tableau que les chaînes et les objets "
                            . "« Rule » — RequiredIf n'en est pas un. D'où les crochets dans App\\Nova\\User.",
                        "⚠️ PIÈGE DU MONTAGE : un simple Gate::define('viewNova') dans le test est ÉCRASÉ, Nova "
                            . "redéfinit la porte à chaque requête (événement ServingNova). Le test s'inscrit "
                            . "donc sur ce même événement. Et la modification d'un magasin passe par "
                            . "ResourcePolicy, réservée à trois identifiants de PROD : le test n'ouvre que "
                            . "l'action « update », par Gate::before().",
                    ],
                ],
                'nova-mot-de-passe-connexions-successives' => [
                    'name' => "Mot de passe changé dans Nova : connexions successives",
                    'file' => 'tests/Feature/Nova/NovaMotDePasseConnexionsSuccessivesTest.php',
                    'filter' => 'NovaMotDePasseConnexionsSuccessivesTest',
                    'type' => 'feature',
                    'count' => 9,
                    'what' => "Le support change un mot de passe par la vraie route PUT /nova-api/users/{id}, "
                        . "puis l'utilisateur se connecte DEUX fois (site et mobile). L'empreinte du mot de "
                        . "passe est relue en base à chaque étape.",
                    'why' => "Anomalie remontée en novembre 2026 : « la 1re connexion marche, la 2e dit mot de "
                        . "passe incorrect ». Ce test prouve que ni Nova ni la connexion ne réécrivent le mot "
                        . "de passe, et fige les deux mécanismes qui produisent ce symptôme.",
                    'guards' => [
                        "Nova enregistre le nouveau mot de passe et la connexion ne le modifie pas (site, "
                            . "« se souvenir de moi », application mobile).",
                        "Rouvrir la fiche Nova SANS retaper le mot de passe ne le change pas.",
                        "Mot de passe provisoire = téléphone : le changement forcé à la 1re connexion rend "
                            . "l'ancien mot de passe invalide à la 2e.",
                        "Deux comptes sur un même téléphone : la connexion par téléphone vise un seul des deux "
                            . "comptes (premier trouvé, sans ORDER BY).",
                        "🐞 CORRIGÉ : Nova date désormais le changement (last_password_change_date), mais pas "
                            . "quand le champ mot de passe est laissé vide.",
                        "🐞 CORRIGÉ : l'écran « changer son mot de passe » date aussi le changement et prévient "
                            . "que l'ancien mot de passe ne fonctionne plus.",
                    ],
                ],
                'password-reset-commande' => [
                    'name' => "Commande password:reset : ne pas écraser un changement",
                    'file' => 'tests/Feature/Console/PasswordResetCommandTest.php',
                    'filter' => 'PasswordResetCommandTest',
                    'type' => 'feature',
                    'count' => 2,
                    'what' => "Le reset temporaire (12345678 pendant 10 s) remet l'ancien mot de passe, SAUF si "
                        . "quelqu'un l'a changé pendant la fenêtre.",
                    'why' => "La commande remettait l'ancienne empreinte sans condition : un mot de passe changé "
                        . "dans Nova pendant ces 10 secondes était écrasé en silence.",
                    'guards' => [
                        "Sans changement pendant la fenêtre, l'empreinte d'origine revient à l'identique.",
                        "Un changement pendant la fenêtre est conservé, et la commande l'annonce.",
                        "La fenêtre est simulée (méthode attendre() remplacée) : le test ne dort pas 10 s.",
                    ],
                ],
                'nova-recette-cooperative' => [
                    'name' => "Recette QA des correctifs Nova : création, dépôt-vente, recherche, producteur",
                    'file' => 'tests/Feature/Nova/NovaRecetteCooperativeTest.php',
                    'filter' => 'NovaRecetteCooperativeTest',
                    'type' => 'feature',
                    'count' => 10,
                    'what' => "Les bords que la recette du 28/10/2026 a ajoutés aux tests des fiches Nova : création "
                        . "d'un compte, dépôt-vente dont on vide l'achat, plafond de la recherche de coopérative, "
                        . "affichage des comptes, et délégation du producteur enregistrée par la vraie route.",
                    'why' => "Les correctifs Nova touchent des formulaires que le support utilise tous les jours. "
                        . "Un verrou qui bloque trop est aussi grave qu'un verrou qui laisse passer : le journal de "
                        . "PROD montre 541 saisies de la délégation d'un producteur dans Nova, contre 9 effacements.",
                    'guards' => [
                        "Créer un DELEGUE sans coopérative est refusé (422) et ne crée aucun compte ; avec une "
                            . "coopérative, ou pour un CONSEIL sans coopérative, la création passe (201).",
                        "Vider l'achat d'un dépôt-vente est refusé, et l'achat reste en base.",
                        "La recherche d'une coopérative depuis la fiche utilisateur renvoie au plus 50 résultats.",
                        "La liste, la fiche et le formulaire d'un compte s'affichent toujours.",
                        "La délégation du producteur reste dans le formulaire Nova : la recette l'avait trouvée "
                            . "retirée (exceptOnForms), ce qui privait le support d'un geste quotidien.",
                        "Choisir une délégation écrit son NOM dans farmers.delegation, jamais son identifiant ; "
                            . "changer de délégation fonctionne.",
                        "Un enregistrement envoyé avec une délégation VIDE — ce que produit la course au "
                            . "chargement — laisse la délégation existante en place. Retirer le verrou fait "
                            . "échouer ce test : c'est vérifié.",
                    ],
                ],
                'username-panelys-ecran' => [
                    'name' => "Écran de régularisation des identifiants Panelys",
                    'file' => 'tests/Feature/Developer/UsernamePanelysRegularisationPageTest.php',
                    'filter' => 'UsernamePanelysRegularisationPageTest',
                    'type' => 'feature',
                    'count' => 15,
                    'what' => "La page /developer/username-panelys, qui lance la commande "
                        . "users:regulariser-username-panelys : qui y accède, ce que fait la simulation, "
                        . "ce qu'il faut pour écrire réellement, et surtout que CHAQUE PROFIL applique sa "
                        . "propre règle de calcul.",
                    'why' => "Cet écran réécrit le numéro PUSH de comptes coopératives — la valeur envoyée "
                        . "en senderNumber à chaque transfert. Une régression ici ne casse rien visiblement : "
                        . "elle fait débiter le mauvais compte.",
                    'guards' => [
                        "Un compte sans le rôle « developer » reçoit un 403, et un visiteur non connecté est renvoyé à la connexion.",
                        "La simulation (mode par défaut) ne modifie RIEN en base — vérifié sur la valeur du compte après appel.",
                        "⚠️ LE CAS LE PLUS PIÉGEUX : Artisan::call() fabrique une entrée qui se déclare "
                            . "INTERACTIVE. La question confirm() de la commande était donc posée, personne "
                            . "n'y répondait, et l'écriture était annulée en silence. Le test l'a révélé ; "
                            . "le contrôleur passe désormais --no-interaction explicitement.",
                        "Aucune écriture ne passe sans la phrase « REGULARISER » recopiée à la main : c'est la "
                            . "SEULE confirmation humaine du dispositif, celle de la console étant écartée.",
                        "Toute écriture produit un instantané CSV contenant la valeur d'AVANT — sans lui, "
                            . "l'écran promettrait un retour arrière qu'il n'a pas tendu.",
                        "Le téléchargement d'un instantané refuse un nom qui ne désigne pas un fichier du dossier.",
                        "⚠️ DEUX RÈGLES OPPOSÉES QUI SE RESSEMBLENT DANS LE CODE : un compte COOPERATIVE "
                            . "reçoit 225 + le téléphone de la COOPÉRATIVE (il opère au nom de la structure), "
                            . "un DELEGUE reçoit 225 + SON PROPRE téléphone (il a son compte PUSH). Les "
                            . "intervertir ne casse rien visiblement : ça met onze délégués sur le compte de "
                            . "leur structure. Le test vérifie la valeur obtenue ET celle qu'il ne faut pas obtenir.",
                        "Un profil n'écrit JAMAIS sur les comptes d'un autre profil : le profil coopérative "
                            . "laisse les délégués intacts.",
                        "L'option « identifiant à cibler » restreint réellement le traitement, et accepte les "
                            . "deux formes du numéro (0796000001 comme 2250796000001) — un délégué non conforme "
                            . "qui porte un autre identifiant n'est pas touché.",
                        "Un profil sans règle établie (PISTEUR) est refusé par la validation AVANT tout appel "
                            . "à la commande : deviner reviendrait à écrire au hasard.",
                        "⚠️ UNE TROISIÈME RÈGLE, QUI N'ÉCRIT RIEN : ADG et MAGASINIER n'ont AUCUN compte de "
                            . "monnaie électronique rattaché au système. Leur valeur attendue est donc l'ABSENCE "
                            . "de valeur : la colonne est mise à NULL, jamais remplacée par un autre numéro. "
                            . "Le test vérifie bien NULL et non la chaîne vide — les deux se comporteraient "
                            . "différemment face aux whereNull du reste de l'application.",
                        "Vider les ADG ne touche pas les délégués, qui eux ont un vrai compte PUSH.",
                    ],
                ],

                'username-panelys-doublons' => [
                    'name' => "Régularisation Panelys : mode « seulement doublons »",
                    'file' => 'tests/Feature/Developer/UsernamePanelysDoublonsTest.php',
                    'filter' => 'UsernamePanelysDoublonsTest',
                    'type' => 'feature',
                    'count' => 7,
                    'what' => "La case « seulement doublons » de /developer/username-panelys : seuls les comptes "
                        . "dont l'identifiant PUSH est porté par plusieurs utilisateurs sont corrigés.",
                    'why' => "C'est la case COCHÉE PAR DÉFAUT : c'est ce mode qui partira en premier en "
                        . "production, sur les 107 comptes qui partagent 0796000001.",
                    'guards' => [
                        "Un identifiant partagé par deux coopératives est corrigé sur CHACUN des comptes, "
                            . "chacun sur le numéro de SA coopérative.",
                        "Un compte non conforme mais SEUL sur sa valeur est laissé intact, et compté dans "
                            . "« Ecartes par --seulement-doublons ».",
                        "Le partage se compte sur toute la base, tous profils confondus : un délégué qui porte "
                            . "la même valeur fait de l'administrateur un doublon, sans être modifié lui-même.",
                        "La simulation annonce les comptes à corriger sans rien écrire.",
                        "⚠️ « 0796000001 » et « 2250796000001 » sont le MÊME compte PUSH : les deux écritures "
                            . "comptent comme un seul identifiant partagé. Avant, le cas réel des 107 comptes "
                            . "(écrits sans 225) pouvait échapper au mode doublons.",
                        "⚠️ Une correction ne CRÉE jamais de doublon : si la valeur attendue est déjà portée par "
                            . "un autre compte (ex. un délégué qui a le même téléphone que la coopérative), le "
                            . "compte est mis de côté et listé, au lieu d'être réécrit.",
                        "Le superviseur, qui hérite du numéro de son administrateur (CreateUser::save), suit la "
                            . "correction ; un superviseur qui porte une autre valeur n'est pas touché.",
                        "⚠️ Les tests tournent sur la base locale et le repérage regarde TOUTE la table users : "
                            . "chaque test tire une valeur PUSH aléatoire pour ne croiser aucune donnée locale.",
                    ],
                ],

                'delegations-producteurs-commande' => [
                    'name' => "Commande d'attribution des délégations régionales",
                    'file' => 'tests/Feature/Console/CompleterDelegationsProducteursTest.php',
                    'filter' => 'CompleterDelegationsProducteursTest',
                    'type' => 'feature',
                    'count' => 14,
                    'what' => "La commande farmers:completer-delegations, qui remplit farmers.delegation pour les "
                        . "producteurs qui n'en ont pas : à partir du département, puis des 2 premiers chiffres "
                        . "du matricule (comparés à delegations.identifier, « 15 » valant MAN), puis de la coopérative.",
                    'why' => "Un producteur sans délégation disparaît des statistiques et des filtres par DR. "
                        . "La commande écrit en masse : une erreur de règle touche des milliers de producteurs d'un coup.",
                    'guards' => [
                        "La simulation (sans --appliquer) ne modifie RIEN, et n'écrit aucune ligne de journal.",
                        "Département et matricule en désaccord : le producteur est signalé, jamais tranché par le script.",
                        "--kyc=0 --kyc=1 laisse intacts les autres statuts (un pré-enregistré « -2 » ne bouge pas).",
                        "Chaque producteur modifié laisse UNE ligne dans farmer_delegation_regularisations "
                            . "(lot, nom, KYC, avant, après, règle, compte) : c'est la base du suivi et du rapport Excel.",
                        "⚠️ Les écritures sont groupées par paquets de 150 (SQL Server refuse plus de 2 100 "
                            . "paramètres par requête) : 320 producteurs vers 2 DR sont tous modifiés ET journalisés, "
                            . "sans perte à la frontière d'un paquet.",
                        "Deux écritures ne tournent jamais en même temps (verrou) : la seconde s'arrête sans rien "
                            . "modifier, la simulation reste possible, et le verrou est rendu en fin d'écriture.",
                        "⚠️ LA COURSE : une DR posée par la synchro ENTRE la lecture des candidats et l'écriture "
                            . "n'est pas écrasée, et le producteur n'entre pas au journal (le test reproduit la course "
                            . "en modifiant la base juste après la lecture).",
                        "⚠️ Une DR déjà reconnue par le référentiel n'est jamais re-déduite : même citée par "
                            . "--matricule avec --hors-referentiel, DIVO ne devient pas ABIDJAN à cause du matricule.",
                        "Une DR valide mais mal écrite (« Abidjan ») ne fait plus planter la commande : elle reste "
                            . "intacte par défaut, et --hors-referentiel corrige son orthographe sans changer de région.",
                    ],
                ],

                'delegations-producteurs-ecran' => [
                    'name' => "Écran de régularisation des délégations des producteurs",
                    'file' => 'tests/Feature/Developer/FarmerDelegationRegularisationPageTest.php',
                    'filter' => 'FarmerDelegationRegularisationPageTest',
                    'type' => 'feature',
                    'count' => 12,
                    'what' => "La page /developer/delegations-producteurs : lancer la commande, suivre le journal "
                        . "des producteurs régularisés, l'exporter en Excel.",
                    'why' => "La page écrit en base sur simple formulaire : ce qui la sépare d'une écriture "
                        . "accidentelle, c'est le contrôle d'accès et la phrase de confirmation.",
                    'guards' => [
                        "Un compte sans le rôle « developer » reçoit un 403 sur l'écran, le lancement ET l'export.",
                        "La simulation ne modifie ni le producteur ni le journal.",
                        "Aucune écriture sans la phrase « REGULARISER » recopiée à la main.",
                        "Un statut KYC hors liste blanche est refusé AVANT d'atteindre la commande.",
                        "Une écriture inscrit le compte qui l'a lancée, l'écran filtré sur le lot montre le "
                            . "producteur, et le fichier Excel contient son matricule, son nom et sa DR.",
                        "⚠️ SQL SERVER : un lot qui n'est pas un UUID est refusé (422) sur l'écran et l'export. "
                            . "Sans cela, SQL Server lève une erreur de conversion (500) — MySQL, lui, ne dit rien.",
                        "Aucune écriture sans une simulation préalable aux paramètres EXACTS (contrôle en session, "
                            . "pas seulement le bouton grisé) ; l'ordre des cases ne compte pas ; une simulation ne "
                            . "vaut que pour une écriture.",
                        "L'export ne laisse aucun fichier vide (tempnam) dans le dossier temporaire.",
                        "⚠️ Un matricule non numérique est refusé (422) en le nommant : retiré en silence, il "
                            . "viderait la liste, et une liste vide veut dire « tous les producteurs sans DR ».",
                        "Une écriture bloquée par le verrou répond 409 : l'écran n'annonce plus « Écriture "
                            . "terminée » alors que rien n'a été écrit.",
                    ],
                ],

                'delegations-producteurs-bords' => [
                    'name' => "Délégations des producteurs : cas limites de l'écran",
                    'file' => 'tests/Feature/Developer/FarmerDelegationRegularisationBordsTest.php',
                    'filter' => 'FarmerDelegationRegularisationBordsTest',
                    'type' => 'feature',
                    'count' => 10,
                    'what' => "Ce qu'un utilisateur fait sans le vouloir sur /developer/delegations-producteurs : coller "
                        . "depuis Excel, se tromper de saisie, relancer après un refus.",
                    'why' => "Une saisie ordinaire ne doit ni élargir le périmètre d'une écriture de masse, ni "
                        . "provoquer une erreur 500, ni perdre le travail déjà fait.",
                    'guards' => [
                        "Un collage Excel (retours Windows, tabulations, doublons) désigne le bon périmètre.",
                        "Une espace insécable ou un accent donne un refus lisible, jamais une erreur 500.",
                        "Le message de refus cite 20 valeurs au plus.",
                        "Un tableau ou un texte trop long est arrêté par la validation.",
                        "Une saisie refusée n'efface pas la simulation précédente.",
                        "Après un refus du verrou, il faut simuler de nouveau avant d'écrire.",
                        "La correction d'orthographe garde la valeur d'avant au journal et s'affiche à l'écran.",
                        "Une DR précédée d'une espace est nettoyée avec --hors-referentiel.",
                        "Un pré-enregistré (KYC -2), dont l'id est le matricule, est bien traité.",
                    ],
                ],

                'campaign' => [
                    'name' => 'Campagne en cours',
                    'file' => 'tests/Feature/Campaign/CurrentCampaignTest.php',
                    'filter' => 'CurrentCampaignTest',
                    'type' => 'feature',
                    'count' => 2,
                    'what' => "Détermine quelle campagne agricole est active, pour une spéculation donnée "
                        . "(cacao, café).",
                    'why' => "Presque tous les calculs de l'application dépendent de « quelle est la campagne "
                        . "en cours ». Si cette brique se trompe, TOUS les chiffres se trompent.",
                    'guards' => [],
                ],
                'campagne-periode' => [
                    'name' => 'Campagne et période — bornes envoyées à la base',
                    'file' => 'tests/Feature/Campaign/CampagnePeriodeTest.php',
                    'filter' => 'CampagnePeriodeTest',
                    'type' => 'feature',
                    'count' => 20,
                    'what' => "CampagnePeriode : la résolution de la campagne, le recadrage des deux dates "
                        . "saisies dans ses bornes, et le FORMAT des bornes réellement envoyées à la base.",
                    'why' => "C'est la brique que consultent la liste des producteurs, son export et les "
                        . "écrans de campagne. Une borne mal formée n'y donne pas un résultat faux : elle "
                        . "fait tomber l'écran entier.",
                    'guards' => [
                        "🐞 PANNE QA CORRIGÉE — SQLSTATE[22007], « valeur hors limites ». Les bornes "
                            . "partaient en « AAAA-MM-JJ hh:mm:ss », avec une espace. SQL Server convertit "
                            . "une borne nvarchar selon la LANGUE de la session : le serveur de QA étant en "
                            . "français, donc en jj/mm/aaaa, « 2025-01-02 00:00:00 » désignait le JOUR 2025. "
                            . "Elles partent désormais en ISO 8601 avec un « T », seule forme (avec "
                            . "AAAAMMJJ) que SQL Server lit indépendamment du DATEFORMAT.",
                        "⚠️ CE TEST NE PEUT PAS REPRODUIRE LA PANNE : le local tourne sur MySQL, qui "
                            . "accepte les deux formes. Il fige le FORMAT ÉMIS, pas le comportement du "
                            . "serveur — ce qui suffit à empêcher qu'on « simplifie » le T en espace en "
                            . "constatant que tout reste vert.",
                        "⚠️ D'autres endroits concatènent encore « ' 00:00:00' » (CooperativeFarmersController, "
                            . "plusieurs commandes d'export). Ils portent le même défaut latent et n'ont pas "
                            . "été repris avec ce correctif.",
                        "Fige qu'une borne égale au bord de la campagne est ABANDONNÉE plutôt que posée : "
                            . "c'est ce qui fait entrer les achats antidatés dans le premier jour.",
                        "🐞 PANNE QA CORRIGÉE — LE FILTRE DE PÉRIODE DISPARAISSAIT. Une période du "
                            . "01/01/2024 au 01/06/2024 rendait les 116 lignes de la campagne, dont des "
                            . "activités de juillet 2024. Le recadrage tirait les deux dates jusqu'au bord "
                            . "de la campagne, où la règle des bornes les éliminait l'une après l'autre : "
                            . "il ne restait AUCUNE condition de date. Une période qui ne rencontre pas la "
                            . "campagne rend désormais zéro ligne, via un « 1 = 0 » porté par appliquerA().",
                        "⚠️ UNE CAMPAGNE AUX DATES INVERSÉES NE DOIT PAS EFFACER LE FILTRE. « Campagne "
                            . "intermédiaire 2023 - 2024 » porte un début au 2024-04-01 pour une fin au "
                            . "2023-09-30, en QA comme en local — c'est elle qui a produit la capture. Sans "
                            . "fenêtre exploitable, les bornes de campagne sont écartées et les dates "
                            . "saisies s'appliquent telles quelles ; « year_id » garde le périmètre juste.",
                        "⚠️ MONTRER PLUS QUE DEMANDÉ EST LE PIRE DES COMPORTEMENTS : rien à l'écran ne dit "
                            . "que la demande a été ignorée. Un test garde aussi le MESSAGE affiché sur la "
                            . "liste vide (voir farmer-filter-panel), faute de quoi on aurait remplacé une "
                            . "réponse fausse par une réponse muette.",
                    ],
                ],
                'dashboard-title' => [
                    'name' => 'Titre du tableau de bord',
                    'file' => 'tests/Feature/Campaign/DashboardTitleTest.php',
                    'filter' => 'DashboardTitleTest',
                    'type' => 'feature',
                    'count' => 4,
                    'what' => "Le nom de campagne affiché à côté de « Tableau de bord » suit le produit "
                        . "choisi dans le sélecteur : campagne Cacao si Cacao, campagne Café si Café, "
                        . "et rien du tout sur « TOUT », qui agrège les deux.",
                    'why' => "Plusieurs campagnes sont ouvertes en même temps, une par spéculation. Un "
                        . "titre qui ne suit pas la sélection fait lire les chiffres d'un produit sous "
                        . "le nom de la campagne d'un autre.",
                    'guards' => [
                        "Bug corrigé : le titre renvoyait la première campagne ouverte trouvée en base, sans regarder la sélection. Un utilisateur passé sur Café lisait le nom de la campagne Cacao.",
                    ],
                ],
                'delegue-save-agrement' => [
                    'name' => "Agrement CCC sur les demandes de delegues",
                    'file' => 'tests/Feature/DelegueSave/DelegueSaveAgrementColumnTest.php',
                    'filter' => 'DelegueSaveAgrementColumnTest|DelegueSaveCccColumnsVisibilityTest',
                    'type' => 'feature',
                    'count' => 15,
                    'what' => "Les colonnes « Matricule cooperative » et « Agrement » de l'écran des "
                        . "demandes de creation de delegues. Verifie que le verdict d'agrement suit la "
                        . "regle du modele CCC, et que les trois situations restent distinctes.",
                    'why' => "Une cooperative non agreee par le Conseil ne devrait pas voir ses delegues "
                        . "crees. Le savoir avant de traiter la demande evite le travail inutile.",
                    'guards' => [
                        "« Agree » n'est ni validation_agrement ni control_agrem : le premier vaut 1 des le depot de la demande (1 933 lignes sur 1 933 en campagne 2026, dont 13 reellement agreees). Seule date_agrement fait foi.",
                        "Le plancher au 31/08/2026 ecarte les dates sentinelles de SYDORE, datees du 1er janvier 1900, qui passeraient autrement pour des agrements.",
                        "« Pas encore agreee » et « inconnue de l'import » ne doivent pas se confondre : la premiere attend le Conseil, la seconde signale un import en panne.",
                        "Sans CCC_CAMPAGNE, la colonne le dit au lieu d'annoncer « inconnue de l'import » partout — ce qui ferait chercher une panne la ou il ne manque qu'une variable d'environnement.",
                        "Seuls ADMINISTRATEUR et DEVELOPER voient les colonnes. columns() et query() consultent la MEME methode : un profil qui ne les affiche pas ne paie pas leurs deux sous-requetes. Les laisser diverger donnerait une colonne vide ou une requete alourdie pour rien — deux pannes silencieuses.",
                    ],
                ],
                'delegue-username-panelys-225' => [
                    'name' => "Le 225 devant l'identifiant PUSH des delegues",
                    'file' => 'tests/Feature/DelegueSave/UsernamePanelysIndicatifTest.php',
                    'filter' => 'UsernamePanelysIndicatifTest',
                    'type' => 'feature',
                    'count' => 23,
                    'what' => "Quand PUSH valide un delegue (API create-delegue / update-delegue, ou action "
                        . "Nova ValidateDelegue), username_panelys est enregistre au format « 225 » + 10 "
                        . "chiffres, que PUSH ait envoye le 225 ou non.",
                    'why' => "username_panelys part comme senderNumber a chaque transfert. PUSH renvoie le "
                        . "numero tantot avec, tantot sans 225 : une partie des delegues se retrouvait "
                        . "sans indicatif.",
                    'guards' => [
                        "Bug corrige : la valeur recue de PUSH etait enregistree telle quelle, et ValidateDelegue recopiait le telephone de la demande, qui n'a jamais le 225.",
                        "Un numero deja prefixe n'est pas double (pas de 225225...).",
                        "Une valeur de longueur inattendue est laissee telle quelle : on ne fabrique pas un identifiant PUSH qui n'existe pas.",
                        "Le controle de doublon cherche les deux formes : un delegue enregistre sans 225 avant le correctif n'est pas recree.",
                        "Le tableau des demandes reconnait un delegue valide sous les deux formes. Sans cela, tous les nouveaux delegues resteraient affiches « en attente de PUSH ».",
                        "update-delegue peut corriger un delegue enregistre sans 225 : le controle de doublon ignore le compte mis a jour (il se trouvait lui-meme et refusait), mais refuse toujours le numero d'un autre.",
                        "create-delegue retrouve la demande meme quand PUSH envoie « +225 » ou des espaces.",
                        "L'action Nova ValidateDelegue ne cree pas un second compte quand le delegue existe deja (cree par l'API ou action relancee) : meme identifiant PUSH = meme senderNumber pour deux comptes.",
                        "Le statut ne regarde que les comptes DELEGUE : un compte cooperative qui partage le numero ne fait pas afficher « Delegue valide ».",
                        "Coquille corrigee (variable « satus » au lieu de « status ») : une demande refusee apparaissait dans l'export avec le statut de la ligne precedente.",
                        "update-delegue sans username ou sans phone est refuse : sans username, le delegue perdait son identifiant PUSH (NULL) ; sans phone, la recherche « phone IS NULL » modifiait un compte au hasard.",
                        "Quand plusieurs demandes portent le meme numero, create-delegue ecarte les refusees et valide celle en attente de PUSH, la plus recente d'abord.",
                        "L'action Nova valide la demande SELECTIONNEE, et non la premiere demande trouvee pour ce numero.",
                        "Creation sous verrou (transaction + lockForUpdate sur la demande), dans l'API comme dans Nova : un rappel PUSH rejoue ou une validation Nova simultanee relit la demande deja passee a 2 et ne cree pas un second compte.",
                        "Quand le numero appartient a un autre type de compte (cooperative, ADG...), l'action Nova le dit au lieu d'annoncer « Delegue deja cree ».",
                        "La recherche de la demande garde l'ancienne regle « retirer 225 en tete » pour les numeros hors format (anciens numeros a 8 chiffres).",
                    ],
                ],
                'sealed' => [
                    'name' => 'Scellés — encodage et archivage',
                    'file' => 'tests/Feature/Api/SealedEncodingTest.php',
                    'filter' => 'SealedEncodingTest|SealedInfosTest|SealedArchiveVersionTest',
                    'type' => 'mixte',
                    'count' => 16,
                    'what' => "Les scellés sont les QR codes qui assurent la traçabilité des sacs de cacao. "
                        . "Leurs statuts sont encodés dans un masque de bits sur 64 positions.",
                    'why' => "L'application mobile dépend de cet encodage. Une erreur d'un seul bit décale "
                        . "tous les statuts et rend la traçabilité fausse.",
                    'guards' => [],
                ],
                'scoring' => [
                    'name' => 'Scoring des coopératives',
                    'file' => 'tests/Feature/Scoring/CooperativeScoringServiceTest.php',
                    'filter' => 'CooperativeScoringServiceTest',
                    'type' => 'feature',
                    'count' => 8,
                    'what' => "Le calcul de score des coopératives, mutualisé depuis 2 commandes Artisan qui "
                        . "en contenaient chacune une copie (chantier T3, −730 lignes dupliquées).",
                    'why' => "Deux copies du même calcul, c'est deux occasions de diverger. Le test garantit "
                        . "que le service unique produit bien les mêmes résultats.",
                    'guards' => [],
                ],
                'mobile-stats' => [
                    'name' => 'API mobile — série temporelle',
                    'file' => 'tests/Feature/Api/MobileStatisticsTimeSeriesTest.php',
                    'filter' => 'MobileStatisticsTimeSeriesTest',
                    'type' => 'feature',
                    'count' => 1,
                    'what' => "Le graphique d'évolution affiché dans l'application mobile.",
                    'why' => "Chantier T4 : ce code faisait UNE REQUÊTE SQL PAR JOUR affiché (environ 280 "
                        . "requêtes pour un graphique !). Le test vérifie qu'une seule requête suffit "
                        . "désormais, et que les valeurs restituées sont identiques.",
                    'guards' => [
                        "Compte le nombre de requêtes SQL exécutées : si quelqu'un réintroduit un N+1, le test devient rouge.",
                    ],
                ],
                'cooperative-push-phone' => [
                    'name' => 'Numéro PUSH de la coopérative',
                    'file' => 'tests/Feature/Rechargement/CooperativePushPhoneTest.php',
                    'filter' => 'CooperativePushPhoneTest|FormatPhoneTest',
                    'type' => 'mixte',
                    'count' => 10,
                    'what' => "Le « Numéro PUSH Coopérative » affiché en tête de l'historique des "
                        . "rechargements POS (/rechargements/pos). C'est le numéro du PCA, gardé sur la "
                        . "fiche d'inscription de la coopérative, plus sa mise en forme à l'écran.",
                    'why' => "Le rapprochement entre les deux tables ne passe PAS par un id mais par le "
                        . "matricule, qui s'appelle « reference » d'un côté et « matricule » de l'autre. "
                        . "Une erreur de clé afficherait le numéro d'UNE AUTRE coopérative — un délégué "
                        . "rechargerait alors le mauvais compte.",
                    'guards' => [
                        "Vérifie que la fiche d'une autre coopérative n'est jamais retenue : c'est ce qui "
                            . "tomberait si on inversait les deux colonnes du rapprochement.",
                        "Vérifie qu'un phone_pca vide vaut null, pour que la vue masque le libellé au lieu "
                            . "d'afficher « Numéro PUSH Coopérative : » suivi de rien.",
                        "Vérifie qu'un numéro qui ne fait pas 10 chiffres est rendu tel quel, sans "
                            . "découpage trompeur.",
                    ],
                ],
                'purchase-total' => [
                    'name' => 'Montant total affiché d\'un achat',
                    'file' => 'tests/Unit/Purchase/DisplayTotalAmountTest.php',
                    'filter' => 'DisplayTotalAmountTest',
                    'type' => 'unit',
                    'count' => 4,
                    'what' => "Le total d'un achat, affiché à deux endroits : la colonne « Montant » de "
                        . "l'historique et la ligne « Montant total » du détail. Les deux passent par "
                        . "Purchase::displayTotalAmount().",
                    'why' => "Le total est désormais transmis par le mobile (total_amount_purchase), mais "
                        . "les achats antérieurs à ce champ ne l'ont pas. Sans repli sur la somme des sacs, "
                        . "TOUT l'historique afficherait 0.",
                    'guards' => [
                        "Vérifie qu'un total transmis à ZÉRO n'est pas confondu avec « absent » — sinon "
                            . "l'écran repartirait sur la somme des sacs et afficherait un montant faux.",
                        "Vérifie que les deux écrans lisent la même méthode, donc ne peuvent pas diverger.",
                    ],
                ],
                'mobile-money-gateway' => [
                    'name' => 'Achat Mobile Money — canal et montants',
                    'file' => 'tests/Feature/Api/PurchaseGatewayTest.php',
                    'filter' => 'PurchaseGatewayTest',
                    'type' => 'feature',
                    'count' => 21,
                    'what' => "L'enregistrement d'un achat payé sur un compte Mobile Money : le canal "
                        . "retenu, le numéro destinataire figé au moment de l'achat, et la répartition "
                        . "du montant total entre compte Mobile Money, carte push et espèces.",
                    'why' => "C'est de l'argent réel. Une erreur de canal ou de destinataire envoie les "
                        . "fonds au mauvais endroit ; une erreur de répartition fait croire à la "
                        . "coopérative qu'elle a versé des espèces qu'elle n'a jamais sorties.",
                    'guards' => [
                        "⚠️ DEUX CLIENTS PUSH, DEUX FAUX. Le test remplace Panelys\Push\Push (lié sous "
                            . "« push », résolu par la façade PanelysPush) ET App\Services\PanelysPushClient "
                            . "(résolu par son nom de classe, utilisé par le dépôt + versement Mobile Money). "
                            . "N'en remplacer qu'un laissait le VRAI client appeler la passerelle pendant la "
                            . "suite : huit tests tombaient en 400, sans que rien dans le message ne laisse "
                            . "deviner qu'un appel réseau était en cause.",
                        "Un test vérifie que le faux a RÉELLEMENT été appelé et que le versement atteint "
                            . "COMPLETED_PENDING_SETTLEMENT : sans lui, un 200 obtenu par un chemin où le "
                            . "versement n'aurait pas eu lieu satisferait quand même les tests voisins.",
                        "Refuse un achat dont le numéro destinataire ne correspond pas au numéro confirmé "
                            . "par OTP — sans ce garde-fou, un délégué pourrait glisser le sien.",
                        "Vérifie qu'un achat Mobile Money ne crédite JAMAIS la carte push.",
                        "Vérifie que la part espèces d'un achat Mobile Money est celle transmise par le "
                            . "mobile : elle valait le TOTAL de l'achat avant correction (l'ancien calcul "
                            . "« total − amount_push » n'a pas de sens quand le push n'est jamais crédité).",
                        "Vérifie que la part espèces est lue sous le nom « amount_cash », celui que le "
                            . "mobile envoie — et non « cash_amount », le nom de la COLONNE. Les mêmes mots "
                            . "dans l'ordre inverse : lire le mauvais laissait la part espèces vide.",
                        "Vérifie qu'une part espèces à ZÉRO est enregistrée telle quelle, et ne déclenche "
                            . "pas le repli : un achat réglé intégralement sans espèces est un cas normal.",
                    ],
                ],
                'farmers-archive' => [
                    'name' => 'Archive des producteurs — receiver_reference',
                    'file' => 'tests/Feature/Console/FarmersArchiveReceiverReferenceTest.php',
                    'filter' => 'FarmersArchiveReceiverReferenceTest',
                    'type' => 'feature',
                    'count' => 3,
                    'what' => "Le contenu du fichier JSON zippé que l'application mobile télécharge via "
                        . "/api/v1/farmers-archive : chaque producteur y porte un champ receiver_reference "
                        . "égal à son numéro Mobile Money ACTIF (null s'il n'en a aucun).",
                    'why' => "C'est ce champ que le mobile utilise comme destinataire d'un paiement Mobile "
                        . "Money. S'il est faux, absent, ou s'il retient un ANCIEN numéro, l'argent part "
                        . "vers le mauvais téléphone.",
                    'guards' => [
                        "Vérifie qu'un ancien numéro (statut inactif) n'est jamais retenu.",
                        "Vérifie que l'objet de la relation préchargée (active_mobile_money_number) ne fuite "
                            . "pas dans le JSON : seul receiver_reference doit porter l'information.",
                    ],
                ],
                'mobile-money-numbers' => [
                    'name' => 'Numéros Mobile Money d\'un producteur',
                    'file' => 'tests/Feature/Farmer/MobileMoneyNumbersManagementTest.php',
                    'filter' => 'MobileMoneyNumbersManagementTest',
                    'type' => 'feature',
                    'count' => 12,
                    'what' => "La modale « Numéro Mobile Money » de la liste des producteurs : l'historique "
                        . "des numéros, la règle « un seul actif à la fois », le cloisonnement par "
                        . "producteur — et la régénération automatique de l'archive ZIP de la délégation "
                        . "quand le numéro actif change.",
                    'why' => "Le numéro ACTIF est le destinataire des paiements Mobile Money. Deux numéros "
                        . "actifs en même temps, ou une archive laissée périmée, et l'argent part vers le "
                        . "mauvais téléphone. Voir farmers-archive pour le champ receiver_reference "
                        . "lui-même.",
                    'guards' => [
                        "Fige la règle « un seul numéro actif » au niveau du modèle ET de la modale.",
                        "Vérifie qu'on ne peut pas activer le numéro d'un AUTRE producteur depuis la modale.",
                        "⚠️ L'ARCHIVE EST RELANCÉE AUX DEUX BOUTS — activation ET désactivation. Les deux "
                            . "changent le receiver_reference ; ne traiter que la désactivation laisserait "
                            . "le fichier périmé après une activation.",
                        "⚠️ UNE ACTION QUI NE CHANGE RIEN NE RELANCE RIEN. activate() sort immédiatement si "
                            . "le numéro est déjà actif : sans la vérification d'état posée dans la modale, "
                            . "un double clic lancerait une régénération intégrale pour aucun changement.",
                        "⚠️ L'UNICITÉ DU TRAVAIL PORTE SUR LA DÉLÉGATION, PAS LE DÉPARTEMENT. zip:farmer "
                            . "reçoit un département mais produit UN SEUL fichier pour toute la délégation "
                            . "régionale. Sans cette clé, nettoyer dix numéros lancerait dix régénérations "
                            . "intégrales du même fichier.",
                        "⚠️ UN DÉPARTEMENT NON RÉSOLU NE LANCE RIEN. zip:farmer fait "
                            . 'Departement::whereName(...)->first()->delegation_id SANS contrôle : un '
                            . "département vide ou absent de la table tue la commande sur un « property on "
                            . "null ». Dans une file d'attente personne ne le voit — l'utilisateur a juste "
                            . "un fichier qui ne se met jamais à jour. Cas réel : la table departements est "
                            . "VIDE en local.",
                        "⚠️ TOUS CES TESTS FONT Queue::fake(), ET CE N'EST PAS UN RÉFLEXE. phpunit.xml "
                            . "impose QUEUE_CONNECTION=sync : sans cela, chaque test lancerait réellement "
                            . "zip:farmer — parcours de tous les producteurs, écriture d'un JSON et d'un ZIP.",
                    ],
                ],
                'mobile-money-otp-send' => [
                    'name' => "Envoi de l'OTP Mobile Money",
                    'file' => 'tests/Feature/Api/MobileMoneyOtpSendTest.php',
                    'filter' => 'MobileMoneyOtpSendTest',
                    'type' => 'feature',
                    'count' => 13,
                    'what' => "POST /api/v1/mobile-money/otp/send : à qui part le code, ce que contient le "
                        . "SMS, ce que contient la RÉPONSE, et tous les refus (numéro déjà pris, "
                        . "producteur inconnu, envoi en rafale, panne de la passerelle, appel non "
                        . "authentifié).",
                    'why' => "Avant qu'un franc ne parte, on veut la preuve que le PRODUCTEUR a bien "
                        . "désigné ce numéro Mobile Money. Le code part donc sur SON téléphone, jamais sur "
                        . "le numéro saisi : envoyer le code au numéro à confirmer ne prouverait que la "
                        . "détention d'une SIM.",
                    'guards' => [
                        "⚠️ LA RÉPONSE NE CONTIENT PAS LE CODE PAR DÉFAUT. S'il y figurait, le délégué le "
                            . "lirait sans que le producteur ait rien reçu, et confirmerait le numéro tout "
                            . "seul — y compris le sien. Toute la sécurité du dispositif tient à cette "
                            . "absence.",
                        "Le réglage OTP_EXPOSE_CODE ajoute le code à la réponse POUR LA RECETTE : les "
                            . "testeurs déroulent le parcours sans attendre un SMS ni disposer du téléphone "
                            . "du producteur. Le mobile n'affiche pas ce champ.",
                        "⚠️ ET SURTOUT : ce réglage est SANS EFFET en production, garanti par un second "
                            . "test. Un OTP_EXPOSE_CODE=true qui y arriverait par erreur — copie d'un .env "
                            . "de QA — n'exposerait rien. Sans cette seconde condition, la panne serait "
                            . "invisible : un champ de plus dans la réponse, rien qui plante, et le "
                            . "dispositif vidé de son sens en silence.",
                        "Le code part au téléphone du PRODUCTEUR, pas au numéro Mobile Money saisi — "
                            . "inverser les deux variables ne casserait aucun test de forme.",
                        "Un seul destinataire : un numéro en dur qui se glisserait dans l'envoi serait "
                            . "attrapé.",
                        "Une panne de la passerelle est annoncée franchement (502) : sans quoi on "
                            . "répondrait « code envoyé » et le délégué attendrait, avec le producteur, un "
                            . "SMS qui n'arrivera jamais.",
                        "Un appel non authentifié est refusé. Le groupe « v1/ » de routes/api.php ne porte "
                            . "AUCUN middleware d'authentification : chaque contrôleur doit le déclarer "
                            . "lui-même, et l'oublier rend l'endpoint public — n'importe qui ferait envoyer "
                            . "des SMS à n'importe qui, aux frais de la plateforme.",
                    ],
                ],

                'mobile-money-archive' => [
                    'name' => 'Numéro Mobile Money → archive ZIP (chaîne complète)',
                    'file' => 'tests/Feature/Farmer/MobileMoneyArchiveRegenerationTest.php',
                    'filter' => 'MobileMoneyArchiveRegenerationTest',
                    'type' => 'feature',
                    'count' => 4,
                    'what' => "La chaîne ENTIÈRE : clic dans la modale -> travail en file -> commande "
                        . "zip:farmer -> fichier ZIP réellement écrit, dont on relit le JSON pour vérifier "
                        . "le receiver_reference.",
                    'why' => "Le test frère (mobile-money-numbers) fait Queue::fake() : il prouve qu'un "
                        . "travail PART, pas qu'il ABOUTIT. Tout ce qui suit le dispatch — résolution du "
                        . "département vers la délégation, écriture du ZIP — restait non vérifié. Or c'est "
                        . "là qu'est le piège : une erreur dans un worker ne remonte à PERSONNE, "
                        . "l'utilisateur a juste un fichier qui ne se met jamais à jour.",
                    'guards' => [
                        "⚠️ CES TESTS NE FONT PAS Queue::fake(), CONTRAIREMENT À L'AUTRE FICHIER. Avec "
                            . "QUEUE_CONNECTION=sync, zip:farmer s'exécute pour de vrai et produit son "
                            . "fichier ; Storage::fake() intercepte seulement l'écriture finale.",
                        "Vérifie le contenu RELU DANS LE ZIP, pas une variable en mémoire : désactiver met "
                            . "receiver_reference à null, activer y met le NOUVEAU numéro.",
                        "Rend visible que l'archive couvre TOUTE LA DÉLÉGATION, pas le seul producteur "
                            . "modifié — ce qui justifie que l'unicité du travail porte sur la délégation.",
                        "Vérifie qu'un département non résolu n'écrit AUCUNE archive et ne casse rien, "
                            . "tandis que le changement de statut, lui, a bien lieu : la garde ne doit "
                            . "bloquer que la régénération, pas l'action de l'utilisateur.",
                        "⚠️ L'EXTENSION « zip » EST INDISPENSABLE À CES TESTS. Elle manquait au PHP du "
                            . "PATH (C:\\tools\\php83), qui les faisait donc SAUTER en silence — un "
                            . "« php artisan test » annonçait « 4 skipped » et personne ne les exécutait. "
                            . "Elle est désormais activée (« extension=zip » dans C:\\tools\\php83\\php.ini, "
                            . "au même titre que pdo_mysql), et ils tournent avec la suite. "
                            . "⚠️ Conséquence bien plus large que les tests : un worker "
                            . "« php artisan horizon » lancé avec un PHP dépourvu de cette extension ne "
                            . "produira JAMAIS d'archive — ni de fichier Excel, qui est aussi un zip.",
                        "⚠️ NON COUVERT : la VOLUMÉTRIE. Ces tests tournent sur deux producteurs. La durée "
                            . "du traitement, la mémoire (worker limité à 128 Mo) et le timeout ne se "
                            . "mesurent qu'en QA, sur une délégation réelle.",
                    ],
                ],
                'farmer-filtre-departement-delegation' => [
                    'name' => "Producteurs — département en liste, délégation en cascade",
                    'file' => 'tests/Feature/Farmer/FarmerFiltreDepartementDelegationTest.php',
                    'filter' => 'FarmerFiltreDepartementDelegationTest',
                    'type' => 'feature',
                    'count' => 15,
                    'what' => "Sur la recherche multicritère des producteurs : « Département » est une "
                        . "liste déroulante alimentée par le référentiel « departements », un critère "
                        . "« Délégation régionale » s'y ajoute, et choisir la délégation réduit la "
                        . "liste des départements à ceux qui lui appartiennent. Plus le filtrage "
                        . "lui-même, la combinaison des deux critères en ET, et qui se voit proposer "
                        . "quoi.",
                    'why' => "Le département se saisissait au clavier : il fallait connaître "
                        . "l'orthographe exacte du référentiel pour obtenir un résultat, et rien ne "
                        . "disait quelles valeurs existaient. La délégation, elle, n'était pas "
                        . "filtrable du tout sur cet écran.",
                    'guards' => [
                        "\U0001F534 « departements.delegation_id » NE CONTIENT PAS LA CLÉ PRIMAIRE DE LA "
                            . "DÉLÉGATION. Il contient son « identifier » — « 07 » pour DIVO — alors que la "
                            . "clé primaire est un UUID, et la migration déclare pourtant une clé "
                            . "étrangère vers « delegations.id ». Joindre sur « id » ne lève AUCUNE "
                            . "erreur : la jointure ne ramène rien, et l'écran affiche une liste de "
                            . "départements vide qu'on prend pour une absence de données.",
                        "\U0001F534 LE FILTRE NE PASSE PAS PAR « farmers.delegation », QUI EXISTE POURTANT. "
                            . "Cette colonne est incomplète : 33 386 producteurs sur 248 034 à NULL en base "
                            . "de développement. Pour la seule délégation de DIVO, filtrer dessus rend "
                            . "19 641 producteurs là où le référentiel en rattache 22 994 — plus de trois "
                            . "mille producteurs, pourtant pourvus d'un département, absents d'une liste "
                            . "censée montrer leur délégation. Un test met en scène exactement ce cas.",
                        "⚠️ CHANGER DE DÉLÉGATION EFFACE UN DÉPARTEMENT DEVENU INVALIDE. Sans cela, la "
                            . "valeur disparaît de la liste déroulante mais RESTE dans filterValues et "
                            . "part au filtrage : l'utilisateur lit « Tous les départements » et reçoit "
                            . "les producteurs d'un seul, sans aucun signal.",
                        "⚠️ LE DÉPARTEMENT SE COMPARE DÉSORMAIS À L'IDENTIQUE, et non plus par préfixe. "
                            . "Le préfixe avait un sens pour une saisie au clavier ; avec une liste, il "
                            . "deviendrait dangereux — choisir « BUYO » ramènerait aussi « BUYOKRO ». "
                            . "farmer-search a été mis à jour en conséquence.",
                        "⚠️ **LE CONSEIL DOIT AVOIR LE FILTRE DE DÉLÉGATION.** C'est un profil NATIONAL, "
                            . "il se range avec l'administrateur, le développeur et l'agent Panelys. Le "
                            . "profil borné à UNE délégation, c'est DELEGATION — qui ne se voit pas "
                            . "proposer le critère, mais dont la liste de départements reste quand même "
                            . "bornée à sa délégation.",
                        "⚠️ UNE DÉLÉGATION INCONNUE NE REND RIEN, au lieu d'être ignorée : ignorer un "
                            . "critère qu'on ne sait pas résoudre afficherait la liste entière sous un "
                            . "filtre que l'utilisateur croit appliqué.",
                        "⚠️ LE SERVICE N'EXIGE PAS UNE CHAÎNE pour l'identifiant de délégation. Un "
                            . "« is_string() » y écartait silencieusement l'objet Uuid que rend un modèle "
                            . "fraîchement créé : le critère était ignoré et la liste rendue PLUS LARGE "
                            . "que demandée. Piège rencontré en écrivant ces tests.",
                        "⚠️ L'EXPORT SUIT SANS RIEN AJOUTER : FarmerExportService reprend la requête de "
                            . "FarmerListService, et FarmerTable transmet advancedFilters au job. Les "
                            . "deux nouveaux critères voyagent donc jusqu'au fichier.",
                    ],
                ],

                'kpi-poids-et-fraicheur' => [
                    'name' => "Statistiques KPI — un poids réel, et des chiffres du jour",
                    'file' => 'tests/Feature/Api/MobileStatisticsPoidsEtFraicheurTest.php',
                    'filter' => 'MobileStatisticsPoidsEtFraicheurTest',
                    'type' => 'feature',
                    'count' => 6,
                    'what' => "Le poids rendu par l'API est la somme de purchase_items.weight et non "
                        . "un montant divisé par un prix ; une période sans achat rend zéro et non "
                        . "null ; aucun onglet ne se met en cache plus de 300 secondes ; et la vue "
                        . "affiche la DATE du cache en signalant une entrée écrite un autre jour.",
                    'why' => "Deux défauts constatés sur des captures de production, tous deux "
                        . "invisibles à l'usage : la carte « Cacao Trace » affichait 11 429 T quand "
                        . "le tableau de bord en annonçait 48 621, et l'onglet « Campagne "
                        . "principale » servait depuis sept jours des chiffres du 14 septembre.",
                    'guards' => [
                        "\U0001F534 LA CARTE « CACAO TRACE » NE LISAIT AUCUN POIDS. Elle divisait un "
                            . "MONTANT par 2 800 FCFA/kg, prix écrit en dur dans le JavaScript de la vue. "
                            . "Vérifiable sur la capture : 32 001 360 376 ÷ 2 800 ÷ 1 000 = 11 429,06, "
                            . "exactement la valeur affichée. La carte devenait fausse dès que le prix "
                            . "campagne s'écartait de 2 800, et elle était structurellement fausse pour "
                            . "le café.",
                        "⚠️ LE DÉCOR DU TEST N'EST PAS À 2 800 FCFA/kg, ET C'EST TOUT SON INTÉRÊT. À ce "
                            . "prix-là, l'ancien calcul et le nouveau donneraient le même nombre et le "
                            . "test passerait au vert sur le code défectueux. Il vend donc 1 000 kg à "
                            . "5 000 FCFA/kg et vérifie que le poids rendu n'est PAS le montant divisé.",
                        "\U0001F534 L'ONGLET « CAMPAGNE PRINCIPALE » ÉTAIT CACHÉ 15 552 000 s, SOIT SIX "
                            . "MOIS, contre 300 s pour tous les autres. Ce n'était pas un écran lent, "
                            . "c'était un écran qui MENTAIT : une durée de vie longue parie sur un "
                            . "mécanisme extérieur (KpiStatisticsWarmer) qui maintient l'entrée à jour ; "
                            . "quand ce pari est perdu, elle affiche des chiffres périmés comme s'ils "
                            . "étaient du jour.",
                        "⚠️ NE PAS RÉTABLIR L'EXCEPTION « POUR SOULAGER LA BASE ». Le calcul de cet "
                            . "onglet est long, et c'est précisément le travail du rafraîchissement de "
                            . "fond de le refaire avant expiration. S'il ne tourne pas, le bon symptôme "
                            . "est la lenteur, pas le mensonge.",
                        "\U0001F534 L'HORODATAGE N'IMPRIMAIT QUE L'HEURE (toLocaleTimeString). Un cache "
                            . "vieux d'une minute et un cache vieux d'une semaine s'affichaient à "
                            . "l'identique — « Mis en cache à 14:05:34 » dans les deux cas. C'est ce qui "
                            . "a rendu le gel indétectable pendant sept jours.",
                        "⚠️ DEUX TESTS LISENT LE FICHIER DE VUE plutôt qu'un résultat, faute de pouvoir "
                            . "exécuter le JavaScript ici. C'est assumé : le défaut vivait dans une ligne "
                            . "de script que rien côté PHP n'atteignait, et c'est exactement ce qui l'a "
                            . "rendu durable.",
                        "⚠️ L'ANCIENNE EXPRESSION N'EST RECOPIÉE NULLE PART DANS LA VUE, commentaires "
                            . "compris : le test cherche sa trace dans le fichier, la citer le rendrait "
                            . "rouge à jamais. Le commentaire de la vue le dit sur place.",
                        "🔴 PIÈGE RENCONTRÉ ICI : LA SUITE AFFICHAIT « 6 passed » PUIS MOURAIT EN "
                            . "FATAL, CODE DE SORTIE 255. Les observateurs d'achat recalculent le hash via "
                            . "register_shutdown_function(), donc à l'EXTINCTION DE PHP — après tous les "
                            . "tests, après le rollback et après la destruction du conteneur, où "
                            . "Purchase::find() n'a plus de connexion à résoudre. D'où le trait "
                            . "NeutralizesShutdownObservers. Du rouge INVISIBLE : toujours vérifier le vrai "
                            . "code de sortie, jamais seulement l'affichage.",
                        "⚠️ CE QUI N'EST PAS CORRIGÉ ICI : la route KPI n'est toujours pas "
                            . "authentifiée, elle n'applique donc ni spéculation ni périmètre de rôle. "
                            . "Les écarts restants entre les deux écrans viennent de là — voir le "
                            . "rapport d'analyse.",
                    ],
                ],

                'tableau-bord-especes-campagnes' => [
                    'name' => "Tableau de bord — Espèces suit les campagnes de la spéculation",
                    'file' => 'tests/Feature/Dashboard/EspecesSuitLesCampagnesTest.php',
                    'filter' => 'EspecesSuitLesCampagnesTest',
                    'type' => 'feature',
                    'count' => 6,
                    'what' => "La ligne « Espèces » de la carte « Montants (FCFA) » se borne à la "
                        . "campagne sélectionnée, comme « Montant total acheté » ; sans campagne "
                        . "imposée, les deux couvrent le même ensemble. Plus le cloisonnement, et "
                        . "le fait qu'une part ne dépasse jamais son tout.",
                    'why' => "Pour un profil sans coopérative, « Espèces » se bornait à "
                        . "« years.state = 1 » SANS reprendre le filtre produit : elle ajoutait donc "
                        . "le café au cacao pendant que le total se bornait à la campagne "
                        . "sélectionnée. En QA comme en production, il y a toujours exactement deux "
                        . "campagnes en cours — une cacao, une café.",
                    'guards' => [
                        "\U0001F534 UNE LIGNE QUI DÉPASSAIT LE TOTAL DONT ELLE EST UNE PART. Observé en "
                            . "QA : 4 556 500 FCFA d'espèces sous un total acheté de 2 325 600 FCFA. Rien "
                            . "ne le signalait — les deux nombres sont plausibles pris séparément, il faut "
                            . "les rapprocher pour voir que l'un déborde l'autre.",
                        "⚠️ LE FILTRE « users.type = delegue » EST CONSERVÉ POUR LES SEULS "
                            . "ADMINISTRATEURS DE COOPÉRATIVE. Le retirer ferait AUGMENTER le montant lu "
                            . "par chaque coopérative du jour au lendemain : c'est une décision métier, "
                            . "distincte de la correction de période appliquée ici, et CashPaidStatsTest "
                            . "le documente comme voulu. Tant qu'il est là, « Espèces » n'est pas une "
                            . "part du total pour ces profils — dernier écart connu de cette carte.",
                        "⚠️ CES TESTS NE PRÉTENDENT PAS que la carte s'additionne au total acheté. Elle "
                            . "ne le peut pas : le total contient aussi les impayés SANS dépôt-vente — des "
                            . "ventes directes en attente — que la carte n'affiche pas, par choix "
                            . "explicite. Ce qui est figé est plus modeste : mêmes achats, mêmes "
                            . "campagnes, même cloisonnement.",
                        "⚠️ LES BRANCHES « CONSEIL » RECOPIÉES À LA MAIN comparaient "
                            . "« users.agribusiness_id » à un identifiant NUL — le tableau de bord effaçant "
                            . "la coopérative de session pour les profils nationaux — et « = NULL » ne "
                            . "correspond à aucune ligne en SQL. Le Conseil lisait 0 FCFA sur une carte "
                            . "censée porter le pays. Le cloisonnement passe désormais par "
                            . "limiterAuPerimetre(), écrit une seule fois.",
                    ],
                ],

                'tableau-bord-filtre-tout-deux-speculations' => [
                    'name' => "Tableau de bord — « Tout » couvre le cacao ET le café",
                    'file' => 'tests/Feature/Dashboard/FiltreToutCouvreLesDeuxSpeculationsTest.php',
                    'filter' => 'FiltreToutCouvreLesDeuxSpeculationsTest',
                    'type' => 'feature',
                    'count' => 7,
                    'what' => "Quand le filtre produit vaut « Tout » — ou qu'aucun produit n'a "
                        . "encore été choisi — les trois cartes financières (« Montant total "
                        . "acheté », « Espèces », « Push ») additionnent les DEUX campagnes en "
                        . "cours. Et, symétriquement, un produit choisi reste borné à ce produit : "
                        . "la correction ne doit rien élargir au cas nominal.",
                    'why' => "En QA comme en production, il y a TOUJOURS exactement deux campagnes "
                        . "en cours : une cacao et une café. Sur « Tout », le sélecteur ne trouve "
                        . "aucune campagne correspondante et range « year_id = 0 » en session ; "
                        . "GetSelectedYear traduit ce zéro par « la campagne CACAO ». Les trois "
                        . "cartes ne montraient donc que le cacao.",
                    'guards' => [
                        "\U0001F534 LE CAFÉ DISPARAISSAIT SANS LE MOINDRE SIGNE. Le montant affiché "
                            . "restait un vrai total cacao, parfaitement plausible — simplement "
                            . "incomplet. Un chiffre faux qui a l'air juste ne se découvre que par "
                            . "hasard : aucune alerte, aucun zéro, aucun écart visible à l'écran.",
                        "⚠️ CE TEST PASSE PAR LE CONTRÔLEUR, ET C'EST DÉLIBÉRÉ. Le défaut n'est pas "
                            . "dans StatsService, qui sait déjà couvrir toutes les campagnes en cours "
                            . "quand on ne lui impose rien : c'est le contrôleur qui lui imposait une "
                            . "campagne, toujours. Un test écrit au niveau du service serait resté VERT "
                            . "pendant que l'écran montrait un chiffre amputé.",
                        "⚠️ NE PAS « CORRIGER » PLUTÔT GetSelectedYear. Cette action est appelée "
                            . "depuis une vingtaine d'endroits (modèles, tables Livewire, stocks) qui "
                            . "attendent tous un objet Year et feraient une erreur fatale sur null. La "
                            . "décision « aucune campagne imposée » se prend dans "
                            . "StatsController::campagneDesCartesFinancieres(), au seul endroit qui "
                            . "sait de quelle carte il s'agit.",
                        "⚠️ LA CORRECTION FAIT AUGMENTER LES MONTANTS LUS SUR « TOUT », du montant du "
                            . "café. C'est attendu, et il faut le dire avant la mise en QA : sinon la "
                            . "correction sera prise pour une anomalie.",
                        "🐞 TROUVÉ EN ÉCRIVANT CE TEST : « session()->get('year_id') == 0 » dans "
                            . "GetSelectedYear compare un identifiant UUID à l'entier zéro. En PHP 8 "
                            . "c'est faux, donc sans effet ; en PHP 7 la comparaison « 'abc' == 0 » "
                            . "valait VRAI, et TOUTE campagne aurait été remplacée par le cacao. Le "
                            . "projet annonce encore PHP 7.3 en compatibilité — à surveiller.",
                        "⚠️ « Push » A ÉTÉ RÉÉCRIT au passage : ses quatre requêtes en SQL brut ne "
                            . "disaient pas la même chose selon le profil — un administrateur de "
                            . "coopérative sur « Tout » obtenait les deux campagnes, un profil national "
                            . "une seule. Il suit désormais la forme de purchasedAmount() et le "
                            . "cloisonnement de limiterAuPerimetre().",
                    ],
                ],

                'tableau-bord-total-achete-especes-plus-push' => [
                    'name' => "Tableau de bord — « Montant total acheté » = Espèces + Push",
                    'file' => 'tests/Feature/Dashboard/MontantTotalAcheteEstEspecesPlusPushTest.php',
                    'filter' => 'MontantTotalAcheteEstEspecesPlusPushTest',
                    'type' => 'feature',
                    'count' => 7,
                    'what' => "La carte « Montant total acheté » vaut EXACTEMENT la somme des deux "
                        . "lignes affichées sous elle : les achats réglés en espèces et par Push, "
                        . "sur la campagne en cours de la spéculation choisie — « Tout » "
                        . "additionnant les deux spéculations. Les achats non réglés n'y entrent "
                        . "pas. Le test fige aussi la règle INVERSE de la ligne « Dépôt-vente "
                        . "(Non réglé) », qui, elle, couvre toutes les campagnes.",
                    'why' => "Règle métier posée le 30/09/2026. La carte sommait "
                        . "« purchase_items.amount » SANS AUCUN FILTRE DE STATUT : elle contenait "
                        . "donc aussi ce qui restait dû, dépôts-vente ET impayés ordinaires. Cette "
                        . "dernière catégorie n'était portée par AUCUNE ligne de l'écran, d'où "
                        . "l'égalité impossible que tout le monde refaisait de tête : "
                        . "« Espèces + Push + Dépôt-vente ≠ Montant total acheté ».",
                    'guards' => [
                        "⚠️ C'EST UN CHANGEMENT DE DÉFINITION, PAS UNE CORRECTION DE BUG. Le montant "
                            . "affiché va BAISSER en QA comme en production, de tout ce qui n'est pas "
                            . "encore réglé. Il faut le dire avant la mise en recette, sinon la "
                            . "correction sera prise pour une anomalie.",
                        "⚠️ LE TOTAL APPELLE LES DEUX MÉTHODES, IL NE RECOPIE PAS LEURS REQUÊTES. "
                            . "C'est ce qui garantit l'égalité à l'écran : toute divergence future — "
                            . "un filtre de profil, une règle de statut — s'applique aux trois cartes "
                            . "d'un coup, au lieu de rouvrir l'écart qu'on referme ici.",
                        "⚠️ LA LIGNE « DÉPÔT-VENTE » NE SUIT PAS LA MÊME RÈGLE, ET C'EST VOULU. Une "
                            . "dette ne s'éteint pas quand la campagne se ferme : elle couvre toutes "
                            . "les campagnes de la spéculation. C'est la seule ligne de la carte dans "
                            . "ce cas, et c'est pour cela qu'elle est figée ici, à côté du total.",
                        "⚠️ LE TEST UTILISE UN PROFIL « CONSEIL », PAS « DEVELOPER ». Les deux voient "
                            . "le pays entier et prennent le même chemin, mais le profil développeur "
                            . "se reconnaît par un RÔLE, donc par des lignes de permissions qui vivent "
                            . "en base et diffèrent d'un environnement à l'autre — un test qui s'y "
                            . "appuierait serait vert ou rouge selon la machine.",
                    ],
                ],

                'tableau-bord-depot-vente-non-regle' => [
                    'name' => "Tableau de bord — Dépôt-vente (Non réglé) compte tout le pays",
                    'file' => 'tests/Feature/Dashboard/DepotVenteNonRegleTest.php',
                    'filter' => 'DepotVenteNonRegleTest',
                    'type' => 'feature',
                    'count' => 15,
                    'what' => "La troisième ligne de la carte « Montants (FCFA) ». Un profil national "
                        . "additionne les dépôts-vente non réglés de TOUTES les coopératives ; une "
                        . "coopérative reste bornée à la sienne, une délégation à sa délégation, et "
                        . "une coopérative consultée l'emporte sur tout. Plus : un achat PAYE n'est "
                        . "pas compté, un achat sans dépôt-vente non plus, un achat portant "
                        . "PLUSIEURS dépôts-vente ne compte qu'une fois, et un zéro réel se "
                        . "distingue d'une erreur. La carte porte sur TOUTES les campagnes de la "
                        . "spéculation choisie — « Tout » additionnant les deux — et sa requête ne "
                        . "joint ni « users » ni « years » pour un profil national.",
                    'why' => "La carte affichait 0 pour tout profil national, et ce 0 était écrit EN "
                        . "DUR : la méthode exigeait une coopérative et sortait avant d'exécuter la "
                        . "moindre requête. Les deux autres lignes de la même carte, « Espèces » et "
                        . "« Push », affichaient bien les montants du pays.",
                    'guards' => [
                        "\U0001F534 LE ZÉRO N'ÉTAIT PAS UNE MESURE. « if (! \$agribusinessId) return '0' » "
                            . "sortait avant toute requête, et viewedAgribusinessId() ne rend une valeur "
                            . "que si l'utilisateur EST rattaché à une coopérative ou en CONSULTE une. "
                            . "Un zéro entouré de deux montants réels ne se lit pas comme un défaut : il "
                            . "se lit comme une information. C'est ce qui l'a rendu durable.",
                        "\U0001F534 TOUTES LES CAMPAGNES, ET NON LA SEULE CAMPAGNE EN COURS. Un dépôt-vente "
                            . "non réglé reste dû quand la campagne se ferme : le borner à "
                            . "« years.state = 1 » faisait disparaître de l'écran une dette bien réelle, "
                            . "et remettait le montant à zéro à chaque ouverture de campagne sans que "
                            . "rien n'ait été payé. C'est la seule carte du tableau de bord dans ce cas, "
                            . "et c'est assumé : les autres répondent à « combien sur cette campagne ? », "
                            . "celle-ci à « combien reste-t-il dû ? ».",
                        "\U0001F534 LA SOMME DES TROIS LIGNES N'ÉGALE PAS « MONTANT TOTAL ACHETÉ », et aucun "
                            . "de ces tests ne le prétend. Trois raisons cumulées, mesurées sur la base de "
                            . "développement : (1) cette carte porte sur toutes les campagnes quand le "
                            . "total porte sur la campagne sélectionnée ; (2) il manque une quatrième "
                            . "ligne, les impayés SANS dépôt-vente — 6 779 244 FCFA là où les impayés "
                            . "avec dépôt-vente pèsent 1 571 445 ; (3) « purchases.cash_amount » et "
                            . "« amount_push » ne se réconcilient pas avec « purchase_items.amount » : "
                            . "leur somme vaut 7 912 952 quand les achats marqués PAYE n'en totalisent "
                            . "que 4 095 699. Ne pas « faire tomber » l'égalité en bricolant une des "
                            . "lignes.",
                        "⚠️ LA RAPIDITÉ EST UNE PROPRIÉTÉ TESTÉE, pas une intention. La requête ne joint "
                            . "« users » que si le périmètre l'exige — un profil national n'en a aucun "
                            . "besoin — et « years » que si une spéculation est choisie. Un test lit la "
                            . "requête émise pour figer cela : sur tout l'historique, une jointure "
                            . "inutile coûte un balayage complet.",
                        "\U0001F534 « depotventes » N'AVAIT AUCUN INDEX hors sa clé primaire : la migration "
                            . "de création déclare « purchase_id » sans clé étrangère, donc sans index "
                            . "implicite. Or toutes les questions posées à cette table partent de "
                            . "« purchase_id ». L'index a été ajouté "
                            . "(idx_depotventes_purchase_id) ; avec lui, le plan part de « depotventes » "
                            . "et remonte par index jusqu'à la clé primaire des achats, sans balayage.",
                        "⚠️ LA DÉFINITION EST CELLE DE L'ÉCRAN DES ACHATS, et c'est un choix : un achat "
                            . "est un dépôt-vente non réglé quand il porte une ligne dans « depotventes » "
                            . "ET que « purchases.status » vaut IMPAYE, NULL ou vide. C'est mot pour mot "
                            . "la règle de backend/purchase/origin.blade.php, qui affiche alors « PAIEMENT "
                            . "NON EFFECTUÉ » + « DEPOT VENTE ». Le tableau de bord doit totaliser ce que "
                            . "cette liste montre, sinon les deux écrans se contredisent.",
                        "⚠️ « depotventes.status » N'EST PAS LE MARQUEUR RETENU ICI, bien qu'il existe et "
                            . "serve ailleurs (liste des dépôts-vente à régler, carte POIDS voisine, "
                            . "relance par courriel). Les deux marqueurs sont écrits ENSEMBLE au règlement "
                            . "— PaiementDepotVente pose status = 1 puis purchase->status = 'PAYE' — mais "
                            . "en DEUX écritures sans transaction : ils peuvent donc diverger. Cette carte "
                            . "étant une carte de MONTANTS, à côté d'Espèces et Push, c'est le statut du "
                            . "PAIEMENT qui y fait foi.",
                        "\U0001F534 LES MONTANTS ÉTAIENT MULTIPLIÉS. Un achat peut porter PLUSIEURS lignes "
                            . "dans « depotventes » — deux achats en comptent 5 et 7 rien qu'en base de "
                            . "développement — et l'ancienne requête JOIGNAIT la table : le montant de "
                            . "l'achat aux sept lignes était compté SEPT FOIS. Le dépôt-vente est "
                            . "désormais un whereExists, qui répond oui ou non sans dupliquer de ligne. "
                            . "Le zéro national masquait ce défaut ; les profils coopérative, eux, "
                            . "lisaient déjà un total gonflé.",
                        "\U0001F534 LE GROUPE DE « OU » EST OBLIGATOIREMENT IMBRIQUÉ. Les trois conditions "
                            . "de statut sont reliées par OR ; posées à plat, elles sortiraient du "
                            . "cloisonnement, car AND lie plus fort que OR en SQL — « coopérative = X AND "
                            . "statut = IMPAYE OR statut IS NULL » rendrait les achats NULL de TOUTES les "
                            . "coopératives. C'est la fuite classique de ce projet. Le test la met en "
                            . "scène au lieu de lire la requête.",
                        "⚠️ **CONSEIL EST UN PROFIL NATIONAL, PAS RÉGIONAL**, et AUCUNE des aides "
                            . "isAdmin() / isDeveloper() / isPanelysAgent() ne le couvre : il est donc "
                            . "testé par son `type`. C'est ce qui l'a déjà fait tomber dans la branche "
                            . "« coopérative » ailleurs dans StatsService, avec un écran vide à la clé.",
                        "⚠️ ÉLARGIR LA VUE NATIONALE NE DOIT PAS ÉLARGIR LES AUTRES. C'est le risque "
                            . "propre à cette correction : en retirant l'exigence de coopérative, on "
                            . "touche au seul endroit qui bornait la requête. Trois tests gardent le "
                            . "cloisonnement (coopérative, délégation, coopérative consultée) et un "
                            . "quatrième vérifie que la dernière branche FERME.",
                        "⚠️ UNE ERREUR NE REND PLUS « 0 » MAIS UN TIRET. L'ancien catch journalisait puis "
                            . "rendait '0' : une panne et une absence de dépôt-vente s'affichaient à "
                            . "l'identique. Le catch attrape désormais \\Throwable et non \\Exception — une "
                            . "\\Error passait à travers et remontait en 500 sur l'appel AJAX.",
                        "⚠️ UN ZÉRO RÉEL RESTE UN ZÉRO : sum() rend 0 et non null quand aucune ligne ne "
                            . "répond. Sans ce test, un futur « ?: '—' » posé par prudence afficherait "
                            . "une erreur là où zéro est la bonne réponse.",
                        "⚠️ PIÈGE DE FABRIQUE : « status » N'EST PAS DANS \$fillable DE Depotvente. Le "
                            . "passer à create() ne lève rien, Eloquent l'écarte en silence et la colonne "
                            . "prend son défaut '0' — un test voulant poser '1' serait vert en ne "
                            . "mesurant plus rien. Le montage l'affecte après coup. « farmer_id » et "
                            . "« due_date » sont par ailleurs obligatoires en base, sans défaut.",
                    ],
                ],

                'farmer-search' => [
                    'name' => 'Recherche de producteurs — cloisonnement et volumétrie',
                    'file' => 'tests/Feature/Farmer/FarmerTableSearchTest.php',
                    'filter' => 'FarmerTableSearchTest',
                    'type' => 'feature',
                    'count' => 16,
                    'what' => "La liste des producteurs (FarmerTable) : qui voit quoi selon son profil "
                        . "(coopérative, délégation, administrateur, développeur), la recherche générale "
                        . "et les cinq critères nommés du filtre avancé — matricule, nom, prénom, "
                        . "téléphone et département.",
                    'why' => "Il y a plus d'UN MILLION de producteurs en production. Cet écran est à la "
                        . "fois le plus exposé en volume et le plus sensible en confidentialité : chaque "
                        . "coopérative ne doit voir que ses propres producteurs.",
                    'guards' => [
                        "🔐 FUITE DE DONNÉES CORRIGÉE : les « orWhere » de la recherche n'étaient pas "
                            . "groupés. Comme AND lie plus fort que OR, taper un nom ou un numéro faisait "
                            . "SORTIR la requête du cloisonnement et affichait les producteurs des autres "
                            . "coopératives — sans erreur, sans message. Quatre tests gardent cette porte "
                            . "(téléphone, nom, matricule, filtre avancé).",
                        "Vérifie qu'une délégation reste bornée à sa délégation, y compris en recherchant.",
                        "Fige la recherche par PRÉFIXE (« terme% ») : le « %terme% » d'avant interdisait "
                            . "l'usage des index et balayait le million de lignes à chaque frappe. "
                            . "⚠️ LE DÉPARTEMENT FAIT DÉSORMAIS EXCEPTION : devenu une liste déroulante, "
                            . "il reçoit un nom exact et se compare à l'identique — voir "
                            . "farmer-filtre-departement-delegation.",
                        "Vérifie qu'un critère laissé vide n'est pas appliqué — sinon la liste se viderait "
                            . "sans que l'utilisateur comprenne pourquoi.",
                        "Couvre les QUATRE profils, y compris administrateur et développeur, qui ne "
                            . "l'étaient pas. C'est ce filet qui a permis de réécrire le cloisonnement "
                            . "(EXISTS imbriqués → une seule condition avec jointures) en prouvant que "
                            . "QUI voit QUOI n'avait pas bougé — la seule chose qu'une optimisation n'a "
                            . "pas le droit de changer.",
                        "⚠️ DÉPARTEMENT ≠ DÉLÉGATION. Le critère « Département » filtre "
                            . "farmers.departement, c'est-à-dire où se trouve LE PRODUCTEUR — et non la "
                            . "délégation de sa coopérative, qui est une autre notion présente sur le même "
                            . "écran. Les intervertir donnerait des résultats faux sans lever la moindre "
                            . "erreur. Un test fige le bon champ. La colonne affichée montre désormais ce "
                            . "même farmers.departement, si bien que recherche et affichage concordent "
                            . "enfin (voir farmer-department-column).",
                    ],
                ],
                'farmer-activite' => [
                    'name' => "Producteurs — filtre d'activité, campagne et période",
                    'file' => 'tests/Feature/Farmer/FarmerActivityFilterTest.php',
                    'filter' => 'FarmerActivityFilterTest',
                    'type' => 'feature',
                    'count' => 13,
                    'what' => "Le filtre d'activité de la liste des producteurs : la campagne, les deux "
                        . "dates, le rattrapage des achats antidatés, le tri par activité récente — et la "
                        . "PARITÉ avec l'export, qui rebâtit sa période de son côté.",
                    'why' => "Le critère porte sur la date de TRANSACTION, pas sur la date de création de "
                        . "la fiche : deux populations sans rapport. Et l'écran comme le fichier doivent "
                        . "montrer exactement la même chose.",
                    'guards' => [
                        "🐞 « TOUTES LES CAMPAGNES » JETAIT LES DATES EN SILENCE. L'écran rendait tout "
                            . "l'historique alors qu'une période restait affichée juste au-dessus. C'est "
                            . "pourtant le réflexe de qui cherche sur une année sans savoir à quelle "
                            . "campagne elle appartient. Sans campagne, les dates portent désormais "
                            . "directement sur created_at — ni recadrage ni rattrapage des antidatés, les "
                            . "deux supposant une fenêtre de référence.",
                        "⚠️ LA PREUVE EST DANS LA COMPARAISON, jamais dans une liste non vide : celle-ci "
                            . "ne distinguerait pas un filtre posé d'un filtre ignoré. Les tests opposent "
                            . "donc une fenêtre qui retient et une fenêtre qui ne retient rien.",
                        "⚠️ L'ÉCRAN ET L'EXPORT REBÂTISSENT LEUR PÉRIODE SÉPARÉMENT — le second dans un "
                            . "job de queue, sans session ni utilisateur connecté. Ils peuvent diverger "
                            . "sans que rien ne le signale, et c'est déjà arrivé : l'export rendait tous "
                            . "les producteurs du périmètre quelles que soient les dates. Deux tests "
                            . "gardent la parité, dont un sur « toutes les campagnes ».",
                        "Fige que le rattrapage des achats antidatés (horloges des TPE reparties en 2023) "
                            . "ne fait disparaître aucun achat d'une campagne filtrée.",
                        "⚠️ LA COLONNE « DERNIÈRE ACTIVITÉ » REND LA DERNIÈRE VENTE **DANS LA PÉRIODE**, "
                            . "pas la dernière vente tout court. Le MAX porte sur les achats DÉJÀ filtrés "
                            . "par la période : l'ordre des deux opérations est toute la règle. L'inverser "
                            . "ne casserait rien — la ligne resterait, avec une date hors de la fenêtre "
                            . "demandée, ce qui est exactement ce qui avait été signalé sur la capture QA. "
                            . "Deux tests figent la VALEUR, écran et export, et pas seulement la présence "
                            . "de la ligne.",
                    ],
                ],
                'farmer-export-nom-fichier' => [
                    'name' => 'Producteurs — le nom du fichier extrait dit son périmètre',
                    'file' => 'tests/Feature/Farmer/FarmerExportNomFichierTest.php',
                    'filter' => 'FarmerExportNomFichierTest',
                    'type' => 'feature',
                    'count' => 8,
                    'what' => "Le nom du classeur envoyé par mail porte la campagne choisie, puis les "
                        . "bornes de la période quand l'utilisateur en a sélectionné une, et "
                        . "« toutes-campagnes » sinon. Il ne contient que des caractères sûrs, les "
                        . "accents sont translitérés et les tirets consécutifs repliés.",
                    'why' => "🐞 LE NOM NE PORTAIT QUE LES DATES. Or une extraction sur une campagne "
                        . "ENTIÈRE n'en a aucune : debut() et fin() valent null (voir CampagnePeriode), "
                        . "donc le fichier s'appelait « document-liste-des-producteurs-2026-09-22 » — "
                        . "la date du jour, et rien de la campagne. Deux extractions de deux "
                        . "campagnes différentes lancées le même jour arrivaient sous le MÊME nom.",
                    'guards' => [
                        "⚠️ LA FENÊTRE ANNONÇAIT DÉJÀ CE PÉRIMÈTRE À L'ÉCRAN "
                            . "(getPerimetreProperty), mais le fichier l'oubliait. C'est le fichier "
                            . "qu'on retrouve trois semaines plus tard, pas l'écran : les deux doivent "
                            . "dire la même chose.",
                        "🔴 LE NOM TRAVERSE DEUX ENDROITS DANGEREUX : il devient un CHEMIN DE "
                            . "FICHIER (exports/<nom>-xxxxxxxx.xlsx) et un EN-TÊTE DE COURRIEL "
                            . "('as' => <nom>.xlsx). Un nom de campagne contenant « / » écrirait "
                            . "ailleurs que dans le dossier prévu. Le test sur les caractères "
                            . "spéciaux n'est donc pas un test de confort.",
                        "⚠️ Str::ascii() AVANT LE NETTOYAGE. Celui-ci travaille OCTET PAR OCTET : en "
                            . "UTF-8 un « é » en occupe deux et devenait DEUX tirets, si bien que "
                            . "« intermédiaire » s'écrivait « interm--diaire ».",
                        "⚠️ LE TEST PASSE PAR LE JOB, pas par la méthode privée : c'est le nom "
                            . "réellement transmis qui finit sur la pièce jointe, et tester la méthode "
                            . "seule laisserait passer un oubli de câblage.",
                    ],
                ],

                'farmer-filter-panel' => [
                    'name' => 'Producteurs — campagne et période dans le panneau de recherche',
                    'file' => 'tests/Feature/Farmer/FarmerFilterPanelTest.php',
                    'filter' => 'FarmerFilterPanelTest',
                    'type' => 'feature',
                    'count' => 10,
                    'what' => "Le déplacement de la campagne et des deux dates d'activité depuis le menu "
                        . "déroulant « Filtres » du tableau vers le panneau de recherche multicritère "
                        . "(Farmer\AdvancedFarmerFilter), et la disparition de ce menu. Les deux y sont "
                        . "des critères comme les autres, à ajouter depuis « Rechercher un producteur ».",
                    'why' => "L'utilisateur avait DEUX endroits à penser pour une seule question — le "
                        . "panneau pour le nom ou le matricule, le menu du tableau pour la campagne — et "
                        . "rien à l'écran ne disait que les deux se combinaient.",
                    'guards' => [
                        "⚠️ LES CLÉS ÉMISES SONT CELLES QUE LE TABLEAU LIT : year_id, activity_start, "
                            . "activity_end. En renommer une d'un seul côté ne lève RIEN — le filtre est "
                            . "ignoré en silence, et l'écran montre un périmètre plus large que celui "
                            . "demandé.",
                        "Fige filters() à vide sur FarmerTable : le socle réaffiche son menu déroulant dès "
                            . "qu'une seule entrée y revient (condition de "
                            . "livewire-tables::tailwind.includes.filters), et la double saisie avec elle.",
                        "⚠️ LA PÉRIODE NE COMPTE QUE POUR UN CRITÈRE sur les quatre autorisés : ses deux "
                            . "dates partagent une carte. En compter deux saturerait le panneau avec une "
                            . "campagne et un nom, alors que c'est le matricule et le nom qu'on vient "
                            . "chercher ici. Elle est aussi la seule valeur initialisée en TABLEAU et non "
                            . "en chaîne vide, faute de quoi la saisie n'aurait nulle part où écrire.",
                        "« Réinitialiser » ramène la campagne de la session, pas « toutes les campagnes ». "
                            . "Repartir sur l'historique complet ferait porter chaque remise à zéro sur "
                            . "plus d'un million de fiches.",
                        "L'option vide de la liste porte le NOM de la campagne appliquée par défaut : sans "
                            . "ce libellé, rien ne dit sur quelle campagne la liste est lue.",
                        "⚠️ LA PÉRIODE EST SUBORDONNÉE À LA CAMPAGNE (règle arrêtée avec le tech lead) : "
                            . "elle ne s'ajoute qu'une fois la campagne choisie, et retirer la campagne "
                            . "l'emporte. Ce n'est pas une contrainte d'écran mais le sens même de la "
                            . "période — « du 01/01 au 01/06 » ne désigne pas les mêmes achats selon la "
                            . "campagne, et une campagne peut ne pas recouvrir cette fenêtre, ce qui est "
                            . "exactement ce qui a produit la capture de QA.",
                        "Le menu n'est que la moitié visible de la règle : un test forge des dates sans "
                            . "campagne et vérifie qu'elles ne sont PAS émises. Une requête Livewire "
                            . "s'écrit à la main, et ce qui garde une règle, c'est le serveur.",
                    ],
                ],
                'farmer-aggregates' => [
                    'name' => 'Liste des producteurs — totaux et coût des requêtes',
                    'file' => 'tests/Feature/Farmer/FarmerTableAggregatesTest.php',
                    'filter' => 'FarmerTableAggregatesTest',
                    'type' => 'feature',
                    'count' => 10,
                    'what' => "Les trois totaux affichés par ligne (quantité vendue sur la campagne en "
                        . "cours, montant réglé, répartition PUSH / espèces), désormais calculés par la "
                        . "base en une seule requête au lieu d'appels PHP ligne par ligne. Plus l'export "
                        . "Excel, qui remonte en outre la délégation et le quota.",
                    'why' => "Ces totaux relançaient des requêtes pour CHAQUE ligne : Farmer::find(), puis "
                        . "tous les achats, puis les sacs de chacun — deux fois, car deux méthodes "
                        . "faisaient le même travail. Mesuré sur la base de dev : 69 requêtes et 197 ms "
                        . "pour 10 producteurs, contre 1 requête et 9 ms après.",
                    'guards' => [
                        "Compte les requêtes : lire les totaux après chargement doit en déclencher ZÉRO. "
                            . "Si quelqu'un remet un appel de modèle dans une colonne « juste pour cette "
                            . "petite valeur », le test devient rouge — rien d'autre ne le signalerait.",
                        "Vérifie que le nombre de requêtes ne dépend PAS du nombre de lignes affichées : "
                            . "c'est la formulation exacte du problème corrigé.",
                        "Fige les périmètres, qui diffèrent d'un total à l'autre : la quantité vendue ne "
                            . "compte que la campagne en cours, le montant réglé compte TOUTES les "
                            . "campagnes. Les confondre fausserait des chiffres d'argent.",
                        "⚠️ L'EXPORT : il n'est PAS paginé, donc une requête de trop par ligne y devient "
                            . "une requête par producteur exporté — des millions pour un administrateur. "
                            . "Le piège est que cursor() N'APPLIQUE PAS le préchargement des relations : "
                            . 'un « $row->agribusiness->delegation » dans la boucle repart en base à '
                            . "chaque tour, et sur SQL Server cela échoue carrément pendant qu'un curseur "
                            . "est ouvert. Le test compare 1 producteur à 6 : même nombre de requêtes.",
                        "Vérifie qu'un total ne déborde pas d'un producteur sur l'autre — l'erreur type "
                            . "d'une jointure mal fermée, invisible jusqu'à la réclamation.",
                    ],
                ],
                'farmer-department-column' => [
                    'name' => 'Liste des producteurs — colonne Département/Délégation',
                    'file' => 'tests/Feature/Farmer/FarmerTableDepartmentColumnTest.php',
                    'filter' => 'FarmerTableDepartmentColumnTest',
                    'type' => 'feature',
                    'count' => 16,
                    'what' => "La cellule « Département/Délégation » de la liste des producteurs : ce "
                        . "qu'elle affiche à l'écran, ce qu'elle écrit dans l'export Excel, son repli sur "
                        . "la délégation de la coopérative — et le tri des en-têtes de tout l'écran.",
                    'why' => "🐞 Cette colonne affichait « N/A » sur TOUTES les lignes, et personne ne le "
                        . "lisait comme un bug : la cellule s'affichait, elle disait simplement « pas de "
                        . 'valeur ». Elle lisait la délégation de la COOPÉRATIVE '
                        . '($row->agribusiness->delegation), or farmers.agribusiness_id n\'est presque '
                        . "jamais renseigné — 3 producteurs sur 248 034 en base de développement, soit "
                        . "0,001 %. Les colonnes propres au producteur, elles, sont remplies : "
                        . "farmers.departement à 99,9 % et farmers.delegation à 86,5 %.",
                    'guards' => [
                        "⚠️ LA PORTE PRINCIPALE : les colonnes doivent rester dans le SELECT de "
                            . "baseQuery(). Retirer farmers.departement en « allégeant » la requête ne "
                            . "provoque AUCUNE erreur — un attribut absent d'un modèle Eloquent vaut "
                            . "simplement null — et la colonne se reviderait exactement comme avant.",
                        "Vérifie le repli sur la délégation de la coopérative quand le producteur n'a pas "
                            . "de délégation propre (13,5 % des cas en base de développement).",
                        "Vérifie que l'écran et l'export disent la même chose. Ils appliquent la même règle "
                            . "mais lisent leur repli à deux endroits différents : relation préchargée à "
                            . "l'écran, sous-requête à l'export — parce que cursor() ne précharge pas. Deux "
                            . "implémentations d'une même règle, c'est une dérive qui attend son heure.",
                        "🐞 LE TRI PLANTAIT. Column::make('Département/Délégation') sans champ explicite "
                            . "laisse le socle déduire la colonne du libellé par Str::snake(), ce qui donne "
                            . '« département/_délégation ». Avec ->sortable(), cliquer l\'en-tête envoyait '
                            . "donc à la base un ORDER BY sur une colonne inexistante. Le test exécute "
                            . "réellement rowsQuery() — query() seul n'applique pas le tri et serait vert "
                            . "sans rien prouver.",
                        "🐞 LE TRI NE FAISAIT RIEN, SUR TOUT L'ÉCRAN. baseQuery() posait "
                            . "orderByDesc(created_at) et le socle AJOUTAIT le tri demandé APRÈS : "
                            . "« ORDER BY created_at DESC, departement ASC ». Le second critère ne départage "
                            . "que les ex æquo du premier, et created_at est quasiment unique — le tri "
                            . "demandé n'avait donc aucun effet, ni sur cette colonne ni sur « Nom ». "
                            . "applySorting() est désormais redéfini pour poser le tri de l'utilisateur "
                            . "D'ABORD, created_at ne servant plus qu'à départager.",
                        "⚠️ Ce départage est reposé INCONDITIONNELLEMENT, et un test le garde. Le correctif "
                            . "efface le tri par défaut (reorder()) avant de reposer celui de "
                            . "l'utilisateur ; si le champ demandé ne correspond à aucune colonne — le socle "
                            . "l'ignore alors en silence — on se retrouverait avec une requête SANS AUCUN "
                            . "ORDER BY. Sur un million de lignes paginées, cela fait apparaître un "
                            . "producteur deux fois pendant qu'un autre n'apparaît jamais.",
                        "⚠️ PIÈGE DE TEST RENCONTRÉ ICI : trois producteurs créés à la suite partagent le "
                            . "MÊME created_at (même seconde). Tout étant ex æquo, le critère secondaire se "
                            . "met à trier pour de bon — et le test de tri passait AVANT le correctif. Les "
                            . "tests fixent donc des dates de création DISTINCTES, arrangées à l'inverse de "
                            . "l'ordre attendu, pour que les deux ordres ne puissent pas se confondre.",
                        "Compte les requêtes du rendu de la cellule : ZÉRO. Un repli écrit « proprement » "
                            . 'via une relation (par exemple $row->delegationRegional) coûterait une '
                            . "requête PAR LIGNE affichée sans rien changer à l'écran.",
                        "⚠️ CE QUE CES TESTS NE PROUVENT PAS : sur le code d'avant, 8 des 10 sont rouges. "
                            . "Les deux autres passaient déjà — « N/A quand aucune valeur » était vert par "
                            . "accident (l'ancienne vue affichait N/A partout) et le comptage de requêtes "
                            . "est un garde-fou tourné vers l'avenir. C'est écrit dans le fichier.",
                    ],
                ],
                'deployment-redemarrage-queues' => [
                    'name' => "Déploiement — le bouton qui redémarre les queues",
                    'file' => 'tests/Feature/Deployment/RedemarrageQueuesTest.php',
                    'filter' => 'RedemarrageQueuesTest',
                    'type' => 'feature',
                    'count' => 4,
                    'what' => "Sur /deployment-logs, l'action « redemarrerQueues » n'exécute "
                        . "« horizon:terminate » qu'avec la permission DEPLOYMENT QUEUE RESTART. "
                        . "Sans elle, la commande ne part pas et le refus est affiché ; avec elle, "
                        . "c'est bien horizon:terminate qui est demandé ; un échec de la commande "
                        . "est dit et non masqué. Plus : la page répond 403 à qui n'a pas "
                        . "DEPLOYMENT LOGS.",
                    'why' => "Un worker de queue charge le code PHP au démarrage et ne le relit "
                        . "jamais. Après un déploiement, l'écran sert donc le code neuf pendant que "
                        . "les jobs tournent sur l'ancien — c'est exactement ce qui est arrivé à "
                        . "l'export des coopératives : l'écran filtrait par campagne, le fichier "
                        . "reçu par mail listait encore tout le monde, sans la moindre erreur.",
                    'guards' => [
                        "\U0001F534 L'ACTION EST APPELÉE DIRECTEMENT DANS LE TEST, sans passer par le "
                            . "bouton. Un composant Livewire est une ROUTE À PART ENTIÈRE : masquer le "
                            . "bouton dans le gabarit ne protège rien, l'action reste appelable depuis "
                            . "le navigateur. C'est la méthode qui doit refuser, et c'est ce refus-là "
                            . "que ce test met à l'épreuve.",
                        "⚠️ LA PERMISSION EST SÉPARÉE DE « DEPLOYMENT LOGS ». Lire un historique de "
                            . "commits et couper tous les traitements de fond ne sont pas le même "
                            . "pouvoir. C'est aussi ce qui permet d'accorder le redémarrage en QA sans "
                            . "jamais semer la permission en production : les permissions vivent EN "
                            . "BASE, donc par environnement.",
                        "⚠️ C'EST « horizon:terminate », PAS « queue:restart ». Le projet tourne sous "
                            . "Horizon : le drapeau en cache que pose queue:restart ne concerne pas ses "
                            . "processus. Se tromper de commande donnerait un bouton qui répond « c'est "
                            . "fait » sans que rien ne redémarre — le pire résultat possible pour un "
                            . "outil dont on se sert juste après un déploiement. Le test fige le nom de "
                            . "la commande.",
                        "⚠️ « terminate » ARRÊTE, IL NE RELANCE PAS. C'est Supervisor qui redémarre "
                            . "Horizon. Sur une machine où Horizon n'est pas surveillé, ce bouton éteint "
                            . "les queues sans les rallumer : à vérifier AVANT d'accorder la permission "
                            . "sur un environnement. Aucun test ne peut le dire à votre place.",
                        "⚠️ LES GATES SONT DÉFINIES AU BOOT à partir de la table des permissions "
                            . "(AuthServiceProvider). Une permission créée PENDANT un test arrive trop "
                            . "tard pour que sa gate existe : le test la redéclare à l'identique. Il "
                            . "porte donc sur la décision du composant, pas sur la boucle du provider.",
                        "⚠️ PIÈGE RENCONTRÉ ICI : sur un modèle fraîchement créé, « id » est encore un "
                            . "OBJET Ramsey\\Uuid et non une chaîne. attach() le prend pour un ensemble "
                            . "d'identifiants, le décompose en ses deux propriétés privées, et la "
                            . "requête part avec un identifiant null. D'où le cast explicite en chaîne "
                            . "dans le montage du test.",
                    ],
                ],

                'agribusiness-export-reflete-ecran' => [
                    'name' => "Coopératives — le fichier reflète ce que montre l'écran",
                    'file' => 'tests/Feature/Agribusiness/AgribusinessExportRefleteEcranTest.php',
                    'filter' => 'AgribusinessExportRefleteEcranTest',
                    'type' => 'feature',
                    'count' => 10,
                    'what' => "Pour les mêmes critères et le même utilisateur, l'écran et le fichier "
                        . "rendent le MÊME ensemble de coopératives : département, délégation, "
                        . "activité, critères nommés, campagne, période d'activité, plusieurs "
                        . "critères combinés, et aucun critère. Plus une vérification générale sur "
                        . "trois profils : le fichier ne contient JAMAIS une ligne absente de "
                        . "l'écran.",
                    'why' => "AgribusinessExportScopeTest gardait le PÉRIMÈTRE — qui exporte quelles "
                        . "coopératives — et rien d'autre. Les CRITÈRES de l'écran n'étaient "
                        . "vérifiés nulle part de bout en bout : on savait qu'ils voyageaient "
                        . "jusqu'au job, pas qu'ils produisaient le même ensemble de lignes des "
                        . "deux côtés.",
                    'guards' => [
                        "🔴 UN CRITÈRE OUBLIÉ EN ROUTE NE LÈVE AUCUNE ERREUR. Le fichier est "
                            . "simplement PLUS LARGE que l'écran, et son destinataire n'a aucun moyen "
                            . "de s'en apercevoir — il croit lire ce qu'on lui a montré. C'est l'écart "
                            . "le plus coûteux du projet, et celui qu'on ne voit qu'en recomptant.",
                        "⚠️ LA RÈGLE FIGÉE EST UNE INCLUSION, PAS UNE ÉGALITÉ : le fichier est un "
                            . "SOUS-ENSEMBLE de l'écran, jamais l'inverse. L'export borne certains "
                            . "profils plus étroitement que la requête de liste, et c'est une "
                            . "barrière, pas une incohérence à harmoniser.",
                        "⚠️ UN PROFIL COOPERATIVE OU ADG N'ATTEINT PAS CET ÉCRAN : la permission "
                            . "COOPERATIVE LISTE ne lui est pas accordée, et l'extraction n'a qu'un "
                            . "point d'entrée, AgribusinessTable::exportSelected(). Le test qui le "
                            . "concerne garde une DÉFENSE EN PROFONDEUR, pas un écart vécu — il "
                            . "compte parce que les permissions vivent EN BASE et se donnent par "
                            . "environnement, sans passer par aucune revue de code.",
                        "⚠️ LA PÉRIODE EST LE SEUL CRITÈRE AU CÂBLAGE DIFFÉRENT : les autres voyagent "
                            . "tels quels dans \"criteres\", elle est résolue en CampagnePeriode par le "
                            . "tableau et part sous debut_activite / fin_activite. Deux chemins pour "
                            . "une même intention, donc deux occasions de diverger.",
                        "⚠️ L'AGRÉMENT N'EST PAS COUVERT DE BOUT EN BOUT ici : il demande un miroir "
                            . "CCC peuplé. Il reste vérifié côté écran par AgribusinessActiviteTest.",
                        "⚠️ LA FABRIQUE MET UNE ANNÉE SEULE dans year_start_at, que CampagnePeriode "
                            . "ignore faute de format AAAA-MM-JJ : le test de période pose donc des "
                            . "bornes réelles sur la campagne, sans quoi il ne recadrerait rien et "
                            . "passerait au vert en ne mesurant plus rien.",
                    ],
                ],

                'agribusiness-campagne-implique-achat' => [
                    'name' => 'Coopératives — choisir une campagne ne garde que les acheteuses',
                    'file' => 'tests/Feature/Agribusiness/AgribusinessCampagneImpliqueAchatTest.php',
                    'filter' => 'AgribusinessCampagneImpliqueAchatTest',
                    'type' => 'feature',
                    'count' => 6,
                    'what' => "Ajouter le critère « Campagne » et valider ne laisse que les "
                        . "coopératives ayant acheté SUR cette campagne — un achat sur une autre "
                        . "campagne ne suffit pas. Sans ce critère, la liste reste complète. Et le "
                        . "critère « Activité », dès qu'il est ajouté, reprend la main.",
                    'why' => "Le critère ne touchait que les CHIFFRES des colonnes : la liste gardait "
                        . "exactement les mêmes lignes, la plupart à zéro, et il fallait ajouter un "
                        . "second critère « Activité » pour obtenir ce que le premier laissait "
                        . "attendre. Demander une campagne et recevoir des coopératives qui n'y ont "
                        . "rien fait n'est pas une réponse utile.",
                    'guards' => [
                        "🔴 L'ÉCRAN D'ACCUEIL NE DOIT RIEN FILTRER. La campagne appliquée par "
                            . "défaut vient de la SESSION, pas du panneau : elle ne pose aucune clé "
                            . "« year_id » et n'entraîne donc aucune restriction. Si elle la posait, "
                            . "ouvrir la page masquerait d'un coup toutes les coopératives sans achat "
                            . "— un changement que personne n'a demandé. Un test le fige.",
                        "⚠️ LE CRITÈRE « ACTIVITÉ » GAGNE TOUJOURS, MÊME LAISSÉ SUR « Toutes ». On "
                            . "teste la PRÉSENCE DE LA CLÉ, pas sa valeur. Deux raisons : sans cela "
                            . "« Inactives » deviendrait inatteignable dès qu'une campagne est choisie "
                            . "(deux critères se contrediraient, et le plus discret gagnerait en "
                            . "silence) ; et cela laisse une porte de sortie pour les questions qui "
                            . "n'ont rien à voir avec l'achat, comme « qui était agréé sur la "
                            . "campagne passée ? ».",
                        "⚠️ LA RÈGLE VIT DANS appliquerCriteres(), donc L'EXPORT LA SUIT. "
                            . "AgribusinessExportService appelle la même méthode : la poser dans le "
                            . "composant Livewire aurait fait diverger l'écran et le fichier, "
                            . "l'écart que ce projet châtie partout ailleurs.",
                        "🐞 LE TEST NEUTRALISE LES OBSERVATEURS D'ACHAT. Ils planifient un recalcul "
                            . "de hash à l'extinction de PHP, quand le conteneur n'existe plus : sans "
                            . "le garde, la suite affiche « passed » puis meurt en fatal avec le code "
                            . "255. Du rouge invisible — toujours vérifier le vrai code de sortie.",
                        "⚠️ UN TEST VOISIN A DÛ ÊTRE AJUSTÉ : l_agrement_se_pose_par_campagne posait un "
                            . "year_id sur deux coopératives SANS AUCUN ACHAT, qui sortaient donc de la "
                            . "liste. On leur a donné un achat sur la campagne précédente pour qu'il "
                            . "continue de vérifier ce qu'il annonce — l'agrément — et non l'activité.",
                    ],
                ],

                'agribusiness-filtre-departement' => [
                    'name' => 'Coopératives — le département est une liste déroulante',
                    'file' => 'tests/Feature/Agribusiness/AgribusinessFiltreDepartementTest.php',
                    'filter' => 'AgribusinessFiltreDepartementTest',
                    'type' => 'feature',
                    'count' => 15,
                    'what' => "Le critère « Département » du panneau de recherche propose une liste "
                        . "construite sur les départements réellement présents : sans doublon, triée, "
                        . "sans valeur vide, limitée aux coopératives préfixées SC, bornée au "
                        . "périmètre de l'utilisateur, et rétrécie à la délégation choisie quand il y "
                        . "en a une. Le critère part vers le tableau sous son propre nom.",
                    'why' => "C'était une saisie libre comparée au DÉBUT de la valeur : il fallait "
                        . "connaître l'orthographe exacte, et une faute de frappe rendait zéro ligne "
                        . "sans rien expliquer — une réponse qu'on prend pour une panne.",
                    'guards' => [
                        "⚠️ LA LISTE VIENT DES DONNÉES, PAS DE LA TABLE « departements », et c'est "
                            . "délibéré. La colonne agribusinesses.departement est du TEXTE, alimentée "
                            . "par des chemins de saisie différents selon l'époque, et les deux peuvent "
                            . "diverger. Le référentiel aurait proposé des départements sans aucune "
                            . "coopérative (option qui ne rend jamais rien) et rendu INTROUVABLES celles "
                            . "dont le département n'y figure pas — que le champ texte trouvait.",
                        "🔴 UN MENU EST UNE FUITE D'INFORMATION AUTANT QU'UNE LIGNE DE TABLEAU. "
                            . "Proposer « SAN-PEDRO » à un profil qui n'a pas le droit d'y voir de "
                            . "coopérative lui apprend qu'il y en a. D'où le test de cloisonnement, et "
                            . "d'où le fait que la règle ne soit PAS recopiée : elle a été extraite dans "
                            . "AgribusinessListService::appliquerCloisonnement(), partagée avec la liste.",
                        "🐞 CHANGER DE DÉLÉGATION PEUT INVALIDER LE DÉPARTEMENT DÉJÀ CHOISI. Sans "
                            . "remise à zéro, la valeur resterait en mémoire tout en ayant disparu du "
                            . "menu : l'écran afficherait « Tous les départements » et filtrerait pourtant "
                            . "sur un département invisible. C'est le défaut que ce panneau a déjà connu "
                            . "avec l'attribut « selected ». Deux tests l'encadrent : on efface le choix "
                            . "devenu impossible, on CONSERVE celui qui reste valable.",
                        "⚠️ LE CRITÈRE N'EST PAS TRADUIT, contrairement à « delegation » ou "
                            . "« activite » : il part vers le tableau sous le nom « departement », celui "
                            . "que le service attend déjà. Un test le fige, parce qu'une traduction "
                            . "ajoutée d'un seul côté ferait ignorer le filtre en silence.",
                    ],
                ],

                'agribusiness-filter-panel' => [
                    'name' => 'Coopératives — panneau de recherche multicritère',
                    'file' => 'tests/Feature/Agribusiness/AgribusinessFilterPanelTest.php',
                    'filter' => 'AgribusinessFilterPanelTest',
                    'type' => 'feature',
                    'count' => 13,
                    'what' => "Le remplacement du menu déroulant « Filtres » du tableau et de sa case de "
                        . "recherche par un panneau de critères nommés (Agribusiness\\AdvancedAgribusinessFilter), "
                        . "calqué sur celui des producteurs : quatre critères texte, quatre listes et une "
                        . "période, quatre au maximum à la fois.",
                    'why' => "L'utilisateur avait DEUX endroits à penser pour une seule question — la case "
                        . "pour chercher un nom, le menu du tableau pour la campagne — et rien à l'écran "
                        . "ne disait que les deux se combinaient.",
                    'guards' => [
                        "⚠️ LA TRADUCTION DES CLÉS. L'écran parle de « delegation », « activite », "
                            . "« agrement », « campagne » ; le tableau, le service et l'export attendent "
                            . "delegation_filter, activity_status, agrement_status, year_id. En renommer "
                            . "une d'un seul côté ne lève RIEN : le critère est ignoré en silence et la "
                            . "liste montre un périmètre plus large que celui demandé.",
                        "⚠️ LES DEUX CRITÈRES CONDITIONNELS LE RESTENT. « Délégation régionale » n'est "
                            . "proposée qu'aux profils NATIONAUX — le Conseil compris, il en avait déjà été "
                            . "privé une fois — et « Agrément » que si le miroir CCC répond. Un miroir vide "
                            . "veut dire « l'import n'a pas tourné », jamais « personne n'est agréé » : "
                            . "proposer le filtre rendrait une liste « Non agréées » contenant TOUTES les "
                            . "coopératives du pays.",
                        "Fige filters() à vide et showSearch à false sur AgribusinessTable : le socle "
                            . "réaffiche son menu dès qu'une seule entrée y revient (condition de "
                            . "livewire-tables::tailwind.includes.filters), et la double saisie avec elle.",
                        "⚠️ PAS D'OPTION « TOUTES LES CAMPAGNES », contrairement aux producteurs. Les "
                            . "colonnes de cet écran — quantité achetée, chargée, producteurs actifs — n'ont "
                            . "aucun sens hors campagne : les cumuler depuis 2022 produirait un classement "
                            . "que personne ne sait interpréter.",
                        "La période reste subordonnée à la campagne, comme sur les producteurs, et retirer "
                            . "la campagne emporte la période.",
                        "« Consulter les coopératives » depuis une délégation régionale arrive préréglé, "
                            . "mais comme un critère VISIBLE et retirable : posé dans le tableau il serait "
                            . "réappliqué à chaque requête, donc inamovible, ce qui était le défaut de "
                            . "l'ancienne délégation « de session ».",
                        "🐞 LE PREMIER RENDU MENTAIT — 714 coopératives affichées, puis 57. Le panneau "
                            . "émettait son critère depuis mount(), et un événement Livewire émis au "
                            . "montage n'atteint le tableau qu'APRÈS le premier rendu. Le tableau sème "
                            . "désormais le même critère depuis le même paramètre d'URL. ⚠️ Rien ne "
                            . "signalait ce défaut : le filtre finissait par s'appliquer et tous les tests "
                            . "d'émission passaient. Seul un comptage à deux instants le rend visible, et "
                            . "c'est ce comptage qui est figé.",
                        "⚠️ SEMER DANS mount() NE REND PAS LE FILTRE INAMOVIBLE : mount() ne s'exécute "
                            . "qu'au premier affichage, et la première émission du panneau remplace le "
                            . "tableau de critères en entier. C'est l'ancienne délégation « de session » "
                            . "qui était inamovible, parce qu'elle était relue à chaque écran.",
                        "⚠️ « selected » sur l'option choisie : wire:model lie la valeur mais n'écrit PAS "
                            . "l'attribut dans le HTML rendu par le serveur. Sans lui, la liste affichait "
                            . "« Toutes les délégations » pendant que le résultat était bel et bien filtré "
                            . "— un écran qui annonce un périmètre et en montre un autre.",
                        "⚠️ PIÈGE DE FABRIQUE : AgribusinessFactory génère des références du type "
                            . "« AGBLE244 », alors que la requête de base ne retient que le préfixe « SC ». "
                            . "Une coopérative fabriquée sans le préciser n'apparaît JAMAIS dans la liste, "
                            . "et le test échoue en accusant le filtre alors qu'il fonctionne.",
                    ],
                ],
                'agribusiness-table' => [
                    'name' => 'Liste des coopératives — cloisonnement, tri et coût des requêtes',
                    'file' => 'tests/Feature/Agribusiness/AgribusinessTableTest.php',
                    'filter' => 'AgribusinessTableTest',
                    'type' => 'feature',
                    'count' => 18,
                    'what' => "L'écran des coopératives (AgribusinessTable) : le filtre de référence « SC », "
                        . "le cloisonnement par délégation, la recherche (référence, sigle, nom, ville, "
                        . "département, délégation), les filtres de date et de délégation, la quantité "
                        . "achetée, le tri des en-têtes et le coût en requêtes.",
                    'why' => "La quantité achetée était calculée LIGNE PAR LIGNE : chaque ligne relançait "
                        . "une requête pour retrouver la campagne puis un SUM sur une jointure de quatre "
                        . "tables dont purchase_items, l'une des plus grosses de l'application. Mesuré par "
                        . "le test : 24 requêtes pour 1 coopérative, 39 pour 6 — soit 3 de plus par ligne "
                        . "affichée. Le calcul est passé dans la requête de la liste.",
                    'guards' => [
                        "🔐 LE CLOISONNEMENT PAR DÉLÉGATION, y compris pendant une recherche. Le test "
                            . "donne le MÊME sigle à deux coopératives de délégations différentes : si un "
                            . "« orWhere » sort un jour du groupe, celle d'à côté apparaît. C'est "
                            . "exactement la fuite qui s'était produite sur l'écran des producteurs.",
                        "Vérifie que le nombre de requêtes ne dépend PAS du nombre de lignes affichées : "
                            . "c'est la formulation exacte du problème corrigé. Remettre un appel de "
                            . "modèle dans une colonne « juste pour cette petite valeur » rend le test "
                            . "rouge — rien d'autre ne le signalerait avant la production.",
                        "🐞 CLIQUER « DÉLÉGATION RÉGIONALE » PRODUISAIT UNE ERREUR SQL. La colonne était "
                            . "déclarée sans nom de champ ; le socle le déduisait du libellé par "
                            . "Str::snake() et obtenait « délégation_régionale », une colonne qui n'existe "
                            . "pas. Le test part du LIBELLÉ et va lire le champ que la colonne déclare — "
                            . "écrire le champ en dur testerait un chemin que l'écran n'emprunte pas, et "
                            . "passerait donc sur le code défectueux.",
                        "🐞 LE TRI NE FAISAIT RIEN. query() posait orderByDesc(created_at) et le socle "
                            . "AJOUTAIT le tri demandé APRÈS : le second critère ne départage que les ex "
                            . "æquo du premier, et created_at est quasiment unique. applySorting() est "
                            . "désormais redéfini pour poser le tri de l'utilisateur D'ABORD.",
                        "⚠️ MÊME PIÈGE DE TEST QUE SUR LES PRODUCTEURS : des coopératives créées à la "
                            . "suite partagent le MÊME created_at (même seconde), tout est ex æquo, le "
                            . "critère secondaire trie pour de bon — et le test de tri passait AVANT le "
                            . "correctif. Vérifié. Les tests fixent donc des dates DISTINCTES, arrangées à "
                            . "l'inverse de l'ordre attendu.",
                        "🐞 UNE SEULE COOPÉRATIVE SANS DÉLÉGATION FAISAIT PLANTER TOUTE LA PAGE : la "
                            . 'cellule lisait « $row->delegation->delegation_name » sans garde, alors que '
                            . "agribusinesses.delegation_id est nullable en base. Le nom vient désormais "
                            . "d'une sous-requête, donc une absence donne une cellule vide.",
                        "Fige le périmètre de la quantité achetée : campagne EN COURS uniquement, et pas "
                            . "de débordement d'une coopérative sur l'autre — l'erreur type d'une jointure "
                            . "mal fermée, invisible jusqu'à la réclamation.",
                        "⚠️ PIÈGE DE MONTAGE : Livewire ABANDONNE EN SILENCE une valeur de propriété "
                            . 'publique qu\'il ne sait pas sérialiser. Un « $delegation->id » est un objet '
                            . "LazyUuidFromString, pas une chaîne : posé tel quel dans un filtre, il "
                            . "disparaît, la liste n'est pas filtrée et le test accuse le code de "
                            . "production alors qu'il fonctionne. Les valeurs sont converties en chaîne.",
                        "⚠️ PIÈGE DE MONTAGE : SpeculationFactory crée un « Cacao » par défaut. Toute "
                            . "campagne créée sans forSpeculation() en fabrique donc un SECOND, et la "
                            . "résolution de la campagne de référence (qui prend la première ligne venue) "
                            . "peut tomber dessus — toutes les quantités affichent alors 0.",
                    ],
                ],
                'agribusiness-list-service' => [
                    'name' => 'Service de la liste des coopératives (hors écran)',
                    'file' => 'tests/Feature/Agribusiness/AgribusinessListServiceTest.php',
                    'filter' => 'AgribusinessListServiceTest',
                    'type' => 'feature',
                    'count' => 13,
                    'what' => "AgribusinessListService, la classe qui décide QUI voit QUELLES coopératives "
                        . "et D'OÙ viennent leurs chiffres. Le cloisonnement par délégation, la délégation "
                        . "imposée, le compte sans périmètre, le préfixe « SC », la recherche, et la règle "
                        . "qui choisit la campagne de référence.",
                    'why' => "Ces règles vivaient DANS le composant Livewire, mêlées au HTML des cellules. "
                        . "Les vérifier exigeait de monter un écran complet — un utilisateur connecté, une "
                        . "session, un rendu — c'est-à-dire de tester l'affichage pour atteindre une règle "
                        . "métier. Sorties dans un service, elles se vérifient directement.",
                    'guards' => [
                        "⚠️ LE TEST QUI JUSTIFIE L'EXTRACTION : le service répond SANS session et SANS "
                            . "utilisateur connecté (le test vérifie assertGuest() avant d'appeler). C'est "
                            . "la condition pour qu'un job de queue s'en serve : un job n'a ni l'un ni "
                            . "l'autre, et une classe qui appelle session() y reçoit silencieusement null "
                            . "puis calcule faux. Réintroduire un auth() ou un session() dans le service "
                            . "rend ce test rouge.",
                        "🔐 Le cloisonnement par délégation, vérifié sans passer par l'écran : profil "
                            . "global, profil borné, et délégation imposée qui referme le périmètre même "
                            . "d'un administrateur (mécanisme de « consultation »).",
                        "⚠️ CONSEIL EST UN PROFIL NATIONAL, PAS RÉGIONAL. C'est le Conseil du Café-Cacao : "
                            . "il voit TOUTES les coopératives du pays, comme à l'export. Le profil borné "
                            . "à une délégation, c'est DELEGATION. L'écran ne reconnaissait pas CONSEIL "
                            . "parmi les profils globaux : un compte Conseil sans rôle d'administrateur se "
                            . "retrouvait borné à une délégation, voire ne voyait RIEN faute de délégation "
                            . "rattachée. ⚠️ Le compte du test n'a AUCUN rôle, volontairement : c'est son "
                            . "« type » qui doit suffire, comme partout ailleurs (AgribusinessController "
                            . "écrit à quatre reprises ['CONSEIL','DEVELOPER','PANELYS','ADMIN']). Lui "
                            . "donner le rôle ADMINISTRATEUR ferait passer le test par la mauvaise branche "
                            . "et ne prouverait rien.",
                        "🔐 UN CLOISONNEMENT QUI ÉCHOUE DOIT FERMER : un compte sans délégation rattachée "
                            . "ne voit RIEN. Mieux vaut une liste vide, qu'on remarque, qu'une liste "
                            . "complète que personne ne remarque. Ce chemin provoquait auparavant un "
                            . "« property id on null », donc une page blanche.",
                        "🔐 La recherche ne fait pas sortir du cloisonnement : les deux coopératives du "
                            . "test portent le MÊME sigle, dans deux délégations différentes. Si le groupe "
                            . "« where(function…) » saute un jour, celle d'à côté remonte — c'est "
                            . "exactement la fuite qui s'était produite sur l'écran des producteurs.",
                        "Fige la règle qui choisit la campagne de référence, celle qui décide QUELS ACHATS "
                            . "COMPTENT : « tout » = toutes les campagnes en cours (et non toutes les "
                            . "époques), une campagne choisie prime, sinon le Cacao en cours par défaut.",
                        "⚠️ Ne fait pas double emploi avec agribusiness-table, qui teste L'ÉCRAN : les "
                            . "colonnes, le tri des en-têtes et le nombre de requêtes.",
                    ],
                ],
                'agribusiness-export-scope' => [
                    'name' => 'Extraction des coopératives — qui exporte quoi',
                    'file' => 'tests/Feature/Agribusiness/AgribusinessExportScopeTest.php',
                    'filter' => 'AgribusinessExportScopeTest',
                    'type' => 'feature',
                    'count' => 6,
                    'what' => "Le périmètre du fichier Excel des coopératives, profil par profil : "
                        . "conseil (national), délégation (régional), coopérative / superviseur / ADG, "
                        . "et profil global. Plus le filtre de référence « SC », qui écarte les acheteurs.",
                    'why' => "Le fichier est ENVOYÉ PAR MAIL : une fois parti, il ne se rattrape pas. Son "
                        . "périmètre mérite donc les mêmes égards que celui d'un écran, et des tests à "
                        . "lui — d'autant qu'il n'est pas identique à celui de la liste.",
                    'guards' => [
                        "⚠️ CONSEIL ET DELEGATION SE RESSEMBLENT MAIS N'ONT PAS LA MÊME ÉTENDUE. CONSEIL "
                            . "est le Conseil du Café-Cacao : périmètre NATIONAL, il exporte TOUTES les "
                            . "coopératives du pays. DELEGATION est régional : sa délégation uniquement. "
                            . "Les deux sont pourtant traités ENSEMBLE ailleurs dans le code (le lien "
                            . "« Consulter le tableau de bord » leur est commun), et c'est ce voisinage "
                            . "qui rend la confusion facile. Elle a eu lieu : CONSEIL a été rangé parmi "
                            . "les profils régionaux, ce qui réduisait son export à une seule délégation. "
                            . "Un test garde chaque côté de la distinction.",
                        "🔐 UN PROFIL RÉGIONAL FERME QUAND IL NE SAIT PAS RÉPONDRE : un compte DELEGATION "
                            . "sans délégation rattachée n'exporte RIEN. Pour un profil dont le périmètre "
                            . "est censé être restreint, ne pas savoir le calculer ne vaut pas permission "
                            . "de tout voir. Cela ne concerne pas les profils nationaux, qui n'ont aucune "
                            . "restriction à calculer.",
                        "⚠️ L'EXPORT ET L'ÉCRAN N'ONT PAS LE MÊME PÉRIMÈTRE POUR LES PROFILS COOPÉRATIVE, "
                            . "ET C'EST VOULU. Un tel profil voit toute sa délégation à l'écran mais "
                            . "n'exporte que SA coopérative. Aligner l'export « pour la cohérence » lui "
                            . "donnerait un fichier contenant les coopératives de ses voisines : un "
                            . "élargissement d'accès déguisé. Un test fige le périmètre étroit.",
                    ],
                ],
                'agribusiness-export-content' => [
                    'name' => 'Extraction des coopératives — contenu et coût',
                    'file' => 'tests/Feature/Agribusiness/AgribusinessExportServiceTest.php',
                    'filter' => 'AgribusinessExportServiceTest',
                    'type' => 'feature',
                    'count' => 9,
                    'what' => "Ce qu'il y a DANS les cellules du fichier : la quantité achetée, le stock, "
                        . "le contact, la délégation, les bornes de période, et la ligne d'en-têtes quand "
                        . "aucune coopérative ne correspond.",
                    'why' => "Les deux colonnes chiffrées appelaient une méthode de modèle PAR "
                        . "COOPÉRATIVE : Stock::agribusinessVerifiedStockQuery() en 5 requêtes et "
                        . "Agribusiness::agribusinessBuyQuery() en 3. Mesuré : 48 requêtes pour 6 "
                        . "coopératives, contre 3 pour l'export entier après correction. Or l'export "
                        . "N'EST PAS PAGINÉ — sur quelques milliers de coopératives, cela faisait des "
                        . "dizaines de milliers de requêtes pour un seul fichier.",
                    'guards' => [
                        "⚠️ LE TEST QUI AUTORISE LE DÉPLACEMENT DU CALCUL : il exécute les DEUX versions "
                            . "sur les mêmes données — les anciennes méthodes de modèle et les nouvelles "
                            . "colonnes de la requête — et exige le même chiffre. C'est plus solide qu'un "
                            . "test qui écrirait « 150 » à la main : celui-là figerait ce que la nouvelle "
                            . "version produit sans jamais dire si c'est ce que l'ancienne produisait.",
                        "Vérifie que le nombre de requêtes ne dépend PAS du nombre de coopératives "
                            . "exportées. C'est la formulation exacte du problème corrigé.",
                        "⚠️ LES DEUX COLONNES N'ONT PAS LA MÊME ASSIETTE, et un test l'empêche d'être "
                            . "« harmonisé » par mégarde : la quantité achetée est bornée à la campagne et "
                            . "ne filtre pas le type d'utilisateur ; le stock n'est borné par AUCUNE "
                            . "campagne mais ne compte que les « delegue » et ne déduit que les « ADG ».",
                        "🐞 L'EXPORT IGNORAIT LA SPÉCULATION CHOISIE. Le calcul lisait "
                            . "session('speculation_id') — or un JOB DE QUEUE N'A PAS DE SESSION : l'appel "
                            . "renvoyait null et le fichier retombait toujours sur le Cacao. Un "
                            . "utilisateur ayant choisi Café recevait un fichier ne correspondant pas à "
                            . "son écran, sans avertissement. La spéculation voyage désormais avec le job.",
                        "🐞 Une coopérative sans délégation faisait échouer le JOB ENTIER "
                            . '($row->delegation->delegation_name sans garde, colonne nullable en base). '
                            . "Côté queue, cela ne produit pas un message : le job repart en file "
                            . "d'attente et l'utilisateur attend un mail qui n'arrivera jamais.",
                        "⚠️ UN TEST DE BOUT EN BOUT écrit le VRAI fichier puis le relit avec "
                            . "PhpSpreadsheet : requête cloisonnée, calcul des colonnes, écriture en flux. "
                            . "Il vérifie au passage que les cellules suivent l'ordre des intitulés — "
                            . "en-têtes et valeurs viennent de deux méthodes différentes (ENTETES et "
                            . "ligne()), et les désynchroniser donnerait un fichier d'apparence normale "
                            . "aux colonnes DÉCALÉES, qui se lit comme une donnée fausse et non comme une "
                            . "erreur.",
                        "⚠️ LES EN-TÊTES NE DÉPENDENT PLUS DES DONNÉES. L'ancienne version les déduisait "
                            . "des CLÉS DE LA PREMIÈRE LIGNE : sans donnée, le classeur partait sans "
                            . "aucun en-tête, d'où la ligne vide qu'il fallait inventer pour porter des "
                            . "clés. Un export vide donne désormais un fichier avec ses colonnes et zéro "
                            . "ligne.",
                        "⚠️ NE JAMAIS REMPLACER ecrireClasseur() PAR rows() : cette dernière ramène tout "
                            . "en mémoire et ne sert qu'aux tests. Voir xlsx-streaming-writer.",
                    ],
                ],
                'xlsx-streaming-writer' => [
                    'name' => 'Écriture Excel en flux (StreamingXlsxWriter)',
                    'file' => 'tests/Feature/Agribusiness/StreamingXlsxWriterTest.php',
                    'filter' => 'StreamingXlsxWriterTest',
                    'type' => 'feature',
                    'count' => 7,
                    'what' => "La classe qui fabrique le fichier .xlsx elle-même, ligne par ligne, sans "
                        . "passer par PhpSpreadsheet : validité du fichier, en-tête en gras, échappement "
                        . "XML, nommage des colonnes au-delà de Z, colonnes numériques à la demande, et "
                        . "empreinte mémoire.",
                    'why' => "L'export des coopératives mourait au-delà de ~7 500 lignes sur un worker "
                        . "limité à 128 Mo, parce que PhpSpreadsheet garde CHAQUE CELLULE en mémoire. "
                        . "Mesuré : 1 000 -> 70 Mo, 5 000 -> 110 Mo, 7 000 -> 124 Mo, 8 000 -> crash. Le "
                        . "nombre de coopératives ne fait qu'augmenter : c'était une date d'expiration.",
                    'guards' => [
                        "⚠️ MÉTHODE DE VÉRIFICATION : chaque test écrit un fichier puis le ROUVRE avec "
                            . "PhpSpreadsheet, un lecteur indépendant. On ne se relit pas soi-même — "
                            . "depuis qu'on fabrique le XLSX à la main, plus personne ne valide le format "
                            . "à notre place.",
                        "⚠️ LE TEST QUI JUSTIFIE LA CLASSE : écrire 20 000 lignes ne doit pas coûter plus "
                            . "de 4 Mo de plus que 200. Si l'empreinte se remet à suivre le volume, le "
                            . "plafond est de retour et l'export finira par tuer le worker.",
                        "⚠️ UN XLSX INVALIDE NE S'OUVRE PAS « À MOITIÉ » : Excel refuse le fichier ENTIER "
                            . "en annonçant seulement qu'il est corrompu. D'où les cas tordus testés "
                            . "explicitement — une esperluette dans un nom de coopérative (ça existe), un "
                            . "caractère de contrôle collé depuis un autre logiciel, plus de 26 colonnes. "
                            . "Chacun est un moyen de produire un fichier que personne ne pourra ouvrir.",
                        "L'en-tête en gras est vérifié en interrogeant la police relue, pas en supposant "
                            . "que styles.xml est correct : un index de style mal référencé passerait "
                            . "autrement inaperçu.",
                        "⚠️ LES NOMBRES SONT UN CHOIX DE L'APPELANT, COLONNE PAR COLONNE. Par défaut "
                            . "tout reste du texte (les exports existants ne changent pas) ; une colonne "
                            . "demandée en nombre ne l'est que si la valeur EST un nombre — « 60.00 » "
                            . "oui, « » ou « 1 500 » non, sans quoi Excel déclarerait le fichier corrompu.",
                        "⚠️ APRÈS Z VIENT AA, PAS BA. La numérotation des colonnes d'Excel n'est pas une "
                            . "base 26 ordinaire — il n'y a pas de « chiffre zéro ». Se tromper d'un cran "
                            . "décale les références de cellules et invalide le fichier.",
                        "⚠️ CES TESTS EXIGENT L'EXTENSION PHP « zip » (ils s'ignorent proprement sinon). "
                            . "Elle est activée dans C:\\tools\\php83\\php.ini ; la production l'a "
                            . "forcément, PhpSpreadsheet en dépendait déjà.",
                    ],
                ],
                'purchase-etat-versement' => [
                    'name' => "Colonne Etat : l'argent est-il arrive ?",
                    'file' => 'tests/Feature/Purchase/PurchaseEtatVersementTest.php',
                    'filter' => 'PurchaseEtatVersementTest',
                    'type' => 'feature',
                    'count' => 18,
                    'what' => "La fenetre « Etat du paiement » de l'historique des achats dit si l'argent est arrive "
                        . "chez le producteur : credite sur sa carte pour un achat classique, recu sur son "
                        . "telephone pour un achat Mobile Money. Verifie la regle, et le rapprochement "
                        . "entre un achat et son operation Push.",
                    'why' => "Un achat Mobile Money passe PAYE des que le DEPOT aboutit, avant que le "
                        . "producteur ait recu quoi que ce soit. Le statut de l'achat ne prouve donc rien : "
                        . "sans cette colonne, rien a l'écran ne distingue un paiement recu d'un versement "
                        . "echoue.",
                    'guards' => [
                        "Le rapprochement est borne au producteur de l'achat : sans cela on afficherait le versement d'un producteur sur l'achat d'un autre. Un test le verifie explicitement.",
                        "Un achat marque PAYE dont le versement a echoue doit rester alertant, jamais vert.",
                        "Un achat IMPAYE affiche « Relance a effectuer », pas « Paiement echoue » : la ligne paiement_failed creee au meme moment est ce que le delegue relance depuis son terminal. Le libelle doit dicter le geste, pas classer la ligne.",
                        "Un depot-vente non regle est examine AVANT le canal : tant que la cooperative n'a pas paye, la question « par quel canal » n'a pas de reponse. Il affichait « Statut inconnu » faute de statut de paiement sur l'achat.",
                        "L'etat n'est plus affiche en colonne mais dans une fenetre ouverte pour UN achat : Purchase::farmerPayout() y retrouve sa place, et la liste des achats a perdu la sous-requete que la colonne imposait.",
                    ],
                ],
                'purchase-etat-modal' => [
                    'name' => "Fenetre Etat du paiement",
                    'file' => 'tests/Feature/Purchase/EtatVersementModalTest.php',
                    'filter' => 'EtatVersementModalTest',
                    'type' => 'feature',
                    'count' => 3,
                    'what' => "La fenetre ouverte par le bouton « Etat du paiement », sous « Reclamation » "
                        . "dans le detail d'une transaction. Verifie que le verdict traverse bien le "
                        . "composant, et qu'un achat introuvable affiche un message plutot qu'une erreur.",
                    'why' => "C'est le seul endroit ou le support lit si le producteur a recu son argent. "
                        . "Un achat Mobile Money passe PAYE des le depot : la fenetre est ce qui distingue "
                        . "un paiement recu d'un versement echoue.",
                    'guards' => [
                        "Un achat marque PAYE dont le versement a echoue doit s'afficher en « Sorti, non recu », jamais en vert.",
                    ],
                ],
                'purchase-table-scope' => [
                    'name' => 'Historique des achats — qui voit quoi',
                    'file' => 'tests/Feature/Purchase/PurchaseTableScopeTest.php',
                    'filter' => 'PurchaseTableScopeTest',
                    'type' => 'feature',
                    'count' => 19,
                    'what' => "Le cloisonnement de l'écran des achats, qui se calcule en DEUX temps : "
                        . "(1) quelle ORGANISATION — les quatre profils NATIONAUX (ADMINISTRATEUR, "
                        . "CONSEIL, DEVELOPER, PANELYS) voient tout le pays, DELEGATION est borné à sa "
                        . "délégation, un profil coopérative ou acheteur à la sienne ; (2) quels AGENTS "
                        . "de cette organisation — les DÉLÉGUÉS pour une coopérative, les PISTEURS pour "
                        . "un acheteur. Plus la campagne retenue, le filtre « type d'achat » et la "
                        . "recherche.",
                    'why' => "query() choisissait entre HUIT méthodes quasi identiques — même select de 18 "
                        . "colonnes, même with de 6 relations, environ 350 lignes de copier-coller où seul "
                        . "le where changeait. La divergence avait commencé : deux copies portaient un "
                        . "commentaire que les six autres n'avaient pas. Impossible de les fusionner sans "
                        . "filet : une condition oubliée élargit silencieusement ce qu'un profil voit.",
                    'guards' => [
                        "🔐 LA RECHERCHE NE DOIT PAS PERCER LE CLOISONNEMENT. Le test cherche la référence "
                            . "d'un achat d'une AUTRE délégation : si un « orWhere » sort un jour du "
                            . "groupe, il apparaît. En SQL, AND lie plus fort que OR — c'est exactement la "
                            . "fuite qui s'était produite sur l'écran des producteurs.",
                        "⚠️ CONSEIL EST NATIONAL, DELEGATION EST RÉGIONAL. Les deux se ressemblent dans le "
                            . "code et la confusion a DÉJÀ eu lieu sur l'export des coopératives, où elle "
                            . "avait réduit le fichier du Conseil à presque rien. Deux tests opposés "
                            . "gardent la distinction : ne pas les « aligner ».",
                        "⚠️ L'ORDRE DES BRANCHES EST DU COMPORTEMENT. DELEGATION est testé AVANT les "
                            . "profils nationaux : un compte régional qui porterait aussi un rôle "
                            . "d'administration reste borné à sa délégation. Le profil le plus "
                            . "restrictif l'emporte ; l'inverse ouvrirait un périmètre national à "
                            . "quelqu'un dont ce n'est pas le métier.",
                        "🐞 CORRIGÉ : un ADMINISTRATEUR qui n'avait pas choisi de coopérative voyait une "
                            . "page VIDE, quand un DEVELOPER voyait tout le pays. Deux branches lui "
                            . "étaient réservées AVANT le test des profils globaux ; la seconde se "
                            . "déclenchait dès qu'une campagne était en cours — presque toujours — et "
                            . "bornait aux délégués d'une coopérative nulle, d'où « whereIn(…, []) ». "
                            . "Personne n'avait décidé cela. Le test boucle EXPRÈS sur les quatre "
                            . "profils nationaux : traiter l'un d'eux à part est l'erreur qui vient "
                            . "d'être corrigée.",
                        "⚠️ SEULS LES ACHATS SAISIS PAR UN DÉLÉGUÉ COMPTENT, POUR TOUS LES PROFILS. Un "
                            . "achat n'est pas rattaché à une coopérative mais à l'UTILISATEUR qui l'a "
                            . "saisi, et la table users mélange agents de terrain et comptes de "
                            . "gestion : COOPERATIVE, COOPERATIVE-SUPERVISEUR, MAGASINIER et ADG "
                            . "enregistrent aussi des achats (constaté en base). Le test boucle sur "
                            . "cinq profils de consultation ET quatre profils de saisie : poser ce "
                            . "filtre dans une seule branche — ce que faisait l'ancien code — faisait "
                            . "lire deux chiffres différents à deux comptes de supervision regardant la "
                            . "même coopérative.",
                        "⚠️ LE TYPE D'AGENT SUIT L'ORGANISATION REGARDÉE, PAS LE PROFIL DU VISITEUR. "
                            . "Chez un ACHETEUR (agribusiness dont la référence commence par « A », "
                            . "même table que les coopératives) ce sont les PISTEURS qui collectent. Un "
                            . "administrateur consultant un acheteur voit donc ses pisteurs, et non une "
                            . "page vide — ce qu'aurait produit un filtre calé sur le profil du "
                            . "visiteur.",
                        "⚠️ LA POPULATION « PISTEUR » EST HÉTÉROGÈNE : type PISTEUR, MAIS AUSSI type "
                            . "DELEGUE rattaché à un acheteur (comptes historiques). C'est la "
                            . "définition qu'encode déjà Pisteur\\PisteurTable, reprise telle quelle "
                            . "plutôt que d'en inventer une seconde. N'en retenir qu'une ferait "
                            . "disparaître des transactions sans aucun signal.",
                        "⚠️ LA CASSE DU TYPE : l'application écrit « DELEGUE » en MAJUSCULES "
                            . "(Delegue\\CreateDelegue), l'ancien code filtrait « delegue » en "
                            . "minuscules. Cela ne fonctionnait que parce que MySQL comme SQL Server "
                            . "comparent sans tenir compte de la casse PAR DÉFAUT — une configuration, "
                            . "pas une garantie. Les fixtures utilisent désormais la valeur réelle. "
                            . "NB : toute la suite Stats filtre encore en minuscules.",
                        "⚠️ « year_purchase_id » de la session N'A PLUS AUCUN EFFET sur le périmètre : "
                            . "elle ne servait qu'à faire basculer l'administrateur d'une branche à "
                            . "l'autre (donc à faire apparaître ou disparaître les achats des "
                            . "superviseurs, sans rapport avec les campagnes). Un test le vérifie "
                            . "plutôt que de faire confiance à la lecture du code.",
                    ],
                ],
                'purchase-table-cost' => [
                    'name' => 'Historique des achats — coût en requêtes',
                    'file' => 'tests/Feature/Purchase/PurchaseTableQueryCountTest.php',
                    'filter' => 'PurchaseTableQueryCountTest',
                    'type' => 'feature',
                    'count' => 1,
                    'what' => "Le nombre de requêtes SQL nécessaires pour afficher une page de 25 achats, "
                        . "colonne « Date d'échéance » rendue.",
                    'why' => "🐞 Cette colonne testait « \$row->depotventes » — donc la relation était DÉJÀ "
                        . "CHARGÉE — puis allait quand même rechercher la même ligne en base avec "
                        . "Depotvente::where(...)->first(). Mesuré : 34 requêtes avant, 9 après. Vingt-cinq "
                        . "requêtes exactement, soit une par ligne affichée.",
                    'guards' => [
                        "Vérifie que le nombre de requêtes ne dépend PAS du nombre de lignes affichées : "
                            . "c'est la formulation exacte du problème corrigé. Remettre un appel de "
                            . "modèle dans une colonne « juste pour cette petite valeur » rend le test "
                            . "rouge — rien d'autre ne le signalerait avant la production.",
                        "⚠️ CHAQUE achat du test porte un dépôt-vente : sans cela la colonne sortait tout "
                            . "de suite et le défaut restait invisible. Un test mal monté aurait été vert "
                            . "sur le code défectueux.",
                        "⚠️ On COMPTE les requêtes, on ne chronomètre pas : une durée dépend de la machine "
                            . "et rendrait le test instable. Le compte, lui, est une propriété du code. "
                            . "Attention, il se transpose à SQL Server, PAS la durée.",
                    ],
                ],
                'chargement-depuis-achats-ecran' => [
                    'name' => "Chargement sans scan — l'écran et ses accès",
                    'file' => 'tests/Feature/Chargement/ConstituerDepuisAchatsEcranTest.php',
                    'filter' => 'ConstituerDepuisAchatsEcranTest',
                    'type' => 'feature',
                    'count' => 25,
                    'what' => "Le parcours « constituer un chargement depuis les achats », sans scan : "
                        . "qui ouvre l'écran, quels chargements proposent « Compléter depuis les "
                        . "achats », la sélection d'un achat entier ou de quelques sacs, le retrait "
                        . "d'un sac, d'un achat ou d'un délégué, et le résumé qui suit. Plus, "
                        . "désormais : la page /chargements ne propose plus le bouton « Constituer "
                        . "depuis les achats ».",
                    'why' => "C'est un parcours de saisie MANUELLE de ce que le scan produit "
                        . "normalement : il crée des lignes de chargement sans passer par le "
                        . "magasinier. Son accès et son périmètre méritent donc d'être figés aussi "
                        . "précisément que ceux d'un export.",
                    'guards' => [
                        "⚠️ LE BOUTON RETIRÉ DE /chargements OUVRAIT LE MODE CRÉATION : l'écran sans "
                            . "chargement, en-tête à saisir et sacs à choisir d'un seul geste. Le "
                            . "parcours retenu passe par « Nouveau chargement » puis par l'action "
                            . "« Compléter depuis les achats » sur la ligne du chargement encore vide.",
                        "\U0001F534 RETIRER LE BOUTON N'EST PAS FERMER L'ACCÈS. La route accepte "
                            . "toujours d'être appelée SANS chargement — voir "
                            . "ChargementController::depuisAchats() — et reste joignable par son URL "
                            . "pour qui détient la permission. Confondre les deux ferait croire le "
                            . "chemin verrouillé alors qu'il ne l'est pas.",
                        "⚠️ « Compléter depuis les achats » n'apparaît que sur un chargement EN "
                            . "ATTENTE, ENCORE VIDE, et DE SON AUTEUR. La règle est revérifiée à "
                            . "l'ouverture et à la validation, pas seulement à l'affichage du bouton : "
                            . "une ligne d'action masquée ne protège rien.",
                        "⚠️ UN COMPTE SANS COOPÉRATIVE EST REFUSÉ MÊME AVEC LA PERMISSION. Sans cette "
                            . "branche, il n'aurait aucun périmètre — et un périmètre absent s'ouvre "
                            . "plus souvent qu'il ne se ferme.",
                        "⚠️ CE TEST N'AFFIRME PAS LA PRÉSENCE DE « Nouveau chargement ». Ce bouton "
                            . "dépend de la permission CHARGEMENT AJOUT, qui vit EN BASE et n'est pas "
                            . "accordée au décor : l'affirmer rendrait le test rouge pour une raison "
                            . "étrangère à ce qu'il mesure.",
                        "🔐 LA PERMISSION NE SUFFIT PAS : LA COOPÉRATIVE DOIT ÊTRE DANS LA LISTE "
                            . "(config/chargement.php, par référence). Une coop hors liste est refusée "
                            . "à la page, au composant, au service, et ne voit pas « Compléter depuis "
                            . "les achats ». Le décor y inscrit sa coopérative ; sa voisine n'y est pas.",
                    ],
                ],

                'chargement-table-scope' => [
                    'name' => 'Liste des chargements — qui voit quoi',
                    'file' => 'tests/Feature/Chargement/ChargementTableScopeTest.php',
                    'filter' => 'ChargementTableScopeTest',
                    'type' => 'feature',
                    'count' => 17,
                    'what' => "Le cloisonnement de la liste des chargements et ses filtres. DELEGATION "
                        . "est borné à sa seule délégation ; CONSEIL (par son type) et les rôles "
                        . "ADMINISTRATEUR, DEVELOPER, PANELYS voient le pays ; tout autre compte est "
                        . "borné à sa coopérative, et ne voit RIEN s'il n'en a pas. Plus la recherche, "
                        . "le menu de statut, le filtre de campagne et les deux bornes de date.",
                    'why' => "Ce fichier a commencé comme un filet de CARACTÉRISATION avant l'extraction "
                        . "vers ChargementListService : il figeait les défauts pour qu'on puisse "
                        . "déplacer la logique sans rien changer par accident. Les tests qui figeaient "
                        . "un comportement faux ont ensuite été RETOURNÉS un par un, correctif sous les "
                        . "yeux — c'était le but. Le rattachement à une coopérative est INDIRECT : la "
                        . "table chargements ne porte pas de agribusiness_id, elle porte un user_id, et "
                        . "le périmètre remonte user -> agribusiness -> delegation.",
                    'guards' => [
                        "🔐 LA RECHERCHE NE PERCE PAS LE CLOISONNEMENT. Le test cherche explicitement la "
                            . "référence d'un chargement d'une AUTRE coopérative. Le défaut a existé : "
                            . "when(recherche) puis whereIn(user_id) produisait un SQL plat, et comme "
                            . "AND lie plus fort que OR, la restriction ne portait que sur le dernier "
                            . "terme. Le correctif est un groupe — where(function ...) — autour des "
                            . "conditions de recherche. Ne JAMAIS en sortir un orWhere.",
                        "⚠️ L'ORDRE DES BRANCHES EST DU COMPORTEMENT. DELEGATION est évalué AVANT les "
                            . "profils nationaux : un compte régional qui porte aussi le rôle "
                            . "ADMINISTRATEUR reste borné à sa délégation. Un test dédié le vérifie ; "
                            . "réordonner les branches lui ouvrirait le pays sans qu'aucune règle n'ait "
                            . "été réécrite.",
                        "⚠️ CONSEIL EST NATIONAL ET S'IDENTIFIE PAR SON « type », les trois autres "
                            . "profils nationaux par leur RÔLE. Le mélange est assumé : c'est ainsi que "
                            . "le reste de l'application procède. La confusion CONSEIL / DELEGATION a "
                            . "déjà réduit l'export du Conseil à presque rien.",
                        "🔐 PORTE FERMÉE SUR PÉRIMÈTRE INDÉTERMINÉ. Un compte sans coopérative et sans "
                            . "profil national ne voit RIEN, une délégation sans delegation_id non "
                            . "plus. Ce dépôt a déjà connu l'inverse — une restriction qui DISPARAÎT au "
                            . "lieu de s'appliquer. Un écran vide se signale ; un écran trop plein, non.",
                        "⚠️ CE QUI N'A PAS ÉTÉ REPRIS DES ACHATS : là-bas seuls les achats saisis par un "
                            . "DÉLÉGUÉ comptent. Un chargement est demandé par un ADG ou un compte "
                            . "coopérative, jamais par un délégué : recopier ce second filtre aurait "
                            . "vidé tous les écrans.",
                        "⚠️ LE MENU DE STATUT NE FAIT PAS UNE ÉGALITÉ. Il envoie « en attente », "
                            . "« terminé », « en pause » en minuscules quand la base stocke « En "
                            . "attente », « Terminé », « En pause ». Une valeur inconnue ne restreint "
                            . "plus rien — avant, un else sans garde la faisait retomber sur « En "
                            . "pause ». Et les deux menus filtrent désormais pour TOUS les profils : "
                            . "ils n'étaient appliqués que dans la branche coopérative, donc décoratifs "
                            . "ailleurs.",
                        "⚠️ LES BORNES DE DATE PORTENT SUR created_at, pas sur la colonne date du "
                            . "chargement. Deux dates différentes aux noms presque identiques : les "
                            . "confondre décale silencieusement tout le filtrage.",
                    ],
                ],
                'chargement-export-scope' => [
                    'name' => 'Extraction des chargements — périmètre et contenu',
                    'file' => 'tests/Feature/Chargement/ChargementExportScopeTest.php',
                    'filter' => 'ChargementExportScopeTest',
                    'type' => 'feature',
                    'count' => 12,
                    'what' => "Le fichier d'extraction dit la même chose que l'écran : même périmètre "
                        . "(délégation, profils nationaux, coopérative, porte fermée si indéterminé), "
                        . "mêmes filtres (recherche, statut, campagne, période), et les neuf en-têtes "
                        . "avec les valeurs d'une ligne.",
                    'why' => "🐞 LE JOB AVAIT SA PROPRE COPIE DU CLOISONNEMENT et elle divergeait : "
                        . "il écrivait if (user && user->agribusiness_id) puis bornait à la "
                        . "coopérative. Le filtre ne s'appliquait donc QUE si le demandeur avait une "
                        . "coopérative — un compte DELEGATION, CONSEIL ou administrateur n'en a pas, et "
                        . "recevait la TOTALITÉ des chargements du pays. Une restriction qui DISPARAÎT "
                        . "au lieu de s'appliquer, sur un fichier qui part par mail et ne se rattrape "
                        . "pas. L'écart est devenu franc le jour où l'écran a été cloisonné.",
                    'guards' => [
                        "⚠️ AUCUN TEST DE CE FICHIER NE POSE DE SESSION (sauf celui qui vérifie "
                            . "justement qu'elle n'est PAS lue). C'est délibéré : le job tourne dans un "
                            . "worker, où il n'y a pas de session. Un service qui s'en remettrait à une "
                            . "session les ferait échouer immédiatement.",
                        "🔐 UN DEMANDEUR INTROUVABLE N'EXPORTE RIEN. Un job peut s'exécuter longtemps "
                            . "après sa mise en file et le compte a pu être supprimé. Sans ce garde-fou "
                            . "on ne planterait même pas : on retomberait sur « aucun filtre ».",
                        "🐞 LE FILTRE DE CAMPAGNE ÉTAIT TRANSMIS ET IGNORÉ. L'écran envoyait un year_id "
                            . "lu dans session('year_purchase_id') — la campagne de l'écran des ACHATS "
                            . "— et le job ne lisait jamais cette clé. Un test vérifie que la valeur du "
                            . "menu part bien, et que celle de la session ne part plus.",
                        "⚠️ LES NEUF EN-TÊTES SONT FIGÉS, « statut » EN MINUSCULE COMPRIS. Des "
                            . "destinataires ont des tableurs et des imports calés dessus.",
                        "🔴 LA COLONNE « Date » N'EST VÉRIFIÉE QUE PAR SON FORMAT, et le commentaire du "
                            . "test explique pourquoi : sur cette base la colonne s'appelle DATE en "
                            . "MAJUSCULES, donc l'accesseur getDateAttribute() reçoit null et "
                            . "Carbon::parse(null) rend MAINTENANT. Question ouverte pour la "
                            . "production, qui est sur SQL Server.",
                    ],
                ],
                'chargement-item-export' => [
                    'name' => "Éléments d'un chargement — exporter tout le chargement",
                    'file' => 'tests/Feature/Chargement/ChargementItemExportTest.php',
                    'filter' => 'ChargementItemExportTest',
                    'type' => 'feature',
                    'count' => 21,
                    'what' => "L'extraction des éléments d'un chargement contient TOUT le chargement, y "
                        . "compris un sac chargé un mois plus tôt, et reste enfermée dans un seul "
                        . "chargement, celui de sa propre coopérative. Deux tests vérifient en outre "
                        . "que ni le job ni la fenêtre n'exposent plus la moindre borne temporelle. "
                        . "Huit autres vérifient que le fichier ARRIVE : un vrai classeur joint au "
                        . "mail, un sac sans achat qui ne fait pas tomber le fichier, un coût en "
                        . "requêtes qui ne grandit pas avec le chargement, la file « exports », un "
                        . "mail d'échec au demandeur, et une fenêtre qui refuse une adresse invalide.",
                    'why' => "La période était OBLIGATOIRE et FORCÉE À SEPT JOURS : la date de fin était "
                        . "calculée à « début + 7 jours » et le champ était en lecture seule. Un "
                        . "chargement étalé sur trois semaines demandait donc trois extractions, à "
                        . "recoller à la main. Elle a d'abord été rendue facultative, puis RETIRÉE : un "
                        . "chargement est déjà un périmètre arrêté, et le découper par date de saisie "
                        . "ne répond à aucune question métier.",
                    'guards' => [
                        "🐞 LE FILTRE SUR LE CHARGEMENT ÉTAIT CONDITIONNEL, et le cloisonnement par "
                            . "coopérative était écrit DANS LE MÊME « if ». Le chargement_id vient de la "
                            . "session ; une session vide donne null, et les deux filtres "
                            . "DISPARAISSAIENT ensemble : le classeur partait alors avec tous les "
                            . "éléments de chargement de la base, toutes coopératives mêlées. Même "
                            . "défaut que chargement-export-scope, sur le job voisin.",
                        "🔴 C'EST LA RAISON POUR LAQUELLE CE TEST EXISTE. Les dates obligatoires "
                            . "bornaient la requête par effet de bord et limitaient le dégât à une "
                            . "semaine de données. Les retirer enlève ce garde-fou accidentel : il "
                            . "fallait exiger le chargement AVANT de lever la contrainte de date, pas "
                            . "après.",
                        "⚠️ DEUX TESTS REGARDENT UNE SIGNATURE, PAS UN RÉSULTAT, et c'est délibéré. "
                            . "Tant qu'un paramètre de date subsiste quelque part, un appelant peut le "
                            . "remplir et produire un fichier PARTIEL que rien, à la lecture, ne "
                            . "distingue d'un fichier complet. Le seul moyen sûr de fermer ce chemin "
                            . "est qu'il n'existe plus — d'où la vérification par réflexion.",
                        "⚠️ LE TEST APPELLE donnees() ET NON handle(). La requête vivait au milieu de "
                            . "l'envoi du mail, donc rien n'était vérifiable : elle a été extraite dans "
                            . "une méthode publique qui rend les lignes. null y signifie « rien ne doit "
                            . "sortir », un tableau vide « ce chargement n'a pas de sac » — les deux ne "
                            . "se confondent pas, le premier n'envoie aucun mail.",
                        "⚠️ AUCUN TEST NE POSE DE SESSION : le job tourne dans un worker de queue, où "
                            . "il n'y en a pas. Tout ce dont il a besoin voyage dans ses paramètres.",
                        "🐞 « JE N'AI JAMAIS REÇU LE FICHIER ». Des coopératives ne recevaient rien, "
                            . "sans aucun message. Trois causes silencieuses : (1) la file commune "
                            . "tuait le job à 60 s et le rejouait deux fois, alors que chaque ligne "
                            . "coûtait QUATRE requêtes de plus (relations non préchargées) ; (2) un "
                            . "seul scellé sans achat retrouvé levait « Attempt to read property on "
                            . "null » et perdait le fichier ENTIER ; (3) aucun failed() ne prévenait "
                            . "le demandeur.",
                        "⚠️ LE TEST DU COÛT COMPARE DEUX CHARGEMENTS DE TAILLES DIFFÉRENTES. Avec le "
                            . "préchargement, 1 sac et 5 sacs coûtent le même nombre de requêtes. Si "
                            . "ce test casse, une relation lue ligne à ligne s'est réintroduite — et "
                            . "le délai reviendra avec elle sur les gros chargements.",
                        "⚠️ LE CLASSEUR EST JOINT PAR SON CONTENU, PAS PAR SON CHEMIN. attach(\$chemin) "
                            . "ne lit le fichier qu'à la sérialisation du mail, parfois APRÈS sa "
                            . "suppression dans le « finally ». Le test de bout en bout l'a révélé : il "
                            . "échoue si l'on revient à attach().",
                        "🔐 LE PÉRIMÈTRE EST CELUI DE L'ÉCRAN DES CHARGEMENTS (ChargementListService), "
                            . "pas une copie : DELEGATION = sa délégation, CONSEIL/ADMINISTRATEUR/"
                            . "DEVELOPER/PANELYS = le pays, coopérative = la sienne, sinon rien. "
                            . "L'ancienne règle « filtrer SI le compte a une coopérative » ne bornait "
                            . "un compte DELEGATION à RIEN : il exportait n'importe quelle région.",
                        "🔐 LE userId EST IMPOSÉ PAR LA FENÊTRE (auth()->id()). Les critères sont une "
                            . "propriété publique Livewire, réécrivable dans le navigateur : un gérant "
                            . "y glissant l'identifiant d'un compte national exportait avec ses droits.",
                        "⚠️ LE PÉRIMÈTRE EST VÉRIFIÉ DEUX FOIS, ET LE REFUS EST TOUJOURS DIT. La fenêtre "
                            . "le vérifie AVANT d'annoncer un fichier (erreur immédiate) ; le job le "
                            . "revérifie et, s'il refuse, ÉCRIT au demandeur sans joindre de classeur. Un "
                            . "refus muet reproduisait exactement la plainte « jamais reçu ».",
                        "⚠️ LE POIDS EST UNE CELLULE NUMÉRIQUE : sur du texte, la SOMME d'Excel répond 0 "
                            . "et la coopérative ne retrouve plus le tonnage du camion. Le test relit la "
                            . "pièce jointe avec PhpSpreadsheet.",
                    ],
                ],
                'export-file-livraison' => [
                    'name' => "Exports — le fichier survit à une panne de mail",
                    'file' => 'tests/Feature/Chargement/ExportFileLivraisonTest.php',
                    'filter' => 'ExportFileLivraisonTest',
                    'type' => 'feature',
                    'count' => 12,
                    'what' => "Quand le serveur de mail refuse l'envoi, le classeur RESTE sur le disque pour "
                        . "l'essai suivant ; si tous les essais échouent, il est confié à l'application "
                        . "(table export_files), le mail d'avertissement porte un lien, et un bandeau le "
                        . "propose au demandeur — à lui seul. La purge efface les fichiers expirés.",
                    'why' => "🐞 LA VRAIE CAUSE DES EXPORTS JAMAIS REÇUS (Horizon, 23/10) : « Swift_TransportException: "
                        . "Expected response code 250 but got an empty response ». Le classeur était prêt ; "
                        . "le serveur de mail raccrochait, tout l'après-midi, puis il est revenu. Trois essais "
                        . "à la suite tombaient tous dans la même panne, et le fichier était perdu.",
                    'guards' => [
                        "⚠️ LA PANNE EST SIMULÉE avec l'exception exacte vue en production (doublure de la "
                            . "façade Mail). On ne teste pas Swiftmailer : on teste ce que NOTRE code fait "
                            . "quand l'envoi échoue.",
                        "⚠️ LE JETON EST FIXÉ À LA CRÉATION DU JOB et voyage dans sa charge : chaque essai "
                            . "écrit au même endroit, et failed() sait où retrouver le classeur. Un nom "
                            . "aléatoire par essai rendrait le fichier introuvable après le dernier.",
                        "🔐 LE TÉLÉCHARGEMENT EST RÉSERVÉ AU PROPRIÉTAIRE, et un autre compte reçoit 404 "
                            . "(pas 403) : il n'apprend même pas que le fichier existe. Le navigateur désigne "
                            . "une ligne de export_files, jamais un chemin de fichier.",
                        "⚠️ LE BANDEAU NE DÉPEND PAS DU MAIL : c'est tout son intérêt. Le mail qui annonce le "
                            . "lien passe par le même serveur, qui peut être encore en panne.",
                        "⚠️ LA PURGE EFFACE LE FICHIER AVANT LA LIGNE : l'inverse laisserait sur le disque un "
                            . "classeur avec des noms de producteurs que plus rien ne référence.",
                        "🐞 PIÈGE SQL SERVER : un identifiant peut revenir en MAJUSCULES (uniqueidentifier) ou "
                            . "complété d'espaces (nchar). Une égalité stricte refusait au propriétaire son "
                            . "propre fichier, en QA/PROD seulement. D'où user_id en char(36) et une "
                            . "comparaison insensible à la casse ; le test reproduit la majuscule.",
                        "⚠️ SEULE LA PANNE DE MAIL EST RÉESSAYÉE. Une erreur de fabrication du classeur fait "
                            . "échouer le job tout de suite (fail()), sans attendre 42 minutes ni tenter "
                            . "d'envoyer quoi que ce soit.",
                    ],
                ],
                'chargement-mass-delete' => [
                    'name' => 'Liste des chargements — pas de suppression de masse',
                    'file' => 'tests/Feature/Chargement/ChargementTableMassDeleteTest.php',
                    'filter' => 'ChargementTableMassDeleteTest',
                    'type' => 'feature',
                    'count' => 2,
                    'what' => "L'absence de destroySelected() sur l'écran des chargements, et le fait "
                        . "que le préfixe des préférences d'écran ne soit plus « lots ».",
                    'why' => "🔴 Le composant avait été RECOPIÉ depuis l'écran des lots et en avait gardé "
                        . "deux choses. D'une part tableName = 'lots' — or dans le socle rappasoft cette "
                        . "propriété ne désigne AUCUNE table, elle ne fait que préfixer les préférences "
                        . "d'écran en session. D'autre part un destroySelected() qui la lisait comme un "
                        . "vrai nom de table : la suppression de masse de l'écran des chargements "
                        . "effaçait donc dans les SCELLÉS, avec des identifiants de chargements.",
                    'guards' => [
                        "⚠️ « AUCUN BOUTON NE L'APPELLE » N'EST PAS UNE PROTECTION. La liste des actions "
                            . "groupées était vide et aucune vue n'appelait la méthode, ce qui la faisait "
                            . "passer pour du code mort. Toute méthode PUBLIQUE d'un composant Livewire "
                            . "est appelable depuis le navigateur — c'est le fonctionnement normal du "
                            . "framework — et il n'y avait ici aucun contrôle de permission.",
                        "⚠️ UN TEST D'ABSENCE, ASSUMÉ. Il paraît vide ; il garde une suppression. Si "
                            . "quelqu'un recopie de nouveau un composant voisin — c'est exactement ainsi "
                            . "que celui-ci est né — le test le dit immédiatement.",
                        "🔴 LE MÊME DÉFAUT EXISTE ENCORE SUR ChargementItem\\ChargementItemTable "
                            . "(tableName = 'lots' + destroySelected). Il n'est pas couvert ici : c'est "
                            . "un autre écran, à traiter dans sa propre tranche.",
                    ],
                ],
                'chargement-table-cost' => [
                    'name' => 'Liste des chargements — coût en requêtes',
                    'file' => 'tests/Feature/Chargement/ChargementTableQueryCountTest.php',
                    'filter' => 'ChargementTableQueryCountTest',
                    'type' => 'feature',
                    'count' => 1,
                    'what' => "Le nombre de requêtes SQL nécessaires pour afficher une page de 10 "
                        . "chargements, colonne « Quantité chargée » rendue.",
                    'why' => "🐞 TROIS colonnes de cet écran (quantité chargée, statut, actions) somment "
                        . "les poids de chargementItems, et la relation n'était PAS préchargée : une "
                        . "requête par ligne affichée. Le préchargement a été ajouté au service ; ce "
                        . "test empêche qu'on l'en retire.",
                    'guards' => [
                        "⚠️ IL GARDE AUSSI CONTRE UNE FAUSSE SIMPLIFICATION : remplacer la somme en "
                            . "mémoire par un sum('weight') sur la relation redonnerait exactement le "
                            . "même affichage tout en repartant en base à chaque ligne.",
                        "⚠️ LE DÉCOR DOIT ÊTRE ASSEZ RICHE. Chaque chargement porte une ligne de "
                            . "chargement ET un magasin : sans ligne, la relation vide se lit sans "
                            . "requête et le test passerait pour la mauvaise raison.",
                        "⚠️ On COMPTE les requêtes, on ne chronomètre pas : une durée dépend de la "
                            . "machine et rendrait le test instable. Le compte se transpose à SQL "
                            . "Server, PAS la durée.",
                        "🐞 IL A DÉJÀ SERVI. En posant le périmètre national, estUnProfilNational() "
                            . "avait été écrite avec isAdmin() / isDeveloper() / isPanelysAgent() : "
                            . "chacune passe par hasRole(), qui interroge la base À CHAQUE APPEL. Trois "
                            . "requêtes de plus par appel de query(), que le socle appelle plusieurs "
                            . "fois par rendu. Le test l'a attrapé immédiatement ; la méthode lit "
                            . "désormais la RELATION ->roles, chargée une seule fois.",
                    ],
                ],
                'purchase-export-scope' => [
                    'name' => 'Extraction des achats — périmètre',
                    'file' => 'tests/Feature/Purchase/PurchaseExportScopeTest.php',
                    'filter' => 'PurchaseExportScopeTest',
                    'type' => 'feature',
                    'count' => 13,
                    'what' => "Qui exporte quels achats, et avec quels filtres : profil (les quatre "
                        . "profils nationaux exportent le pays, DELEGATION sa délégation, un ACHETEUR "
                        . "les achats de ses PISTEURS), organisation choisie, type d'achat, recherche, "
                        . "filtres avancés et période. Le fichier doit contenir exactement ce que "
                        . "l'écran montre — filtre sur l'agent de terrain compris.",
                    'why' => "🐞 L'ANCIEN SERVICE N'EXPORTAIT PAS CE QUE L'ÉCRAN MONTRAIT. Il calculait son "
                        . "périmètre en lisant session('agribusiness_id') alors qu'il s'exécute dans un "
                        . "WORKER DE QUEUE, où il n'y a pas de session : la valeur était toujours nulle. "
                        . "Pire, la liste d'identifiants vide faisait ABANDONNER le filtre "
                        . "(« if (empty(\$values)) return \$query; »). Le fichier envoyé par mail contenait "
                        . "donc PLUS de lignes que son destinataire n'en voit — sans erreur, sans trace. "
                        . "L'écran transmettait bien agribusiness_id et purchase_type : le service ne les "
                        . "lisait jamais.",
                    'guards' => [
                        "⚠️ AUCUN TEST DE CE FICHIER NE POSE DE SESSION. C'est délibéré : ils reproduisent "
                            . "les conditions réelles du worker. Un service qui se remettrait à lire la "
                            . "session les ferait échouer immédiatement.",
                        "🔐 La recherche ne perce pas le cloisonnement du fichier, même garde que sur "
                            . "l'écran — et ici l'enjeu est plus grave : un fichier parti par mail ne se "
                            . "rattrape pas.",
                        "⚠️ AUCUNE LIGNE PERDUE À LA PAGINATION. lazy() découpe par DÉCALAGE : avec un "
                            . "ORDER BY non unique — created_at, dont les saisies en masse produisent des "
                            . "ex æquo — des lignes sont SAUTÉES et d'autres DUPLIQUÉES dans un fichier "
                            . "d'apparence normale. Le test écrit 40 achats au même instant et exige 40 "
                            . "références distinctes. L'identifiant sert de départage : ne pas le retirer.",
                    ],
                ],
                'purchase-export-content' => [
                    'name' => 'Extraction des achats — contenu du fichier',
                    'file' => 'tests/Feature/Purchase/PurchaseExportContentTest.php',
                    'filter' => 'PurchaseExportContentTest',
                    'type' => 'feature',
                    'count' => 5,
                    'what' => "Ce qu'il y a DANS les cellules : les seize en-têtes dans l'ordre, une ligne "
                        . "d'achat colonne par colonne (dates, montants, libellés traduits), et l'effet "
                        . "d'un dépôt-vente sur le type, le statut et l'échéance.",
                    'why' => "Écrit AVANT le remplacement du moteur d'écriture, pour que le fichier reçu "
                        . "par les utilisateurs ne change pas d'une virgule pendant qu'on change la façon "
                        . "de le produire. Le moteur A été remplacé : seule la méthode qui écrit le "
                        . "fichier a changé, les assertions sont restées identiques au caractère près.",
                    'guards' => [
                        "⚠️ ON RELIT LE VRAI FICHIER, pas un tableau de valeurs avant écriture. Ce que "
                            . "reçoit l'utilisateur, c'est un FICHIER : un test qui s'arrête au tableau "
                            . "laisserait passer une colonne décalée ou un classeur illisible.",
                        "⚠️ DEUX SINGULARITÉS FIGÉES DÉLIBÉRÉMENT, à ne pas « corriger » au passage. Le "
                            . "montant total du fichier additionne les SACS, là où l'écran privilégie le "
                            . "total transmis par le mobile : les deux peuvent différer. Et le nom du "
                            . "producteur se termine par une espace. Les changer touche à des montants et "
                            . "à des imports en aval : décision métier.",
                        "⚠️ UN DÉPÔT-VENTE NON RÉGLÉ (status = 0) MET LA PART ESPÈCES À ZÉRO. Règle tenant "
                            . "en un ternaire, invisible à la lecture : sans ce test, une réécriture la "
                            . "perdrait et le fichier annoncerait des espèces jamais versées.",
                        "Les deux fautes d'orthographe des en-têtes (« Reférence », « Date d'echeance ») "
                            . "sont CONSERVÉES : des destinataires ont des macros calées dessus.",
                    ],
                ],
                'purchase-export-volume' => [
                    'name' => 'Extraction des achats — tenue à la volumétrie',
                    'file' => 'tests/Feature/Purchase/PurchaseExportVolumeTest.php',
                    'filter' => 'PurchaseExportVolumeTest',
                    'type' => 'feature',
                    'count' => 2,
                    'what' => "L'empreinte mémoire du chemin COMPLET de l'export — requête, lecture par "
                        . "paquets, construction des lignes, écriture — sur 3 000 achats, et la relecture "
                        . "intégrale du fichier produit.",
                    'why' => "La production compte plus de 54 000 achats et ce nombre ne fera que croître. "
                        . "L'ancienne écriture montait un classeur COMPLET en mémoire ; le chunk(500) qui "
                        . "l'accompagnait limitait les MODÈLES chargés, pas les CELLULES. Mesuré sur "
                        . "l'export des coopératives à SEPT colonnes : plantage vers 7 500 lignes sur un "
                        . "worker à 128 Mo. Ce fichier-ci en compte SEIZE : son plafond était plus bas "
                        . "encore, et seule l'obligation de choisir une période le tenait à distance.",
                    'guards' => [
                        "⚠️ StreamingXlsxWriterTest prouve que l'ÉCRIVAIN a une empreinte constante ; ce "
                            . "n'est pas suffisant. Entre la base et lui il y a la lecture par paquets et "
                            . "la construction des lignes, qui touchent quatre relations par achat. Un "
                            . "get() au lieu d'un lazy() ramènerait le plafond sans que l'écrivain n'y "
                            . "soit pour rien. On mesure donc le chemin complet.",
                        "⚠️ LE LECTEUR DE PhpSpreadsheet A LE MÊME PLAFOND QUE L'ANCIEN ÉCRIVAIN : rouvrir "
                            . "le fichier de 3 000 lignes épuise les 128 Mo du processus — constaté en "
                            . "écrivant ce test. La relecture porte donc sur un fichier plus petit. La "
                            . "VALIDITÉ du format ne dépend pas du volume ; l'empreinte, si.",
                        "N'utilise pas la factory en boucle : elle crée un producteur par achat. Une seule "
                            . "ligne est fabriquée puis dupliquée en insertions groupées, ce qui hérite du "
                            . "schéma réel sans le recopier dans le test.",
                    ],
                ],
                'purchase-export-guard' => [
                    'name' => 'Extraction des achats — période libre et garde-fou',
                    'file' => 'tests/Feature/Purchase/PurchaseExportPeriodGuardTest.php',
                    'filter' => 'PurchaseExportPeriodGuardTest',
                    'type' => 'feature',
                    'count' => 9,
                    'what' => "La fenêtre d'extraction : la période désormais libre, le comptage des "
                        . "lignes affiché avant validation, le refus au-delà du plafond, le cas « aucun "
                        . "achat », et l'envoi sur la file dédiée.",
                    'why' => "La période était FIGÉE À SEPT JOURS (champ de fin en lecture seule) : "
                        . "extraire une campagne demandait une cinquantaine d'allers-retours. Et ce "
                        . "n'était même pas un bon garde-fou — borner en JOURS ne dit rien du VOLUME. "
                        . "Une délégation de trois coopératives sur six mois pèse quelques centaines de "
                        . "lignes ; le Conseil sur trois mois à l'échelle nationale en pèse des dizaines "
                        . "de milliers. La protection porte maintenant sur le NOMBRE DE LIGNES, compté "
                        . "avant de mettre quoi que ce soit en file.",
                    'guards' => [
                        "⚠️ LE PLAFOND N'EST PLUS UNE QUESTION DE MÉMOIRE. Depuis l'écriture en flux "
                            . "elle est constante ; le seul facteur limitant est le TEMPS face au "
                            . "timeout du worker. Mesuré en local avec 3 sacs par achat : 5 000 lignes "
                            . "-> 2,5 s, 15 000 -> 10 s, 30 000 -> 21 s, soit ~0,7 ms par ligne. Le "
                            . "plafond (config/setbc.php, surchargeable par .env) est calibré là-dessus.",
                        "⚠️ LE COMPTAGE RETIRE LE TRI, ET C'EST VITAL POUR LA PRODUCTION. count() de "
                            . "Laravel, contrairement à paginate(), NE RETIRE PAS les ORDER BY avant de "
                            . "poser son agrégat. SQL Server refuse alors la requête (« invalid in the "
                            . "ORDER BY clause ») là où MySQL l'accepte : le défaut serait INVISIBLE en "
                            . "développement et systématique en production. Le test ne peut pas "
                            . "reproduire l'erreur sur MySQL, il vérifie donc la propriété qui protège — "
                            . "la requête comptée ne porte aucun tri.",
                        "⚠️ LIMITE ASSUMÉE DU TEST : la seconde moitié de l'ancienne contrainte vivait "
                            . "dans le GABARIT (attribut readonly sur le champ de fin). Aucun test "
                            . "Livewire ne peut l'atteindre — set() écrit la propriété sans passer par "
                            . "le navigateur. Le test qui fige la suppression des 7 jours vise donc "
                            . "updatedStartDate(), la seule moitié atteignable.",
                        "Vérifie que le job part sur la file « exports ». Le supprimer ne casserait rien "
                            . "de visible, mais une extraction occuperait de nouveau un des processus "
                            . "partagés pendant plusieurs minutes, retardant les SMS des délégués.",
                        "Une période sans achat est annoncée au lieu d'envoyer un classeur ne contenant "
                            . "que ses en-têtes : l'utilisateur croirait à une panne et recommencerait.",
                        "Le nombre annoncé avant validation doit être EXACTEMENT celui écrit dans le "
                            . "fichier — sinon l'utilisateur se fie à un chiffre faux pour décider.",
                    ],
                ],
                'purchase-export-email' => [
                    'name' => "Extraction des achats — l'adresse email vérifiée avant le job",
                    'file' => 'tests/Feature/Purchase/PurchaseExportEmailValidationTest.php',
                    'filter' => 'PurchaseExportEmailValidationTest',
                    'type' => 'feature',
                    'count' => 27,
                    'what' => "Les quatre fenêtres d'export des achats (historique, campagne, utilisateur, "
                        . "producteur) refusent une adresse mal formée "
                        . "AVANT de mettre le job en file, et affichent un message. Les espaces d'un "
                        . "copier-coller sont retirés, et c'est l'adresse nettoyée qui part dans le job.",
                    'why' => "Incident PROD du 28/10/2026 : « banysalimata1@gmail.;com » est passée, car "
                        . "seul le champ VIDE était refusé. Le job a écrit son classeur, puis Swiftmailer "
                        . "a rejeté l'adresse à l'envoi (Swift_RfcComplianceException). Le mail d'échec de "
                        . "failed(), adressé au même endroit, a échoué lui aussi : l'utilisatrice n'a "
                        . "jamais rien reçu.",
                    'guards' => [
                        "⚠️ LE « type=\"email\" » DU CHAMP NE PROTÈGE PAS. Le navigateur ne le contrôle "
                            . "qu'à la soumission d'un <form> ; le bouton passe par « wire:click ». Seul "
                            . "le serveur peut refuser l'adresse.",
                        "RÈGLE « email:rfc,filter ». « rfc » est EXACTEMENT le contrôle de Swiftmailer "
                            . "(Egulias RFCValidation) : il suffit à rejeter l'adresse de l'incident, et une "
                            . "adresse acceptée ne peut plus être refusée à l'envoi. « filter » "
                            . "(FILTER_VALIDATE_EMAIL) ajoute le refus d'adresses que la norme tolère mais "
                            . "qu'on ne saisit pas volontairement (« user@gmail », accents). Le jeu de "
                            . "données rejoue l'adresse exacte de l'incident.",
                        "LIMITE : la moitié « rfc » n'est pas isolable par un exemple — sur 23 cas "
                            . "limites comparés, aucune adresse acceptée par « filter » n'était refusée "
                            . "par Swiftmailer. C'est une garantie par construction.",
                        "La fenêtre « achats d'un producteur » lance un AUTRE job (PurchaseFarmerDataJob) : "
                            . "c'est pour ça qu'elle avait échappé au premier correctif. Elle est testée "
                            . "avec les critères que lui transmet réellement Farmer\\PurchaseTable.",
                        "Valider l'adresse nettoyée mais transmettre la brute ferait revenir l'échec "
                            . "par un autre chemin : le test vérifie la valeur REÇUE par le job.",
                        "LIMITE ASSUMÉE : le cas « espaces retirés » n'est vérifié que sur les trois "
                            . "fenêtres modales. PurchaseUserExcel appelle closeModal() sans être une "
                            . "modale ; son chemin de succès plante (défaut préexistant, code mort : "
                            . "aucune vue ne l'ouvre).",
                    ],
                ],
                'purchase-export-saisie-date' => [
                    'name' => "Extraction des achats — une date en cours de saisie n'interroge pas la base",
                    'file' => 'tests/Feature/Purchase/PurchaseExportSaisieDateTest.php',
                    'filter' => 'PurchaseExportSaisieDateTest',
                    'type' => 'feature',
                    'count' => 23,
                    'what' => "Les fenêtres d'export des achats (historique, campagne) ne lancent aucun "
                        . "comptage tant qu'une date n'est pas vraisemblable (année entre 2000 et 2100, "
                        . "date réelle), et refusent une telle date au clic sur « Valider » avec un "
                        . "message. Une fois l'année complète, le comptage et l'export reprennent.",
                    'why' => "Incident PROD du 30/10 au 01/11/2026 : 19 SQLSTATE[22007], quatre coopératives. "
                        . "Pendant qu'on tape « 2025 », le champ date envoie « 0002-09-01 » ; la fenêtre "
                        . "comptait aussitôt les achats et SQL Server refusait toute date avant 1753 — "
                        . "une fenêtre d'erreur à chaque chiffre tapé.",
                    'guards' => [
                        "MySQL accepte « 0002-09-01 » : le test vérifie la CAUSE (aucune requête de "
                            . "comptage ne part, via DB::listen), pas l'erreur, invisible en local.",
                        "16 tests sur 23 sont rouges sur le code d'avant le correctif.",
                        "Années à cinq chiffres (« 20255 ») et dates inexistantes couvertes aussi.",
                        "Pas de message PENDANT la saisie : l'utilisateur n'a pas fini de taper ; le "
                            . "message n'apparaît qu'au clic sur « Valider ».",
                    ],
                ],
                'export-email-all-windows' => [
                    'name' => "Toutes les extractions Excel — l'adresse email vérifiée avant le job",
                    'file' => 'tests/Feature/Exports/ExportEmailValidationTest.php',
                    // « path » et non « filter » : le filtre « ExportEmailValidationTest »
                    // attraperait aussi PurchaseExportEmailValidationTest.
                    'path' => 'tests/Feature/Exports/ExportEmailValidationTest.php',
                    'type' => 'feature',
                    'count' => 217,
                    'what' => "Les 31 fenêtres d'export Excel (utilisateurs, producteurs, chargements, "
                        . "achats…) refusent une adresse mal formée AVANT de mettre le job en file, et "
                        . "affichent le message DANS la fenêtre (pas seulement dans l'alerte "
                        . "SweetAlert). Toutes passent par le même contrôle : le trait "
                        . "App\\Http\\Livewire\\Concerns\\ValidatesExportEmail.",
                    'why' => "En PROD, des extractions échouaient dans Horizon (Swift_RfcComplianceException) "
                        . "avec « zongo445yahoo.fr », « coopcagct », « lgbianey@gmail/com » : seul le "
                        . "champ VIDE était refusé. Le job partait, puis Swiftmailer rejetait l'adresse ; "
                        . "le mail d'échec de failed() échouait lui aussi. L'utilisateur ne recevait rien.",
                    'guards' => [
                        "Le jeu de données rejoue les trois adresses des échecs Horizon, à l'identique.",
                        "Queue::assertNothingPushed() : le test ne dépend pas du nom du job de chaque "
                            . "fenêtre. Une fenêtre ajoutée plus tard doit être inscrite dans fenetres().",
                        "LIMITE : le test s'arrête au refus. L'acceptation d'une bonne adresse et sa "
                            . "transmission nettoyée au job sont vérifiées par le test des fenêtres "
                            . "d'achats (purchase-export-email).",
                        "Dix vues n'affichaient pas \$emailError : seule l'alerte SweetAlert prévenait, "
                            . "invisible quand son CDN est bloqué (réseau d'entreprise). Le HTML rendu est "
                            . "vérifié pour chaque fenêtre ; rouge sur les dix vues d'origine.",
                    ],
                ],
                'export-periode-bornes' => [
                    'name' => 'Extractions Excel — bornes de période compatibles SQL Server',
                    'file' => 'tests/Feature/Exports/ExportPeriodeBornesTest.php',
                    'filter' => 'ExportPeriodeBornesTest',
                    'type' => 'feature',
                    'count' => 20,
                    'what' => "Les 17 jobs d'export à période posent leurs bornes au format ISO 8601 avec "
                        . "un « T » (« 2026-03-01T00:00:00 » / « 2026-03-31T23:59:59 »), dernier jour "
                        . "compris. La période de la fenêtre passe avant le filtre du tableau "
                        . "(rechargements POS). Une garde balaie tout app/Jobs.",
                    'why' => "Onze jobs posaient « 2026-03-31 23:59:59 » avec une espace : SQL Server le lit "
                        . "selon la langue de la session (français : jour-mois-année), d'où SQLSTATE[22007] "
                        . "en QA/PROD — le défaut qui avait fait tomber les cartes du tableau de bord. Six "
                        . "autres posaient « BETWEEN '2026-03-01' AND '2026-03-31' » : la date seule vaut "
                        . "minuit, tout le dernier jour manquait.",
                    'guards' => [
                        "Le défaut n° 1 est INVISIBLE sur MySQL : on teste la FORME des paramètres "
                            . "envoyés au moteur (DB::listen), pas le contenu du fichier.",
                        "19 tests sur 20 sont rouges sur le code d'avant le correctif.",
                        "Mail::fake() : Mail::send([], [], …) est ignoré, le job s'exécute en entier.",
                        "SendYearExcel est exclu de la garde : aucun écran ne le lance.",
                    ],
                ],
                'livewire-identifiant' => [
                    'name' => 'Composants Livewire — l\'identifiant transmis au constructeur parent',
                    'file' => 'tests/Feature/Exports/LivewireIdentifiantTest.php',
                    'filter' => 'LivewireIdentifiantTest',
                    'type' => 'feature',
                    'count' => 11,
                    'what' => "Les dix tableaux qui redéfinissent __construct() gardent l'identifiant que "
                        . "Livewire leur donne. Une garde balaie app/Http/Livewire.",
                    'why' => "Ils appelaient le constructeur parent sans argument : un nouvel identifiant "
                        . "était tiré au hasard à chaque requête, et le composant changeait d'identité "
                        . "d'un clic à l'autre.",
                    'guards' => [
                        "Le composant est construit comme Livewire le fait : new Table(\$id).",
                        "Rouge sur les dix tableaux d'origine.",
                    ],
                ],
                'export-email-trait' => [
                    'name' => "Extractions Excel — le contrôle d'adresse, aligné sur Swiftmailer",
                    'file' => 'tests/Feature/Exports/ValidatesExportEmailTraitTest.php',
                    'filter' => 'ValidatesExportEmailTraitTest',
                    'type' => 'feature',
                    'count' => 34,
                    'what' => "Le trait ValidatesExportEmail accepte les adresses correctes (un « + », un "
                        . "sous-domaine, des majuscules, un domaine .ci), retire les espaces d'un "
                        . "copier-coller, refuse un champ jamais rempli, et refuse tout ce que "
                        . "Swiftmailer refuserait. Les deux fenêtres hors trait (alertes d'activation, "
                        . "achats contentieux) refusent elles aussi les adresses des échecs Horizon.",
                    'why' => "Le correctif ne vaut que si ce qui passe le contrôle passe aussi à l'envoi, "
                        . "et s'il ne bloque pas les utilisateurs légitimes. On le vérifie avec le VRAI "
                        . "Swiftmailer (Swift_Message::setTo), pas en le supposant.",
                    'guards' => [
                        "Chaque adresse « refusée » est d'abord confirmée refusée par Swiftmailer : "
                            . "sinon le cas ne prouverait rien.",
                        "Le trait est testé sur une fausse fenêtre (une petite classe qui imite "
                            . "alert()), pour le regarder seul.",
                        "SpeculationExcel n'est pas testée : sa vue n'existe pas, la fenêtre plante "
                            . "à l'ouverture (défaut préexistant, signalé à part).",
                    ],
                ],
                'purchase-export-stable-window' => [
                    'name' => 'Extraction des achats — un ensemble figé',
                    'file' => 'tests/Feature/Purchase/PurchaseExportStableWindowTest.php',
                    'filter' => 'PurchaseExportStableWindowTest',
                    'type' => 'feature',
                    'count' => 3,
                    'what' => 'Le comportement de l\'extraction quand un achat est enregistré PENDANT '
                        . 'qu\'elle tourne : aucune ligne en double, aucun achat postérieur au '
                        . 'lancement, et une période close toujours extraite en entier.',
                    'why' => "Le défaut ne produisait AUCUNE erreur : le fichier partait, s'ouvrait, "
                        . "ses colonnes étaient bonnes — il contenait simplement une ligne DEUX FOIS. "
                        . "Trois faits se combinaient. lazy() ne tient pas un curseur ouvert mais "
                        . "enchaîne des « OFFSET n LIMIT 500 » ; le tri est « created_at DESC », donc "
                        . "un achat qui vient d'être saisi s'insère EN TÊTE ; et la borne de fin va "
                        . "jusqu'à 23:59:59, donc les achats du jour entrent dans la sélection. "
                        . "Chaque achat saisi pendant l'extraction décalait l'ensemble d'un rang, et "
                        . "la ligne qui fermait un paquet ouvrait le suivant. En pleine campagne de "
                        . "collecte, sur une extraction nationale de plusieurs minutes, ce n'était "
                        . "pas une hypothèse.",
                    'guards' => [
                        "⚠️ LE DÉPARTAGE PAR IDENTIFIANT NE COUVRAIT PAS CE CAS, contrairement à ce "
                            . "qu'affirmait le commentaire du service. Le tri « created_at DESC, id » "
                            . "règle les EX ÆQUO — deux achats de même horodatage ne permutent plus "
                            . "d'une requête à l'autre. Il ne dit rien d'un ensemble qui GRANDIT sous "
                            . "le curseur. Les deux protections sont nécessaires, garder les deux.",
                        "⚠️ LA BORNE DE GEL EST À LA MINUTE, PAS À LA SECONDE. Le parcours réel de "
                            . "création (API\\PurchaseController) écrit « Carbon::now()->format('Ymd "
                            . "H:i') » : les secondes valent toujours zéro. Un achat synchronisé à "
                            . "14:35:50 est enregistré à 14:35:00 et repasserait sous une borne posée "
                            . "à 14:35:30 — qui ne figerait donc rien. La comparaison est STRICTE.",
                        "⚠️ LE TEMPS EST FIGÉ PAR Carbon::setTestNow(), ET CE N'EST PAS UN CONFORT. "
                            . "Sans lui, un passage à cheval sur un changement de minute verrait "
                            . "l'intrus daté d'une minute et la borne calculée sur la suivante : un "
                            . "test capricieux de plus, qui use la confiance dans la suite.",
                        "⚠️ IL FAUT 600 ACHATS, PAS DIX. Le doublon naît au passage d'un paquet à "
                            . "l'autre ; sous les 500 de TAILLE_PAQUET, il n'y a qu'un seul paquet et "
                            . "le défaut n'a pas lieu d'être. L'achat concurrent est inséré par "
                            . "l'écoute des requêtes, juste après la lecture du PREMIER paquet — le "
                            . "seul instant où il peut décaler le second.",
                        "⚠️ LA RELECTURE NE PORTE QUE SUR LA COLONNE A, via un IReadFilter. Le LECTEUR "
                            . "de PhpSpreadsheet a le même défaut que l'ancien écrivain : un objet par "
                            . "cellule. Le filtre ramène la charge au seizième.",
                        "Le test « l'achat concurrent ne figure pas dans le fichier » est "
                            . "DOCUMENTAIRE : il passait déjà avant le correctif, l'intrus se plaçant "
                            . "en tête d'un paquet déjà lu. Il garde le SENS du fichier — si le tri "
                            . "passait un jour en ordre croissant, l'intrus serait écrit, et il le "
                            . "dirait. C'est le test des doublons qui attrape le défaut.",
                        "Le fichier est désormais une PHOTOGRAPHIE prise au lancement : les achats de "
                            . "la minute en cours n'y figurent pas. Prix assumé — ils sont concurrents "
                            . "de l'extraction, les inclure à moitié serait pire.",
                    ],
                ],
                'purchase-export-measure' => [
                    'name' => 'Extraction des achats — la commande de mesure',
                    'file' => 'tests/Feature/Purchase/MeasurePurchaseExportCommandTest.php',
                    'filter' => 'MeasurePurchaseExportCommandTest',
                    'type' => 'feature',
                    'count' => 6,
                    'what' => 'La commande « purchases:measure-export » : volume annoncé, tableau des '
                        . 'paquets, projection, refus de projeter sous 3 paquets, compte inconnu, '
                        . 'et surtout l\'absence totale d\'envoi de mail.',
                    'why' => "Le plafond de 100 000 lignes est calibré sur un raisonnement FAUX : il "
                        . "suppose un coût CONSTANT par ligne, alors que la lecture par décalage fait "
                        . "croître le coût en N² (30 000 lignes -> 915 000 parcourues ; 100 000 -> "
                        . "10 050 000). La mesure d'origine vient en plus de MySQL en local, alors que "
                        . "QA et PROD tournent sur SQL Server. Cette commande va mesurer LÀ OÙ ÇA "
                        . "COMPTE, en appelant le vrai code de production.",
                    'guards' => [
                        "⚠️ LE TEST LE PLUS IMPORTANT EST CELUI DU MAIL. Cette commande est faite pour "
                            . "tourner EN PRODUCTION sur des achats réels, et elle appelle le même "
                            . "service que le job qui expédie le fichier. Si quelqu'un la "
                            . "« factorisait » un jour pour réutiliser le job, elle enverrait des "
                            . "données de production par mail. Mail::assertNothingSent() l'interdit.",
                        "⚠️ SUR UN MULTIPLE EXACT, IL Y A UN PAQUET DE PLUS QU'ON NE CROIT. 1 500 "
                            . "lignes par paquets de 500 en font QUATRE : lazy() ne s'arrête que "
                            . "lorsqu'un paquet rend MOINS que la taille demandée, donc quand le "
                            . "volume tombe juste il lance une requête finale à vide. Elle porte le "
                            . "décalage le PLUS GRAND du parcours : elle fait parcourir puis jeter "
                            . "toute la sélection, pour zéro ligne écrite.",
                        "⚠️ LE VOLUME DU TEST (1 500) N'EST PAS DÉCORATIF : sous 3 paquets, ni le "
                            . "tableau ni la projection ne s'affichent. Les données locales (47 achats "
                            . "dans le périmètre national) ne les atteignaient pas — sans ce volume, "
                            . "on livrerait du code jamais exécuté.",
                        "⚠️ « expectsOutputToContain() » N'EXISTE QU'À PARTIR DE LARAVEL 9, et ce "
                            . "dépôt est en 8.65. « expectsOutput() » exige une ligne EXACTE, "
                            . "inutilisable sur une sortie contenant des durées. On passe donc par "
                            . "Artisan::call() + Artisan::output().",
                        "La commande vise un profil NATIONAL par défaut (CONSEIL, sinon rôle "
                            . "ADMINISTRATEUR) : c'est le pire cas, donc le seul sur lequel un plafond "
                            . "puisse se calibrer. Mesurer sur une coopérative donnerait un chiffre "
                            . "rassurant et faux.",
                        "Un compte inconnu ARRÊTE la commande (code 1) au lieu de retomber sur le "
                            . "compte par défaut : sinon elle mesurerait un autre périmètre que celui "
                            . "demandé, en l'annonçant comme étant le bon.",
                    ],
                ],
                'year-purchase-table' => [
                    'name' => 'Achats d\'une campagne — la bonne année',
                    'file' => 'tests/Feature/Purchase/YearPurchaseTableScopeTest.php',
                    'filter' => 'YearPurchaseTableScopeTest',
                    'type' => 'feature',
                    'count' => 15,
                    'what' => "L'écran d'historique d'une campagne PASSÉE : la campagne affichée profil "
                        . "par profil, l'indifférence à la spéculation de session, la recherche et les "
                        . "filtres qui ne doivent pas la faire perdre, et l'absence d'effet de bord sur "
                        . "la session.",
                    'why' => "⚠️ SE TROMPER DE CAMPAGNE NE PRODUIT AUCUNE ERREUR : l'écran s'affiche, les "
                        . "chiffres sont plausibles, les totaux s'additionnent — ils décrivent simplement "
                        . "une autre année. Le dépôt a DÉJÀ connu ce défaut : une statistique filtrait "
                        . "sur la campagne en cours alors qu'on lui demandait une campagne passée, et a "
                        . "compté la mauvaise année pendant des mois. Il a fallu un correctif dédié.",
                    'guards' => [
                        "⚠️ CHAQUE TEST PLACE UNE CAMPAGNE EN COURS COMME LEURRE, à côté de la campagne "
                            . "demandée, avec des achats dans les deux. Sans ce leurre, un code qui "
                            . "retomberait sur « la campagne active » ne trouverait rien et paraîtrait "
                            . "correct. Et chaque assertion vérifie les DEUX sens : voir la campagne "
                            . "demandée, ET ne pas voir celle en cours — la première seule laisserait "
                            . "passer un écran qui mélange les deux et double les totaux.",
                        "🐞 PAGE BLANCHE CORRIGÉE : query() faisait « auth()->user()->agribusiness->id » "
                            . "sans garde. Un compte ADMIN, DEVELOPER ou PANELYS n'ayant pas de "
                            . "coopérative, l'écran leur renvoyait une erreur 500 — il leur était "
                            . "purement inaccessible. Un test vérifie simplement que la page ne plante "
                            . "pas pour ces trois profils.",
                        "🐞 EFFET DE BORD SUR LA SESSION CORRIGÉ : la première ligne de query() faisait "
                            . "« session()->put('agribusiness_id', …) ». AFFICHER une liste remplaçait "
                            . "donc la coopérative consultée par celle du compte connecté (null pour un "
                            . "admin) — et c'est cette valeur que l'extraction relit pour se borner. "
                            . "Ouvrir l'écran élargissait silencieusement le périmètre du fichier lancé "
                            . "ensuite. Leçon générale : une méthode de LECTURE appelée plusieurs fois "
                            . "par rendu ne doit jamais modifier l'état partagé.",
                        "⚠️ UN CALCUL DE CAMPAGNE MORT, MAIS PIÉGEUX, a été supprimé : query() déduisait "
                            . "une campagne de la spéculation — sans même filtrer sur « state » — puis "
                            . "l'écrasait aussitôt par celle de la route. Supprimer l'écrasement en "
                            . "croyant retirer un doublon aurait fait basculer l'écran sur une autre "
                            . "année. Un test fige le fait que la spéculation n'a aucune prise.",
                    ],
                ],
                'year-purchase-export' => [
                    'name' => 'Extraction des achats d\'une campagne',
                    'file' => 'tests/Feature/Purchase/YearPurchaseExportTest.php',
                    'filter' => 'YearPurchaseExportTest',
                    'type' => 'feature',
                    'count' => 12,
                    'what' => "L'extraction d'une campagne passée, de bout en bout : la campagne qui "
                        . "traverse l'écran, la fenêtre, la file d'attente et le service ; le "
                        . "cloisonnement ; le contenu du fichier ; la période libre et le garde-fou.",
                    'why' => "YearPurchaseExportService DUPLIQUAIT le service des achats — mêmes seize "
                        . "colonnes, mêmes valeurs, et les mêmes défauts : périmètre calculé depuis une "
                        . "session ABSENTE en worker, « if (empty(\$values)) return \$query; » qui "
                        . "ABANDONNAIT le filtre au lieu de l'appliquer, et classeur monté en mémoire. "
                        . "La campagne n'étant qu'un critère de plus, les deux extractions passent "
                        . "désormais par le même service ; le doublon (306 lignes) et son job ont été "
                        . "supprimés.",
                    'guards' => [
                        "⚠️ LA CAMPAGNE IMPOSÉE L'EMPORTE SUR LA SPÉCULATION, TOUJOURS. Un test demande "
                            . "la campagne passée du Cacao tout en posant le Café en session : si le "
                            . "calcul par spéculation reprenait la main — l'inversion la plus facile à "
                            . "commettre en relisant le service — le fichier basculerait sur une autre "
                            . "année sans le moindre signal.",
                        "⚠️ LA CHAÎNE COMPLÈTE EST VÉRIFIÉE : la clé « year_id » traverse l'écran, la "
                            . "fenêtre, la charge du job, puis le service. Un seul maillon qui la filtre "
                            . "ou la renomme suffit à produire un fichier décrivant l'année en cours, "
                            . "sans erreur nulle part. Deux tests couvrent les extrémités.",
                        "⚠️ UN TEST NE POSE AUCUNE SESSION, délibérément : il reproduit les conditions "
                            . "réelles du worker. Un service qui se remettrait à lire la session "
                            . "échouerait immédiatement.",
                        "Le comptage annoncé à l'utilisateur ne doit compter QUE la campagne demandée : "
                            . "un comptage qui déborderait sur la campagne en cours refuserait des "
                            . "extractions légitimes, en annonçant un volume qui n'existe pas.",
                    ],
                ],
                'donnees-de-test-realistes' => [
                    'name' => 'Fidélité des données de test — numéros de téléphone',
                    'file' => 'tests/Unit/Support/NumerosDeTestRealistesTest.php',
                    'filter' => 'NumerosDeTestRealistesTest',
                    'type' => 'unit',
                    'count' => 3,
                    'what' => "Les numéros produits par les factories (producteur, utilisateur, "
                        . "coopérative, délégation) : dix chiffres, et un préfixe qui existe "
                        . "réellement en Côte d'Ivoire — 01 Moov, 05 MTN, 07 Orange.",
                    'why' => "🐞 Les factories tiraient « numerify('##########') », soit DIX CHIFFRES "
                        . "QUELCONQUES : elles fabriquaient des numéros impossibles en production. Une "
                        . "fois sur mille le tirage commençait par « 225 » ; la normalisation Mobile "
                        . "Money retire cet indicatif en tête, le numéro tombait à sept chiffres, "
                        . "« digits:10 » le refusait, et MobileMoneyOtpVerifyTest échouait AU HASARD "
                        . "(constaté 1 fois sur ~6 passages complets). Un test qui échoue au hasard est "
                        . "pire qu'un test manquant : il apprend à l'équipe à ignorer le rouge.",
                    'guards' => [
                        "⚠️ CE N'EST PAS UN CONTOURNEMENT. On aurait pu « réparer » la normalisation à "
                            . "la place ; le vrai défaut était que la factory mettait le code face à "
                            . "une donnée qui ne peut pas exister. Une factory doit produire des "
                            . "données FIDÈLES AU RÉEL. Bénéfice au-delà du test qui a levé le lièvre : "
                            . "tous les tests manipulant un numéro travaillent désormais sur des "
                            . "numéros plausibles.",
                        "⚠️ « 22 » N'EST PAS UN PRÉFIXE ATTRIBUÉ en Côte d'Ivoire. C'est ce qui rend la "
                            . "normalisation sûre en production — et c'est pourquoi il ne faut pas "
                            . "l'ajouter à la liste blanche : on réintroduirait le tirage instable.",
                        "⚠️ LE TEST « aucun numéro en 225 » EST DOCUMENTAIRE, PAS PROTECTEUR : un 225 "
                            . "ne sort qu'une fois sur mille, il passerait au vert 8 fois sur 10 même "
                            . "avec l'ancien générateur (vérifié). Ce qui protège vraiment, c'est la "
                            . "LISTE BLANCHE de préfixes, qui échoue au premier numéro impossible.",
                        "⚠️ Rappel : la base LOCALE contient des numéros factices et hors format "
                            . "(≈ 11 000 producteurs sur 248 000 n'ont pas dix chiffres). En PROD et en "
                            . "QA, farmers.phone fait dix chiffres. Ne jamais conclure sur la "
                            . "production à partir d'une sonde locale.",
                        "N'écrit rien en base (« make() », pas « create() ») : le test vit dans la "
                            . "suite unitaire et reste instantané malgré 240 tirages.",
                    ],
                ],
                'fees-api' => [
                    'name' => 'Frais — API mobile',
                    'file' => 'tests/Feature/Api/FeesApiTest.php',
                    'filter' => 'FeesApiTest',
                    'type' => 'feature',
                    'count' => 4,
                    'what' => "L'endpoint /api/v1/fees consommé par l'application mobile : le taux de frais "
                        . "d'un règlement Mobile Money, celui d'un règlement sur la carte push, et une "
                        . "« version » que le mobile garde avec sa copie locale.",
                    'why' => "Le délégué travaille en brousse : s'il fallait un appel serveur pour afficher "
                        . "les frais, l'information disparaîtrait là où elle est le plus utile. Le mobile "
                        . "récupère le barème à la synchro et l'affiche hors ligne.",
                    'guards' => [
                        "Vérifie que la route exige une authentification : le groupe « v1/ » de "
                            . "routes/api.php ne porte AUCUN middleware, c'est le contrôleur qui doit le "
                            . "déclarer — l'oublier ne provoque aucune erreur, l'endpoint devient public.",
                        "Vérifie qu'AUCUNE devise n'est renvoyée : ce sont des pourcentages, pas des "
                            . "montants. Un champ « currency » ferait afficher « 1 F » au lieu de 1 %.",
                        "Vérifie qu'un barème passé dans l'historique n'est plus envoyé aux appareils.",
                        "Vérifie que sans barème saisi la réponse est 200 avec data à null, jamais « 0 % » : "
                            . "zéro affirmerait que le règlement est gratuit, et le producteur le croirait.",
                    ],
                ],
                'fees-gestion' => [
                    'name' => 'Frais — écran de gestion',
                    'file' => 'tests/Feature/Fee/ManageFeesTest.php',
                    'filter' => 'ManageFeesTest',
                    'type' => 'feature',
                    'count' => 13,
                    'what' => "L'écran où un gestionnaire saisit le barème (deux taux en pourcentage) : la "
                        . "permission FRAIS GESTION qui garde la porte, la saisie, la mise en vigueur, le "
                        . "retrait, la modification et la suppression en deux temps.",
                    'why' => "Ces taux s'affichent à des milliers de producteurs au moment où ils vendent "
                        . "leur récolte. Une valeur fausse engage la parole de la coopérative sur le terrain.",
                    'guards' => [
                        "LA règle qui porte l'écran : un seul barème en vigueur à la fois. Si deux restaient "
                            . "actifs, c'est l'ordre de tri qui déciderait lequel s'applique — déterministe, "
                            . "et inexplicable devant la liste affichée.",
                        "Vérifie que le cache est vidé quand le barème change : sinon un taux corrigé "
                            . "resterait invisible aux délégués pendant une heure, sans erreur ni message.",
                        "Vérifie qu'un taux à virgule (1,5) est REFUSÉ : la colonne est entière, il y serait "
                            . "tronqué à 1 en silence et le gestionnaire croirait avoir saisi 1,5 %.",
                        "Vérifie qu'un taux au-delà de 100 % est refusé — souvent un montant en francs tapé "
                            . "dans un champ qui attend un pourcentage.",
                        "Vérifie qu'un taux négatif est refusé, mais que zéro reste accepté — un canal sans "
                            . "frais est un cas normal.",
                    ],
                ],
                'factories' => [
                    'name' => 'Fabriques de données de test',
                    'file' => 'tests/Feature/FactoriesSmokeTest.php',
                    'filter' => 'FactoriesSmokeTest',
                    'type' => 'feature',
                    'count' => 1,
                    'what' => "Les « factories » créent des données bidon (producteurs, achats, coopératives) "
                        . "pour les tests.",
                    'why' => "Test de fumée : si les fabriques sont cassées, TOUS les autres tests tombent. "
                        . "Le lancer en premier permet de savoir tout de suite d'où vient le problème.",
                    'guards' => [],
                ],
                'depot-refuse' => [
                    'name' => "Dépôt Mobile Money refusé — l'achat ne doit pas être payé",
                    'file' => 'tests/Unit/MobileMoney/FarmerPayoutDepositFailedTest.php',
                    'filter' => 'FarmerPayoutDepositFailedTest|PurchaseGatewayTest',
                    'type' => 'mixte',
                    'count' => 26,
                    'what' => "Ce que devient un achat Mobile Money quand Panelys REFUSE le dépôt. "
                        . "Vérifié à deux niveaux : la machine à états du versement, et le bout de la "
                        . "chaîne — la réponse de l'API et le statut de l'achat en base.",
                    'why' => "⚠️ CONSTATÉ EN QA : l'API a répondu 200 « Purchase successfully created », "
                        . "avec status PAYE et une date de paiement, alors que Panelys avait refusé le "
                        . "dépôt (code 900118) et sauté le versement. Le producteur n'avait rien reçu, et "
                        . "l'application affirmait le contraire. C'est la pire forme de défaut : rien ne "
                        . "signale l'anomalie, et l'écran se lit comme un fait.",
                    'guards' => [
                        "⚠️ LE SMS D'ÉCHEC ANNONÇAIT « 0 XOF » AU PRODUCTEUR. Le montant venait "
                            . "d'« amount_push », nul sur ce canal : pour un achat de 14 000, l'agent ET "
                            . "le producteur recevaient « Le paiement de 0 XOF a echoue ». Un message "
                            . "lisible, faux, et sur lequel personne ne pouvait agir. Même défaut que sur "
                            . "la ligne des paiements en échec, corrigé là-bas et oublié ici : un montant "
                            . "qui suit le canal doit le suivre PARTOUT où il est montré — l'écran, "
                            . "l'export, et le SMS.",
                        "⚠️ PANELYS RENVOIE UNE RÉFÉRENCE MÊME SUR UN DÉPÔT « FAILED ». La machine à "
                            . "états y lisait la preuve que le dépôt était passé : « une référence existe "
                            . "donc c'est bon ». Elle dit seulement qu'une transaction a été ENREGISTRÉE, "
                            . "pas qu'elle a ABOUTI. Un « status » FAILED explicite l'emporte désormais.",
                        "L'enchaînement complet est couvert : dépôt FAILED avec référence -> état "
                            . "PAYOUT_FAILED -> PurchaseController range cet état parmi les « dépôt OK » "
                            . "-> achat PAYE et réponse 200. Chaque maillon se défend seul ; c'est leur "
                            . "enchaînement qui ment, d'où un test à chaque bout.",
                        "⚠️ LE RETRY NE DOIT PAS RÉGRESSER. La réponse de « momo-payout/retry » ne "
                            . "contient aucun volet dépôt, alors que l'argent a bien été déposé à l'appel "
                            . "précédent. La déduction par la référence garde donc son sens là — un test "
                            . "dédié empêche de la supprimer par excès de zèle.",
                        "Le faux client reproduit la forme RÉELLE du refus, référence comprise. Un faux "
                            . "qui rendrait « deposit => null » ne reproduirait pas le piège : c'est "
                            . "justement la PRÉSENCE de la référence qui trompait le code.",
                    ],
                ],
                'relance-mobile-money' => [
                    'name' => "Relance d'un paiement Mobile Money",
                    'file' => 'tests/Feature/Api/PaiementRetryMobileMoneyTest.php',
                    'filter' => 'PaiementRetryMobileMoneyTest',
                    'type' => 'feature',
                    'count' => 13,
                    'what' => "L'API /api/v1/payment-retry, appelée depuis l'écran « Paiement en attente » "
                        . "du mobile quand un délégué relance un paiement qui a échoué.",
                    'why' => "⚠️ LA RELANCE CHANGEAIT DE CANAL SANS LE DIRE. Elle appelait "
                        . "transferByMatricule(), un transfert PUSH qui crédite la CARTE du producteur, "
                        . "alors que l'achat avait promis un versement sur son TÉLÉPHONE. Le producteur "
                        . "attendait de l'argent sur son Mobile Money et le retrouvait ailleurs — et rien "
                        . "à l'écran ne signalait la substitution : l'achat passait simplement en PAYE.",
                    'guards' => [
                        "La relance emprunte le canal de l'ACHAT, pas un canal par défaut. Le test vérifie "
                            . "que le client Mobile Money est réellement appelé : s'il repassait par le "
                            . "transfert push, il ne le serait jamais.",
                        "Le montant et le numéro sont repris de l'ACHAT, où ils ont été figés au moment de "
                            . "la vente — et non relus sur la fiche du producteur, dont le numéro actif a "
                            . "pu changer depuis. Payer sur un autre numéro que celui annoncé serait pire "
                            . "que ne pas payer.",
                        "⚠️ LA PART ESPÈCES EST DÉDUITE, PAS RECOPIÉE. Constaté en QA sur un achat PUSH "
                            . "mixte de 4 000 (2 000 carte, 2 000 espèces) : le mobile relançait avec "
                            . "« amount_espece: 4000 », le TOTAL au lieu de la part. L'achat portait alors "
                            . "6 000 réglés pour un achat de 4 000. Aucun franc créé — les espèces passent "
                            . "de la main à la main — mais l'historique, les exports et les rapprochements "
                            . "s'appuient dessus. Même défaut que sur l'achat Mobile Money mixte : le TOTAL "
                            . "envoyé dans un champ qui attend une PART.",
                        "⚠️ LE DÉLÉGUÉ PEUT CHANGER LA RÉPARTITION À LA RELANCE, ET LE SERVEUR DOIT "
                            . "LA SUIVRE. Achat Mobile Money de 70 000 en QA : 50 000 promis sur le "
                            . "téléphone, 20 000 déjà remis en espèces, le versement échoue. À la relance "
                            . "le délégué choisit 30 000 sur le téléphone et 20 000 de plus en espèces. Le "
                            . "serveur redemandait les 50 000 d'origine : le producteur aurait touché "
                            . "90 000 pour un achat de 70 000, et le back-office affichait toujours "
                            . "l'ancienne répartition. La nouvelle part est désormais lue, déposée et "
                            . "réécrite sur l'achat.",
                        "⚠️ LA NOUVELLE PART MOBILE MONEY ARRIVE DANS « amount_espece » — le nom ment. Le "
                            . "payload de QA porte « amount_espece: 30000 » pour la part Mobile Money et "
                            . "« deposit_amount: 20000 » pour la part espèces : les deux champs sont "
                            . "inversés. Le test reprend ce payload TEL QUEL ; en « corrigeant » les noms "
                            . "au passage, il testerait un mobile qui n'existe pas.",
                        "⚠️ ON NE DÉPOSE JAMAIS PLUS QUE CE QUI A ÉCHOUÉ. Une part supérieure au montant "
                            . "en échec est le défaut connu du mobile — un TOTAL envoyé là où une PART est "
                            . "attendue — et non un choix du délégué : on retombe alors sur le dépôt "
                            . "d'origine.",
                        "⚠️ « amount_push » RESTE NUL. L'ancienne relance y écrivait le montant relancé : "
                            . "l'achat serait apparu comme un paiement par carte dans l'historique et dans "
                            . "les exports, et les deux canaux seraient devenus indistinguables.",
                        "⚠️ UNE RELANCE PORTE UNE RÉFÉRENCE PARTENAIRE NEUVE. Panelys refuse une référence "
                            . "déjà traitée (code 10001) ; réutiliser celle de l'opération échouée ferait "
                            . "échouer toutes les relances, indéfiniment.",
                        "⚠️ LE MOBILE N'A RIEN À DÉCIDER : il n'envoie qu'un identifiant, c'est le "
                            . "SERVEUR qui lit le gateway de l'achat et choisit le canal. Mais il a "
                            . "besoin de savoir pour AFFICHER — gateway, numéro et montant du dépôt lui "
                            . "sont donc transmis dans la liste des paiements en attente.",
                        "⚠️ LE MONTANT AFFICHÉ SUIT LE CANAL. failed() recopiait « amount_push » dans le "
                            . "montant de chaque pesée : sur un achat Mobile Money ce champ vaut zéro, et "
                            . "le délégué lisait « 0 F » en face d'un achat de 14 000 — sur l'écran même "
                            . "où il décide de relancer.",
                        "Les TROIS tests du canal PUSH sont là pour répondre à « le chemin existant "
                            . "marche-t-il toujours ». Ils échouent contre le code précédent, sur un "
                            . "format de date que MySQL rejette.",
                        "Une relance refusée laisse l'achat IMPAYÉ et la ligne d'échec en place. Sans "
                            . "cela, le délégué croirait avoir payé, le producteur n'aurait rien, et la "
                            . "ligne aurait disparu de l'écran — plus aucun moyen de rattraper.",
                    ],
                ],
                'versement-plafonne' => [
                    'name' => "Le versement ne dépasse jamais le dépôt",
                    'file' => 'tests/Feature/Api/PurchaseGatewayTest.php',
                    'filter' => 'test_un_achat_mixte_ne_reverse_que_le_montant_depose|test_un_versement_superieur_au_depot_est_refuse|test_un_versement_egal_au_depot_est_accepte',
                    'type' => 'feature',
                    'count' => 3,
                    'what' => "Le montant reversé sur le Mobile Money du producteur, sur les DEUX portes "
                        . "d'entrée : l'achat (/purchase/store) et l'API de versement (/farmer-payouts).",
                    'why' => "⚠️ CONSTATÉ EN QA : sur un achat MIXTE de 28 000 réglé 8 000 en espèces et "
                        . "20 000 en Mobile Money, le serveur a demandé à Panelys un dépôt de 20 000 et un "
                        . "versement de 28 000. Panelys a accepté. Le producteur a touché 28 000 sur son "
                        . "téléphone PLUS 8 000 en espèces, soit 36 000 pour un achat de 28 000. Huit "
                        . "mille francs créés à chaque achat mixte, sous un « Opération effectuée avec "
                        . "succès ».",
                    'guards' => [
                        "⚠️ LE DÉPÔT ET LE VERSEMENT SONT LE MÊME ARGENT : il entre sur le compte du "
                            . "producteur, puis il en ressort. Le second ne peut pas dépasser le premier, "
                            . "sinon on crée de la monnaie.",
                        "⚠️ LA CAUSE ÉTAIT UN MONTANT VENU DU CLIENT. Le mobile envoie « payout_amount » "
                            . "et, sur un achat mixte, il y met le TOTAL de l'achat. Le serveur le "
                            . "recopiait. Un montant qui décide combien d'argent SORT d'un compte se "
                            . "recalcule côté serveur, il ne se recopie pas.",
                        "LES DEUX PORTES sont fermées : /purchase/store verse ce qu'il dépose, et "
                            . "/farmer-payouts refuse en 422 un payload où le versement dépasse le dépôt. "
                            . "Corriger une seule des deux aurait laissé l'autre ouverte.",
                        "Le cas d'ÉGALITÉ est vérifié séparément : c'est désormais celui de tous les "
                            . "achats Mobile Money, et une règle trop stricte les bloquerait tous.",
                        "Le test vérifie AUSSI qu'aucune opération n'est enregistrée quand la validation "
                            . "refuse : rien ne doit partir chez Panelys.",
                    ],
                ],
                'producteurs-actifs-campagne' => [
                    'name' => "Producteurs actifs : le périmètre de la campagne",
                    'file' => 'tests/Feature/Farmer/FarmerImpactedScopeTest.php',
                    'filter' => 'FarmerImpactedScopeTest',
                    'type' => 'feature',
                    'count' => 8,
                    'what' => "L'écran /producteurs-impactes (« Producteurs actifs »), qui liste les "
                        . "producteurs ayant fait au moins un achat sur la campagne consultée.",
                    'why' => "⚠️ L'ÉCRAN NE REGARDAIT PAS LA CAMPAGNE, MAIS UNE FENÊTRE DE DATES allant "
                        . "du début de campagne à AUJOURD'HUI, alors que « purchases.year_id » existe et "
                        . "porte même un index dédié. D'où deux erreurs de sens opposé, aucune visible : "
                        . "des producteurs EN TROP (tout achat d'une autre campagne tombant dans "
                        . "l'intervalle faisait entrer son producteur — 41 affichés pour 25 réels en "
                        . "local), et des producteurs MANQUANTS (« date('Y-m-d') » vaut MINUIT face à un "
                        . "datetime, donc les achats DU JOUR étaient exclus, tous les jours, pour tout le "
                        . "monde).",
                    'guards' => [
                        "⚠️ LA DÉFINITION EST TENUE DANS LES DEUX SENS : qui doit figurer sur l'écran, et "
                            . "qui ne doit pas. Un test de périmètre qui ne vérifie que les présences "
                            . "laisse passer le débordement, qui est le plus coûteux des deux.",
                        "⚠️ LA PÉRIODE S'APPLIQUE SANS RECHERCHE. Les deux filtres de date étaient "
                            . "imbriqués DANS la closure de la recherche : sans terme saisi, poser une "
                            . "période ne faisait rien, sans erreur ni message. L'utilisateur croyait lire "
                            . "une semaine et lisait la campagne.",
                        "⚠️ ET ELLE BORNE LA DATE D'ACHAT, pas la date d'inscription du producteur. "
                            . "« Les producteurs actifs de la semaine dernière » rendait ceux INSCRITS "
                            . "cette semaine-là — deux questions différentes, une seule réponse.",
                        "🔐 LE CLOISONNEMENT EST REVÉRIFIÉ. La requête a été réécrite entièrement : le "
                            . "risque n'est pas que la campagne soit mal lue, c'est qu'une coopérative se "
                            . "mette à voir les producteurs d'une autre.",
                        "La date du dernier achat de la campagne est remontée par sous-requête pour la "
                            . "colonne « Dernier achat » : l'ancienne colonne « Date » affichait la date "
                            . "de création de la fiche producteur, parfois plusieurs campagnes plus tôt.",
                    ],
                ],
                'type-achat-canal' => [
                    'name' => "Le type d'achat suit le canal (« total » ou « mixte »)",
                    'file' => 'tests/Feature/Purchase/PurchaseTypeAttributeTest.php',
                    'filter' => 'PurchaseTypeAttributeTest',
                    'type' => 'feature',
                    'count' => 5,
                    'what' => "L'attribut « purchase_type » du modèle Purchase, qui dit si l'achat a été "
                        . "réglé entièrement par le canal électronique ou si une part est passée en "
                        . "espèces.",
                    'why' => "⚠️ TOUT ACHAT MOBILE MONEY ÉTAIT CLASSÉ « MIXTE ». L'attribut comparait "
                        . "« amount_push » à la somme des pesées, or amount_push vaut TOUJOURS zéro sur "
                        . "ce canal : rien ne transite par le compte push, tout passe par le dépôt. Zéro "
                        . "n'étant jamais égal au total, un achat réglé à 100 % sur le téléphone — pas un "
                        . "franc de la main à la main — était annoncé comme partiellement payé en espèces.",
                    'guards' => [
                        "⚠️ L'ERREUR VOYAGEAIT. « purchase_type » est ajouté à chaque sérialisation "
                            . "(\$appends) : il partait faux dans les réponses d'API comme à l'écran, sans "
                            . "que rien ne le signale. Un test vérifie donc aussi ce qui sort de "
                            . "toArray().",
                        "⚠️ LE CANAL PUSH NE DOIT PAS AVOIR BOUGÉ. Le correctif touche une méthode que "
                            . "TOUS les achats traversent. Deux tests gardent le chemin historique — "
                            . "intégral et mixte — pour qu'il ne se mette pas à mentir à son tour.",
                        "La part versée suit désormais le canal : le dépôt sur un achat Mobile Money, le "
                            . "crédit carte sinon. Les deux ne sont jamais renseignés ensemble.",
                        "Les pesées sont insérées par le query builder : créer un PurchaseItem dans un "
                            . "test fait mourir PHP à l'extinction, ses \$appends déclenchant des requêtes "
                            . "hors du cycle de vie normal.",
                    ],
                ],
                'reprise-part-especes' => [
                    'name' => "Reprise des achats dont les parts dépassent le total",
                    'file' => 'tests/Feature/Purchase/CorrigerPartEspecesTest.php',
                    'filter' => 'CorrigerPartEspecesTest',
                    'type' => 'feature',
                    'count' => 13,
                    'what' => "La commande « achats:corriger-part-especes », qui remet d'aplomb la part "
                        . "espèces des achats abîmés par une relance de paiement.",
                    'why' => "La relance enregistrait la part espèces telle que le mobile l'envoyait, or "
                        . "celui-ci y met le TOTAL de l'achat. Un achat de 4 000 réglé 2 000 sur la carte "
                        . "portait 6 000. Aucun franc créé — les espèces passent de la main à la main — "
                        . "mais l'historique, les exports et les rapprochements s'appuient dessus.",
                    'guards' => [
                        "⚠️ CE QUI EST TESTÉ N'EST PAS TANT LA CORRECTION QUE SA RETENUE. La commande ne "
                            . "touche qu'à l'empreinte EXACTE du défaut — la part espèces égale au total. "
                            . "Un écart d'une autre nature (correction manuelle, pesée modifiée après "
                            . "coup) est SIGNALÉ, jamais écrasé : le recalculer détruirait une information "
                            . "que personne ne saurait reconstituer.",
                        "⚠️ LA SIMULATION N'ÉCRIT RIEN. Sans « --appliquer », la commande montre ce "
                            . "qu'elle ferait. Si ce test tombe, elle écrit sans qu'on le lui ait demandé — "
                            . "sur des données de production.",
                        "Les deux canaux sont couverts : la part versée est le dépôt sur un achat Mobile "
                            . "Money, le crédit carte sinon.",
                        "Un achat sans total connu est laissé intact : déduire une part d'un total nul "
                            . "écrirait un zéro qui effacerait la part espèces — une perte, là où l'on ne "
                            . "savait simplement pas.",
                        "Le total peut venir des pesées quand la colonne n'est pas renseignée, comme le "
                            . "fait le contrôleur.",
                        "\U0001F534 LA COMMANDE INTERROGEAIT LA BASE UNE FOIS PAR ACHAT. Elle parcourait "
                            . "les achats avec « cursor() » tout en demandant « with('purchaseItems') » — "
                            . "or cursor() ANNULE le chargement anticipé : 21 requêtes pour 20 achats, "
                            . "mesuré. Invisible en développement, rédhibitoire sur le parc de production, "
                            . "où cela fait une requête par achat existant. Passée en « lazyById(500) » : "
                            . "8 requêtes pour 178 achats. Le test interdit le retour de cette croissance.",
                        "⚠️ L'AFFICHAGE EST PLAFONNÉ, ET IL ANNONCE CE QU'IL NE MONTRE PAS. En "
                            . "production, « signalés » peut se compter en milliers : tout imprimer "
                            . "chasserait le récapitulatif hors de l'historique du terminal. Un plafond "
                            . "SILENCIEUX serait pire que pas de plafond — on croirait avoir tout vu — "
                            . "d'où le test sur la ligne « … et N autres ».",
                        "⚠️ LE CSV EST ÉCRIT MÊME EN SIMULATION, et c'est tout son intérêt : on étudie "
                            . "ce qui SERAIT corrigé avant d'autoriser la moindre écriture. Le test fige "
                            . "aussi le point-virgule et le BOM, sans lesquels Excel en configuration "
                            . "française ouvre le fichier en une seule colonne — et personne ne l'exploite.",
                        "🔴 UN DÉPÔT-VENTE EN ATTENTE ÉTAIT COMPTÉ COMME UNE ANOMALIE. La règle "
                            . "métier ne connaît que quatre règlements : tout carte, tout espèces, mixte, "
                            . "et dépôt-vente — où LES DEUX PARTS VALENT ZÉRO tant que la coopérative n'a "
                            . "pas payé. La somme des parts vaut donc le total OU zéro, jamais autre chose. "
                            . "Le quatrième cas ressemblait à un désaccord : mesuré, 19 des 20 achats à "
                            . "somme nulle sont des dépôts-vente sains. La liste « à examiner » — celle "
                            . "qu'un humain épluche avant d'autoriser une écriture en production — en était "
                            . "remplie. Une liste d'alertes majoritairement fausse finit par ne plus être "
                            . "lue, et c'est ainsi qu'on rate la vraie.",
                        "⚠️ LES TROIS CAS SONT TESTÉS ENSEMBLE, et c'est ce qui donne sa valeur au "
                            . "premier : dépôt-vente en attente (ignoré), somme nulle SANS dépôt-vente "
                            . "(signalée), dépôt-vente déjà réglé (signalé). Sans les deux derniers, on "
                            . "pourrait ignorer TOUTE somme nulle et les tests resteraient verts.",
                        "🐞 TROUVÉ EN ÉCRIVANT CES TESTS : « status » n'est pas dans le « fillable » "
                            . "de Depotvente. Le passer à create() le fait SILENCIEUSEMENT IGNORER et la "
                            . "ligne retombe sur son défaut '0' : le test croyait monter un dépôt-vente "
                            . "réglé et mesurait un dépôt-vente en attente. D'où l'écriture directe en base "
                            . "dans le montage.",
                        "🐞 TROUVÉ EN ÉCRIVANT CES TESTS : « artisan('cmd --csv=' . chemin) » "
                            . "perdait l'option sur un chemin Windows, dont les antislashs sont lus comme "
                            . "des échappements. Le fichier n'était écrit nulle part, SANS ERREUR. D'où la "
                            . "forme tableau, Artisan::call('cmd', ['--csv' => chemin]).",
                    ],
                ],
            ],
        ],

        // ====================================================================
        'guide' => [
            'label' => 'Aide et assistance',
            'icon' => 'fa-question-circle',
            'summary' => "Une FAQ intégrée pour les utilisateurs coopérative et ADG, qui maîtrisent mal "
                . "le système : un volet flottant présente des questions ciblées par public, avec lecture "
                . "vocale de la réponse. Le contenu est saisi par un DEVELOPER, sans toucher au code.",
            'tests' => [

                'guide-html' => [
                    'name' => 'Nettoyage du HTML des réponses',
                    'file' => 'tests/Unit/Guide/GuideHtmlTest.php',
                    'filter' => 'GuideHtmlTest',
                    'type' => 'unit',
                    'count' => 19,
                    'what' => "La liste blanche appliquée aux réponses saisies dans l'éditeur de texte "
                        . "enrichi : quelles balises et quels attributs survivent, et ce que deviennent les "
                        . "anciennes réponses écrites en texte brut.",
                    'why' => "⚠️ LE TEST DE SÉCURITÉ DU GUIDE. Depuis l'éditeur enrichi, la réponse est "
                        . "affichée SANS être échappée — c'est la seule façon d'obtenir du gras et des "
                        . "listes. Si du JavaScript pouvait être enregistré, il s'exécuterait ensuite chez "
                        . "CHAQUE lecteur du guide, avec sa session et ses droits. Une ligne enregistrée "
                        . "une seule fois suffirait.",
                    'guards' => [
                        "Une balise <script> ou <style> part AVEC son contenu : le code ne s'affiche pas non plus.",
                        "⚠️ Les attributs d'événement (onclick, onerror…) sont retirés : on peut exécuter du "
                            . "JavaScript SANS aucune balise <script>, c'est ce que rate un filtrage qui ne "
                            . "regarderait que les balises.",
                        "Un href « javascript: » est neutralisé, mais le texte du lien reste lisible.",
                        "Une balise inconnue est déballée : on perd la mise en forme, jamais l'information.",
                        "Un contenu réduit à rien après nettoyage est reconnu comme vide, pour que la "
                            . "validation le refuse au lieu d'enregistrer une réponse blanche.",
                    ],
                ],

                'guide-visibility' => [
                    'name' => 'Chaque public ne voit que ses questions',
                    'file' => 'tests/Feature/Guide/GuideQuestionVisibilityTest.php',
                    'filter' => 'GuideQuestionVisibilityTest',
                    'type' => 'feature',
                    'count' => 6,
                    'what' => "Le ciblage : un admin coopérative voit les questions « COOPERATIVE », un ADG "
                        . "voit les « ADG », une question peut viser les deux, les inactives n'apparaissent "
                        . "pour personne, et l'ordre suit la position.",
                    'why' => "C'est le cœur du guide. Une réponse affichée au mauvais public serait au mieux "
                        . "inutile, au pire trompeuse. La règle de correspondance rôle → public vit à un seul "
                        . "endroit (App\\Support\\GuideAudience) ; ce test la verrouille.",
                    'guards' => [
                        "Un profil hors cible (délégué, agent Panelys…) n'appartient à AUCUN public : le volet ne s'affiche pas pour lui.",
                        "« whereIn([]) » d'une liste de publics vide ne renvoie RIEN — surtout pas tout.",
                    ],
                ],

                'guide-widget' => [
                    'name' => 'Le volet affiche les bonnes questions',
                    'file' => 'tests/Feature/Guide/InteractiveGuideWidgetTest.php',
                    'filter' => 'InteractiveGuideWidgetTest',
                    'type' => 'feature',
                    'count' => 12,
                    'what' => "Le composant Livewire monté pour un utilisateur rend ses questions ET leurs "
                        . "réponses (nécessaires à la lecture vocale), et rien qui appartienne à un autre "
                        . "public. Sans question visible, il ne rend rien du tout. Le champ de recherche "
                        . "n'apparaît qu'à partir de 6 questions. La PORTE d'affichage (canSee) dépend de la "
                        . "permission GUIDE CONSULTATION. Et sur « refreshList », l'aperçu se re-rend tout seul.",
                    'why' => "Vérifie que le volet BRANCHE bien la règle de ciblage (déjà testée à part), que le "
                        . "contenu est rendu en HTML par le serveur — donc lisible par un lecteur d'écran — et "
                        . "que l'affichage est bien piloté par une permission, pas par un rôle en dur.",
                    'guards' => [
                        "La réponse est présente dans la page (et pas seulement la question) : c'est elle que lit la synthèse vocale.",
                        "Aucune bulle d'aide vide : sans contenu pour son public, le bouton flottant n'apparaît pas.",
                        "Le champ de recherche n'apparaît qu'au-delà de 5 questions (inutile sur une liste courte).",
                        "Sans la permission GUIDE CONSULTATION, le volet est masqué ; avec elle, il s'affiche.",
                        "Le volet écoute « refreshList » : l'aperçu du rédacteur se met à jour sans recharger la page.",
                        "La mise en forme est rendue en HTML, pas échappée — sinon le lecteur verrait « &lt;strong&gt; » au lieu du gras.",
                        "⚠️ SECONDE BARRIÈRE : un script glissé DIRECTEMENT en base (import, requête SQL) "
                            . "n'est pas rendu non plus. L'affichage re-nettoie, pour que la règle « on "
                            . "n'affiche jamais de HTML non vérifié » ne souffre aucune exception.",
                        "Une ancienne réponse en texte brut garde ses sauts de ligne : ils deviennent des paragraphes.",
                        "Le bouton flottant n'affiche que son icône ; « Besoin d'aide ? » se déplie au survol. "
                            . "Le libellé reste dans la page (c'est la CSS qui le replie) — le supprimer parce "
                            . "qu'on ne le voit pas casserait le survol sans rien signaler.",
                    ],
                ],

                'guide-manage' => [
                    'name' => 'La gestion du guide (permission GUIDE GESTION)',
                    'file' => 'tests/Feature/Guide/ManageGuideQuestionsTest.php',
                    'filter' => 'ManageGuideQuestionsTest',
                    'type' => 'feature',
                    'count' => 15,
                    'what' => "L'écran où un gestionnaire ajoute/édite/publie/supprime les questions et choisit "
                        . "leurs publics. Sans la permission GUIDE GESTION, la page renvoie 403 ; avec elle, la "
                        . "porte s'ouvre. Une question sans public est refusée ; l'édition remplace les publics "
                        . "au lieu de les cumuler ; la suppression se confirme.",
                    'why' => "Ce contenu s'affiche à des utilisateurs qui maîtrisent mal l'outil : il ne doit être "
                        . "modifiable que par les rôles à qui un admin a donné GUIDE GESTION, et une saisie "
                        . "incohérente (aucun public) ne doit jamais atteindre la base.",
                    'guards' => [
                        "L'accès est refusé sans la permission GUIDE GESTION — 403 sur la page ; accordé avec elle, quel que soit le rôle.",
                        "Éditer REMPLACE les publics cochés : on ne laisse pas traîner un ancien ciblage.",
                        "Supprimer une question emporte son ciblage (clé étrangère en cascade).",
                        "⚠️ Le formulaire APPELLE bien le nettoyage HTML — c'est le maillon qu'un refactor "
                            . "peut laisser tomber sans que rien d'autre ne le signale (les règles elles-mêmes "
                            . "sont couvertes par « Nettoyage du HTML des réponses »).",
                        "Le nettoyage a lieu AVANT la validation : une réponse réduite à rien une fois épurée "
                            . "est refusée, au lieu de passer pour remplie puis de s'afficher blanche.",
                        "Ouvrir une ancienne réponse en texte brut la convertit en HTML : la modifier suffit "
                            . "à la faire basculer, sans reprise de données à lancer.",
                    ],
                ],
            ],
        ],

        // ====================================================================
        'user-manual' => [
            'label' => 'Guide utilisateur',
            'icon' => 'fa-book',
            'summary' => "Les manuels au format PDF mis à disposition des utilisateurs. Il n'y a NI TABLE "
                . "NI FORMULAIRE D'ENVOI : les fichiers sont déposés directement dans un dossier du "
                . "serveur (public/guides), et le dossier EST la liste — y poser un fichier le publie, "
                . "l'en retirer le dépublie.",
            'tests' => [

                'user-manual-access' => [
                    'name' => "L'accès au module (permission MANUEL UTILISATEUR CONSULTATION)",
                    'file' => 'tests/Feature/UserManual/UserManualAccessTest.php',
                    'filter' => 'UserManualAccessTest',
                    'type' => 'feature',
                    'count' => 6,
                    'what' => "La porte d'entrée : le lien du menu latéral et la page qu'il ouvre. Sans la "
                        . "permission, la page renvoie 403 et le lien n'apparaît pas. Plus ce que l'écran "
                        . "ne doit PAS afficher.",
                    'why' => "Un lien de menu absent et un lien de menu interdit ont exactement le même "
                        . "aspect à l'écran : rien. Pas de message, pas d'erreur. Sans test, une porte "
                        . "grande ouverte et une porte murée par erreur se ressemblent, et le défaut ne se "
                        . "voit qu'en production, signalé par un utilisateur.",
                    'guards' => [
                        "⚠️ CE QUE LA PERMISSION GARDE EXACTEMENT : les PDF sont dans la racine web, donc "
                            . "joignables par leur URL sans passer par l'application. Elle masque le LIEN, "
                            . "pas le DOCUMENT. À savoir avant de déposer dans ce dossier un document qui "
                            . "ne devrait pas circuler — ce n'est pas l'endroit.",
                        "Un visiteur non connecté (null) est refusé sans erreur fatale : les vues appellent "
                            . "ces méthodes avec auth()->user(), qui vaut null hors session.",
                        "Le menu latéral est rendu pour de vrai — c'est le seul endroit où une faute de "
                            . "frappe dans le nom d'une permission se remarque : @canany avec un nom "
                            . "inconnu ne lève rien, il répond simplement « non ».",
                        "Le sélecteur « Sélectionner le produit » ne s'affiche PAS sur cet écran. Il vit "
                            . "dans le layout partagé et apparaît PAR DÉFAUT — c'est une liste d'EXCLUSION "
                            . "qui le retire, page par page. ⚠️ La comparaison porte sur le segment d'URL "
                            . "ENTIER : « guide » ne couvre pas « guide-utilisateur ».",
                    ],
                ],

                'user-manual-library' => [
                    'name' => 'Les guides lus depuis un dossier',
                    'file' => 'tests/Feature/UserManual/UserManualLibraryTest.php',
                    'filter' => 'UserManualLibraryTest',
                    'type' => 'feature',
                    'count' => 10,
                    'what' => "Le contenu du dossier tel que l'écran le reflète : quels fichiers sont "
                        . "listés, dans quel ordre, sous quel titre, avec quel lien, et ce que donne la "
                        . "recherche.",
                    'why' => "Quand la source de vérité est un système de fichiers, les défauts ne viennent "
                        . "pas de la logique métier mais de la réalité des fichiers : un dossier absent, un "
                        . "nom avec des espaces et des accents, un fichier qui n'est pas un PDF. Aucun de "
                        . "ces cas ne lève d'exception — ils produisent une liste fausse ou un lien mort, "
                        . "ce que personne ne remarque avant un utilisateur.",
                    'guards' => [
                        "⚠️ LE DÉFAUT LE PLUS PROBABLE DU MODULE : les guides portent des noms lisibles, "
                            . "donc avec des espaces (« Manuel du délégué - v3.pdf »). Tel quel dans un "
                            . "href, l'espace coupe l'URL et « Consulter » tombe en 404 — alors que le "
                            . "fichier est bien là et que la liste l'affiche correctement. Le seul symptôme "
                            . "est un lien mort, visible seulement en cliquant.",
                        "Un dossier ABSENT donne une liste vide, pas une erreur : c'est l'état du tout "
                            . "premier déploiement, avant que quiconque ait pu déposer quoi que ce soit.",
                        "Tout ce qui n'est pas un PDF est ignoré. Ce dossier est alimenté à la main par "
                            . "SFTP : il s'y glisse des notes, des archives, des fichiers temporaires. Les "
                            . "proposer au téléchargement depuis un écran officiel leur donnerait la "
                            . "caution de l'application.",
                        "L'extension en MAJUSCULES (« .PDF ») est reconnue — sinon un guide déposé serait "
                            . "invisible alors que le dépôt a « marché », un défaut sans symptôme.",
                        "Une liste vide par recherche infructueuse est distinguée d'un dossier vide : le "
                            . "même message pour les deux ferait conclure qu'aucun guide n'existe.",
                        "L'ordre est FIXE, du plus récent au plus ancien : il n'y a plus de tri à choisir "
                            . "à l'écran, donc plus rien pour rattraper un ordre faux. Quelqu'un qui "
                            . "tomberait d'abord sur la v1 d'un manuel n'aurait aucun moyen de s'apercevoir "
                            . "qu'une v2 existe plus bas.",
                        "⚠️ Les tests écrivent dans un VRAI dossier temporaire, pas dans un disque simulé : "
                            . "la classe lit le disque avec glob() et filemtime(), que Storage::fake "
                            . "n'intercepte pas. Le simuler donnerait des tests verts sur du code qui "
                            . "échouerait en production.",
                    ],
                ],
            ],
        ],

        // ====================================================================
        'sidebar' => [
            'label' => 'Menu latéral',
            'icon' => 'fa-bars',
            'summary' => "Les entrées du menu de gauche : qui les voit, et sous quel libellé. Le menu est "
                . "intégralement piloté par @canany, et un lien absent ressemble en tout point à un lien "
                . "interdit — c'est-à-dire à rien du tout.",
            'tests' => [

                'sidebar-recharge-requests' => [
                    'name' => "Le sous-menu « Comptes délégués »",
                    'file' => 'tests/Feature/Sidebar/RechargeRequestMenuTest.php',
                    'filter' => 'RechargeRequestMenuTest',
                    'type' => 'feature',
                    'count' => 5,
                    'what' => "Le lien du profil coopérative qui mène aux demandes de rechargement des "
                        . "délégués (/alerte-recharges) s'appelle « Notifications ». Le test vérifie que ce "
                        . "profil atteint bien cet écran, et que l'entrée voisine des administrateurs n'a "
                        . "pas bougé.",
                    'why' => "Le menu contient DEUX entrées voisines que rien ne distingue au premier "
                        . "regard : « Notification » au singulier (profils ADMIN / DEVELOPER / PANELYS, "
                        . "mène à l'activation des comptes délégués) et « Notifications » au pluriel "
                        . "(profil coopérative, mène aux rechargements). Même fichier, même icône, et "
                        . "elles ne s'affichent JAMAIS ensemble — personne ne les voit côte à côte pour "
                        . "s'apercevoir de la confusion.",
                    'guards' => [
                        "⚠️ L'entrée « Notification » des administrateurs est vérifiée INTACTE : un "
                            . "rechercher-remplacer un peu large sur « Notification » emporterait les deux, "
                            . "et le profil administrateur perdrait le chemin vers l'activation des "
                            . "délégués — un écran par lequel passe chaque nouveau compte terrain.",
                        "Le test rend le menu POUR DE VRAI, pour chacun des deux profils : c'est le seul "
                            . "moyen de vérifier lequel des deux libellés a changé.",
                        "⚠️ LES DEUX ÉCRANS SONT BIEN DANS LE MÊME SOUS-MENU. Ils vivaient à 160 "
                            . "lignes d'écart, l'un dans une branche @elseif, l'autre dans un @canany "
                            . "indépendant : les réunir a demandé de déplacer du Blade, et rien ne dirait "
                            . "qu'une entrée a disparu au passage.",
                        "⚠️ UN SEUL DROIT SUFFIT À AFFICHER LE PARENT, MAIS PAS À REMPLIR LE MENU. Si le "
                            . "parent exigeait les DEUX permissions, un profil n'en ayant qu'une perdrait "
                            . "l'écran auquel il a droit, silencieusement ; s'il n'en filtrait aucune, le "
                            . "menu s'ouvrirait sur du vide.",
                        "Le titre suit le vocabulaire de la structure : « Comptes délégués » chez une "
                            . "coopérative (référence préfixée « SC »), « Comptes pisteurs » chez un "
                            . "acheteur. Sans ce test, un acheteur lirait « Comptes délégués » au-dessus "
                            . "d'un « Historique … pisteur ».",
                        "⚠️ LE TEST S'APPUIE SUR LA ROUTE, PAS SUR LE LIBELLÉ. Les deux entrées ne sont "
                            . "séparées que par un « s », et assertStringContainsString('Notification') "
                            . "passe sur les DEUX : le libellé ne peut donc plus servir de preuve. La "
                            . "destination, elle, est sans ambiguïté — /alerte-recharges n'est servie que "
                            . "par l'entrée du profil coopérative. C'est aussi ce que l'utilisateur obtient "
                            . "réellement en cliquant.",
                        "⚠️ Le rôle ne suffit pas à faire apparaître une entrée, il faut aussi la "
                            . "PERMISSION : un ADMINISTRATEUR sans permission voit un menu entièrement "
                            . "vide, et un test négligent passerait alors pour la mauvaise raison.",
                    ],
                ],
            ],
        ],

        // ====================================================================
        // ====================================================================
        'affichage' => [
            'label' => "Mise en forme à l'écran",
            'icon' => 'fa-eye',
            'summary' => "Les fonctions partagées qui mettent les données en forme avant affichage. Elles "
                . "sont appelées depuis des dizaines d'écrans : un test ici protège tous ces écrans "
                . "d'un coup.",
            'tests' => [

                'date-deux-lignes' => [
                    'name' => 'Date sur deux lignes (date puis heure)',
                    'file' => 'tests/Unit/Utilities/FormatDateTwoLinesTest.php',
                    'filter' => 'FormatDateTwoLinesTest',
                    'type' => 'unit',
                    'count' => 8,
                    'what' => "format_date_two_lines() affiche un horodatage sur deux lignes : « 12-08-2026 » "
                        . "puis « 14:32:07 » en dessous, en gris. C'est la mise en forme commune à toutes "
                        . "les colonnes de date de l'application.",
                    'why' => "Cette fonction est appelée depuis de nombreux tableaux et fiches. Une "
                        . "régression ici ne casse pas un écran, elle en abîme des dizaines à la fois — et "
                        . "silencieusement, puisqu'une date mal formée s'affiche quand même.",
                    'guards' => [
                        "⚠️ LA « DATE ZÉRO » MySQL : « 0000-00-00 00:00:00 » n'est PAS rejetée par "
                            . "strtotime(), qui en fait le 30 novembre de l'an -1. Sans garde-fou, une "
                            . "colonne jamais renseignée afficherait une date d'apparence sérieuse pour une "
                            . "donnée qui n'existe pas. Le test vérifie que la case reste vide : une case "
                            . "vide fait poser une question, une date fausse se lit et fait décider.",
                        "Une valeur nulle, vide ou illisible rend une case vide, jamais « 01-01-1970 » — "
                            . "ce que produirait strtotime() laissée seule.",
                        "Le rendu est un HtmlString, donc Blade l'écrit tel quel avec {{ }}. Si ce test "
                            . "tombe, tous les écrans afficheront « &lt;div&gt; » en toutes lettres. C'est "
                            . "ce qui évite d'écrire {!! !!} au point d'appel — et {!! !!} pris comme "
                            . "habitude finit un jour par entourer une saisie utilisateur, soit une faille XSS.",
                        "Le contenu, lui, reste échappé : aucun chevron étranger n'atteint la page.",
                        "Un objet Carbon est accepté au même titre qu'une chaîne — c'est la forme que "
                            . "renvoient la plupart des colonnes Eloquent.",
                    ],
                ],
                'depot-vente-recherche' => [
                    'name' => 'Recherche « dépôt vente » — téléphone et cloisonnement',
                    'file' => 'tests/Feature/DepotVente/DepotventeSearchTest.php',
                    'filter' => 'DepotventeSearchTest',
                    'type' => 'feature',
                    'count' => 6,
                    'what' => "Le champ de recherche de l'écran /depot-ventes, qui cherche à la fois dans le "
                        . "producteur (nom, prénom, civilité, téléphone) et dans la référence de l'achat.",
                    'why' => "Deux sujets très différents dans le même bloc de code : le confort (un numéro "
                        . "tapé avec des espaces doit trouver) et le CLOISONNEMENT entre coopératives.",
                    'guards' => [
                        "⚠️ LA FUITE ENTRE COOPÉRATIVES : le « orWhereHas » sur la référence d'achat n'était "
                            . "pas groupé. En SQL le ET lie plus fort que le OU, donc il se détachait du "
                            . "filtre de coopérative, de celui de campagne et du « status = 0 ». Taper la "
                            . "référence d'une autre coopérative faisait remonter son dépôt-vente, sans "
                            . "aucune erreur à l'écran. Le test vérifie qu'il ne remonte plus.",
                        "Le numéro tapé avec des espaces — « 05 76 91 99 99 », exactement ce que l'écran "
                            . "affiche via format_phone() — trouve le producteur. Avant, les espaces "
                            . "partaient tels quels dans le LIKE et la liste restait vide.",
                        "Les tirets, les points et le « +225 » passent par la même règle.",
                        "La recherche par NOM continue de fonctionner : normaliser le terme entier "
                            . "casserait « KOUAME YAO ». Seule la clause téléphone est normalisée.",
                        "La référence de SA PROPRE coopérative reste trouvable — sans quoi le correctif "
                            . "de cloisonnement aurait pu se contenter de tout bloquer.",
                    ],
                ],
                'personne-contact' => [
                    'name' => 'Personne et contact (nom au-dessus du numéro)',
                    'file' => 'tests/Unit/Utilities/FormatPersonContactTest.php',
                    'filter' => 'FormatPersonContactTest',
                    'type' => 'unit',
                    'count' => 8,
                    'what' => "format_person_contact() alimente les colonnes « Producteur/Contact » et "
                        . "« Délégué/Contact » : le nom sur une ligne, le numéro mis en forme en dessous.",
                    'why' => "Elle remplace un découpage de numéro recopié à la main dans quatre colonnes "
                        . "de PaiementFailedTable. Quatre copies, c'est quatre occasions de diverger — et "
                        . "elles avaient déjà toutes le même défaut.",
                    'guards' => [
                        "⚠️ UN NUMÉRO INCOMPLET N'EST PLUS GROUPÉ. L'ancien code découpait par paires "
                            . "quelle que soit la longueur : « 0576919 » ressortait « 05 76 91 9 », donc "
                            . "avec l'apparence d'un numéro valide. Une donnée douteuse doit rester "
                            . "visiblement douteuse.",
                        "La couleur ne s'applique qu'au NUMÉRO. Sur l'écran des paiements en échec, le "
                            . "numéro du délégué est en rouge ; avant, la couleur était posée sur la "
                            . "colonne entière et aurait teint le nom, qui aurait eu l'air d'accuser.",
                        "⚠️ Le nom est ÉCHAPPÉ : il vient de la base, donc d'une saisie humaine, et la "
                            . "fonction rend du HTML non échappé par la vue.",
                        "Une relation cassée (producteur ou délégué absent) rend un tiret au lieu de faire "
                            . "tomber la page entière.",
                        "L'indicatif « 225 » est écarté, comme le faisait l'ancien code à la main.",
                    ],
                ],
                'rechargement-frais' => [
                    'name' => 'Montant hors frais — calcul et persistance',
                    'file' => 'tests/Feature/Rechargement/CreateRechargementFeeTest.php',
                    'filter' => 'CreateRechargementFeeTest',
                    'type' => 'feature',
                    'count' => 5,
                    'what' => "Le formulaire de demande de rechargement n'affiche plus « Frais » ni « Montant "
                        . "hors Frais » : aucun frais n'est applicable au rechargement par banque, le "
                        . "montant déposé EST le montant rechargé. Le test vérifie que la valeur "
                        . "enregistrée est correcte dans les deux cas — barème rendu par la passerelle, ou "
                        . "passerelle muette — et qu'elle tient d'une requête à l'autre.",
                    'why' => "C'est « rechargement.amount » qui porte la règle required|numeric et qui est "
                        . "enregistré — pas le montant du dépôt que l'utilisateur saisit. S'il ne survit "
                        . "pas, le formulaire refuse de partir en désignant un champ devenu invisible.",
                    'guards' => [
                        "⚠️ UNE DÉPENDANCE INVISIBLE : Livewire ne renvoie au navigateur que les attributs "
                            . "d'un modèle QUI FIGURENT DANS LES RÈGLES DE VALIDATION. C'est uniquement "
                            . "parce que « rechargement.amount » a une règle qu'il fait l'aller-retour. Le "
                            . "jour où quelqu'un retire cette règle, le formulaire casse sans qu'une seule "
                            . "ligne de la vue ait changé — ce test est le seul endroit qui le dira.",
                        "⚠️ LE REPLI SUR DES FRAIS NULS EST UNE DÉCISION MÉTIER, pas un rattrapage "
                            . "technique. Quand la passerelle ne rend pas de barème, le montant du dépôt "
                            . "passe tel quel plutôt que de bloquer le formulaire sur un champ invisible. "
                            . "Ce cas était auparavant totalement muet : ni valeur, ni trace, ni message — "
                            . "l'utilisateur lisait « le champ montant est obligatoire ».",
                        "Le cas d'un barème RÉEL est vérifié séparément : sans lui, un calcul qui ne se "
                            . "ferait jamais passerait inaperçu, puisque tous les montants passeraient.",
                        "⚠️ AUCUNE PROPRIÉTÉ NON DÉCLARÉE. Écrire dans une propriété qui n'existe pas ne "
                            . "lève rien en PHP : elle est créée à la volée. Livewire la sérialise, la "
                            . "renvoie au navigateur, et échoue à la requête SUIVANTE avec "
                            . "« PropertyNotFoundException » — une erreur qui a atteint la QA. Le test "
                            . "enchaîne deux allers-retours, car le premier ne suffit pas à la révéler.",
                        "La passerelle est simulée avec la forme RÉELLE de ses réponses (« object » à la "
                            . "racine), celle que le composant teste. Une fausse réponse taillée pour faire "
                            . "passer le test finirait par diverger de la vraie.",
                    ],
                ],
                'rechargement-bareme-predicat' => [
                    'name' => 'Barème PUSH — la demande va-t-elle arriver ?',
                    'file' => 'tests/Unit/Rechargement/ReponseBaremeTest.php',
                    'filter' => 'ReponseBaremeTest',
                    'type' => 'unit',
                    'count' => 10,
                    'what' => "Le prédicat qui décide du sort d'une demande de rechargement : lire la réponse "
                        . "de calculateFeesByAccount et dire si la demande atteindra Panelys. Les trois "
                        . "formes de réponse relevées en PRODUCTION sont reproduites telles quelles.",
                    'why' => "Une demande n'arrive chez Panelys que si le calcul des frais a rendu un code de "
                        . "barème réel. Avant ce prédicat, rien dans SNT ne distinguait une demande qui "
                        . "allait aboutir d'une demande qui n'allait pas aboutir — ni à l'écran, ni en base. "
                        . "C'est l'angle mort qui a rendu l'incident de la coopérative invisible.",
                    'guards' => [
                        "⚠️ « status » VAUT TOUJOURS false, Y COMPRIS QUAND LA DEMANDE ABOUTIT. Ce champ ne "
                            . "distingue rien : tout code qui le lirait comme un drapeau de succès se "
                            . "tromperait dans 100 % des cas. Il est posé en dur dans les faux pour que "
                            . "personne ne soit tenté de s'en servir en croyant qu'il varie.",
                        "⚠️ « fees: 0 » EST UNE VALEUR VALIDE, pas une absence : aucun frais n'est "
                            . "applicable au rechargement par banque, zéro est le barème NOMINAL. Un "
                            . "prédicat écrit « if (\$fees) » rejetterait exactement le cas qui fonctionne.",
                        "⚠️ « feesCode » ARRIVE PARFOIS COMME LA CHAÎNE \"null\", pas comme le null JSON. "
                            . "Quatre caractères qui traversent is_null() ET empty() sans encombre. C'est "
                            . "ce qui rendait le cas en échec indiscernable du cas qui marche.",
                        "Un code présent sans frais, ou des frais sans code, ne suffisent pas : les trois "
                            . "conditions sont nécessaires, aucune ne suffit.",
                        "Une passerelle injoignable (réponse nulle) doit rendre « non exploitable », jamais "
                            . "lever une erreur : un diagnostic ne doit pas ajouter une panne à la panne.",
                    ],
                ],
                'rechargement-code-bareme' => [
                    'name' => 'Code de barème — il suit le dernier calcul',
                    'file' => 'tests/Feature/Rechargement/CreateRechargementFeesCodeTest.php',
                    'filter' => 'CreateRechargementFeesCodeTest',
                    'type' => 'feature',
                    'count' => 5,
                    'what' => "Le composant retient le code de barème rendu par la passerelle, et l'efface "
                        . "quand le calcul suivant échoue. C'est ce code qui est enregistré à la "
                        . "soumission et qui décidera de l'affichage du bouton « Relancer la demande ».",
                    'why' => "Le montant se recalcule à CHAQUE frappe. Si un code obtenu à 100 000 F "
                        . "survivait à un calcul raté à 4 000 000 F, la demande serait enregistrée comme "
                        . "« transmise » alors qu'elle ne partirait jamais — et le bouton de relance ne "
                        . "s'afficherait pas. Le code doit suivre le DERNIER calcul, pas le meilleur.",
                    'guards' => [
                        "⚠️ LE CAS DE LA DÉGRADATION EST LE PLUS IMPORTANT du fichier : un calcul réussi "
                            . "suivi d'un calcul raté. C'est le seul qui protège contre un code périmé.",
                        "⚠️ Http::fake() N'ÉCRASE PAS LES SIMULATIONS DÉJÀ POSÉES, il les complète. Un "
                            . "second appel ne remplace donc pas la réponse du premier, qui continue de "
                            . "l'emporter. Faire varier la passerelle au fil des frappes exige UNE seule "
                            . "simulation qui débite une liste — le piège a coûté un test faux.",
                        "Les deux cas en échec (« feesCode » à \"null\", et « object » nul) sont vérifiés "
                            . "séparément : ils produisent le même écran mais pas la même ligne en base.",
                        "Un barème inexploitable ne doit PAS bloquer le montant : la demande s'enregistre, "
                            . "elle ne part simplement pas. Rien n'est à ressaisir pour l'utilisateur.",
                    ],
                ],
                'recharger-delegue-confirmation' => [
                    'name' => 'Rechargement d\'un délégué — « Valider » demande la confirmation',
                    'file' => 'tests/Feature/Rechargement/RechargerDelegueConfirmationTest.php',
                    'filter' => 'RechargerDelegueConfirmationTest',
                    'type' => 'feature',
                    'count' => 4,
                    'what' => "RechargerDelegue::save(), avec Panelys simulé : solde suffisant → popup "
                        . "« Vous êtes sur le point de recharger X de N FCFA ? » dont le bouton « Confirmer » "
                        . "est branché sur denied() ; solde insuffisant → simple message ; montant égal au "
                        . "solde accepté ; montant vide refusé. Dans tous les cas, AUCUN virement n'est tenté.",
                    'why' => "Le 29/10/2026 en QA : « on lance le rechargement, rien ne se passe ». La "
                        . "popup ne s'affichait plus (SweetAlert bloqué sur le CDN), et c'est elle seule qui "
                        . "déclenche le vrai rechargement. Ce test garde la moitié serveur de cette chaîne ; "
                        . "AssetsLocauxGabaritAdministrationTest garde la moitié navigateur.",
                    'guards' => [
                        "save() NE DOIT JAMAIS VIRER D'ARGENT : il ne fait que demander la confirmation. "
                            . "Le test vérifie qu'aucun appel à virtualAccountTransferSupervisorToAgent ne part "
                            . "et qu'aucune opération CREDIT n'est créée.",
                        "« Confirmer » est le bouton DENY de SweetAlert (pas « OK ») : si son branchement "
                            . "sur denied() saute, la popup s'affiche mais le clic ne fait plus rien.",
                        "denied() N'EST PAS TESTÉ ICI : il envoie un SMS par OSms en curl brut, que "
                            . "Http::fake() n'intercepte pas — le test enverrait un vrai SMS.",
                        "Panelys est simulé : en local, les POS de la base sont ceux de la PROD et "
                            . "n'existent pas sur Panelys QA. Sans simulation, la popup de confirmation est "
                            . "inatteignable.",
                    ],
                ],
                'rechargement-alerte-non-transmis' => [
                    'name' => 'Alerte « demande non transmise » — qui est prévenu',
                    'file' => 'tests/Feature/Rechargement/AlerteRechargementNonTransmisTest.php',
                    'filter' => 'AlerteRechargementNonTransmisTest',
                    'type' => 'feature',
                    'count' => 7,
                    'what' => "Quand une demande de rechargement n'atteint pas PUSH, un email part vers celui "
                        . "qui l'a faite — en pratique le responsable de la coopérative, profil "
                        . "COOPERATIVE. Le test fige la cascade des destinataires et le contenu du message.",
                    'why' => "Une demande non transmise ne se voit NULLE PART une fois la fenêtre fermée : le "
                        . "bandeau a disparu, et la ligne ressemble à toutes les autres. Cet email est le "
                        . "seul lien entre l'incident et la personne qui peut y remédier. S'il se trompe de "
                        . "destinataire ou ne part pas, la demande dort et l'argent n'arrive jamais.",
                    'guards' => [
                        "⚠️ LA CASCADE N'EST PAS UN CUMUL : le demandeur, à défaut SEULEMENT les "
                            . "responsables de la coopérative, à défaut SEULEMENT l'adresse de la "
                            . "coopérative. Un rechargement est une opération financière — élargir la "
                            . "diffusion parce qu'une adresse manque reviendrait à communiquer un montant à "
                            . "des gens qui n'ont pas à le connaître. Un test est dédié à ce seul point.",
                        "⚠️ « COOPERATIVE-SUPERVISEUR » FAIT PARTIE DES PROFILS RESPONSABLES. C'est celui "
                            . "des coopératives à plusieurs responsables : l'oublier priverait d'alerte les "
                            . "structures les plus grosses, donc celles dont les rechargements pèsent le plus.",
                        "⚠️ UNE ADRESSE MALFORMÉE EST ÉCARTÉE AVANT LE TRANSPORT. La colonne « email » est "
                            . "saisie à la main depuis l'administration. Passée telle quelle, une adresse "
                            . "invalide lève une exception qui emporte TOUS les destinataires du même "
                            . "envoi, y compris ceux dont l'adresse était bonne.",
                        "Aucune adresse nulle part : rien n'est envoyé et RIEN NE CASSE. L'envoi a lieu "
                            . "après l'enregistrement — une exception qui remonterait afficherait une "
                            . "erreur pour une demande pourtant bien enregistrée, que l'utilisateur "
                            . "ressaisirait, créant le doublon qu'on cherche à éviter.",
                        "Le message porte la RÉFÉRENCE : c'est elle qui permet de retrouver la demande à "
                            . "relancer dans l'historique.",
                    ],
                ],
                'rechargement-relance' => [
                    'name' => 'Relancer une demande — sans jamais l\'envoyer deux fois',
                    'file' => 'tests/Feature/Rechargement/RelancerRechargementTest.php',
                    'filter' => 'RelancerRechargementTest',
                    'type' => 'feature',
                    'count' => 10,
                    'what' => "Le bouton « Relancer la demande » représente à Panelys une demande qui n'y est "
                        . "jamais arrivée. Le test fige les trois interdits de cette opération, et vérifie "
                        . "que la charge utile rejouée est bien celle de la soumission d'origine.",
                    'why' => "La relance approvisionne le compte d'une coopérative : elle touche à de "
                        . "l'argent. Une erreur ici ne se voit pas à l'écran, elle se voit sur un solde.",
                    'guards' => [
                        "⚠️ INTERDIT N° 1 — UNE DEMANDE DÉJÀ TRANSMISE NE SE REJOUE PAS : ce serait un "
                            . "second approvisionnement du même montant. Le contrôle est fait DANS le "
                            . "service, pas seulement à l'affichage : un onglet laissé ouvert montre un "
                            . "état périmé, et une méthode Livewire publique est appelable depuis la "
                            . "console du navigateur.",
                        "⚠️ INTERDIT N° 2 — LA RÉFÉRENCE NE CHANGE JAMAIS. C'est le « refpartner » chez "
                            . "Panelys, donc leur seul moyen de reconnaître un doublon si nous envoyions "
                            . "deux fois. En tirer une nouvelle à chaque relance transformerait une "
                            . "protection en compteur : dix clics, dix approvisionnements possibles.",
                        "⚠️ INTERDIT N° 3 — ON N'ENVOIE PAS DANS LE VIDE. Le barème est recalculé AVANT de "
                            . "rejouer : sans code de barème exploitable, la demande n'arriverait pas, et "
                            . "l'utilisateur cliquerait sans fin sans que rien ne change. La tentative est "
                            . "comptée quand même — dix relances sans succès sont un signal en soi.",
                        "⚠️ TOUT L'HISTORIQUE EST PROTÉGÉ PAR « push_last_attempt_at ». La colonne "
                            . "« push_transmitted » a pour défaut 0 et le passé n'a jamais été renseigné : "
                            . "sans cette règle, une demande d'il y a six mois, parfaitement traitée, "
                            . "afficherait le bouton et servirait la coopérative une seconde fois.",
                        "Le montant rejoué est « supply_amount » (le dépôt), pas « amount ». Les deux sont "
                            . "égaux depuis que les frais sont nuls — s'appuyer sur cette égalité serait "
                            . "s'appuyer sur une coïncidence.",
                        "Le DTO rejoué porte les MÊMES champs que la soumission, « origin » compris. "
                            . "Rejouer avec une charge utile différente, ce n'est pas rejouer : c'est "
                            . "envoyer autre chose sous la même référence. L'action Nova existante en "
                            . "donne l'exemple à ne pas suivre.",
                    ],
                ],
                'rechargement-bouton-relance' => [
                    'name' => 'Bouton « Relancer » — quand il s\'affiche, quand il part',
                    'file' => 'tests/Feature/Rechargement/BoutonRelanceTest.php',
                    'filter' => 'BoutonRelanceTest',
                    'type' => 'feature',
                    'count' => 6,
                    'what' => "Le parcours complet, du clic jusqu'au rendu suivant : le bouton apparaît sur "
                        . "une demande dont on sait qu'elle n'est pas partie, et il DISPARAÎT dès qu'elle "
                        . "est transmise. Ce que les tests du service ne peuvent pas vérifier.",
                    'why' => "Le service a beau marquer la demande comme transmise, c'est la ligne du tableau "
                        . "qui décide de ce que l'utilisateur voit. Entre les deux il y a un nouveau rendu "
                        . "et une nouvelle requête — autant d'occasions pour le bouton de rester affiché.",
                    'guards' => [
                        "⚠️ UN BOUTON QUI SURVIT À SON USAGE EST PIRE QU'UN BOUTON ABSENT : il invite à "
                            . "cliquer une seconde fois sur une demande déjà partie. Le service refuserait, "
                            . "mais l'utilisateur ne saurait plus où il en est — a-t-elle été envoyée ? deux "
                            . "fois ? Le doute sur un approvisionnement est un incident à lui seul.",
                        "⚠️ LE REVERS EST TESTÉ AUSSI : une relance qui N'A PAS abouti doit LAISSER le "
                            . "bouton. Un bouton qui disparaîtrait dès le premier clic, quel qu'en soit le "
                            . "résultat, priverait l'utilisateur du seul moyen de réessayer quand la "
                            . "passerelle était simplement indisponible.",
                        "⚠️ UNE MÉTHODE LIVEWIRE PUBLIQUE EST APPELABLE DEPUIS LA CONSOLE DU NAVIGATEUR. "
                            . "Rien n'empêche d'invoquer « relancer » avec l'identifiant d'une demande "
                            . "d'une AUTRE coopérative : le filtre sur l'agribusiness est la barrière qui "
                            . "empêche d'approvisionner le compte de quelqu'un d'autre. Un test lui est "
                            . "consacré.",
                        "Les demandes ANTÉRIEURES à la fonctionnalité n'affichent aucun bouton, bien que "
                            . "leur colonne « push_transmitted » vaille 0 par simple effet du défaut.",
                    ],
                ],
                'rechargement-export' => [
                    'name' => "Extraction de l'historique des rechargements — période, identité, message",
                    'file' => 'tests/Feature/Rechargement/RechargementExportTest.php',
                    'filter' => 'RechargementExportTest',
                    'type' => 'feature',
                    'count' => 6,
                    'what' => "La fenêtre d'export va au bout (le job part avec l'adresse nettoyée et la "
                        . "période), garde son identifiant Livewire d'une requête à l'autre, affiche le "
                        . "refus d'une adresse dans la fenêtre ; le fichier ne contient que la période "
                        . "choisie, bornes comprises, et la seule coopérative de l'utilisateur.",
                    'why' => "Trois défauts. Le __construct() de la fenêtre perdait l'identifiant Livewire. "
                        . "Le job ignorait la période saisie dans la fenêtre (pourtant obligatoire) et "
                        . "envoyait TOUT l'historique. Un refus d'adresse ne s'affichait que dans "
                        . "l'alerte SweetAlert, invisible quand son CDN est bloqué.",
                    'guards' => [
                        "Les six tests échouent sur le code d'avant le correctif : vérifié en remettant "
                            . "les trois fichiers d'origine.",
                        "Les heures sont à la minute (secondes à :00), comme les données venues du "
                            . "mobile ; les bornes du premier et du dernier jour sont testées.",
                        "Un job mis en file AVANT le déploiement (sans période) retombe sur les filtres "
                            . "du tableau : il ne plante pas.",
                    ],
                ],
            ],
        ],

        // ====================================================================
        'dashboard-chart' => [
            'label' => 'Graphe des achats',
            'icon' => 'fa-line-chart',
            'summary' => "Le graphe « Évolution des types d'Achats » du tableau de bord et son "
                . "rattachement au sélecteur « Sélectionner le produit ».",
            'tests' => [

                'chart-speculation-scope' => [
                    'name' => 'Le graphe suit le sélecteur de produit',
                    'file' => 'tests/Feature/Purchase/PurchaseEvolutionChartScopeTest.php',
                    'filter' => 'PurchaseEvolutionChartScopeTest',
                    'type' => 'feature',
                    'count' => 15,
                    'what' => "Cacao sélectionné → campagnes cacao ; café → café ; TOUT → les deux. Plus le "
                        . "cas où personne n'a encore touché au sélecteur, et celui d'un produit dont la "
                        . "campagne est close.",
                    'why' => "⚠️ LE GRAPHE IGNORAIT LE SÉLECTEUR : il additionnait toutes les campagnes "
                        . "actives quel que soit le produit choisi. La page annonçait « Cacao » en tête et "
                        . "montrait un graphe cacao + café en dessous. Un graphe qui refuse de s'afficher, "
                        . "on le signale ; un graphe qui affiche des tonnages plausibles pour le mauvais "
                        . "périmètre, on le lit, on en tire une conclusion, et on décide dessus.",
                    'guards' => [
                        "Les trois choix du sélecteur sont vérifiés séparément — c'est le seul moyen de "
                            . "distinguer « le filtre marche » de « le filtre ne filtre jamais rien ».",
                        "⚠️ LE CAS LE PLUS PIÉGEUX : session vide ≠ « tout ». Le sélecteur affiche la "
                            . "PREMIÈRE spéculation comme sélectionnée tant que personne n'y a touché ; "
                            . "répondre « tout » remettrait un graphe à deux produits sous un sélecteur qui "
                            . "en annonce un seul.",
                        "Les BORNES de la période sont vérifiées, pas seulement le libellé : elles prouvent "
                            . "que la restriction s'est propagée jusqu'au calcul des mois et à la requête "
                            . "des achats, et pas seulement au texte d'en-tête.",
                        "L'en-tête nomme TOUTES les campagnes retenues. Avant, il prenait "
                            . "la première campagne de la liste, sans tri : quelle campagne s'affichait dépendait de "
                            . "l'ordre du moteur, donc pouvait différer entre MySQL (local) et SQL Server "
                            . "(QA/PROD).",
                        "Un produit sans campagne active le DIT en nommant le produit : « aucune campagne "
                            . "active » tout court ferait ouvrir un ticket pour une situation normale.",
                        "⚠️ UNE BORNE INEXPLOITABLE NE DEVIENT PLUS « AUJOURD'HUI ». Les colonnes "
                            . "year_start_at et year_end_at sont des varchar : ce sont des CHAÎNES, pas "
                            . "des dates. Or Carbon::parse() ne refuse presque rien — '' rend MAINTENANT, "
                            . "et « 2025 » rend AUJOURD'HUI À 20:25, parce que quatre chiffres se lisent "
                            . "comme un horaire. Les deux bornes valant alors le même jour, la période "
                            . "affichée se réduisait à la date du jour : un graphe d'apparence normale sur "
                            . "un périmètre qui n'existe pas. Constaté en QA. Cinq formes de bornes "
                            . "abîmées sont vérifiées.",
                        "⚠️ Les dates des campagnes sont posées à la main dans le test : YearFactory met "
                            . "« 2025 » dans year_start_at (une ANNÉE) là où la production stocke une DATE "
                            . "(« 2026-03-01 »). Le graphe fait Carbon::parse() dessus — s'appuyer sur la "
                            . "fabrique testerait une forme de donnée qui n'existe nulle part.",
                    ],
                ],
            ],
        ],
    ],
];
