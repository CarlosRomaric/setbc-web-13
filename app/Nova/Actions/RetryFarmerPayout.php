<?php

namespace App\Nova\Actions;

use App\Models\FarmerPayout;
use App\Services\PanelysPushClient;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Fields\ActionFields;

/**
 * ============================================================================
 *  RELANCER LE SEUL VOLET MOBILE MONEY
 * ============================================================================
 *
 * Le dépôt a réussi — l'argent est sur le compte push du producteur — mais le
 * cash-out vers son Mobile Money a échoué. Cette action rejoue LE TRANSFERT SEUL,
 * jamais le dépôt.
 *
 * ⚠️ ELLE APPELLE VRAIMENT PANELYS, et de l'argent bouge. Deux garde-fous, et ils
 * ne sont pas décoratifs :
 *
 *   1. canRetryPayout() — seuls PARTIAL et PAYOUT_FAILED sont relançables. Relancer
 *      une opération « règlement en cours » enverrait un SECOND transfert pour un
 *      premier qui n'a pas encore répondu : le producteur serait payé deux fois.
 *
 *   2. La MÊME partner_reference est réutilisée (toApiPayload() la reprend telle
 *      quelle). C'est la clé d'idempotence : si le transfert était en réalité déjà
 *      passé, Panelys répond 10001 « référence déjà traitée » au lieu de repayer.
 *      Ne jamais la régénérer pour une relance.
 *
 * L'action est délibérément SÉQUENTIELLE et non mise en file : l'agent de support
 * qui la déclenche doit voir le résultat de l'appel, pas un « c'est parti ».
 */
class RetryFarmerPayout extends Action
{
    use InteractsWithQueue, Queueable;

    public $name = 'Relancer le transfert Mobile Money';

    public $confirmText = "Un nouvel appel de transfert va être envoyé à Panelys pour les opérations sélectionnées. Seules celles en « transfert à relancer » ou « transfert en échec » seront traitées.";

    public $confirmButtonText = 'Relancer';

    public function handle(ActionFields $fields, Collection $models)
    {
        if (! config('producer-payout.retry_enabled')) {
            return Action::danger(FarmerPayout::MESSAGE_RELANCE_INDISPONIBLE);
        }

        $client = app(PanelysPushClient::class);
        $relaunched = 0;
        $ignored = 0;
        $messages = [];

        foreach ($models as $payout) {
            if (! $payout->canRetryPayout()) {
                $ignored++;
                continue;
            }

            $payout->attempts = $payout->attempts + 1;
            $payout->save();

            $result = $client->retryPayout($payout->toApiPayload());

            $payout->applyOperationResult($result);
            $payout->save();

            $relaunched++;
            $messages[] = $payout->partner_reference . ' : ' . $payout->stateLabel();

            Log::info('Nova : relance transfert Mobile Money', [
                'farmer_payout_id' => $payout->id,
                'partner_reference' => $payout->partner_reference,
                'state' => $payout->state,
                'panelys_code' => $payout->panelys_code,
            ]);
        }

        if ($relaunched === 0) {
            return Action::danger(
                "Aucune opération relançable dans la sélection ({$ignored} ignorée(s)) : "
                . "seules « transfert à relancer » et « transfert en échec » peuvent l'être."
            );
        }

        $summary = "{$relaunched} relance(s) envoyée(s). " . implode(' | ', $messages);

        if ($ignored > 0) {
            $summary .= " — {$ignored} opération(s) ignorée(s), non relançable(s).";
        }

        return Action::message($summary);
    }

    public function fields()
    {
        return [];
    }
}
