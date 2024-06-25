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
            $pos_id = $model->user->agribusiness->pos_id;
            $senderNumber = $model->user->username_panelys;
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
            
            $model->user->RechargementS3AwsPanelys($data);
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
