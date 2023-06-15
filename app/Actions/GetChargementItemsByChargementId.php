<?php


namespace App\Actions;


use App\Models\Chargement;

final class GetChargementItemsByChargementId
{

    public function run(Chargement $chargement)
    {
        $data = [];

        $items = $chargement->chargementItems()->with('sealed.purchaseItem.purchase.farmer')->get();

        foreach ($items as $item) {

            $farmer = $item->sealed->purchaseItem->purchase->farmer;
            $purchase = $item->sealed->purchaseItem->purchase;

            array_push($data, [
                "code_chargement" => $chargement->reference,
                'producteur_id' => $farmer->identifier,
                'code_scelle' => $item->sealed->code,
                "poids_sac" => $item->weight,
                "date_achat" => date('d/m/Y H:i:s', strtotime($purchase->created_at)),
                "coordonne_gps_parcelle" => null,
                "coordonne_gps_achat" => "{$purchase->latitude},{$purchase->longitude}",
                "transaction_id" => $purchase->id,
                "certification_id" => $purchase->certifications,
            ]);
        }

        return $data;
    }
}
