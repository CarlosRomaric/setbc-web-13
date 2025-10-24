@extends('backend.layouts.app')

@section('content')
<div class="py-5">
    <div class="mb-4">
        <div class="flex justify-between items-center">
            <div>
                <h2 class="text-2xl font-bold mb-1">Agribusiness Statistics</h2>
                <p class="text-gray-600 mb-0">
                    Developer Dashboard - Campaign & Chargement Overview
                </p>
            </div>
        </div>
    </div>

    @if(!$currentYear)
        <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-4 mb-4">
            <p class="text-yellow-800">No active campaign year found.</p>
        </div>
    @else
        <!-- Campaign Info -->
        <div class="bg-blue-50 border border-blue-200 rounded-lg p-4 mb-4">
            <h3 class="text-lg font-semibold text-blue-900 mb-2">Current Campaign</h3>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <p class="text-sm text-blue-700">Campaign Year</p>
                    <p class="text-xl font-bold text-blue-900">{{ $currentYear->year_name }}</p>
                </div>
                <div>
                    <p class="text-sm text-blue-700">Speculation</p>
                    <p class="text-xl font-bold text-blue-900">{{ $currentYear->speculation->speculation_name ?? 'N/A' }}</p>
                </div>
                <div>
                    <p class="text-sm text-blue-700">Year ID</p>
                    <p class="text-xl font-bold text-blue-900">#{{ $currentYear->id }}</p>
                </div>
            </div>
        </div>

        <!-- Search Filter -->
        <div class="bg-white border border-gray-200 rounded-lg p-4 mb-4">
            <form method="GET" action="{{ route('agribusiness.stats') }}" class="flex gap-3 items-end">
                <div class="flex-1">
                    <label for="search" class="block text-sm font-medium text-gray-700 mb-1">
                        Search Cooperative
                    </label>
                    <input
                        type="text"
                        id="search"
                        name="search"
                        value="{{ $search ?? '' }}"
                        placeholder="Search by matricule or name..."
                        class="w-full px-4 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"
                    >
                </div>
                <div class="flex gap-2">
                    <button
                        type="submit"
                        class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-md font-medium">
                        <i class="fas fa-search"></i> Search
                    </button>
                    @if($search)
                        <a
                            href="{{ route('agribusiness.stats') }}"
                            class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-md font-medium">
                            <i class="fas fa-times"></i> Clear
                        </a>
                    @endif
                </div>
            </form>
        </div>

        <!-- Top Agribusinesses -->
        <div class="bg-white border border-gray-200 rounded-lg">
            <div class="bg-gray-100 px-4 py-3 border-b border-gray-200 rounded-t-lg">
                <h3 class="text-lg font-semibold"><i class="fas fa-chart-bar"></i> Top 50 Agribusinesses by Purchase Weight</h3>
                <p class="text-sm text-gray-600 mt-1">
                    Campaign: {{ $currentYear->year_name }}
                    @if($search)
                        <span class="text-blue-600 font-medium"> - Filtered by: "{{ $search }}"</span>
                    @endif
                </p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Rank</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Code</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Name</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Delegation</th>
                            <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Purchase Weight (kg)</th>
                            <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Chargement Weight (kg)</th>
                            <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Charged %</th>
                            <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        @forelse($topAgribusinesses as $index => $agribusiness)
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-3 text-sm font-medium text-gray-900">
                                    @if($index < 3)
                                        <span class="inline-flex items-center justify-center h-6 w-6 rounded-full
                                            {{ $index === 0 ? 'bg-yellow-400 text-yellow-900' : '' }}
                                            {{ $index === 1 ? 'bg-gray-300 text-gray-900' : '' }}
                                            {{ $index === 2 ? 'bg-orange-400 text-orange-900' : '' }}">
                                            {{ $index + 1 }}
                                        </span>
                                    @else
                                        {{ $index + 1 }}
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-sm text-gray-900 font-mono">{{ $agribusiness->reference }}</td>
                                <td class="px-4 py-3 text-sm text-gray-900">{{ $agribusiness->name }}</td>
                                <td class="px-4 py-3 text-sm text-gray-600">{{ $agribusiness->delegation_name ?? 'N/A' }}</td>
                                <td class="px-4 py-3 text-sm text-gray-900 text-right font-semibold">{{ number_format($agribusiness->total_purchase_weight_kg, 2) }}</td>
                                <td class="px-4 py-3 text-sm text-gray-900 text-right font-semibold">{{ number_format($agribusiness->total_chargement_weight_kg, 2) }}</td>
                                <td class="px-4 py-3 text-sm text-center">
                                    @php
                                        $chargedPercentage = $agribusiness->total_purchase_weight_kg > 0
                                            ? ($agribusiness->total_chargement_weight_kg / $agribusiness->total_purchase_weight_kg) * 100
                                            : 0;
                                    @endphp
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium
                                        {{ $chargedPercentage >= 100 ? 'bg-green-100 text-green-800' : '' }}
                                        {{ $chargedPercentage >= 50 && $chargedPercentage < 100 ? 'bg-yellow-100 text-yellow-800' : '' }}
                                        {{ $chargedPercentage < 50 ? 'bg-red-100 text-red-800' : '' }}">
                                        {{ number_format($chargedPercentage, 2) }}%
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-sm text-center">
                                    <a href="/admin/resources/agribusinesses/{{ $agribusiness->id }}"
                                       class="text-blue-600 hover:text-blue-800 mr-2"
                                       title="View in Nova">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a href="/admin/cooperative/{{ $agribusiness->id }}/monitoring-activities"
                                       class="text-green-600 hover:text-green-800"
                                       title="View Monitoring">
                                        <i class="fas fa-chart-line"></i>
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-4 py-8 text-center text-gray-500">
                                    No agribusiness data found for this campaign.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
@endsection
