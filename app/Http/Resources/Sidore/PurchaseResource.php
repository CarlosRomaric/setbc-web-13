<?php

namespace App\Http\Resources\Sidore;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PurchaseResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  Request  $request
     * @return array|Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        return [
            "producteur_id" => $this->verifiedPurchase->purchase->farmer->identifier,
            "fournisseur_id" => $this->verifiedPurchase->purchase->user->agribusiness->reference,
            "utilisateur_id" => $this->verifiedPurchase->purchase->user->reference,
            "produit_id" => $this->verifiedPurchase->purchase->year->speculation->speculation_name,
            "magasin" => $this->verifiedPurchase->storage->name,
            "campagne_id" => $this->verifiedPurchase->purchase->year->year,
            "reference_achat" => $this->verifiedPurchase->purchase->reference,
            "code_scelle" => $this->code,
            "prix_bord_champs" => $this->verifiedPurchase->purchase->year->price,
            "poids" => $this->purchaseItem->weight,
            "valeur" => $this->purchaseItem->amount,
            "certification_id" => $this->verifiedPurchase->purchase->certifications,
            "latitude" => $this->verifiedPurchase->purchase->latitude,
            "longitude" => $this->verifiedPurchase->purchase->longitude,
            "date_achat" => date('d/m/Y H:i:s', strtotime($this->verifiedPurchase->purchase->created_at)),
            "date_reception" => date('d/m/Y H:i:s', strtotime($this->created_at)),
        ];
    }
}
