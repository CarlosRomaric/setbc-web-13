<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class SealedResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'statut' => $this->statut,
            'lot_id' => $this->lot_id,
            'sealed_badge_id' => $this->sealed_badge_id,
            'purchase_item_id' => $this->purchase_item_id,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
