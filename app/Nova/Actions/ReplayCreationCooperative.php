<?php

namespace App\Nova\Actions;

use App\Services\Signup\EnvoiDemandePush;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Collection;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Fields\ActionFields;

/**
 * Renvoie une ou plusieurs demandes de coopérative à Panelys et AFFICHE CE QUE
 * PANELYS A RÉPONDU.
 *
 * Avant, l'action disait « Replay réussi » dès que Panelys répondait quoi que
 * ce soit, refus compris. Et comme Telescope ignore les requêtes nova-api*,
 * la vraie réponse n'était visible que dans laravel.log. Le message affiché
 * est maintenant le seul retour dont l'opérateur a besoin : code HTTP et texte
 * de Panelys, demande par demande.
 */
class ReplayCreationCooperative extends Action
{
    use InteractsWithQueue, Queueable;

    /**
     * @param  \Laravel\Nova\Fields\ActionFields  $fields
     * @param  \Illuminate\Support\Collection  $models
     * @return mixed
     */
    public function handle(ActionFields $fields, Collection $models)
    {
        $envoi = app(EnvoiDemandePush::class);
        $lignes = [];
        $echecs = 0;

        foreach ($models as $agribusiness_sign) {
            $reponse = $envoi->envoyer($agribusiness_sign);

            if (! $reponse->acceptee) {
                $echecs++;
            }

            $lignes[] = sprintf(
                '%s %s (%s) — %s%s',
                $reponse->acceptee ? '✅' : '❌',
                $agribusiness_sign->matricule,
                $agribusiness_sign->name,
                $reponse->message,
                $reponse->statutHttp !== null ? " [HTTP {$reponse->statutHttp}] ".$reponse->corps : ''
            );
        }

        // Le toast Nova n'affiche pas les retours à la ligne.
        $message = implode(' | ', $lignes);

        return $echecs > 0 ? Action::danger($message) : Action::message($message);
    }

    /**
     * Get the fields available on the action.
     *
     * @return array
     */
    public function fields()
    {
        return [];
    }
}
