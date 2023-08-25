<div>
    <input type="text" wire:model.debounce.300ms="search" placeholder="Rechercher un producteur...">
    
    @foreach ($farmers as $farmer)
        <div wire:click="$emit('filterAdded', 'farmer_id', {{ $farmer->id }})">
            {{ $farmer->lastname }}
            {{ $farmer->firstname }}
        </div>
    @endforeach
</div>
