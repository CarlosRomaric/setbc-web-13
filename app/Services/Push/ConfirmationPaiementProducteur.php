<?php

namespace App\Services\Push;

use App\Jobs\SendSmsJob;
use App\Models\PaiementFailed;
use App\Models\Purchase;
use App\Models\PurchaseSms;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Log;

/**
 * Marque un achat PAYÉ une fois que Push a CONFIRMÉ le dépôt — depuis la
 * réconciliation (push:reconcile-unknown-payments) ou depuis une relance qui
 * découvre que le paiement était déjà passé.
 *
 * C'est le même geste que PurchaseController::store et PaiementController::retry
 * font « à chaud » : référence Push sur l'achat, statut PAYE, date de paiement,
 * ligne paiement_failed soldée, reçu SMS au producteur. Regroupé ici pour que les
 * chemins ne divergent pas.
 */
class ConfirmationPaiementProducteur
{
    /**
     * Confirme le paiement porté par une ligne paiement_failed.
     *
     * @return Purchase|null l'achat mis à jour, ou null s'il n'a pas été retrouvé
     */
    public function confirmerPaiementFailed(PaiementFailed $paiementFailed, string $pushReference): ?Purchase
    {
        $offline = $paiementFailed->type === 'OFFLINE';

        $purchase = Purchase::with('farmer', 'user', 'purchaseItems', 'year.speculation')
            ->where($offline ? 'reference_synchro' : 'reference', '=', $paiementFailed->reference)
            ->first();

        if ($purchase) {
            $this->marquerPaye($purchase, $pushReference, $offline);
        }

        $paiementFailed->status = 'PAYE';
        $paiementFailed->pending_verification = false;
        $paiementFailed->save();
        $paiementFailed->delete();

        Log::info("ConfirmationPaiementProducteur : paiement {$paiementFailed->reference} confirme par Push (ref {$pushReference})"
            .($purchase ? " -> achat {$purchase->id} PAYE" : ' -> aucun achat associe'));

        return $purchase;
    }

    /**
     * Confirme un achat par sa référence SETBC : via sa ligne paiement_failed si
     * elle existe, sinon directement sur l'achat.
     */
    public function confirmerParReference(string $reference, string $pushReference): ?Purchase
    {
        $paiementFailed = PaiementFailed::where('reference', '=', $reference)->isUnPaid()->first();

        if ($paiementFailed) {
            return $this->confirmerPaiementFailed($paiementFailed, $pushReference);
        }

        $purchase = Purchase::with('farmer', 'user', 'purchaseItems', 'year.speculation')
            ->where('reference', '=', $reference)
            ->first();

        if ($purchase) {
            $this->marquerPaye($purchase, $pushReference, false);
        }

        return $purchase;
    }

    private function marquerPaye(Purchase $purchase, string $pushReference, bool $offline): void
    {
        if ($purchase->status === 'PAYE') {
            return;
        }

        $purchase->reference = $pushReference;
        $purchase->status = 'PAYE';
        // Même convention que PurchaseController::store : minutes et secondes à zéro.
        $purchase->date_paiement = Carbon::now()->startOfHour();
        $purchase->save();

        if ($offline && $purchase->reference_synchro) {
            PurchaseSms::where('reference', '=', $purchase->reference_synchro)->update([
                'reference_panelys' => $pushReference,
                'status' => 'PAYE',
            ]);
        }

        $this->envoyerRecu($purchase, $pushReference);
    }

    private function envoyerRecu(Purchase $purchase, string $reference): void
    {
        try {
            if (! $purchase->farmer || ! $purchase->farmer->phone) {
                return;
            }

            $date = Carbon::now()->format('d/m/Y H:i');
            $quantity = $purchase->purchaseItems->sum('weight');
            $totalAmount = $purchase->purchaseItems->sum('amount');
            $speculation = optional(optional($purchase->year)->speculation)->speculation_name;
            $agent = $purchase->user ? trim("{$purchase->user->lastname} {$purchase->user->firstname}") : '';

            $content = "Recu d'achat {$speculation}\n Quantite net: $quantity Kg\n Montant net paye: $totalAmount XOF\n Ref: $reference\n Date: $date\n Agent: {$agent}";

            SendSmsJob::dispatch([$purchase->farmer->phone], $content);
        } catch (Exception $e) {
            Log::error('ConfirmationPaiementProducteur : recu SMS impossible : '.$e->getMessage());
        }
    }
}
