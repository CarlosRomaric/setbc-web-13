@extends('backend.layouts.app')

@section('section-title')
    <b class="uppercase">Connexions MCP</b>
@endsection

@section('content')
    <div class="py-4">
        <div class="mb-4 p-4 rounded" style="background:#f2f5f6; border-left:4px solid #678635;">
            <p class="text-sm text-gray-700">
                Les accès ouverts à <b>Claude</b> (claude.ai, Claude Desktop, Claude Code) pour interroger les
                données SETBC <b>en votre nom</b>. Pour en ouvrir un, ajoutez dans Claude le connecteur
                <code>{{ config('mcp.base_url') }}/mcp</code> et connectez-vous avec votre compte SETBC.
            </p>
            <p class="text-sm text-gray-600 mt-2">
                <b>Retirer</b> coupe l'accès au prochain appel de Claude. Chaque question et chaque réponse sont
                enregistrées dans le journal MCP.
            </p>
        </div>

        @livewire('mcp.connections')
    </div>
@endsection
