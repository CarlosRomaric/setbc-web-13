<?php

namespace App\Nova\Actions;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Collection;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Fields\ActionFields;
use App\Models\Agribusiness;
use App\Models\DelegueSave;

use Log;
class ReplayCreationDelegue extends Action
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
            $agribusiness = Agribusiness::find($model->agribusiness_id);

            $data = '{
                "lastname": "'.$model->lastname.'",
                "firstname": "'.$model->firstname.'",
                "username": "'.$model->username.'",
                "contact": "'.$model->phone.'",
                "address": "'.$model->address.'",
                "birthdate": "'.$model->birthdate.'",
                "birthplace": "'.$model->birthplace.'",
                "city": "'.$model->city.'",
                "email": "'.$model->email.'",
                "posId": "'.$agribusiness->pos_id.'"
            }';
            $data = json_decode($data,true);

            return DelegueSave::retry($data);   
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
