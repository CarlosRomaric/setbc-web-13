<div class="max-w-7xl my-5">
    <label for="">Selectionnez le type d'achat</label>
    <select wire:model="selectedTypePurchase"  class="form-control my-4 block w-64 bg-gray-100 text-gray-700 border rounded py-3 px-4 mb-1" wire:onchange=updatedSelectedTypePurchase($event.target.value)>
        <option value="TOUT">TOUT</option>
        <option value="VENTE DIRECTE">VENTE DIRECTE</option>
        <option value="DEPOT VENTE">DEPOT VENTE </option>
        <option value="PAIEMENT EN ATTENTE">PAIEMENT EN ATTENTE</option>
        <option value="PAIEMENT EFFECTUÉ">PAIEMENT EFFECTUÉ</option>
        <option value="PAIEMENT NON EFFECTUÉ">PAIEMENT NON EFFECTUÉ</option>
    </select>
</div>