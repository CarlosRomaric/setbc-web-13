<?php

namespace App\Http\Resources\Sidore;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ChargementItemResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  Request  $request
     * @return array|Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        $farmer = $this->sealed->purchaseItem->purchase->farmer;
        $purchase = $this->sealed->purchaseItem->purchase;

        return [
            "code_chargement" => $this->chargement->reference,
            'producteur_id' => $farmer->identifier,
            'code_scelle' => $this->sealed->code,
            "poids_sac" => $this->weight,
            "date_achat" => date('d/m/Y H:i:s', strtotime($purchase->created_at)),
            "coordonne_gps_parcelle" => null,
            "coordonne_gps_achat" => "{$purchase->latitude},{$purchase->longitude}",
            "transaction_id" => $purchase->id,
            "certification_id" => $purchase->certifications,
        ];
    }
}
