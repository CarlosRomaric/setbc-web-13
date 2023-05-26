<?php


namespace App\Actions;


final class GetPurchaseItemsByVerifiedPurchaseId
{

    public function run($verifiedPurchase)
    {
        $data = [];

        $items = $verifiedPurchase->items()->with('purchaseItem')->get();

        foreach ($items as $item) {

            array_push($data, [
                "reference_achat" => $verifiedPurchase->purchase->reference,
                "code_scelle" => $item->purchaseItem->code,
                "poids" => $item->purchaseItem->weight,
                "valeur" => $item->purchaseItem->amount,
                "magasin" => $verifiedPurchase->storage->name,
                "date_reception" => date('d/m/Y H:i:s', strtotime($item->created_at)),
                "status" => "livré"
            ]);
        }

        return $data;
    }

}
