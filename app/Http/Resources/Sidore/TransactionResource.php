<?php

namespace App\Http\Resources\Sidore;

use App\Actions\GetPurchaseItemsByVerifiedPurchaseId;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TransactionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  Request  $request
     * @return array|Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        $amount = $this->items->reduce(function ($total, $item) {
            return $total + $item->purchaseItem->amount;
        }, 0);

        $weight = $this->items->reduce(function ($total, $item) {
            return $total + $item->purchaseItem->weight;
        }, 0);

        return [
            "reference_achat" => $this->purchase->reference,
            "producteur_id" => $this->purchase->farmer->identifier,
            "fournisseur_id" => $this->purchase->user->agribusiness->name,
            "collecteur_id" => $this->purchase->user->reference,
            "produit_id" => $this->purchase->year->speculation->speculation_name,
            "campagne_id" => $this->purchase->year->year,
            "traite_id" => $this->purchase->year->type,
            "volume" => $weight,
            "nombre_sacs" => $this->items->count(),
            "certification_id" => $this->purchase->certifications,
            "latitude" => $this->purchase->latitude,
            "longitude" => $this->purchase->longitude,
            "prix_bord_champs" => $this->purchase->year->price,
            "code_parcelle" => null,
            "montant" => $amount,
            "type_achat" => $this->purchase->origin,
            "montant_push" => $this->purchase->amount_push,
            "montant_espece" => $amount - $this->purchase->amount_push,
            "statut" => $this->purchase->status == 'PAYE' ? 'PAYER' : 'NON PAYER',
            "date_paiement" => date('d/m/Y H:i:s', strtotime($this->purchase->created_at)),
            "sacs" => (new GetPurchaseItemsByVerifiedPurchaseId)->run($this)
        ];
    }
}
