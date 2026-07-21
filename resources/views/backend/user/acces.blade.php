@extends('backend.layouts.app')
@section('section-title') <b class="uppercase">Modification de mot de passe</b>  @endsection
@section('content')

    @if(session()->has('message'))
        <div class="alert alert-success">
            {{ session()->get('message') }}
        </div>
    @elseif(session()->has('error'))
        <div class="alert alert-danger">
            {{ session()->get('error') }}
        </div>
    @endif

    {{--
        La longueur affichée est celle que le serveur applique réellement : on la
        lit dans PasswordPolicy plutôt que de la réécrire ici. Si un jour la
        politique passe à 12 caractères, ce texte suivra tout seul.

        Auparavant, cette page définissait « $char = 8 » et le postait au serveur
        dans un champ CACHÉ, qui s'en servait comme longueur minimale. La règle de
        sécurité était donc dictée par le navigateur — voir l'explication complète
        dans UserController::update_password. Le champ a été supprimé.
    --}}
    <div class="alert alert-info" style="background: #063844;color: #fff;">
       Le mot de passe doit comporter : <br> - Au moins <b>{{ \App\Services\Auth\PasswordPolicy::MIN_LENGTH }} caractères</b> <br> - Inclure au moins <b>une lettre majuscule</b>, <b>une lettre minuscule</b> <br> - <b>Un chiffre</b>.
    </div>

    <form method="post">
        @csrf
        <div style="padding-top:30px" class="grid gap-4 sm:grid-cols-2 sm:gap-6">

            <div class="w-full px-3 mb-6 md:mb-0" x-data="{ showPassword: false }">
                <label class="block mb-2 text-xs font-bold tracking-wide text-gray-700 uppercase" for="older_password">
                    Ancien mot de passe
                </label>
                <div class="relative">
                    <input required
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('older_password') ? ' border-red-500' : '' }} rounded
                                py-3 px-4 pr-10 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="older_password"
                        name="older_password" id="older_password" :type="showPassword ? 'text' : 'password'" placeholder="Mot de passe">
                    <button type="button" @click="showPassword = !showPassword" 
                            class="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-600 hover:text-gray-800">
                        <svg x-show="!showPassword" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                        </svg>
                        <svg x-show="showPassword" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.878 9.878L3 3m6.878 6.878L21 21"/>
                        </svg>
                    </button>
                </div>
                @error('password')
                <p class="text-sm text-red-500">{{ $message }}</p>
                @enderror
            </div>
            <div class="w-full px-3 mb-6 md:mb-0" x-data="{ showPassword: false }">
                <label class="block mb-2 text-xs font-bold tracking-wide text-gray-700 uppercase" for="password">
                    Nouveau mot de passe
                </label>
                <div class="relative">
                    <input required
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('password') ? ' border-red-500' : '' }} rounded
                                py-3 px-4 pr-10 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="password"
                        name="password" id="password" :type="showPassword ? 'text' : 'password'" placeholder="Mot de passe">
                    <button type="button" @click="showPassword = !showPassword" 
                            class="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-600 hover:text-gray-800">
                        <svg x-show="!showPassword" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                        </svg>
                        <svg x-show="showPassword" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.878 9.878L3 3m6.878 6.878L21 21"/>
                        </svg>
                    </button>
                </div>
                @error('password')
                <p class="text-sm text-red-500">{{ $message }}</p>
                @enderror
            </div>
            <div class="w-full px-3 mb-6 md:mb-0" x-data="{ showPassword: false }">
                <label class="block mb-2 text-xs font-bold tracking-wide text-gray-700 uppercase" for="password_confirmation">
                    Confirmation du nouveau mot de passe
                </label>
                <div class="relative">
                    <input required
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('password_confirmation') ? ' border-red-500' : '' }} rounded
                                py-3 px-4 pr-10 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="password_confirmation"
                        name="password_confirmation" id="password_confirmation" :type="showPassword ? 'text' : 'password'" placeholder="Confirmation du mot de passe">
                    <button type="button" @click="showPassword = !showPassword" 
                            class="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-600 hover:text-gray-800">
                        <svg x-show="!showPassword" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                        </svg>
                        <svg x-show="showPassword" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.878 9.878L3 3m6.878 6.878L21 21"/>
                        </svg>
                    </button>
                </div>
                @error('password_confirmation')
                <p class="text-sm text-red-500">{{ $message }}</p>
                @enderror
            </div> <br>
            <div class="w-full px-3 mb-6 md:mb-0">
                <button class="btn-primary btn btn-block" style="width:100%"  type="submit">
                    {{ __('Enregistrer') }}
                </button>
            </div>
        </div>
    </form>

@endsection
