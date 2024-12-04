
<div class="max-w-7xl my-5">
    <label for="">Selectionnez le statut la liste des chargement</label>
    <select wire:model="selectedStatus"  class="form-control my-4 block w-60 bg-gray-100 text-gray-700 border rounded py-3 px-4 mb-1" wire:onchange=updatedSelectedStatus($event.target.value)>
        <option value="tout">Tout</option>
        <option value="en attente">Chargement en attente </option>
        <option value="Démarré">Chargement démarré </option>
        <option value="terminé">Chargement terminé</option>
        <option value="en pause">Chargement en pause</option>
    </select>
</div>