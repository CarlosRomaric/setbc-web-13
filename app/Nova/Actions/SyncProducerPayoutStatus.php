<?php

namespace App\Nova\Actions;

use Illuminate\Bus\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Fields\ActionFields;

/**
 * Relit l'état du paiement producteur chez Push, sans attendre la prochaine
 * exécution planifiée.
 *
 * C'est le seul geste offert au support sur ces tables : elles sont en
 * consultation seule, parce qu'une correction saisie ici serait écrasée par le
 * prochain instantané reçu de Push. Quand l'état affiché paraît faux, la bonne
 * réponse est de le relire à la source — pas de le réécrire.
 */
class SyncProducerPayoutStatus extends Action
{
    use InteractsWithQueue, Queueable;

    public $name = 'Resynchroniser depuis Push';

    /** Aucune sélection n'est nécessaire : l'action relit l'état global. */
    public $standalone = true;

    public function handle(ActionFields $fields, Collection $models)
    {
        $exitCode = Artisan::call('push:sync-producer-payout-status');

        if ($exitCode !== 0) {
            return Action::danger(
                "La relecture chez Push a échoué. Voir les journaux (push:sync-producer-payout-status)."
            );
        }

        return Action::message("État du paiement producteur relu depuis Push.");
    }

    public function fields()
    {
        return [];
    }
}
