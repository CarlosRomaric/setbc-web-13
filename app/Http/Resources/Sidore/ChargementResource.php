<?php

namespace App\Http\Resources\Sidore;

use App\Actions\GetChargementItemsByChargementId;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ChargementResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  Request  $request
     * @return array|Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        $data = [
            'code_chargement' => $this->reference,
            'adg' => "{$this->user->firstname} {$this->user->lastname} {$this->user->phone}",
            'produit_id' => $this->speculation->speculation_name,
            'quantite_souhaitee' => $this->quantity,
            'quantite_chargee' => $this->load_quantity,
            "date_creation_chargement" => date('d/m/Y H:i:s', strtotime($this->created_at)),
            "nombre_sacs" => $this->chargementItems->count(),
            "fournisseur_id" => $this->user->agribusiness->reference,
            "traite_id" => $this->year ? $this->year->type : '',
            "campagne_id" => $this->year->ccc_id ? $this->year->year->ccc_id : '',
        ];

        if ($request->has('load_items') && $request->get('load_items')) {
            $data = array_merge($data, [
                "chargements_items" => (new GetChargementItemsByChargementId)->run($this->id)
            ]);
        }

        return $data;
    }
}
