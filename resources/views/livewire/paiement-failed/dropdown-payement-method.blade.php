<div class="max-w-7xl my-5">
    <label for="" class="w-60">Selectionnez le Mode de paiement</label>
    <select wire:model="selectedPayementMethod"  class="form-control my-4 block w-60 bg-gray-100 text-gray-700 border rounded py-3 px-4 mb-1" wire:onchange=updatedSelectedPayementMethod($event.target.value)>
        <option value="tout">Tout</option>
        <option value="en ligne">en ligne</option>
        <option value="hors ligne">hors ligne</option>
    </select>
</div>

