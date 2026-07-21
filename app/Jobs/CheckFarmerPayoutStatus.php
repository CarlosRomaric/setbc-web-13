<?php

namespace App\Jobs;

use App\Models\FarmerPayout;
use App\Services\PanelysPushClient;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class CheckFarmerPayoutStatus implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @var int
     */
    public $tries = 3;

    /**
     * @var int
     */
    public $timeout = 60;

    /**
     * @var FarmerPayout
     */
    public $payout;

    /**
     * Create a new job instance.
     *
     * @param FarmerPayout $payout
     */
    public function __construct(FarmerPayout $payout)
    {
        $this->payout = $payout;
    }

    /**
     * Vérifie le règlement du transfert mobile money auprès de Panelys.
     *
     * @param PanelysPushClient $client
     * @return void
     */
    public function handle(PanelysPushClient $client)
    {
        $payout = $this->payout->fresh();

        if (!$payout || !$payout->isPendingSettlement() || empty($payout->payout_reference)) {
            return;
        }

        $result = $client->checkPayoutStatus($payout->payout_reference);

        $payout->applyCheckStatusResult($result);
        $payout->save();

        if ($payout->state === FarmerPayout::STATE_PAYOUT_FAILED && $payout->payout_retryable) {
            $this->notifyDelegue($payout);
        }
    }

    /**
     * Prévient le délégué par SMS que le transfert peut être relancé.
     *
     * @param FarmerPayout $payout
     * @return void
     */
    private function notifyDelegue(FarmerPayout $payout)
    {
        try {
            $delegue = $payout->delegue;

            if ($delegue && $delegue->phone) {
                $content = "Le transfert Mobile Money du paiement producteur {$payout->matricule} (ref {$payout->partner_reference}) a échoué. Vous pouvez le relancer depuis l'application.";
                SendSmsJob::dispatch([$delegue->phone], $content)->onQueue('sms');
            }
        } catch (Exception $e) {
            Log::error("CheckFarmerPayoutStatus::notifyDelegue - payout {$payout->id} : ".$e->getMessage());
        }
    }

    /**
     * @param \Throwable $exception
     * @return void
     */
    public function failed(\Throwable $exception)
    {
        Log::error("CheckFarmerPayoutStatus::failed - payout {$this->payout->id} : ".$exception->getMessage());
    }
}
