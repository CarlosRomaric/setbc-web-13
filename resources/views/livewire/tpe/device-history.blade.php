<div>
    @section('title', ' - Historique TPE : ' . $device->device_serial_number)
    
    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <!-- Header -->
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg mb-6">
                <div class="p-6 bg-white border-b border-gray-200">
                    <div class="flex flex-col md:flex-row md:items-center md:justify-between">
                        <div>
                            <nav class="flex mb-2" aria-label="Breadcrumb">
                                <ol class="inline-flex items-center space-x-1 md:space-x-3">
                                    <li class="inline-flex items-center">
                                        <a href="{{ route('backend.tpe.index') }}" class="text-gray-700 hover:text-gray-900 inline-flex items-center">
                                            <i class="fas fa-mobile-alt mr-2"></i>
                                            Gestion des TPE
                                        </a>
                                    </li>
                                    <li>
                                        <div class="flex items-center">
                                            <i class="fas fa-chevron-right text-gray-400 mx-1"></i>
                                            <span class="text-gray-500">Historique</span>
                                        </div>
                                    </li>
                                </ol>
                            </nav>
                            <h1 class="text-2xl font-semibold text-gray-900">Historique du TPE</h1>
                            <p class="mt-1 text-sm text-gray-600">
                                {{ $device->device_manufacturer }} {{ $device->device_model }} - {{ $device->device_serial_number }}
                            </p>
                        </div>
                        <div class="mt-4 md:mt-0">
                            <a href="{{ route('backend.tpe.index') }}" 
                               class="inline-flex items-center px-4 py-2 border border-gray-300 rounded-md shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                                <i class="fas fa-arrow-left mr-2"></i>
                                Retour à la liste
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Device Information -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
                <!-- Device Details -->
                <div class="lg:col-span-2">
                    <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                        <div class="p-6 bg-white border-b border-gray-200">
                            <h3 class="text-lg leading-6 font-medium text-gray-900 mb-4">
                                <i class="fas fa-info-circle mr-2"></i>
                                Informations du Terminal
                            </h3>
                            <dl class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                                <!-- Device Identity -->
                                <div>
                                    <dt class="text-sm font-medium text-gray-500">Numéro de série</dt>
                                    <dd class="mt-1 text-sm text-gray-900 font-mono">{{ $device->device_serial_number ?: 'N/A' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-sm font-medium text-gray-500">Modèle</dt>
                                    <dd class="mt-1 text-sm text-gray-900">{{ $device->device_model ?: 'N/A' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-sm font-medium text-gray-500">Fabricant</dt>
                                    <dd class="mt-1 text-sm text-gray-900">{{ $device->device_manufacturer ?: 'N/A' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-sm font-medium text-gray-500">Système</dt>
                                    <dd class="mt-1 text-sm text-gray-900">{{ $device->device_system ?: 'N/A' }}</dd>
                                </div>

                                <!-- Current Status -->
                                <div>
                                    <dt class="text-sm font-medium text-gray-500">Niveau de batterie</dt>
                                    <dd class="mt-1 text-sm text-gray-900">
                                        @if($device->device_battery_level !== null)
                                            <div class="flex items-center">
                                                <div class="w-16 bg-gray-200 rounded-full h-2 mr-2">
                                                    <div class="h-2 rounded-full {{ $device->device_battery_level <= 15 ? 'bg-red-500' : ($device->device_battery_level <= 30 ? 'bg-yellow-500' : 'bg-green-500') }}" 
                                                         style="width: {{ min(100, $device->device_battery_level) }}%"></div>
                                                </div>
                                                <span class="text-sm font-medium">{{ $device->device_battery_level }}%</span>
                                            </div>
                                        @else
                                            <span class="text-gray-400">N/A</span>
                                        @endif
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-sm font-medium text-gray-500">Type de connexion</dt>
                                    <dd class="mt-1 text-sm text-gray-900">{{ $device->device_connextion_type ?: 'N/A' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-sm font-medium text-gray-500">Puissance du signal</dt>
                                    <dd class="mt-1 text-sm text-gray-900">
                                        {{ $device->device_signal_power ? $device->device_signal_power . ' dBm' : 'N/A' }}
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-sm font-medium text-gray-500">Opérateurs</dt>
                                    <dd class="mt-1 text-sm text-gray-900">{{ $device->device_operators ?: 'N/A' }}</dd>
                                </div>

                                <!-- Location -->
                                <div>
                                    <dt class="text-sm font-medium text-gray-500">Localisation</dt>
                                    <dd class="mt-1 text-sm text-gray-900">
                                        @if($device->device_location_lat && $device->device_location_long)
                                            <div>
                                                <div>Latitude: {{ number_format($device->device_location_lat, 6) }}°</div>
                                                <div>Longitude: {{ number_format($device->device_location_long, 6) }}°</div>
                                                @if($device->location_precision)
                                                    <div class="text-xs text-gray-500">Précision: {{ $device->location_precision }}m</div>
                                                @endif
                                            </div>
                                        @else
                                            <span class="text-gray-400">N/A</span>
                                        @endif
                                    </dd>
                                </div>

                                <!-- Storage -->
                                <div>
                                    <dt class="text-sm font-medium text-gray-500">Stockage</dt>
                                    <dd class="mt-1 text-sm text-gray-900">
                                        @if($device->device_available_storage && $device->device_total_storage)
                                            <div>
                                                <div>Disponible: {{ round($device->device_available_storage / 1024 / 1024 / 1024, 2) }} GB</div>
                                                <div>Total: {{ round($device->device_total_storage / 1024 / 1024 / 1024, 2) }} GB</div>
                                                <div class="w-16 bg-gray-200 rounded-full h-2 mt-1">
                                                    @php
                                                        $usedPercentage = (($device->device_total_storage - $device->device_available_storage) / $device->device_total_storage) * 100;
                                                    @endphp
                                                    <div class="h-2 rounded-full {{ $usedPercentage > 85 ? 'bg-red-500' : ($usedPercentage > 70 ? 'bg-yellow-500' : 'bg-green-500') }}" 
                                                         style="width: {{ $usedPercentage }}%"></div>
                                                </div>
                                                <div class="text-xs text-gray-500 mt-1">{{ round($usedPercentage, 1) }}% utilisé</div>
                                            </div>
                                        @else
                                            <span class="text-gray-400">N/A</span>
                                        @endif
                                    </dd>
                                </div>

                                <!-- Phone Numbers -->
                                @if($device->device_phone_numbers && is_array($device->device_phone_numbers) && count($device->device_phone_numbers) > 0)
                                <div class="sm:col-span-2">
                                    <dt class="text-sm font-medium text-gray-500">Numéros de téléphone</dt>
                                    <dd class="mt-1 text-sm text-gray-900">
                                        <div class="flex flex-wrap gap-2">
                                            @foreach($device->device_phone_numbers as $phone)
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800">
                                                    {{ $phone }}
                                                </span>
                                            @endforeach
                                        </div>
                                    </dd>
                                </div>
                                @endif

                                <!-- Time Information -->
                                <div>
                                    <dt class="text-sm font-medium text-gray-500">Date/Heure appareil</dt>
                                    <dd class="mt-1 text-sm text-gray-900">
                                        {{ $device->device_date_time ? $device->device_date_time->format('d/m/Y H:i:s') : 'N/A' }}
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-sm font-medium text-gray-500">Fuseau horaire</dt>
                                    <dd class="mt-1 text-sm text-gray-900">{{ $device->device_time_zone ?: 'N/A' }}</dd>
                                </div>

                                <!-- Associations -->
                                <div>
                                    <dt class="text-sm font-medium text-gray-500">Utilisateur actuel</dt>
                                    <dd class="mt-1 text-sm text-gray-900">
                                        @if($device->user)
                                            <div>
                                                <div class="font-medium">{{ $device->user->lastname }} {{ $device->user->firstname }}</div>
                                                <div class="text-xs text-gray-500">{{ $device->user->username }} ({{ $device->user->type }})</div>
                                                @if($device->user->phone)
                                                    <div class="text-xs text-gray-500">{{ $device->user->phone }}</div>
                                                @endif
                                            </div>
                                        @else
                                            <span class="text-gray-400">N/A</span>
                                        @endif
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-sm font-medium text-gray-500">Coopérative</dt>
                                    <dd class="mt-1 text-sm text-gray-900">
                                        @if($device->agribusiness)
                                            <div>
                                                <div class="font-medium">{{ $device->agribusiness->name }}</div>
                                                @if($device->agribusiness->reference)
                                                    <div class="text-xs text-gray-500">Réf: {{ $device->agribusiness->reference }}</div>
                                                @endif
                                            </div>
                                        @else
                                            <span class="text-gray-400">N/A</span>
                                        @endif
                                    </dd>
                                </div>
                                @if($device->delegation)
                                <div>
                                    <dt class="text-sm font-medium text-gray-500">Délégation</dt>
                                    <dd class="mt-1 text-sm text-gray-900">
                                        <div class="font-medium">{{ $device->delegation->name }}</div>
                                        @if($device->delegation->code)
                                            <div class="text-xs text-gray-500">Code: {{ $device->delegation->code }}</div>
                                        @endif
                                    </dd>
                                </div>
                                @endif

                                <!-- System Information -->
                                <div>
                                    <dt class="text-sm font-medium text-gray-500">ID du rapport</dt>
                                    <dd class="mt-1 text-sm text-gray-900 font-mono">{{ $device->id }}</dd>
                                </div>
                                <div>
                                    <dt class="text-sm font-medium text-gray-500">Dernière mise à jour</dt>
                                    <dd class="mt-1 text-sm text-gray-900">{{ $device->created_at->format('d/m/Y H:i:s') }}</dd>
                                </div>
                            </dl>
                        </div>
                    </div>
                </div>

                <!-- Statistics -->
                <div>
                    <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                        <div class="p-6 bg-white border-b border-gray-200">
                            <h3 class="text-lg leading-6 font-medium text-gray-900 mb-4">
                                <i class="fas fa-chart-bar mr-2"></i>
                                Statistiques
                            </h3>
                            <dl class="space-y-4">
                                <div>
                                    <dt class="text-sm font-medium text-gray-500">Total des rapports</dt>
                                    <dd class="mt-1 text-2xl font-semibold text-gray-900">{{ number_format($stats->total_reports) }}</dd>
                                </div>
                                <div>
                                    <dt class="text-sm font-medium text-gray-500">Premier rapport</dt>
                                    <dd class="mt-1 text-sm text-gray-900">
                                        {{ $stats->first_seen ? \Carbon\Carbon::parse($stats->first_seen)->format('d/m/Y H:i') : 'N/A' }}
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-sm font-medium text-gray-500">Dernier rapport</dt>
                                    <dd class="mt-1 text-sm text-gray-900">
                                        {{ $stats->last_seen ? \Carbon\Carbon::parse($stats->last_seen)->format('d/m/Y H:i') : 'N/A' }}
                                    </dd>
                                </div>
                                @if($stats->avg_battery)
                                <div>
                                    <dt class="text-sm font-medium text-gray-500">Batterie moyenne</dt>
                                    <dd class="mt-1 text-sm text-gray-900">{{ round($stats->avg_battery) }}%</dd>
                                </div>
                                <div>
                                    <dt class="text-sm font-medium text-gray-500">Batterie min/max</dt>
                                    <dd class="mt-1 text-sm text-gray-900">{{ $stats->min_battery }}% / {{ $stats->max_battery }}%</dd>
                                </div>
                                @endif
                                <div>
                                    <dt class="text-sm font-medium text-gray-500">Utilisateurs uniques</dt>
                                    <dd class="mt-1 text-sm text-gray-900">{{ $stats->unique_users }}</dd>
                                </div>
                                <div>
                                    <dt class="text-sm font-medium text-gray-500">Coopératives uniques</dt>
                                    <dd class="mt-1 text-sm text-gray-900">{{ $stats->unique_coops }}</dd>
                                </div>
                            </dl>
                        </div>
                    </div>
                </div>
            </div>

            <!-- History Table -->
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="px-6 py-4 bg-white border-b border-gray-200">
                    <h3 class="text-lg leading-6 font-medium text-gray-900">
                        <i class="fas fa-history mr-2"></i>
                        Historique des Rapports ({{ $history->total() }})
                    </h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th wire:click="sortBy('created_at')" 
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer hover:bg-gray-100">
                                    <div class="flex items-center space-x-1">
                                        <span>Date/Heure</span>
                                        @if($sortField === 'created_at')
                                            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20">
                                                @if($sortDirection === 'asc')
                                                    <path fill-rule="evenodd" d="M14.707 12.707a1 1 0 01-1.414 0L10 9.414l-3.293 3.293a1 1 0 01-1.414-1.414l4-4a1 1 0 011.414 0l4 4a1 1 0 010 1.414z" clip-rule="evenodd"/>
                                                @else
                                                    <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd"/>
                                                @endif
                                            </svg>
                                        @endif
                                    </div>
                                </th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Utilisateur
                                </th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Coopérative
                                </th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Batterie
                                </th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Signal
                                </th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Localisation
                                </th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Stockage
                                </th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Connexion
                                </th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Détails
                                </th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            @forelse($history as $record)
                                <tr class="hover:bg-gray-50">
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                        {{ $record->created_at->format('d/m/Y H:i:s') }}
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                        @if($record->user)
                                            {{ $record->user->lastname }} {{ $record->user->firstname }}
                                        @else
                                            <span class="text-gray-400">N/A</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                        @if($record->agribusiness)
                                            {{ $record->agribusiness->name }}
                                        @else
                                            <span class="text-gray-400">N/A</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                        @if($record->device_battery_level !== null)
                                            <div class="flex items-center">
                                                <div class="w-12 bg-gray-200 rounded-full h-2 mr-2">
                                                    <div class="h-2 rounded-full {{ $record->device_battery_level <= 15 ? 'bg-red-500' : ($record->device_battery_level <= 30 ? 'bg-yellow-500' : 'bg-green-500') }}" 
                                                         style="width: {{ min(100, $record->device_battery_level) }}%"></div>
                                                </div>
                                                <span class="text-xs">{{ $record->device_battery_level }}%</span>
                                            </div>
                                        @else
                                            <span class="text-gray-400">N/A</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                        @if($record->device_signal_power)
                                            {{ $record->device_signal_power }} dBm
                                        @else
                                            <span class="text-gray-400">N/A</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                        @if($record->device_location_lat && $record->device_location_long)
                                            <div class="text-xs">
                                                <div>{{ number_format($record->device_location_lat, 4) }}°N</div>
                                                <div>{{ number_format($record->device_location_long, 4) }}°E</div>
                                            </div>
                                        @else
                                            <span class="text-gray-400">N/A</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                        @if($record->device_available_storage && $record->device_total_storage)
                                            <div class="text-xs">
                                                <div>{{ round($record->device_available_storage / 1024 / 1024 / 1024, 1) }} GB libre</div>
                                                <div class="text-gray-400">/ {{ round($record->device_total_storage / 1024 / 1024 / 1024, 1) }} GB</div>
                                            </div>
                                        @else
                                            <span class="text-gray-400">N/A</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                        <div class="text-xs">
                                            @if($record->device_connextion_type)
                                                <div>{{ $record->device_connextion_type }}</div>
                                            @endif
                                            @if($record->device_operators)
                                                <div class="text-gray-400">{{ $record->device_operators }}</div>
                                            @endif
                                            @if(!$record->device_connextion_type && !$record->device_operators)
                                                <span class="text-gray-400">N/A</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 text-sm text-gray-500">
                                        <div class="text-xs space-y-1">
                                            @if($record->device_date_time)
                                                <div><span class="font-medium">Date appareil:</span> {{ $record->device_date_time->format('d/m/Y H:i') }}</div>
                                            @endif
                                            @if($record->device_time_zone)
                                                <div><span class="font-medium">Fuseau:</span> {{ $record->device_time_zone }}</div>
                                            @endif
                                            @if($record->device_phone_numbers && is_array($record->device_phone_numbers) && count($record->device_phone_numbers) > 0)
                                                <div><span class="font-medium">Tel:</span> {{ implode(', ', array_slice($record->device_phone_numbers, 0, 2)) }}{{ count($record->device_phone_numbers) > 2 ? '...' : '' }}</div>
                                            @endif
                                            @if($record->id)
                                                <div><span class="font-medium">ID:</span> <span class="font-mono">{{ substr($record->id, 0, 8) }}...</span></div>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="px-6 py-12 text-center text-sm text-gray-500">
                                        <div class="flex flex-col items-center">
                                            <i class="fas fa-inbox text-4xl text-gray-300 mb-4"></i>
                                            <p class="text-lg font-medium text-gray-900 mb-1">Aucun historique trouvé</p>
                                            <p class="text-gray-500">Aucun rapport n'a été trouvé pour ce terminal.</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                @if($history->hasPages())
                    <div class="bg-white px-4 py-4 border-t border-gray-200 sm:px-6">
                        {{ $history->links('livewire.partials.pagination') }}
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>