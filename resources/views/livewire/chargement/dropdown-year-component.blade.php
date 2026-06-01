
<div class="max-w-7xl my-5">
    <label for="">Sélectionnez la campagne</label>
    <select wire:model="selectedYear" class="form-control my-4 block w-60 bg-gray-100 text-gray-700 border rounded py-3 px-4 mb-1">
        <option value="tout">Toutes les campagnes</option>
        @foreach($years as $year)
            <option value="{{ $year->id }}">{{ $year->name }}</option>
        @endforeach
    </select>
</div>
