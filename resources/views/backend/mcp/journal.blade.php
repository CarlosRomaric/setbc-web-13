@extends('backend.layouts.app')

@section('section-title')
    <b class="uppercase">Journal MCP</b>
@endsection

@section('content')
    <div class="py-4">
        <div class="mb-4 p-4 rounded" style="background:#f2f5f6; border-left:4px solid #678635;">
            <p class="text-sm text-gray-700">
                Chaque appel de Claude au serveur MCP — refus compris — avec la demande et la réponse
                <b>complètes</b>. Les réponses contiennent des <b>données personnelles</b> : ne les copiez pas
                hors du back-office.
            </p>
        </div>

        @livewire('mcp.journal')
    </div>
@endsection
