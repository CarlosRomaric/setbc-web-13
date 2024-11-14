<?php

namespace App\Nova\Actions;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Collection;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Fields\ActionFields;
use App\Models\PaiementFailed;
use App\Models\DepotVente;
use Laravel\Nova\Fields\Text;
use Log;

class FailedPendingPaiement extends Action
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
        foreach ($models as $model) {
            if (is_null($model->status) || $model->status == 'IMPAYE') {
                $failed_payment = PaiementFailed::whereReference($model->reference)->get()->first();
                if (is_null($failed_payment)) {
                    $failed_payment = new PaiementFailed();
                    $failed_payment->reference = $model->reference;
                    $failed_payment->pos_id = $model->user->agribusiness->pos_id;
                    $failed_payment->sender = $model->user->username_panelys;
                    $failed_payment->receiver = $model->farmer->phone;
                    $failed_payment->user_id = $model->user->id;
                    $failed_payment->status = 'IMPAYE';
                    $failed_payment->type = $model->type;
                }

                $failed_payment->amount = $fields->push;
                $failed_payment->save();
                $model->amount_push = $fields->push;
                $model->cash_amount = $fields->espece;
                $model->status = 'IMPAYE';
                $model->save();


                $depotvente = DepotVente::where('purchase_id', $model->id)->first();

                //check if the purchase has a depot vente
                if (!is_null($depotvente)) {
                    $result = $depotvente->delete();
                    Log::info("after deleting depot vente");
                    Log::info($result);
                } else {
                    Log::info("no depot vente");
                }

            }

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
        return [
            Text::make('Push', 'push'),
            Text::make('Espece', 'espece')
        ];
    }
}
