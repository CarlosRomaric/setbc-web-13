<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * ============================================================================
 *  REMETTRE CHAQUE COMPTE SUR SON PROPRE NUMÉRO PUSH
 * ============================================================================
 *
 * `users.username_panelys` est l'identifiant du compte PUSH (Panelys) depuis
 * lequel partent les opérations de l'utilisateur : c'est lui qu'on envoie en
 * `senderNumber` à chaque transfert (voir PurchaseController, CreateRechargement,
 * RelancerRechargement). Se tromper sur cette valeur, ce n'est donc pas une
 * faute d'affichage : c'est débiter le compte de quelqu'un d'autre.
 *
 * ----------------------------------------------------------------------------
 *  CE QU'ON A CONSTATÉ (extraction du 07/10/2026 sur SETBC_CI)
 * ----------------------------------------------------------------------------
 *
 * 107 comptes portent la MÊME valeur, 0796000001, répartis sur 98 coopératives
 * distinctes : 82 COOPERATIVE, 12 ADG, 11 DELEGUE, 2 MAGASINIER et 1
 * COOPERATIVE-SUPERVISEUR. Ce numéro est celui du PCA d'une coopérative de TEST
 * (« Alyssa Bridges ») présente en production. Et le cas n'est pas isolé : 277
 * identifiants Panelys sont partagés par plusieurs comptes.
 *
 * L'origine n'est pas dans les données SETBC : aucune des fiches d'inscription
 * concernées ne porte ce numéro. Elle est dans la requête reçue — le chemin
 * API `POST /api/v1/create-coop` (AgribusinessController::createAgribusiness)
 * écrit `$request->get('username')` tel quel, SANS la garde d'unicité que
 * UserController applique pour les délégués. L'action Nova ValidateCooperative
 * fait de même, et ValidateDelegue recopie elle aussi un username reçu sans
 * contrôle.
 *
 * ----------------------------------------------------------------------------
 *  DEUX PROFILS, DEUX RÈGLES — ET C'EST TOUT L'ENJEU
 * ----------------------------------------------------------------------------
 *
 * La valeur attendue ne se calcule PAS de la même façon selon le profil, parce
 * que le compte PUSH n'appartient pas à la même personne :
 *
 *   --profil=cooperative : « 225 » + le téléphone de la COOPÉRATIVE
 *                          (agribusinesses.phone). Le compte administrateur
 *                          opère au nom de la structure, pas en son nom propre.
 *
 *   --profil=delegue     : « 225 » + le téléphone DU DÉLÉGUÉ (users.phone).
 *                          Un délégué dispose de son propre compte PUSH : c'est
 *                          sur lui que ses opérations doivent être débitées, et
 *                          sa coopérative n'entre pas dans le calcul.
 *
 * Appliquer la règle des coopératives à un délégué mettrait onze délégués sur
 * le compte de leur structure ; l'inverse mettrait quatre-vingt-deux
 * administrateurs sur leur numéro personnel. Le profil est donc demandé
 * explicitement, et la commande refuse tout ce qu'elle ne sait pas calculer.
 *
 * COOPERATIVE-SUPERVISEUR n'est pas un profil à part : il hérite LÉGITIMEMENT
 * du numéro de son administrateur dans CreateUser::save(). Il n'est donc
 * jamais recalculé, mais il SUIT son administrateur quand celui-ci est corrigé
 * (voir superviseursAAligner) — sans quoi il resterait sur l'ancien numéro
 * partagé.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI LA SIMULATION EST LE MODE PAR DÉFAUT
 * ----------------------------------------------------------------------------
 *
 * Réécrire un numéro PUSH change le compte débité aux prochaines opérations.
 * Tant que Panelys n'a pas dit ce que leur passerelle met dans `username` et
 * sur quel compte les transferts passés ont réellement été débités, le rapport
 * vaut plus que l'écriture. Rien n'est donc modifié sans `--appliquer`, et
 * `--instantane` écrit la valeur AVANT modification, ligne à ligne, pour que
 * l'opération reste annulable sans restauration de base.
 */
class RegulariserUsernamePanelys extends Command
{
    protected $signature = 'users:regulariser-username-panelys
                            {--profil=cooperative : cooperative, delegue, adg ou magasinier (voir la table des regles)}
                            {--reference= : ne traiter que cette cooperative (agribusinesses.reference)}
                            {--valeur= : ne traiter que les comptes portant CETTE valeur (ex. 0796000001)}
                            {--seulement-doublons : ne traiter que les comptes dont la valeur actuelle est partagee par plusieurs utilisateurs}
                            {--instantane= : fichier CSV ou ecrire la valeur AVANT modification}
                            {--limite=0 : ne corriger que les N premiers comptes (0 = tous)}
                            {--appliquer : ECRIRE REELLEMENT (sans ce drapeau, simulation)}';

    protected $description = "Remet username_panelys sur sa valeur attendue : 225+telephone (cooperative, delegue) ou AUCUNE valeur (adg, magasinier)";

    /**
     * Les écritures partent par lots de cette taille : une requête par compte
     * sur 2 700 coopératives serait 2 700 allers-retours, et un `whereIn` de
     * 2 700 identifiants dépasse les limites de paramètres de SQL Server.
     */
    private const TAILLE_LOT = 500;

    /**
     * Les graphies de `users.type` acceptées pour chaque profil.
     *
     * Le type est comparé sur plusieurs graphies parce que la base en contient
     * plusieurs : NotifyPOSRechargePhoneNumber interroge 'cooperative' en
     * minuscules, le code de création écrit 'COOPERATIVE'. Selon la collation,
     * MySQL confond les deux et SQL Server aussi, mais on ne parie pas sur la
     * collation d'une colonne pour décider qui on modifie.
     */
    private const TYPES = [
        'cooperative' => ['COOPERATIVE', 'cooperative', 'Cooperative'],
        'delegue' => ['DELEGUE', 'delegue', 'Delegue'],
        'adg' => ['ADG', 'adg', 'Adg'],
        'magasinier' => ['MAGASINIER', 'magasinier', 'Magasinier'],
    ];

    /**
     * La règle de calcul de chaque profil.
     *
     *   telephone_cooperative : « 225 » + agribusinesses.phone
     *   telephone_utilisateur : « 225 » + users.phone
     *   aucune                : la colonne doit être VIDE
     *
     * Le troisième cas n'est pas une absence de règle, c'est une règle à part
     * entière : un ADG et un magasinier n'ont AUCUN compte de monnaie
     * électronique rattaché au système. Ils n'émettent donc jamais de transfert
     * PUSH, et toute valeur dans cette colonne est forcément celle de quelqu'un
     * d'autre — un identifiant hérité d'un chemin de création qui n'aurait pas
     * dû l'écrire.
     */
    private const REGLES = [
        'cooperative' => 'telephone_cooperative',
        'delegue' => 'telephone_utilisateur',
        'adg' => 'aucune',
        'magasinier' => 'aucune',
    ];

    public function handle()
    {
        $profil = strtolower(trim((string) $this->option('profil')));

        if (! isset(self::TYPES[$profil])) {
            $this->error("Profil inconnu : « {$profil} ».");
            $this->line('Valeurs acceptees : ' . implode(', ', array_keys(self::TYPES)) . '.');
            $this->line("Chaque profil a sa propre regle de calcul : se tromper ici, c'est ecrire le numero d'une structure sur un compte personnel, ou l'inverse.");

            return Command::FAILURE;
        }

        $comptes = $this->comptes($profil);

        if ($comptes->isEmpty()) {
            $this->warn('Aucun compte ' . strtoupper($profil) . ' ne correspond aux criteres.');

            return Command::SUCCESS;
        }

        // Le repérage des doublons se fait sur la base ENTIÈRE, tous profils
        // confondus, même quand --reference ou --valeur restreint le traitement :
        // savoir qu'une valeur est partagée suppose de regarder tous ceux qui la
        // portent, y compris les comptes qu'on ne corrigera pas.
        $partages = $this->valeursPartagees();

        $aCorriger = [];
        $conformes = 0;
        $ignores = [];
        $horsPerimetre = [];
        $horsDoublons = 0;

        foreach ($comptes as $compte) {
            // Profil cooperative : un compte dont la coopérative est introuvable
            // n'a pas de valeur de référence. Avant, la jointure interne le
            // faisait disparaître du rapport sans un mot — or c'est précisément
            // le genre de compte susceptible de porter un identifiant douteux.
            if ($profil === 'cooperative' && $compte->reference_cooperative === null) {
                $horsPerimetre[] = $compte;

                continue;
            }

            $actuel = trim((string) $compte->username_panelys);

            // Profils SANS compte de monnaie electronique : la valeur attendue
            // est l'absence de valeur. Aucun telephone n'entre dans le calcul,
            // donc aucun compte ne peut etre « ignore faute de numero » — ce qui
            // rend ce chemin plus simple ET plus sur que les deux autres.
            if (self::REGLES[$profil] === 'aucune') {
                if ($actuel === '') {
                    $conformes++;

                    continue;
                }

                if ($this->option('seulement-doublons') && ! isset($partages[$this->numeroNational($actuel)])) {
                    $horsDoublons++;

                    continue;
                }

                $compte->valeur_attendue = null;
                $compte->comptes_partageant = $partages[$this->numeroNational($actuel)] ?? 1;
                $aCorriger[] = $compte;

                continue;
            }

            $attendu = $this->valeurAttendue($profil, $compte);

            if ($attendu === null) {
                // Sans téléphone exploitable, on n'a aucune valeur de référence.
                // Inventer ici reviendrait à fabriquer un identifiant PUSH qui
                // n'existe pas chez Panelys.
                $ignores[] = $compte;

                continue;
            }

            if ($actuel === $attendu) {
                $conformes++;

                continue;
            }

            if ($this->option('seulement-doublons') && ! isset($partages[$this->numeroNational($actuel)])) {
                $horsDoublons++;

                continue;
            }

            $compte->valeur_attendue = $attendu;
            $compte->comptes_partageant = $partages[$this->numeroNational($actuel)] ?? 1;
            $aCorriger[] = $compte;
        }

        // Avant la limite : --limite=N doit compter N corrections réellement
        // écrites, pas N candidats dont une partie serait ensuite écartée.
        [$aCorriger, $collisions] = $this->ecarterLesCollisions($profil, $aCorriger);

        $limite = (int) $this->option('limite');

        if ($limite > 0 && count($aCorriger) > $limite) {
            $this->warn('--limite=' . $limite . ' : ' . (count($aCorriger) - $limite)
                . ' comptes a corriger sont laisses de cote a ce passage.');
            $aCorriger = array_slice($aCorriger, 0, $limite);
        }

        // Après la limite : un superviseur ne suit que l'administrateur qui
        // sera RÉELLEMENT corrigé à ce passage.
        $superviseurs = $profil === 'cooperative' ? $this->superviseursAAligner($aCorriger) : [];
        $aCorriger = array_merge($aCorriger, $superviseurs);

        $this->afficherRapport($profil, $comptes->count(), $conformes, $aCorriger, $ignores, $horsPerimetre, $horsDoublons, $partages, $collisions, count($superviseurs));

        if (empty($aCorriger)) {
            $this->info('Rien a corriger.');

            return Command::SUCCESS;
        }

        if (! $this->option('appliquer')) {
            $this->line('');
            $this->warn('SIMULATION — rien n a ete modifie. Ajouter --appliquer pour ecrire.');

            return Command::SUCCESS;
        }

        // L'instantané précède TOUTE écriture : c'est lui qui rend l'opération
        // annulable sans restauration de base.
        if ($chemin = $this->option('instantane')) {
            if (! $this->ecrireInstantane($chemin, $profil, $aCorriger)) {
                // On s'arrête AVANT d'écrire. Demander --instantane et ne pas
                // l'obtenir, c'est avoir demandé un filet : corriger quand même
                // reviendrait à réécrire des numéros PUSH sans aucun moyen de
                // revenir en arrière, en ayant annoncé le contraire.
                $this->error("Instantane impossible a ecrire : " . $chemin);
                $this->line('Aucun compte n a ete modifie. Verifiez que le dossier existe et est accessible en ecriture.');

                return Command::FAILURE;
            }

            $this->info('Instantane des valeurs avant modification : ' . $chemin);
        } else {
            $this->warn('Aucun --instantane : cette execution ne sera pas annulable ligne a ligne.');
        }

        // La confirmation ne vaut que devant un humain : sous cron, confirm()
        // renvoie sa valeur par defaut — false — et la commande s'annulerait a
        // chaque passage, silencieusement.
        if ($this->input->isInteractive()) {
            $action = self::REGLES[$profil] === 'aucune'
                ? 'Vider le username_panelys de '
                : 'Reecrire le numero PUSH de ';

            if (! $this->confirm($action . count($aCorriger) . ' comptes ' . strtoupper($profil) . ' ?', false)) {
                $this->warn('Annule.');

                return Command::SUCCESS;
            }
        }

        $this->ecrire($aCorriger);

        Log::info('users:regulariser-username-panelys', [
            'profil' => $profil,
            'reference' => $this->option('reference'),
            'valeur' => $this->option('valeur'),
            'seulement_doublons' => (bool) $this->option('seulement-doublons'),
            'comptes_examines' => $comptes->count(),
            'comptes_corriges' => count($aCorriger),
            'comptes_ignores' => count($ignores),
            'comptes_hors_perimetre' => count($horsPerimetre),
            'comptes_en_collision' => count($collisions),
            'superviseurs_alignes' => count($superviseurs),
            // De quoi reconstituer l'opération sans l'instantané : on borne la
            // trace, un log de 2 700 lignes n'est plus une trace.
            'corrections' => array_slice(array_map(function ($c) {
                return [
                    'user_id' => $c->id,
                    'reference_cooperative' => $c->reference_cooperative,
                    'avant' => $c->username_panelys,
                    'apres' => $c->valeur_attendue,
                ];
            }, $aCorriger), 0, 100),
        ]);

        $this->line('');
        $this->info('Comptes corriges : ' . count($aCorriger));

        return Command::SUCCESS;
    }

    /**
     * Les comptes du profil demandé, avec ce qu'il faut pour calculer et pour
     * afficher.
     *
     * La jointure sur les coopératives est un LEFT JOIN, pas un INNER JOIN :
     * c'est ce qui permet de COMPTER les comptes dont la coopérative est
     * introuvable au lieu de les faire disparaître du rapport. Pour le profil
     * délégué, la coopérative n'est de toute façon qu'une information
     * d'affichage — elle n'entre pas dans le calcul.
     */
    private function comptes(string $profil)
    {
        $requete = DB::table('users')
            ->leftJoin('agribusinesses', 'agribusinesses.id', '=', 'users.agribusiness_id')
            ->whereIn('users.type', self::TYPES[$profil])
            ->select([
                'users.id',
                'users.agribusiness_id',
                'users.username_panelys',
                'users.phone',
                'users.lastname',
                'users.firstname',
                'users.is_active',
                'agribusinesses.reference as reference_cooperative',
                'agribusinesses.sigle',
                'agribusinesses.phone as telephone_cooperative',
            ])
            ->orderBy('users.id');

        if ($reference = $this->option('reference')) {
            $requete->where('agribusinesses.reference', '=', trim($reference));
        }

        // --valeur accepte les deux formes du même numéro : celle du mail
        // (0796000001) et la forme préfixée stockée en base (2250796000001).
        if ($valeur = $this->option('valeur')) {
            $chiffres = preg_replace('/\D+/', '', (string) $valeur);
            $formes = array_values(array_unique(array_filter([
                $chiffres,
                '225' . $chiffres,
                (strlen($chiffres) === 13 && strpos($chiffres, '225') === 0) ? substr($chiffres, 3) : null,
            ])));

            $requete->whereIn('users.username_panelys', $formes);
        }

        return $requete->get();
    }

    /**
     * Les valeurs de username_panelys portées par PLUSIEURS comptes, et par
     * combien.
     *
     * Le regroupement est fait en base — ramener 19 000 lignes pour les compter
     * en PHP serait inutilement coûteux — mais sans fonction propre à un
     * moteur : la plateforme tourne sur SQL Server en QA et en production, sur
     * MySQL en local.
     *
     * @return array<string,int> valeur => nombre de comptes la portant
     */
    private function valeursPartagees(): array
    {
        // Pas de HAVING COUNT(*) > 1 en base : « 0796000001 » et
        // « 2250796000001 » forment deux groupes d'UN compte chacun, alors que
        // c'est le MÊME compte PUSH. Le regroupement final se fait donc en PHP,
        // sur le numéro national — une ligne par valeur distincte, pas par
        // compte, ce qui reste léger.
        $lignes = DB::table('users')
            ->select('username_panelys', DB::raw('COUNT(*) as comptes'))
            ->whereNotNull('username_panelys')
            ->where('username_panelys', '<>', '')
            ->groupBy('username_panelys')
            ->get();

        $compteurs = [];

        foreach ($lignes as $ligne) {
            $cle = $this->numeroNational($ligne->username_panelys);

            if ($cle === '') {
                continue;
            }

            // On ADDITIONNE : deux écritures du même numéro (avec et sans 225,
            // ou avec un espace en trop) s'ajoutent au lieu de s'écraser.
            $compteurs[$cle] = ($compteurs[$cle] ?? 0) + (int) $ligne->comptes;
        }

        return array_filter($compteurs, function ($comptes) {
            return $comptes > 1;
        });
    }

    /**
     * Le numéro national derrière un identifiant PUSH, quelle que soit son
     * écriture : chiffres seuls, « 225 » retiré s'il précède 10 chiffres.
     *
     * C'est la clé de comparaison des doublons et des collisions. Elle ne sert
     * JAMAIS de valeur à écrire : ce qui part en base reste formePrefixee().
     */
    private function numeroNational(?string $valeur): string
    {
        $chiffres = preg_replace('/\D+/', '', (string) $valeur);

        if (strlen($chiffres) === 13 && strpos($chiffres, '225') === 0) {
            return substr($chiffres, 3);
        }

        return $chiffres;
    }

    /**
     * Retire les corrections qui écriraient une valeur DÉJÀ portée par le
     * compte de quelqu'un d'autre.
     *
     * Sans ce contrôle, la régularisation remplaçait un doublon par un autre :
     * un délégué qui a le même téléphone que sa coopérative porte légitimement
     * « 225 » + ce numéro, et l'administrateur corrigé venait le rejoindre. Les
     * deux comptes enverraient alors le même senderNumber.
     *
     * Ne sont PAS des collisions :
     *   - le compte lui-même ;
     *   - un compte corrigé au même passage vers une AUTRE valeur (il libère
     *     celle-ci) ;
     *   - profil cooperative : un administrateur ou un superviseur de la MÊME
     *     coopérative — ils opèrent tous sur le compte de la structure.
     *
     * @return array{0: array, 1: array} [corrections retenues, collisions]
     */
    private function ecarterLesCollisions(string $profil, array $aCorriger): array
    {
        $attendues = [];

        foreach ($aCorriger as $c) {
            if ($c->valeur_attendue !== null) {
                $attendues[$this->numeroNational($c->valeur_attendue)] = true;
            }
        }

        if (empty($attendues)) {
            return [$aCorriger, []];
        }

        // Qui porte déjà chacune de ces valeurs, sous l'une ou l'autre écriture.
        // Lots de 500 valeurs, soit 1 000 paramètres : sous la limite de 2 100
        // de SQL Server.
        $porteurs = [];

        foreach (array_chunk(array_keys($attendues), self::TAILLE_LOT) as $lot) {
            $formes = [];

            foreach ($lot as $national) {
                $formes[] = (string) $national;
                $formes[] = '225' . $national;
            }

            $lignes = DB::table('users')
                ->whereIn('username_panelys', $formes)
                ->select(['id', 'type', 'agribusiness_id', 'username_panelys'])
                ->get();

            foreach ($lignes as $ligne) {
                $porteurs[$this->numeroNational($ligne->username_panelys)][] = $ligne;
            }
        }

        // Les comptes corrigés à ce passage, et la valeur vers laquelle ils vont.
        $destinations = [];

        foreach ($aCorriger as $c) {
            $destinations[$c->id] = $this->numeroNational($c->valeur_attendue);
        }

        $retenues = [];
        $collisions = [];

        foreach ($aCorriger as $c) {
            if ($c->valeur_attendue === null) {
                $retenues[] = $c;

                continue;
            }

            $cible = $this->numeroNational($c->valeur_attendue);
            $conflit = null;

            foreach ($porteurs[$cible] ?? [] as $porteur) {
                if ((string) $porteur->id === (string) $c->id) {
                    continue;
                }

                if (isset($destinations[$porteur->id]) && $destinations[$porteur->id] !== $cible) {
                    continue;
                }

                if ($profil === 'cooperative'
                    && (string) $porteur->agribusiness_id === (string) $c->agribusiness_id
                    && in_array(strtoupper(trim((string) $porteur->type)), ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR'], true)) {
                    continue;
                }

                $conflit = $porteur;

                break;
            }

            if ($conflit === null) {
                $retenues[] = $c;
            } else {
                $c->porteur_en_conflit = $conflit;
                $collisions[] = $c;
            }
        }

        return [$retenues, $collisions];
    }

    /**
     * Les superviseurs qui doivent suivre la correction de leur administrateur.
     *
     * CreateUser::save() recopie le numéro de l'administrateur sur le
     * superviseur qu'il crée. Corriger l'administrateur seul laissait donc le
     * superviseur sur l'ancien numéro — précisément le numéro partagé qu'on
     * cherche à faire disparaître.
     *
     * Seul un superviseur qui porte EXACTEMENT l'ancien numéro de son
     * administrateur (sous l'une ou l'autre écriture) est aligné : celui qui
     * porte autre chose n'en a pas hérité, et n'est pas touché.
     */
    private function superviseursAAligner(array $administrateurs): array
    {
        // agribusiness_id => [ancien numéro national => nouvelle valeur]
        $parCooperative = [];

        foreach ($administrateurs as $a) {
            if ($a->agribusiness_id !== null && $a->valeur_attendue !== null) {
                $parCooperative[(string) $a->agribusiness_id][$this->numeroNational($a->username_panelys)] = $a->valeur_attendue;
            }
        }

        if (empty($parCooperative)) {
            return [];
        }

        $superviseurs = [];

        foreach (array_chunk(array_keys($parCooperative), self::TAILLE_LOT) as $lot) {
            $lignes = DB::table('users')
                ->leftJoin('agribusinesses', 'agribusinesses.id', '=', 'users.agribusiness_id')
                ->whereIn('users.agribusiness_id', $lot)
                ->whereIn('users.type', ['COOPERATIVE-SUPERVISEUR', 'cooperative-superviseur', 'Cooperative-Superviseur'])
                ->select([
                    'users.id',
                    'users.agribusiness_id',
                    'users.username_panelys',
                    'users.phone',
                    'users.lastname',
                    'users.firstname',
                    'users.is_active',
                    'agribusinesses.reference as reference_cooperative',
                    'agribusinesses.sigle',
                    'agribusinesses.phone as telephone_cooperative',
                ])
                ->orderBy('users.id')
                ->get();

            foreach ($lignes as $s) {
                $ancien = $this->numeroNational($s->username_panelys);
                $nouvelle = $parCooperative[(string) $s->agribusiness_id][$ancien] ?? null;

                if ($ancien === '' || $nouvelle === null || trim((string) $s->username_panelys) === $nouvelle) {
                    continue;
                }

                $s->valeur_attendue = $nouvelle;
                $s->comptes_partageant = 'superviseur';
                $superviseurs[] = $s;
            }
        }

        return $superviseurs;
    }

    /**
     * La valeur attendue selon le profil.
     *
     * C'est le seul endroit où la règle diffère, et il tient en deux lignes :
     * la coopérative opère avec le numéro de la structure, le délégué avec le
     * sien. Tout le reste de la commande est commun.
     */
    private function valeurAttendue(string $profil, $compte): ?string
    {
        $source = $profil === 'delegue' ? $compte->phone : $compte->telephone_cooperative;

        return $this->formePrefixee($source);
    }

    /**
     * « 225 » suivi du numéro national, ou null si le numéro n'est pas
     * exploitable.
     *
     * Le téléphone stocké n'est pas normalisé en base : on y trouve des
     * espaces, des points, un « +225 » ou un « 225 » déjà en tête. On ramène
     * donc d'abord au numéro national, puis on repréfixe une seule fois.
     *
     * Le contrôle de longueur n'est pas cosmétique : un numéro ivoirien compte
     * 10 chiffres depuis 2021. Écrire un identifiant PUSH plus court, c'est
     * remplacer un mauvais numéro par un numéro inexistant — on préfère
     * signaler le compte et ne rien toucher.
     */
    private function formePrefixee(?string $telephone): ?string
    {
        $chiffres = preg_replace('/\D+/', '', (string) $telephone);

        if ($chiffres === '') {
            return null;
        }

        // « 225 » en tête n'est retiré que s'il reste un numéro national
        // complet derrière : un 10 chiffres commençant par 225 est un vrai
        // numéro, pas un numéro préfixé.
        if (strlen($chiffres) === 13 && strpos($chiffres, '225') === 0) {
            $chiffres = substr($chiffres, 3);
        }

        if (strlen($chiffres) !== 10) {
            return null;
        }

        return '225' . $chiffres;
    }

    private function afficherRapport(
        string $profil,
        int $examines,
        int $conformes,
        array $aCorriger,
        array $ignores,
        array $horsPerimetre,
        int $horsDoublons,
        array $partages,
        array $collisions,
        int $superviseursAlignes
    ): void {
        $regles = [
            'telephone_cooperative' => '225 + agribusinesses.phone (telephone de la cooperative)',
            'telephone_utilisateur' => '225 + users.phone (telephone du delegue)',
            'aucune' => 'AUCUNE valeur (pas de compte de monnaie electronique rattache)',
        ];

        $regle = $regles[self::REGLES[$profil]];

        $this->line('');
        $this->info('Profil ' . strtoupper($profil) . ' — regle : ' . $regle);
        $this->line('  Comptes examines            : ' . $examines);
        $this->line('  Deja conformes              : ' . $conformes);
        $this->line('  A CORRIGER                  : ' . count($aCorriger));

        if (self::REGLES[$profil] !== 'aucune') {
            $this->line('  Ignores (telephone inexploitable) : ' . count($ignores));
        }

        if (! empty($horsPerimetre)) {
            $this->line('  Hors perimetre (cooperative introuvable) : ' . count($horsPerimetre));
        }

        if ($horsDoublons > 0) {
            $this->line('  Ecartes par --seulement-doublons : ' . $horsDoublons);
        }

        if (! empty($collisions)) {
            $this->line('  Ecartes (valeur attendue deja portee par un autre compte) : ' . count($collisions));
        }

        if ($superviseursAlignes > 0) {
            $this->line('  Superviseurs alignes sur leur administrateur : ' . $superviseursAlignes);
        }

        $this->line('  Identifiants partages en base (tous profils) : ' . count($partages));

        if (! empty($aCorriger)) {
            $this->line('');
            $this->line('Corrections prevues (20 premieres) :');
            $this->table(
                ['user_id', 'nom', 'cooperative', 'actuel', 'partage par', 'attendu'],
                array_map(function ($c) {
                    return [
                        $c->id,
                        trim($c->lastname . ' ' . $c->firstname),
                        $c->reference_cooperative === null ? '(aucune)' : $c->reference_cooperative,
                        $c->username_panelys === null ? '(vide)' : $c->username_panelys,
                        $c->comptes_partageant,
                        $c->valeur_attendue === null ? '(aucune)' : $c->valeur_attendue,
                    ];
                }, array_slice($aCorriger, 0, 20))
            );

            if (count($aCorriger) > 20) {
                $this->line('  ... et ' . (count($aCorriger) - 20) . ' autres');
            }
        }

        if (! empty($ignores)) {
            $this->line('');
            $this->warn('Comptes au telephone inexploitable (aucune action possible) :');

            foreach (array_slice($ignores, 0, 20) as $c) {
                $source = $profil === 'delegue' ? $c->phone : $c->telephone_cooperative;
                $this->line('  . user ' . $c->id . ' / ' . ($c->reference_cooperative ?: 'sans cooperative')
                    . ' : telephone = ' . ($source === null ? '(vide)' : '"' . $source . '"'));
            }

            if (count($ignores) > 20) {
                $this->line('  . ... et ' . (count($ignores) - 20) . ' autres');
            }
        }

        if (! empty($collisions)) {
            $this->line('');
            $this->warn('Corrections mises de cote : la valeur attendue appartient deja a un autre compte (a instruire a la main) :');

            foreach (array_slice($collisions, 0, 20) as $c) {
                $this->line('  . user ' . $c->id . ' / ' . ($c->reference_cooperative ?: 'sans cooperative')
                    . ' : attendu ' . $c->valeur_attendue . ' deja porte par user ' . $c->porteur_en_conflit->id
                    . ' (' . $c->porteur_en_conflit->type . ')');
            }

            if (count($collisions) > 20) {
                $this->line('  . ... et ' . (count($collisions) - 20) . ' autres');
            }
        }

        if (! empty($horsPerimetre)) {
            $this->line('');
            $this->warn('Comptes dont la cooperative est introuvable (a instruire a la main) :');

            foreach (array_slice($horsPerimetre, 0, 10) as $c) {
                $this->line('  . user ' . $c->id . ' : username_panelys = '
                    . ($c->username_panelys === null ? '(vide)' : $c->username_panelys));
            }

            if (count($horsPerimetre) > 10) {
                $this->line('  . ... et ' . (count($horsPerimetre) - 10) . ' autres');
            }
        }
    }

    /**
     * Écrit la valeur d'avant pour chaque compte qui va être modifié.
     *
     * Le fichier contient tout ce qu'il faut pour revenir en arrière compte par
     * compte, sans dump de base ni accès aux logs applicatifs.
     *
     * Renvoie false si le fichier n'a pas pu être ouvert — dossier inexistant,
     * droits manquants, chemin sur un disque réseau coupé. L'appelant doit
     * alors renoncer à écrire : un fopen() en échec ne lève pas d'exception, il
     * renvoie false, et fputcsv(false, …) se contente d'un avertissement que
     * personne ne lit dans une sortie de cron.
     */
    private function ecrireInstantane(string $chemin, string $profil, array $aCorriger): bool
    {
        $fichier = @fopen($chemin, 'w');

        if ($fichier === false) {
            return false;
        }

        fputcsv($fichier, ['user_id', 'profil', 'reference_cooperative', 'sigle', 'nom', 'username_panelys_avant', 'username_panelys_apres']);

        foreach ($aCorriger as $c) {
            fputcsv($fichier, [
                $c->id,
                $profil,
                $c->reference_cooperative,
                $c->sigle,
                trim($c->lastname . ' ' . $c->firstname),
                $c->username_panelys,
                $c->valeur_attendue,
            ]);
        }

        fclose($fichier);

        return true;
    }

    /**
     * Les écritures sont regroupées par valeur attendue : deux comptes de la
     * MÊME coopérative attendent le même numéro, une seule requête suffit pour
     * les deux. Le tout dans une transaction — un passage interrompu au milieu
     * laisserait une moitié des comptes sur l'ancien numéro et l'autre sur le
     * nouveau, sans trace de la frontière.
     */
    private function ecrire(array $aCorriger): void
    {
        $parValeur = [];

        foreach ($aCorriger as $c) {
            // Une cle de tableau PHP ne peut pas valoir null : les comptes a
            // vider sont groupes sous la chaine vide, et c'est NULL qui part en
            // base. La distinction compte — une chaine vide se comparerait mal
            // aux `whereNull` du reste de l'application.
            $parValeur[$c->valeur_attendue === null ? '' : $c->valeur_attendue][] = $c->id;
        }

        DB::transaction(function () use ($parValeur) {
            foreach ($parValeur as $valeur => $identifiants) {
                foreach (array_chunk($identifiants, self::TAILLE_LOT) as $lot) {
                    DB::table('users')->whereIn('id', $lot)->update([
                        'username_panelys' => $valeur === '' ? null : (string) $valeur,
                        'updated_at' => now(),
                    ]);
                }
            }
        });
    }
}
