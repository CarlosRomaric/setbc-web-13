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

    {{-- Action Buttons --}}
    <div class="flex justify-start pb-2 space-x-2">
        <button wire:click="toggleAddForm" class="btn-primary">
            <i class="fas {{ $showAddForm ? 'fa-times' : 'fa-plus' }}"></i>
            {{ $showAddForm ? 'Annuler' : 'Assigner de Nouveaux Scellés' }}
        </button>
        <button wire:click="toggleExcelUpload" class="btn btn-success">
            <i class="fas {{ $showExcelUpload ? 'fa-times' : 'fa-file-excel' }}"></i>
            {{ $showExcelUpload ? 'Annuler Import Excel' : 'Importer depuis Excel' }}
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

    {{-- Excel Upload Form --}}
    @if($showExcelUpload)
        <div class="bg-white p-4 rounded-lg shadow mb-4">
            <h5 class="mb-3">
                <i class="fas fa-file-excel text-success mr-2"></i>
                Importer des Scellés depuis un fichier Excel
            </h5>
            <p class="text-gray-600 text-sm mb-4">
                Téléchargez un fichier Excel contenant les plages de scellés. Le système extraira automatiquement les données pour la coopérative <strong>{{ $agribusiness->reference }}</strong>.
            </p>

            {{-- File Upload --}}
            <div class="mb-4">
                <label class="block text-sm font-medium mb-2">Fichier Excel (.xlsx, .xls)</label>
                <div class="flex items-center">
                    <input type="file"
                           wire:model="excelFile"
                           accept=".xlsx,.xls"
                           class="form-control @error('excelFile') is-invalid @enderror">
                    @if($isProcessingExcel)
                        <span class="ml-3 text-blue-600">
                            <i class="fas fa-spinner fa-spin"></i> Traitement en cours...
                        </span>
                    @endif
                </div>
                @error('excelFile')
                    <span class="text-red-500 text-sm">{{ $message }}</span>
                @enderror
            </div>

            {{-- Excel Preview --}}
            @if($showExcelPreview)
                <div class="border rounded-lg p-4 bg-gray-50">
                    {{-- Statistics --}}
                    <div class="grid grid-cols-3 gap-4 mb-4">
                        <div class="bg-blue-100 p-3 rounded-lg text-center">
                            <div class="text-2xl font-bold text-blue-700">{{ $excelStats['total_cooperatives_in_file'] ?? 0 }}</div>
                            <div class="text-sm text-blue-600">Coopératives dans le fichier</div>
                        </div>
                        <div class="bg-green-100 p-3 rounded-lg text-center">
                            <div class="text-2xl font-bold text-green-700">{{ $excelStats['this_cooperative_ranges'] ?? 0 }}</div>
                            <div class="text-sm text-green-600">Plages pour {{ $agribusiness->reference }}</div>
                        </div>
                        <div class="bg-gray-100 p-3 rounded-lg text-center">
                            <div class="text-2xl font-bold text-gray-700">{{ $excelStats['other_cooperatives'] ?? 0 }}</div>
                            <div class="text-sm text-gray-600">Autres coopératives (ignorées)</div>
                        </div>
                    </div>

                    {{-- Preview Table --}}
                    @if(count($excelPreviewData) > 0)
                        <h6 class="font-medium mb-2">Aperçu des plages à importer :</h6>
                        <div class="max-h-64 overflow-y-auto">
                            <table class="table table-sm table-striped w-full">
                                <thead class="bg-gray-200">
                                    <tr>
                                        <th class="px-2 py-1">#</th>
                                        <th class="px-2 py-1">Code de début</th>
                                        <th class="px-2 py-1">Code de fin</th>
                                        <th class="px-2 py-1">Délégation</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($excelPreviewData as $index => $range)
                                        <tr>
                                            <td class="px-2 py-1">{{ $index + 1 }}</td>
                                            <td class="px-2 py-1 font-mono text-sm">{{ $range['start_range'] }}</td>
                                            <td class="px-2 py-1 font-mono text-sm">{{ $range['end_range'] }}</td>
                                            <td class="px-2 py-1">{{ $range['delegation'] ?? 'N/A' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        {{-- Import Button --}}
                        <div class="flex space-x-2 mt-4">
                            <button type="button" wire:click="importExcelData" class="btn btn-success" wire:loading.attr="disabled">
                                <span wire:loading.remove wire:target="importExcelData">
                                    <i class="fas fa-database"></i> Importer {{ count($excelPreviewData) }} plage(s)
                                </span>
                                <span wire:loading wire:target="importExcelData">
                                    <i class="fas fa-spinner fa-spin"></i> Importation...
                                </span>
                            </button>
                            <button type="button" wire:click="resetExcelForm" class="btn btn-secondary">
                                <i class="fas fa-redo"></i> Annuler
                            </button>
                        </div>
                    @else
                        <div class="text-center py-4 text-gray-500">
                            <i class="fas fa-info-circle text-2xl mb-2"></i>
                            <p>Aucune plage de scellés trouvée pour cette coopérative dans le fichier.</p>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    @endif

    {{-- List of Sealed Ranges --}}
    <div class="mt-4">
        <h5>Plages de Scellés Assignées</h5>
        @livewire('sealeds.assigned-sealeds-table', ['agribusinessId' => $agribusiness->id, 'agribusinessReference' => $agribusiness->reference])
    </div>
</div>