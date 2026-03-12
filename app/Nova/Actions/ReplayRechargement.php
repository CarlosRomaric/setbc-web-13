<?php

namespace App\Nova\Actions;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Collection;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Fields\ActionFields;
use Log;
class ReplayRechargement extends Action
{
    use InteractsWithQueue, Queueable;

    /**
     * Perform the action on the given models.
     *
     * @param  \Laravel\Nova\Fields\ActionFields  $fields
     * @param  \Illuminate\Support\Collection  $models
     * @return mixed
     */
    public function handle(ActionFields $fields, Collection $models)
    {
        foreach($models as $model)
        {
            // Explicitly fetch the original user who created the rechargement
            // using the stored user_id to avoid getting the authenticated user
            $originalUser = \App\Models\User::find($model->user_id);

            if (!$originalUser) {
                continue;
            }

            $pos_id = $originalUser->agribusiness->pos_id;
            $senderNumber = $originalUser->username_panelys;
            $refpartner = $model->reference;
            $uridocument = $model->pj;
            $bankAppro = $model->bank;
            $amount = $model->amount;
            $comment = $model->title;

            $data = <<<DATA
            {"posId":"$pos_id",
            "senderNumber":"$senderNumber",
            "refpartner":"$refpartner",
            "uridocument":"$uridocument",
            "channel":"PROVISIONNING_CHANNEL_BANK",
            "channelOption":"$bankAppro",
            "libelle":"setbc",
            "comment":"$comment",
            "amount":"$amount"}
            DATA;

            $originalUser->RechargementS3AwsPanelys($data);
        }
        return true;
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
