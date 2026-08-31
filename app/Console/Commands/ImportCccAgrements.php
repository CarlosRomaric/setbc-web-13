<?php

namespace App\Console\Commands;

use App\Models\CccAgrementState;
use App\Services\Ccc\CccAgrementMirrorSync;
use App\Services\Ccc\CccDemandeImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * ============================================================================
 *  REPRENDRE LES AGRÉMENTS DU CONSEIL EN DEMANDES DE CRÉATION
 * ============================================================================
 *
 *   php artisan ccc:import-agrements
 *
 * Une coopérative qui veut entrer dans SETBC remplit un formulaire public où
 * elle ressaisit ce qu'elle a DÉJÀ déposé au Conseil : nom, sigle, délégation,
 * adresse, identité du PCA et du gérant, registre de commerce, DFE, pièces
 * d'identité. Cette commande supprime cette double saisie.
 *
 * Quand un agrément passe à « approuvé » chez le Conseil, elle fabrique la même
 * demande que le formulaire aurait produite. La validation au back-office ne
 * change pas : c'est toujours un humain qui transforme une demande en
 * coopérative.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ À LANCER UNE FOIS À LA MAIN AVANT TOUTE PLANIFICATION
 * ----------------------------------------------------------------------------
 *
 *      php artisan ccc:import-agrements --bootstrap
 *
 * L'amorçage photographie les agréments existants SANS créer aucune demande.
 * Sans lui, le tout premier passage considérerait comme « nouvellement
 * approuvées » les quelque 1 500 coopératives déjà agréées cette campagne, et
 * déverserait d'un coup autant de demandes dans le back-office, autant d'emails
 * et autant d'appels chez Panelys.
 *
 * La commande REFUSE de créer quoi que ce soit tant que le miroir est vide.
 *
 * ----------------------------------------------------------------------------
 *  LA MISE EN SERVICE SE FAIT À BLANC
 * ----------------------------------------------------------------------------
 *
 *      php artisan ccc:import-agrements --dry-run
 *
 * Le mode à blanc va au bout de TOUS les contrôles — y compris la récupération
 * effective des documents — mais n'écrit rien, nulle part. Le tableau des motifs
 * d'exclusion qu'il affiche est l'outil de mise au point principal : un motif
 * qui ne diminue jamais désigne une correspondance de départements à compléter,
 * pas une fatalité.
 */
class ImportCccAgrements extends Command
{
    protected $signature = 'ccc:import-agrements
                            {--campaign= : Campagne CCC à reprendre (défaut : config ccc.campagne)}
                            {--matricule=* : Restreindre à un ou plusieurs CODE_OP}
                            {--limit= : Nombre maximum de demandes créées sur ce passage}
                            {--dry-run : Tout vérifier, n\'écrire nulle part}
                            {--bootstrap : Amorcer le miroir sans créer aucune demande}';

    protected $description = "Crée les demandes de création de coopérative pour les agréments du Conseil passés à APPROUVÉ";

    public function handle(CccAgrementMirrorSync $miroir, CccDemandeImporter $importeur): int
    {
        $campagne = $this->campagne();

        if ($campagne === null) {
            $this->error("Aucune campagne : renseignez CCC_CAMPAGNE dans le .env, ou passez --campaign=2026.");
            $this->line("Deviner la campagne reviendrait à importer le mauvais millier de coopératives.");

            return 1;
        }

        if (! $this->option('dry-run')) {
            return $this->executer($miroir, $importeur, (int) $campagne);
        }

        // ------------------------------------------------------------------
        //  MARCHE À BLANC : on calcule tout, on n'en garde rien
        // ------------------------------------------------------------------
        //
        // ⚠️ Le rafraîchissement du miroir ÉCRIT — c'est même sa raison d'être.
        // Se contenter de sauter la création des demandes ne suffit donc pas à
        // rendre ce passage inoffensif : il laisserait derrière lui des milliers
        // de lignes de miroir, et surtout des DÉCISIONS DÉFINITIVES (un doublon
        // écarté pour de bon) prises au cours d'une exécution censée ne rien
        // changer.
        //
        // On enferme donc le passage entier dans une transaction que l'on annule
        // systématiquement. La commande observe, mesure, rapporte — et la base
        // retrouve exactement l'état qu'elle avait avant.
        //
        // Le try/finally n'est pas une précaution de style : cette méthode sort
        // par plusieurs « return », et chacun doit annuler la transaction.
        DB::beginTransaction();

        try {
            return $this->executer($miroir, $importeur, (int) $campagne);
        } finally {
            DB::rollBack();
        }
    }

    /**
     * Le passage proprement dit.
     *
     * Extrait de handle() pour que la marche à blanc puisse l'enrober d'une
     * transaction annulée, quel que soit le chemin de sortie.
     */
    private function executer(CccAgrementMirrorSync $miroir, CccDemandeImporter $importeur, int $campagne): int
    {
        $simulation = (bool) $this->option('dry-run');
        $amorcage = (bool) $this->option('bootstrap');

        $this->info("Campagne {$campagne}".($simulation ? ' — À BLANC, rien ne sera écrit' : ''));

        // ---------------- 1. Rafraîchir le miroir ----------------
        try {
            $compte = $miroir->rafraichir($campagne, $amorcage);
        } catch (\Throwable $e) {
            $this->error("Référentiel du Conseil injoignable : {$e->getMessage()}");
            Log::error('ccc:import-agrements | rafraîchissement du miroir en échec', [
                'campagne' => $campagne,
                'erreur' => $e->getMessage(),
            ]);

            return 1;
        }

        $this->line("Agréments lus : {$compte['lues']} | nouveaux : {$compte['nouvelles']} | passés à approuvé : {$compte['transitions']}");

        if ($amorcage) {
            $this->info($simulation
                ? "Amorçage à blanc : {$compte['nouvelles']} lignes seraient enregistrées, aucune demande créée."
                : "Amorçage terminé : {$compte['nouvelles']} lignes enregistrées, aucune demande créée.");
            $this->line("La planification peut maintenant être activée.");

            return 0;
        }

        // ---------------- 2. Les garde-fous ----------------
        if ($compte['lues'] === 0) {
            $this->warn("Aucun agrément lu — référentiel non branché, ou campagne sans données.");

            return 0;
        }

        // Un miroir vide alors qu'on vient de lire des agréments signifie que
        // l'amorçage n'a jamais eu lieu. Créer maintenant, c'est déverser tout
        // l'historique d'un coup.
        if (CccAgrementState::where('cam_code', $campagne)->count() === 0) {
            $this->error("Miroir vide : lancez d'abord « ccc:import-agrements --bootstrap ».");

            return 1;
        }

        $candidats = $compte['candidats'];
        $seuil = (int) config('ccc.import.seuil_alerte');

        if ($candidats > $seuil) {
            // Ce volume ne veut jamais dire « 300 coopératives agréées dans
            // l'heure ». Il veut dire que quelque chose est cassé.
            $message = "Coupe-circuit : {$candidats} candidats (seuil {$seuil}). Rien n'a été créé.";

            $this->error($message);
            Log::critical('ccc:import-agrements | coupe-circuit déclenché', [
                'campagne' => $campagne,
                'candidats' => $candidats,
                'seuil' => $seuil,
            ]);
            $this->alerter($message);

            return 1;
        }

        // ---------------- 3. Créer les demandes ----------------
        $limite = (int) ($this->option('limit') ?: config('ccc.import.limite_par_passage'));

        $resultat = $importeur->importer(
            $campagne,
            $limite,
            $simulation,
            (array) $this->option('matricule')
        );

        $this->rapporter($resultat, $candidats, $limite, $simulation);

        Log::info('ccc:import-agrements | passage terminé', [
            'campagne' => $campagne,
            'candidats' => $candidats,
            'creees' => count($resultat['creees']),
            'motifs' => $resultat['motifs'],
            'echecs' => count($resultat['echecs']),
            'simulation' => $simulation,
        ]);

        return 0;
    }

    /** La campagne demandée, ou celle de la configuration. */
    private function campagne(): ?int
    {
        $option = $this->option('campaign');

        if (!empty($option)) {
            return (int) $option;
        }

        $configuree = config('ccc.campagne');

        return $configuree === null ? null : (int) $configuree;
    }

    /**
     * @param array{creees:array<int,string>, motifs:array<string,int>, echecs:array<string,string>} $resultat
     */
    private function rapporter(array $resultat, int $candidats, int $limite, bool $simulation): void
    {
        $creees = count($resultat['creees']);
        $verbe = $simulation ? 'seraient créées' : 'créées';

        $this->info("Demandes {$verbe} : {$creees} / {$candidats} candidats (limite {$limite})");

        if ($resultat['creees'] !== []) {
            $this->line('  '.implode(', ', $resultat['creees']));
        }

        if ($resultat['motifs'] !== []) {
            arsort($resultat['motifs']);

            $this->line('');
            $this->line('Coopératives non reprises, par motif :');
            $this->table(['Motif', 'Nombre'], array_map(
                function ($motif, $nombre) {
                    return [$motif, $nombre];
                },
                array_keys($resultat['motifs']),
                $resultat['motifs']
            ));
            $this->line("Un motif qui ne diminue jamais désigne un travail de correspondance à faire, pas une fatalité.");
        }

        if ($resultat['echecs'] !== []) {
            $this->line('');
            $this->error('Échecs :');

            foreach ($resultat['echecs'] as $codeOp => $erreur) {
                $this->error("  {$codeOp} : {$erreur}");
            }
        }
    }

    /**
     * Prévient un humain.
     *
     * Dans son propre try/catch : un serveur de mail indisponible ne doit jamais
     * masquer le problème qu'on essayait justement de signaler.
     */
    private function alerter(string $message): void
    {
        try {
            $destinataires = config('emails.alert-emails');

            if (empty($destinataires)) {
                return;
            }

            Mail::raw($message, function ($mail) use ($destinataires) {
                $mail->to($destinataires)->subject('SETBC — Reprise des agréments CCC interrompue');
            });
        } catch (\Throwable $e) {
            Log::error('ccc:import-agrements | alerte non envoyée', ['erreur' => $e->getMessage()]);
        }
    }
}
