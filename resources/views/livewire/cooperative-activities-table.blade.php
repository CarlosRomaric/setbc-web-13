<div>
    {{-- Filters Section --}}
    <div class="bg-gray-50 border border-gray-200 rounded-lg mb-4">
        <div class="bg-gray-100 px-4 py-3 border-b border-gray-200 rounded-t-lg">
            <div class="flex justify-between items-center">
                <h5 class="text-lg font-semibold"><i class="fas fa-filter"></i> Filters</h5>
                <button wire:click="resetFilters" class="bg-gray-500 hover:bg-gray-600 text-white px-3 py-1 rounded text-sm">
                    <i class="fas fa-redo"></i> Reset Filters
                </button>
            </div>
        </div>
        <div class="p-4">
            <div class="grid grid-cols-1 md:grid-cols-6 gap-4">
                {{-- Activity Type --}}
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Activity Type</label>
                    <select wire:model="activityType" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm">
                        <option value="">All Types</option>
                        <option value="DELEGUE_LOGIN">Connexion Délégué</option>
                        <option value="BO_LOGIN">Connexion BO</option>
                        <option value="SYSTEM_PING">Ping Système</option>
                        <option value="SYNC_FARMERS">Sync Producteurs</option>
                        <option value="SYNC_PAYMENTS">Sync Paiements</option>
                        <option value="SYNC_SEALEDS">Sync Scellés</option>
                        <option value="PURCHASE_ONLINE">Achat Online</option>
                        <option value="PURCHASE_OFFLINE">Achat Offline</option>
                        <option value="PURCHASE_SMS">Achat SMS</option>
                        <option value="GENERIC_API_REQUEST">API Request</option>
                        <option value="GENERIC_WEB_REQUEST">Web Request</option>
                    </select>
                </div>

                {{-- Status --}}
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
                    <select wire:model="status" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm">
                        <option value="">All Status</option>
                        <option value="success">Success</option>
                        <option value="failed">Failed</option>
                        <option value="pending">Pending</option>
                    </select>
                </div>

                {{-- User --}}
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">User</label>
                    <select wire:model="userId" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm">
                        <option value="">All Users</option>
                        @foreach($users as $user)
                            <option value="{{ $user->id }}">{{ $user->name }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- Date From --}}
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Date From</label>
                    <input type="date" wire:model="dateFrom" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm">
                </div>

                {{-- Date To --}}
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Date To</label>
                    <input type="date" wire:model="dateTo" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm">
                </div>

                {{-- Path --}}
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Path/Route</label>
                    <input type="text" wire:model.debounce.500ms="path" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm" placeholder="e.g., /api/v1/purchase">
                </div>

                {{-- Method --}}
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">HTTP Method</label>
                    <select wire:model="method" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm">
                        <option value="">All Methods</option>
                        <option value="GET">GET</option>
                        <option value="POST">POST</option>
                        <option value="PUT">PUT</option>
                        <option value="DELETE">DELETE</option>
                    </select>
                </div>

                {{-- Sealed Number --}}
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Sealed Number</label>
                    <input type="text" wire:model.debounce.500ms="sealedNumber" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm">
                </div>

                {{-- Farmer ID --}}
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Farmer ID</label>
                    <input type="text" wire:model.debounce.500ms="farmerId" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm">
                </div>

                {{-- Response Message --}}
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Response Message</label>
                    <input type="text" wire:model.debounce.500ms="responseMessage" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm" placeholder="Search in response...">
                </div>
            </div>

            {{-- Generic JSON Search Section --}}
            <div class="mt-4 pt-4 border-t border-gray-200">
                <h6 class="text-sm font-semibold text-gray-700 mb-3">
                    <i class="fas fa-code"></i> Advanced JSON Search
                    <span class="text-xs font-normal text-gray-500 ml-2">(Search any key in activity_input or activity_output)</span>
                </h6>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    {{-- Activity Input JSON Search --}}
                    <div class="bg-blue-50 p-3 rounded border border-blue-200">
                        <label class="block text-sm font-medium text-blue-900 mb-2">
                            <i class="fas fa-arrow-right"></i> Search in Activity Input
                        </label>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <input type="text" wire:model.debounce.500ms="jsonInputKey"
                                    class="w-full px-3 py-2 border border-blue-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm"
                                    placeholder="JSON Key (e.g., parameters.user_id)">
                                <p class="text-xs text-gray-600 mt-1">Examples: method, parameters.farmer_id, route</p>
                            </div>
                            <div>
                                <input type="text" wire:model.debounce.500ms="jsonInputValue"
                                    class="w-full px-3 py-2 border border-blue-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm"
                                    placeholder="Value to search">
                            </div>
                        </div>
                    </div>

                    {{-- Activity Output JSON Search --}}
                    <div class="bg-green-50 p-3 rounded border border-green-200">
                        <label class="block text-sm font-medium text-green-900 mb-2">
                            <i class="fas fa-arrow-left"></i> Search in Activity Output
                        </label>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <input type="text" wire:model.debounce.500ms="jsonOutputKey"
                                    class="w-full px-3 py-2 border border-green-300 rounded-md focus:outline-none focus:ring-2 focus:ring-green-500 text-sm"
                                    placeholder="JSON Key (e.g., error.code)">
                                <p class="text-xs text-gray-600 mt-1">Examples: message, status_code, error.message</p>
                            </div>
                            <div>
                                <input type="text" wire:model.debounce.500ms="jsonOutputValue"
                                    class="w-full px-3 py-2 border border-green-300 rounded-md focus:outline-none focus:ring-2 focus:ring-green-500 text-sm"
                                    placeholder="Value to search">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Export Section --}}
    <div class="bg-white border border-gray-200 rounded-lg mb-4">
        <div class="p-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-lg"><strong>{{ $activities->total() }}</strong> activities found</p>
                </div>
                <div>
                    <button onclick="exportActivities()" class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded text-sm">
                        <i class="fas fa-download"></i> Export to JSON
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Activities Table --}}
    <div class="bg-white border border-gray-200 rounded-lg">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider w-16">ID</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Activity Type</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">User</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider w-24">Status</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider w-48">Date/Time</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider w-20">Actions</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    @forelse($activities as $activity)
                        <tr class="hover:bg-gray-50">
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">{{ $activity->id }}</td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-blue-100 text-blue-800">
                                    {{ $activity->activity_type }}
                                </span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @if($activity->user)
                                    <div>
                                        <div class="text-sm font-medium text-gray-900">{{ $activity->user->name }}</div>
                                        <div class="text-sm text-gray-500">{{ $activity->user->email }}</div>
                                    </div>
                                @else
                                    <span class="text-sm text-gray-500">N/A</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @if($activity->status === 'success')
                                    <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-green-100 text-green-800">Success</span>
                                @elseif($activity->status === 'failed')
                                    <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-red-100 text-red-800">Failed</span>
                                @else
                                    <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-yellow-100 text-yellow-800">Pending</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                {{ $activity->created_at->format('d/m/Y H:i:s') }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                <button class="text-blue-600 hover:text-blue-800 bg-blue-50 hover:bg-blue-100 px-3 py-1 rounded"
                                        onclick="showActivityDetails({{ $activity->id }})"
                                        title="View Details">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-8 text-center text-gray-500">
                                No activities found
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($activities->hasPages())
            <div class="bg-gray-50 px-6 py-3 border-t border-gray-200">
                {{ $activities->links() }}
            </div>
        @endif
    </div>
</div>
