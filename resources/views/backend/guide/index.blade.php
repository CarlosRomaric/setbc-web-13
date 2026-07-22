@extends('backend.layouts.app')

@section('section-title')
    <b class="uppercase">Guide interactif</b>
@endsection

@section('content')
    <div class="py-4">
        <div class="flex justify-end pt-2 pb-4 gap-2">
            {{-- Ouvre le popup du formulaire, en mode « ajout » (sans id de question). --}}
            <a onclick="Livewire.emit('openModal', 'guide.create-guide-question')" class="btn-primary" style="cursor:pointer;">
                Ajouter une question <i class="fa fa-plus" aria-hidden="true"></i>
            </a>
        </div>

        @livewire('guide.guide-question-table')
    </div>
@endsection
