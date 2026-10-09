<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * ============================================================================
 *  REMETTRE CHAQUE ADMIN DE COOPÉRATIVE SUR SON PROPRE NUMÉRO PUSH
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
 * distinctes — dont 82 administrateurs de 82 coopératives différentes. Ce
 * numéro est celui du PCA d'une coopérative de TEST (« Alyssa Bridges »)
 * présente en production. Et le cas n'est pas isolé : 277 identifiants Panelys
 * sont partagés par plusieurs comptes.
 *
 * L'origine n'est pas dans les données SETBC : aucune des fiches d'inscription
 * concernées ne porte ce numéro. Elle est dans la requête reçue — le chemin
 * API `POST /api/v1/create-coop` (AgribusinessController::createAgribusiness)
 * écrit `$request->get('username')` tel quel, SANS la garde d'unicité que
 * UserController applique pour les délégués. L'action Nova ValidateCooperative
 * fait de même.
 *
 * ----------------------------------------------------------------------------
 *  CE QUE CETTE COMMANDE FAIT, ET CE QU'ELLE NE FAIT PAS
 * ----------------------------------------------------------------------------
 *
 * Elle ne traite QUE les comptes de type COOPERATIVE, pour lesquels la valeur
 * attendue est connue sans ambiguïté : « 225 » suivi du téléphone de la
 * coopérative (`agribusinesses.phone`), qui est la forme préfixée employée
 * côté Panelys. Les autres profils (ADG, DELEGUE, MAGASINIER,
 * COOPERATIVE-SUPERVISEUR) ont leurs propres règles et viendront ensuite —
 * notamment les superviseurs, qui héritent LÉGITIMEMENT du numéro de leur
 * administrateur dans CreateUser::save() : les corriger ici serait une erreur.
 *
 * Elle ne ferme pas non plus le mécanisme : la garde d'unicité sur create-coop
 * et ValidateCooperative fait l'objet d'un correctif séparé. Sans cette garde,
 * de nouvelles coopératives validées par la passerelle Panelys continueront
 * d'arriver avec un identifiant partagé — cette commande est donc faite pour
 * être REJOUÉE.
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
class RegulariserUsernamePanelysCooperative extends Command
{
    protected $signature = 'users:regulariser-username-panelys-cooperative
                            {--reference= : ne traiter que cette cooperative (agribusinesses.reference)}
                            {--seulement-doublons : ne traiter que les comptes dont la valeur actuelle est partagee par plusieurs utilisateurs}
                            {--instantane= : fichier CSV ou ecrire la valeur AVANT modification}
                            {--limite=0 : ne corriger que les N premiers comptes (0 = tous)}
                            {--appliquer : ECRIRE REELLEMENT (sans ce drapeau, simulation)}';

    protected $description = "Remet username_panelys des comptes COOPERATIVE sur 225 + telephone de leur cooperative";

    /**
     * Les écritures partent par lots de cette taille : une requête par compte
     * sur 2 700 coopératives serait 2 700 allers-retours, et un `whereIn` de
     * 2 700 identifiants dépasse les limites de paramètres de SQL Server.
     */
    private const TAILLE_LOT = 500;

    public function handle()
    {
        $comptes = $this->comptesCooperative();

        if ($comptes->isEmpty()) {
            $this->warn('Aucun compte COOPERATIVE trouve' . ($this->option('reference') ? ' pour cette reference.' : '.'));

            return Command::SUCCESS;
        }

        // Le repérage des doublons se fait sur la base ENTIÈRE, même quand
        // --reference restreint le traitement : savoir qu'une valeur est
        // partagée suppose de regarder tous ceux qui la portent, y compris les
        // comptes qu'on ne corrigera pas.
        $partages = $this->valeursPartagees();

        $aCorriger = [];
        $conformes = 0;
        $ignores = [];
        $horsDoublons = 0;

        foreach ($comptes as $compte) {
            $attendu = $this->valeurAttendue($compte->telephone_cooperative);

            if ($attendu === null) {
                // Sans téléphone de coopérative exploitable, on n'a aucune
                // valeur de référence. Inventer ici (en retombant sur le
                // téléphone du compte, par exemple) reviendrait à fabriquer un
                // identifiant PUSH qui n'existe pas chez Panelys.
                $ignores[] = $compte;

                continue;
            }

            $actuel = trim((string) $compte->username_panelys);

            if ($actuel === $attendu) {
                $conformes++;

                continue;
            }

            if ($this->option('seulement-doublons') && ! isset($partages[$actuel])) {
                $horsDoublons++;

                continue;
            }

            $compte->valeur_attendue = $attendu;
            $compte->comptes_partageant = $partages[$actuel] ?? 1;
            $aCorriger[] = $compte;
        }

        $limite = (int) $this->option('limite');

        if ($limite > 0 && count($aCorriger) > $limite) {
            $this->warn('--limite=' . $limite . ' : ' . (count($aCorriger) - $limite)
                . ' comptes a corriger sont laisses de cote a ce passage.');
            $aCorriger = array_slice($aCorriger, 0, $limite);
        }

        $this->afficherRapport($comptes->count(), $conformes, $aCorriger, $ignores, $horsDoublons, $partages);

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
            if (! $this->ecrireInstantane($chemin, $aCorriger)) {
                // On s'arrête AVANT d'écrire. Demander --instantane et ne pas
                // l'obtenir, c'est avoir demandé un filet : corriger quand même
                // reviendrait à réécrire 82 numéros PUSH sans aucun moyen de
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
            if (! $this->confirm('Reecrire le numero PUSH de ' . count($aCorriger) . ' comptes COOPERATIVE ?', false)) {
                $this->warn('Annule.');

                return Command::SUCCESS;
            }
        }

        $this->ecrire($aCorriger);

        Log::info('users:regulariser-username-panelys-cooperative', [
            'reference' => $this->option('reference'),
            'seulement_doublons' => (bool) $this->option('seulement-doublons'),
            'comptes_examines' => $comptes->count(),
            'comptes_corriges' => count($aCorriger),
            'comptes_ignores' => count($ignores),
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
     * Les comptes administrateurs de coopérative, avec le téléphone de leur
     * coopérative.
     *
     * Le type est comparé sur plusieurs graphies parce que la base en contient
     * plusieurs : NotifyPOSRechargePhoneNumber interroge 'cooperative' en
     * minuscules, le code de création écrit 'COOPERATIVE'. Selon la collation,
     * MySQL confond les deux et SQL Server aussi, mais on ne parie pas sur la
     * collation d'une colonne pour décider qui on modifie.
     *
     * COOPERATIVE-SUPERVISEUR est volontairement EXCLU : ces comptes héritent
     * du numéro de leur administrateur, c'est le comportement attendu.
     */
    private function comptesCooperative()
    {
        $requete = DB::table('users')
            ->join('agribusinesses', 'agribusinesses.id', '=', 'users.agribusiness_id')
            ->whereIn('users.type', ['COOPERATIVE', 'cooperative', 'Cooperative'])
            ->select([
                'users.id',
                'users.username_panelys',
                'users.phone',
                'users.lastname',
                'users.firstname',
                'users.is_active',
                'agribusinesses.id as agribusiness_id',
                'agribusinesses.reference as reference_cooperative',
                'agribusinesses.sigle',
                'agribusinesses.phone as telephone_cooperative',
            ])
            ->orderBy('users.id');

        if ($reference = $this->option('reference')) {
            $requete->where('agribusinesses.reference', '=', trim($reference));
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
        $lignes = DB::table('users')
            ->select('username_panelys', DB::raw('COUNT(*) as comptes'))
            ->whereNotNull('username_panelys')
            ->where('username_panelys', '<>', '')
            ->groupBy('username_panelys')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        $partages = [];

        foreach ($lignes as $ligne) {
            $partages[trim((string) $ligne->username_panelys)] = (int) $ligne->comptes;
        }

        return $partages;
    }

    /**
     * La valeur attendue : « 225 » suivi du téléphone national de la
     * coopérative, ou null si ce téléphone n'est pas exploitable.
     *
     * Le téléphone stocké n'est pas normalisé en base : on y trouve des
     * espaces, des points, un « +225 » ou un « 225 » déjà en tête. On ramène
     * donc d'abord au numéro national, puis on repréfixe une seule fois.
     *
     * Le contrôle de longueur n'est pas cosmétique : un numéro ivoirien compte
     * 10 chiffres depuis 2021. Écrire un identifiant PUSH plus court, c'est
     * remplacer un mauvais numéro par un numéro inexistant — on préfère
     * signaler la coopérative et ne rien toucher.
     */
    private function valeurAttendue(?string $telephoneCooperative): ?string
    {
        $chiffres = preg_replace('/\D+/', '', (string) $telephoneCooperative);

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
        int $examines,
        int $conformes,
        array $aCorriger,
        array $ignores,
        int $horsDoublons,
        array $partages
    ): void {
        $this->line('');
        $this->info('Comptes COOPERATIVE examines : ' . $examines);
        $this->line('  Deja conformes              : ' . $conformes);
        $this->line('  A CORRIGER                  : ' . count($aCorriger));
        $this->line('  Ignores (telephone coop inexploitable) : ' . count($ignores));

        if ($horsDoublons > 0) {
            $this->line('  Ecartes par --seulement-doublons : ' . $horsDoublons);
        }

        $this->line('  Identifiants partages en base (tous profils) : ' . count($partages));

        if (! empty($aCorriger)) {
            $this->line('');
            $this->line('Corrections prevues (20 premieres) :');
            $this->table(
                ['user_id', 'cooperative', 'actuel', 'comptes partageant', 'attendu'],
                array_map(function ($c) {
                    return [
                        $c->id,
                        $c->reference_cooperative . ' (' . $c->sigle . ')',
                        $c->username_panelys === null ? '(vide)' : $c->username_panelys,
                        $c->comptes_partageant,
                        $c->valeur_attendue,
                    ];
                }, array_slice($aCorriger, 0, 20))
            );

            if (count($aCorriger) > 20) {
                $this->line('  ... et ' . (count($aCorriger) - 20) . ' autres');
            }
        }

        if (! empty($ignores)) {
            $this->line('');
            $this->warn('Cooperatives au telephone inexploitable (aucune action possible) :');

            foreach (array_slice($ignores, 0, 20) as $c) {
                $this->line('  . user ' . $c->id . ' / ' . $c->reference_cooperative
                    . ' : telephone coop = ' . ($c->telephone_cooperative === null ? '(vide)' : '"' . $c->telephone_cooperative . '"'));
            }

            if (count($ignores) > 20) {
                $this->line('  . ... et ' . (count($ignores) - 20) . ' autres');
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
    private function ecrireInstantane(string $chemin, array $aCorriger): bool
    {
        $fichier = @fopen($chemin, 'w');

        if ($fichier === false) {
            return false;
        }

        fputcsv($fichier, ['user_id', 'reference_cooperative', 'sigle', 'nom', 'username_panelys_avant', 'username_panelys_apres']);

        foreach ($aCorriger as $c) {
            fputcsv($fichier, [
                $c->id,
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
     * laisserait une moitié des coopératives sur l'ancien numéro et l'autre sur
     * le nouveau, sans trace de la frontière.
     */
    private function ecrire(array $aCorriger): void
    {
        $parValeur = [];

        foreach ($aCorriger as $c) {
            $parValeur[$c->valeur_attendue][] = $c->id;
        }

        DB::transaction(function () use ($parValeur) {
            foreach ($parValeur as $valeur => $identifiants) {
                foreach (array_chunk($identifiants, self::TAILLE_LOT) as $lot) {
                    DB::table('users')->whereIn('id', $lot)->update([
                        'username_panelys' => (string) $valeur,
                        'updated_at' => now(),
                    ]);
                }
            }
        });
    }
}
