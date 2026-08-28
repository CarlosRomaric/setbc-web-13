@extends('backend.layouts.app')
@section('section-title') 
	<b class="uppercase my-5">{{ $path ?? ''}} Historique des réclamations</b>
@endsection
@section('content')
    <div class="py-5">
        <div class="flex justify-end gap-3 pt-2 pb-4">

            @if(in_array(auth()->user()->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR']))
            <button
                onclick="Livewire.emit('openModal', 'reclamation.create-reclamation')"
                type="button"
                class="inline-flex items-center px-6 py-3 text-sm font-bold whitespace-nowrap text-white transition-all duration-200 rounded-md shadow-sm btn-primary hover:bg-white hover:text-[#1d2939] hover:border-[#1d2939] border border-gray-400 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2"
            >
                <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                </svg>
                Ajouter une réclamation
            </button>
            @endif

            <button
                onclick="Livewire.emit('triggerExport')"
                type="button"
                class="inline-flex items-center px-6 py-3 text-sm font-bold whitespace-nowrap text-white transition-all duration-200 rounded-md shadow-sm btn-green hover:bg-white hover:text-[#678635] hover:border-[#678635] border border-gray-400 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2"
            >
                <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                </svg>
                Exporter
            </button>
        </div>
        @livewire('reclamation.reclamation-table')
    </div>
@endsection