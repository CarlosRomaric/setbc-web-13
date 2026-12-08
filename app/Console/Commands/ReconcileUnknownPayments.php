<?php

namespace App\Console\Commands;

use App\Jobs\SendSmsJob;
use App\Models\FarmerPayout;
use App\Models\PaiementFailed;
use App\Services\PanelysPushClient;
use App\Services\Push\ConfirmationPaiementProducteur;
use App\Services\Push\DepositOutcome;
use App\Services\Push\DepositOutcomeResolver;
use Carbon\Carbon;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * ============================================================================
 *  RÉCONCILIATION DES PAIEMENTS AU SORT INCONNU
 * ============================================================================
 *
 * Deux populations, un seul principe : on ne tranche que sur la parole de Push.
 *
 *  1. paiement_failed « en vérification » (pending_verification) : le dépôt Push
 *     n'a pas eu de réponse exploitable. Relu par notre référence :
 *       SUCCESS   → achat PAYÉ, ligne soldée, reçu SMS au producteur
 *       FAILED    → ligne libérée : le délégué peut relancer
 *       inconnu   → on repassera
 *       introuvable chez Push depuis plus de 10 min → rien n'a été versé, libérée
 *
 *  2. farmer_payouts restés SENT (dépôt + Mobile Money sans réponse) : le dépôt
 *     est relu de la même manière. S'il est passé, la jambe Mobile Money est
 *     retrouvée chez Push par « {référence}_MM » (GET /api/transactions/{ref}),
 *     sa référence de versement est enregistrée et l'opération rejoint la machine
 *     d'états suivie par farmer-payouts:check-status. Si la jambe n'existe pas,
 *     le versement n'a jamais été initié : PAYOUT_FAILED relançable.
 *
 * Backoff identique à CheckPendingFarmerPayouts : toutes les 2 min pendant 1 h,
 * puis toutes les 30 min pendant 48 h, puis alerte e-mail et vérification
 * manuelle. Avec --dry-run, on relit chez Push sans rien écrire : c'est l'outil
 * pour mesurer le stock avant une mise en production.
 */
class ReconcileUnknownPayments extends Command
{
    protected $signature = 'push:reconcile-unknown-payments {--dry-run : Relit chez Push et affiche ce qui changerait, sans rien ecrire}';

    protected $description = 'Relit chez Push les paiements producteurs au sort inconnu (depots sans reponse, operations Mobile Money restees SENT) et les confirme ou les libere';

    const FAST_WINDOW_MINUTES = 60;
    const SLOW_WINDOW_MINUTES = 60 + (48 * 60);
    const FAST_INTERVAL_MINUTES = 2;
    const SLOW_INTERVAL_MINUTES = 30;

    /** Passé ce délai, « introuvable chez Push » signifie « jamais versé ». */
    const NOT_FOUND_GRACE_MINUTES = 10;

    /** Un envoi plus jeune peut être encore en vol (HTTP non revenu) : on attend. */
    const SENT_MIN_AGE_MINUTES = 2;

    /** @var DepositOutcomeResolver */
    private $resolver;

    /** @var PanelysPushClient */
    private $client;

    /** @var ConfirmationPaiementProducteur */
    private $confirmation;

    /** @var bool */
    private $dryRun = false;

    /** @var array<string, int> */
    private $stats = [];

    public function handle(DepositOutcomeResolver $resolver, PanelysPushClient $client, ConfirmationPaiementProducteur $confirmation)
    {
        $this->resolver = $resolver;
        $this->client = $client;
        $this->confirmation = $confirmation;
        $this->dryRun = (bool) $this->option('dry-run');
        $this->stats = [
            'paiements_relus' => 0,
            'paiements_confirmes' => 0,
            'paiements_liberes' => 0,
            'paiements_alertes' => 0,
            'versements_relus' => 0,
            'versements_depot_confirme' => 0,
            'versements_depot_echoue' => 0,
            'versements_stale' => 0,
        ];

        if ($this->dryRun) {
            $this->warn('Mode --dry-run : relecture chez Push, aucune ecriture.');
        }

        $this->traiterPaiementsEnVerification();
        $this->traiterVersementsEnvoyes();

        $this->info(collect($this->stats)->map(function ($valeur, $cle) {
            return "{$cle}={$valeur}";
        })->implode(' | '));

        return 0;
    }

    // ------------------------------------------------------------------------
    //  paiement_failed en vérification
    // ------------------------------------------------------------------------

    private function traiterPaiementsEnVerification(): void
    {
        PaiementFailed::pendingVerification()
            ->isUnPaid()
            ->whereNull('verification_alerted_at')
            ->chunkById(100, function ($lignes) {
                foreach ($lignes as $paiementFailed) {
                    try {
                        $this->traiterPaiement($paiementFailed);
                    } catch (Exception $e) {
                        Log::error("ReconcileUnknownPayments : paiement {$paiementFailed->id} ({$paiementFailed->reference}) : ".$e->getMessage());
                    }
                }
            });
    }

    private function traiterPaiement(PaiementFailed $paiementFailed): void
    {
        $now = Carbon::now();
        $age = $this->ageEnMinutes($paiementFailed->created_at, $now);

        if ($age > self::SLOW_WINDOW_MINUTES) {
            $this->alerterPaiement($paiementFailed);

            return;
        }

        if (! $this->doitRelire($paiementFailed->verification_checked_at, $age, $now)) {
            return;
        }

        $outcome = $this->resolver->verifier($paiementFailed->reference);
        $this->stats['paiements_relus']++;

        if ($this->dryRun) {
            $this->line("[dry-run] paiement {$paiementFailed->reference} ({$age} min) -> {$outcome->etat}".($outcome->transactionId ? " ref Push {$outcome->transactionId}" : ''));

            return;
        }

        $paiementFailed->verification_attempts = (int) $paiementFailed->verification_attempts + 1;
        $paiementFailed->verification_checked_at = $now;

        if ($outcome->isPaid()) {
            $paiementFailed->save();
            $this->confirmation->confirmerPaiementFailed($paiementFailed, $outcome->transactionId ?: $paiementFailed->reference);
            $this->stats['paiements_confirmes']++;

            return;
        }

        if ($outcome->isFailed() || ($outcome->isNotFound() && $age >= self::NOT_FOUND_GRACE_MINUTES)) {
            $paiementFailed->leverVerification($outcome->message ?: 'Paiement refuse par Panelys : relance possible.');
            $paiementFailed->save();
            $this->stats['paiements_liberes']++;
            $this->prevenirEchec($paiementFailed);

            return;
        }

        // Inconnu, ou introuvable depuis trop peu de temps : on repassera.
        $paiementFailed->save();
    }

    private function alerterPaiement(PaiementFailed $paiementFailed): void
    {
        $this->stats['paiements_alertes']++;

        $message = "Le paiement producteur de reference {$paiementFailed->reference} ({$paiementFailed->amount} XOF, POS {$paiementFailed->pos_id}, "
            ."destinataire {$paiementFailed->receiver}) est sans confirmation Push depuis plus de 48 h de verifications. "
            ."Controler manuellement son etat chez Panelys avant toute relance.";

        if ($this->dryRun) {
            $this->line("[dry-run] paiement {$paiementFailed->reference} -> ALERTE (48 h sans confirmation)");

            return;
        }

        $paiementFailed->verification_alerted_at = Carbon::now();
        $paiementFailed->reason = PaiementFailed::MOTIF_VERIFICATION_MANUELLE;
        $paiementFailed->save();

        Log::critical('ReconcileUnknownPayments : '.$message);
        $this->envoyerAlerte('SETBC — Paiement Push sans confirmation (verification manuelle)', $message);
    }

    /**
     * Push a tranché : refusé. Le délégué et le producteur sont prévenus comme
     * ils l'auraient été à l'achat, le SMS d'échec ayant été retenu tant que le
     * sort était inconnu.
     */
    private function prevenirEchec(PaiementFailed $paiementFailed): void
    {
        try {
            $destinataires = [];

            if ($paiementFailed->user && $paiementFailed->user->phone) {
                $destinataires[] = $paiementFailed->user->phone;
            }

            if ($paiementFailed->receiver) {
                $destinataires[] = $paiementFailed->receiver;
            }

            if (empty($destinataires)) {
                return;
            }

            $content = "Le paiement de {$paiementFailed->amount} XOF (ref {$paiementFailed->reference}) a echoue chez Panelys. "
                .'Le delegue peut le relancer depuis le menu Paiement en attente.';

            SendSmsJob::dispatch(array_values(array_unique($destinataires)), $content);
        } catch (Exception $e) {
            Log::error('ReconcileUnknownPayments : SMS d\'echec impossible : '.$e->getMessage());
        }
    }

    // ------------------------------------------------------------------------
    //  farmer_payouts restés SENT
    // ------------------------------------------------------------------------

    private function traiterVersementsEnvoyes(): void
    {
        $limite = Carbon::now()->subMinutes(self::SENT_MIN_AGE_MINUTES);

        FarmerPayout::where('state', FarmerPayout::STATE_SENT)
            ->where(function ($query) use ($limite) {
                $query->whereNull('sent_at')->orWhere('sent_at', '<=', $limite);
            })
            ->chunkById(100, function ($payouts) {
                foreach ($payouts as $payout) {
                    try {
                        $this->traiterVersement($payout);
                    } catch (Exception $e) {
                        Log::error("ReconcileUnknownPayments : farmer_payout {$payout->id} ({$payout->partner_reference}) : ".$e->getMessage());
                    }
                }
            });
    }

    private function traiterVersement(FarmerPayout $payout): void
    {
        $now = Carbon::now();
        $age = $this->ageEnMinutes($payout->sent_at ?: $payout->created_at, $now);

        if ($age < self::SENT_MIN_AGE_MINUTES) {
            return;
        }

        if ($age > self::SLOW_WINDOW_MINUTES) {
            $this->marquerStale($payout);

            return;
        }

        if (! $this->doitRelire($payout->last_checked_at, $age, $now)) {
            return;
        }

        if (empty($payout->deposit_reference)) {
            $depot = $this->resolver->verifier($payout->partner_reference);
            $this->stats['versements_relus']++;

            if ($this->dryRun) {
                $this->line("[dry-run] farmer_payout {$payout->partner_reference} ({$age} min) -> depot {$depot->etat}");

                return;
            }

            $payout->last_checked_at = $now;

            if ($depot->isFailed() || ($depot->isNotFound() && $age >= self::NOT_FOUND_GRACE_MINUTES)) {
                $payout->state = FarmerPayout::STATE_DEPOSIT_FAILED;
                $payout->panelys_message = $depot->message ?: 'Depot refuse par Panelys.';
                $payout->save();
                $this->libererPaiementFailed($payout, $payout->panelys_message);
                $this->stats['versements_depot_echoue']++;

                return;
            }

            if (! $depot->isPaid()) {
                $payout->save();

                return;
            }

            $payout->deposit_reference = $depot->transactionId ?: $payout->partner_reference;
            $payout->save();
            $this->stats['versements_depot_confirme']++;
        } elseif ($this->dryRun) {
            $this->line("[dry-run] farmer_payout {$payout->partner_reference} : depot deja confirme, jambe Mobile Money a rattacher");

            return;
        }

        // Dépôt confirmé : l'argent du producteur est sur son compte Push, l'achat
        // est payé quoi qu'il arrive au versement Mobile Money.
        $this->rattacherVersementMobileMoney($payout);

        $referenceAchat = $this->referenceAchat($payout);

        if ($referenceAchat) {
            $this->confirmation->confirmerParReference($referenceAchat, $payout->deposit_reference);
        }
    }

    /**
     * Retrouve la jambe Mobile Money chez Push. La gateway enregistre le versement
     * sous notre référence suffixée « _MM » ; sa « transactionId » est la référence
     * de versement qu'interroge ensuite farmer-payouts:check-status.
     */
    private function rattacherVersementMobileMoney(FarmerPayout $payout): void
    {
        $reponse = $this->client->getTransactionByReference($payout->partner_reference.'_MM');
        $payout->last_checked_at = Carbon::now();

        if (! empty($reponse['network_error'])) {
            // On garde SENT avec deposit_reference posée : le prochain passage
            // reprend directement ici.
            $payout->save();

            return;
        }

        if (! ($reponse['success'] ?? false)) {
            // Aucune jambe « _MM » : Push n'a jamais initié le versement.
            $payout->state = FarmerPayout::STATE_PAYOUT_FAILED;
            $payout->payout_retryable = true;
            $payout->panelys_message = 'Depot confirme, mais le transfert Mobile Money n\'a jamais ete initie par Panelys.';
            $payout->save();

            return;
        }

        $objet = is_array($reponse['object'] ?? null) ? $reponse['object'] : [];
        $payout->payout_reference = $objet['transactionId'] ?? $payout->payout_reference;
        $libelle = strtoupper((string) ($objet['status'] ?? ''));

        if (Str::contains($libelle, 'SUCCESS')) {
            $payout->state = FarmerPayout::STATE_PAID;
            $payout->settled_at = Carbon::now();
        } elseif (Str::contains($libelle, 'FAILED')) {
            $payout->state = FarmerPayout::STATE_PAYOUT_FAILED;
            $payout->payout_retryable = true;
        } else {
            $payout->state = FarmerPayout::STATE_COMPLETED_PENDING_SETTLEMENT;
        }

        $payout->save();
    }

    private function marquerStale(FarmerPayout $payout): void
    {
        $this->stats['versements_stale']++;

        $message = "L'operation Mobile Money du producteur {$payout->matricule} (reference {$payout->partner_reference}) "
            ."est restee sans reponse de Push plus de 48 h apres son envoi. "
            ."Une verification manuelle aupres de Panelys est requise avant toute relance.";

        if ($this->dryRun) {
            $this->line("[dry-run] farmer_payout {$payout->partner_reference} -> STALE");

            return;
        }

        $payout->state = FarmerPayout::STATE_STALE;
        $payout->panelys_message = $message;
        $payout->save();

        Log::critical('ReconcileUnknownPayments : '.$message);
        $this->envoyerAlerte('SETBC — Operation Mobile Money sans reponse Push (STALE)', $message);
    }

    /** L'achat porté par l'opération : transaction_reason vaut « Achat {référence} ». */
    private function referenceAchat(FarmerPayout $payout): ?string
    {
        $motif = (string) $payout->transaction_reason;

        if (! Str::startsWith($motif, 'Achat ')) {
            return null;
        }

        $reference = trim(Str::after($motif, 'Achat '));

        return $reference !== '' ? $reference : null;
    }

    private function libererPaiementFailed(FarmerPayout $payout, string $motif): void
    {
        $reference = $this->referenceAchat($payout);

        if (! $reference) {
            return;
        }

        PaiementFailed::where('reference', '=', $reference)
            ->isUnPaid()
            ->pendingVerification()
            ->get()
            ->each(function (PaiementFailed $paiementFailed) use ($motif) {
                $paiementFailed->leverVerification($motif);
                $paiementFailed->save();
            });
    }

    // ------------------------------------------------------------------------
    //  utilitaires
    // ------------------------------------------------------------------------

    /**
     * Age en minutes d'un horodatage qui peut arriver en Carbon ou en chaine :
     * le modele de base renvoie created_at/updated_at formates en chaine.
     */
    private function ageEnMinutes($horodatage, Carbon $now): int
    {
        if (empty($horodatage)) {
            return 0;
        }

        $date = $horodatage instanceof \DateTimeInterface ? Carbon::instance($horodatage) : Carbon::parse((string) $horodatage);

        return (int) $date->diffInMinutes($now);
    }

    private function doitRelire(?Carbon $derniereLecture, int $ageMinutes, Carbon $now): bool
    {
        $intervalle = $ageMinutes <= self::FAST_WINDOW_MINUTES
            ? self::FAST_INTERVAL_MINUTES
            : self::SLOW_INTERVAL_MINUTES;

        return is_null($derniereLecture) || $derniereLecture->diffInMinutes($now) >= $intervalle;
    }

    private function envoyerAlerte(string $sujet, string $message): void
    {
        try {
            Mail::raw($message, function ($mail) use ($sujet) {
                $mail->to(config('emails.alert-emails'))->subject($sujet);
            });
        } catch (Exception $e) {
            Log::error('ReconcileUnknownPayments : alerte e-mail impossible : '.$e->getMessage());
        }
    }
}
