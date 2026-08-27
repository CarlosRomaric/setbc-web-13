<?php

namespace App\Nova\Actions;

use App\Services\PanelysPushClient;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Fields\ActionFields;

/**
 * ============================================================================
 *  DEMANDER À PANELYS OÙ EN EST LE RÈGLEMENT
 * ============================================================================
 *
 * Le transfert est lancé mais pas confirmé. La commande planifiée
 * `farmer-payouts:check-status` interroge déjà Panelys toutes les 2 minutes
 * pendant une heure, puis toutes les 30 minutes pendant 48 heures. Cette action
 * ne fait qu'ANTICIPER la prochaine vérification, pour l'agent de support qui a
 * le producteur au téléphone.
 *
 * ⚠️ Elle ne DÉPLACE PAS d'argent : c'est une lecture. À la différence d'une
 * relance, la déclencher sur une opération déjà réglée est sans conséquence.
 *
 * Une opération sans référence de transfert n'a rien à interroger : le cash-out
 * n'a jamais été accepté par Panelys, il n'existe donc aucun règlement à suivre.
 * C'est une RELANCE qu'il lui faut, pas une vérification.
 */
class CheckFarmerPayoutSettlement extends Action
{
    use InteractsWithQueue, Queueable;

    public $name = 'Vérifier le règlement chez Panelys';

    public $confirmButtonText = 'Vérifier';

    public function handle(ActionFields $fields, Collection $models)
    {
        $client = app(PanelysPushClient::class);
        $checked = 0;
        $skipped = 0;
        $messages = [];

        foreach ($models as $payout) {
            if (empty($payout->payout_reference)) {
                $skipped++;
                continue;
            }

            $result = $client->checkPayoutStatus($payout->payout_reference);

            $payout->applyCheckStatusResult($result);
            $payout->save();

            $checked++;
            $messages[] = $payout->partner_reference . ' : ' . $payout->stateLabel();

            Log::info('Nova : vérification règlement Mobile Money', [
                'farmer_payout_id' => $payout->id,
                'payout_reference' => $payout->payout_reference,
                'state' => $payout->state,
            ]);
        }

        if ($checked === 0) {
            return Action::danger(
                "Aucune opération à vérifier : la sélection n'a pas de référence de transfert "
                . "(le cash-out n'a jamais été accepté par Panelys — c'est une relance qu'il faut)."
            );
        }

        $summary = "{$checked} vérification(s). " . implode(' | ', $messages);

        if ($skipped > 0) {
            $summary .= " — {$skipped} sans référence de transfert, ignorée(s).";
        }

        return Action::message($summary);
    }

    public function fields()
    {
        return [];
    }
}
