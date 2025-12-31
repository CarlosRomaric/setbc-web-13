<div class="py-4">
    {{-- Display session messages --}}
    @if (session()->has('success'))
        <div class="alert alert-success alert-dismissible">
            <button type="button" class="close" data-dismiss="alert">&times;</button>
            {!! nl2br(e(session('success'))) !!}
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

    {{-- Action Buttons --}}
    <div class="flex justify-start pb-4 space-x-2">
        <button wire:click="toggleExcelUpload" class="btn btn-success">
            <i class="fas {{ $showExcelUpload ? 'fa-times' : 'fa-file-excel' }}"></i>
            {{ $showExcelUpload ? 'Annuler Import Excel' : 'Importer depuis Excel' }}
        </button>
    </div>

    {{-- Excel Upload Form --}}
    @if($showExcelUpload)
        <div class="bg-white p-4 rounded-lg shadow mb-4">
            <h5 class="mb-3">
                <i class="fas fa-file-excel text-success mr-2"></i>
                Import massif des plages de scellés depuis Excel
            </h5>
            <p class="text-gray-600 text-sm mb-4">
                Téléchargez un fichier Excel contenant les plages de scellés. Le système extraira automatiquement les données pour toutes les coopératives présentes dans le fichier.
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
                    <div class="grid grid-cols-2 gap-4 mb-4">
                        <div class="bg-blue-100 p-3 rounded-lg text-center">
                            <div class="text-2xl font-bold text-blue-700">{{ $excelStats['total_cooperatives'] ?? 0 }}</div>
                            <div class="text-sm text-blue-600">Coopératives</div>
                        </div>
                        <div class="bg-green-100 p-3 rounded-lg text-center">
                            <div class="text-2xl font-bold text-green-700">{{ $excelStats['total_ranges'] ?? 0 }}</div>
                            <div class="text-sm text-green-600">Plages de scellés</div>
                        </div>
                    </div>

                    {{-- Delegation Distribution --}}
                    @if(!empty($excelStats['by_delegation']))
                        <div class="mb-4">
                            <h6 class="font-medium mb-2">Répartition par délégation :</h6>
                            <div class="flex flex-wrap gap-2">
                                @foreach($excelStats['by_delegation'] as $delegation => $count)
                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-gray-200 text-gray-800">
                                        {{ $delegation }}: <strong class="ml-1">{{ $count }}</strong>
                                    </span>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    {{-- Preview Table --}}
                    @if(count($excelPreviewData) > 0)
                        <h6 class="font-medium mb-2">Aperçu des données (<span class="text-blue-600">{{ count($excelPreviewData) }}</span> coopératives) :</h6>
                        <div class="max-h-96 overflow-y-auto">
                            <table class="table table-sm table-striped w-full">
                                <thead class="bg-gray-200 sticky top-0">
                                    <tr>
                                        <th class="px-2 py-1">#</th>
                                        <th class="px-2 py-1">Référence</th>
                                        <th class="px-2 py-1">Délégation</th>
                                        <th class="px-2 py-1">Plages de scellés</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($excelPreviewData as $index => $coop)
                                        <tr>
                                            <td class="px-2 py-1">{{ $index + 1 }}</td>
                                            <td class="px-2 py-1 font-medium">{{ $coop['reference'] }}</td>
                                            <td class="px-2 py-1">{{ $coop['delegation'] ?? 'N/A' }}</td>
                                            <td class="px-2 py-1">
                                                @foreach($coop['ranges'] as $range)
                                                    <span class="inline-block bg-gray-100 text-gray-800 text-xs px-2 py-1 rounded mr-1 mb-1 font-mono">
                                                        {{ $range['start_range'] }} - {{ $range['end_range'] }}
                                                    </span>
                                                @endforeach
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        {{-- Import Button --}}
                        <div class="flex space-x-2 mt-4">
                            <button type="button" wire:click="importExcelData" class="btn btn-success" wire:loading.attr="disabled">
                                <span wire:loading.remove wire:target="importExcelData">
                                    <i class="fas fa-database"></i> Importer {{ $excelStats['total_ranges'] ?? 0 }} plage(s) pour {{ $excelStats['total_cooperatives'] ?? 0 }} coopérative(s)
                                </span>
                                <span wire:loading wire:target="importExcelData">
                                    <i class="fas fa-spinner fa-spin"></i> Importation en cours...
                                </span>
                            </button>
                            <button type="button" wire:click="resetExcelForm" class="btn btn-secondary">
                                <i class="fas fa-redo"></i> Annuler
                            </button>
                        </div>
                    @else
                        <div class="text-center py-4 text-gray-500">
                            <i class="fas fa-info-circle text-2xl mb-2"></i>
                            <p>Aucune plage de scellés trouvée dans le fichier.</p>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    @endif

    {{-- Cooperatives Table --}}
    @livewire('sealeds.cooperatives-table')
</div>
