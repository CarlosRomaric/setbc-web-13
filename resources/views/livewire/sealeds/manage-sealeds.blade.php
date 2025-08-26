<div class="py-4">
    {{-- Display session messages --}}
    @if (session()->has('success'))
        <div class="alert alert-success alert-dismissible">
            <button type="button" class="close" data-dismiss="alert">&times;</button>
            {!! session('success') !!}
        </div>
    @endif

    @if (session()->has('warning'))
        <div class="alert alert-warning alert-dismissible">
            <button type="button" class="close" data-dismiss="alert">&times;</button>
            {!! session('warning') !!}
        </div>
    @endif

    @if (session()->has('error'))
        <div class="alert alert-danger alert-dismissible">
            <button type="button" class="close" data-dismiss="alert">&times;</button>
            {!! session('error') !!}
        </div>
    @endif

    {{-- Back button --}}
    <div class="flex justify-start pb-4">
        <a href="{{ route('backend.sealeds.index') }}" class="btn btn-secondary btn-sm">
            <i class="fas fa-arrow-left"></i> Retour
        </a>
    </div>

    {{-- Ranges Summary --}}
    <div class="mb-4">
        <h5 class="mb-3">Plages de Scellés Assignées</h5>
        @if(count($sealedRanges) > 0)
            <div class="bg-white rounded-lg shadow overflow-hidden">
                <div class="table-responsive">
                    <table class="table table-striped mb-0">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">De</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">À</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Quantité</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            @foreach($sealedRanges as $range)
                                <tr class="hover:bg-gray-50">
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <code class="bg-blue-100 text-blue-800 px-2 py-1 rounded text-sm font-mono">{{ $range['from'] }}</code>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <code class="bg-blue-100 text-blue-800 px-2 py-1 rounded text-sm font-mono">{{ $range['to'] }}</code>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-green-100 text-green-800">
                                            <i class="fas fa-tags mr-1"></i>
                                            {{ number_format($range['count']) }} scellés
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @else
            <div class="bg-blue-50 border border-blue-200 rounded-lg p-4">
                <div class="flex">
                    <div class="flex-shrink-0">
                        <i class="fas fa-info-circle text-blue-400 text-lg"></i>
                    </div>
                    <div class="ml-3">
                        <p class="text-sm text-blue-700">
                            Aucun scellé n'est actuellement assigné à cette coopérative.
                        </p>
                    </div>
                </div>
            </div>
        @endif
    </div>

    {{-- Add New Sealeds Button --}}
    <div class="flex justify-start pb-2">
        <button wire:click="toggleAddForm" class="btn-primary">
            <i class="fas {{ $showAddForm ? 'fa-times' : 'fa-plus' }}"></i>
            {{ $showAddForm ? 'Annuler' : 'Assigner de Nouveaux Scellés' }}
        </button>
    </div>

    {{-- Add New Sealeds Form --}}
    @if($showAddForm)
        <div class="bg-white p-4 rounded-lg shadow mb-4">
            <h5 class="mb-3">Assigner de Nouveaux Scellés</h5>
            <form wire:submit.prevent="assignSealeds">
                @foreach($newRanges as $index => $range)
                    <div class="grid grid-cols-12 gap-4 items-end mb-3">
                        <div class="col-span-5">
                            <label class="block text-sm font-medium mb-1">Code de début</label>
                            <input type="text" 
                                   wire:model="newRanges.{{ $index }}.from" 
                                   class="form-control @error('newRanges.'.$index.'.from') is-invalid @enderror"
                                   placeholder="Ex: 01232400000900 ou SCELL001">
                            @error('newRanges.'.$index.'.from')
                                <span class="text-red-500 text-sm">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="col-span-5">
                            <label class="block text-sm font-medium mb-1">Code de fin</label>
                            <input type="text" 
                                   wire:model="newRanges.{{ $index }}.to" 
                                   class="form-control @error('newRanges.'.$index.'.to') is-invalid @enderror"
                                   placeholder="Ex: 01232400000919 ou SCELL100">
                            @error('newRanges.'.$index.'.to')
                                <span class="text-red-500 text-sm">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="col-span-2">
                            @if(count($newRanges) > 1)
                                <button type="button" 
                                        wire:click="removeRange({{ $index }})" 
                                        class="btn btn-danger btn-sm">
                                    <i class="fas fa-trash"></i>
                                </button>
                            @endif
                        </div>
                    </div>
                @endforeach

                <div class="flex space-x-2 mt-4">
                    <button type="button" wire:click="addRange" class="btn btn-secondary btn-sm">
                        <i class="fas fa-plus"></i> Ajouter une plage
                    </button>
                    <button type="submit" class="btn btn-success" wire:loading.attr="disabled">
                        <span wire:loading.remove">
                            <i class="fas fa-save"></i> Assigner les Scellés
                        </span>
                        <span wire:loading>
                            <i class="fas fa-spinner fa-spin"></i> Traitement...
                        </span>
                    </button>
                    <button type="button" wire:click="resetForm" class="btn btn-secondary">
                        <i class="fas fa-redo"></i> Réinitialiser
                    </button>
                </div>
            </form>
        </div>
    @endif

    {{-- List of Individual Sealeds --}}
    <div class="mt-4">
        <h5>Liste Détaillée des Scellés</h5>
        @livewire('sealeds.assigned-sealeds-table', ['agribusinessId' => $agribusiness->id])
    </div>
</div>