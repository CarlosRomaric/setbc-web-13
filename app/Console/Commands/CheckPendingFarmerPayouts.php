<?php

namespace App\Console\Commands;

use App\Jobs\CheckFarmerPayoutStatus;
use App\Models\FarmerPayout;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class CheckPendingFarmerPayouts extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'farmer-payouts:check-status';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Vérifie le règlement des transferts mobile money en attente (backoff : 2 min pendant 1 h, puis 30 min pendant 48 h, puis STALE)';

    const FAST_WINDOW_MINUTES = 60;
    const SLOW_WINDOW_MINUTES = 60 + (48 * 60);
    const FAST_INTERVAL_MINUTES = 2;
    const SLOW_INTERVAL_MINUTES = 30;

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $now = now();
        $dispatched = 0;
        $staled = 0;

        FarmerPayout::pendingSettlement()
            ->whereNotNull('payout_reference')
            ->chunkById(200, function ($payouts) use ($now, &$dispatched, &$staled) {
                foreach ($payouts as $payout) {
                    $ageMinutes = ($payout->sent_at ?: $payout->created_at)->diffInMinutes($now);

                    if ($ageMinutes > self::SLOW_WINDOW_MINUTES) {
                        $this->markAsStale($payout);
                        $staled++;
                        continue;
                    }

                    $interval = $ageMinutes <= self::FAST_WINDOW_MINUTES
                        ? self::FAST_INTERVAL_MINUTES
                        : self::SLOW_INTERVAL_MINUTES;

                    if (is_null($payout->last_checked_at) || $payout->last_checked_at->diffInMinutes($now) >= $interval) {
                        CheckFarmerPayoutStatus::dispatch($payout)->onQueue('farmer-payouts');
                        $dispatched++;
                    }
                }
            });

        $this->info("Vérifications planifiées : {$dispatched} | Marqués STALE : {$staled}");

        return 0;
    }

    /**
     * Marque l'opération comme STALE et alerte l'équipe.
     *
     * @param FarmerPayout $payout
     * @return void
     */
    private function markAsStale(FarmerPayout $payout)
    {
        $payout->state = FarmerPayout::STATE_STALE;
        $payout->save();

        $message = "Le transfert Mobile Money du paiement producteur {$payout->matricule} "
            ."(référence {$payout->partner_reference}, payout {$payout->payout_reference}) "
            ."n'a reçu aucune confirmation de règlement après 48 h de vérifications. "
            ."Une vérification manuelle auprès de Panelys est requise.";

        Log::critical("CheckPendingFarmerPayouts : payout {$payout->id} marqué STALE. {$message}");

        try {
            Mail::raw($message, function ($mail) {
                $mail->to(config('emails.alert-emails'))
                    ->subject('SETBC — Transfert Mobile Money sans confirmation (STALE)');
            });
        } catch (Exception $e) {
            Log::error("CheckPendingFarmerPayouts::markAsStale - alerte email impossible : ".$e->getMessage());
        }
    }
}
