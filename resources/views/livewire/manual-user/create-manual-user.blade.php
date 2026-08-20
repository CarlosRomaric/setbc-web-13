<div class="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse"
    >
        <x-slot name="title">
            <span class="px-3">{{ $editingId ? __('Modifier le guide') : __('Déposer un guide') }}</span>
        </x-slot>

        <x-slot name="content">
            <p class="text-sm text-gray-500 mb-5 px-3">
                Un document <b>au format PDF</b> mis à disposition des utilisateurs autorisés :
                manuel de prise en main, mode opératoire, note de version.
            </p>

            {{-- Titre --}}
            <div class="w-full px-3 mb-6">
                <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="title">
                    Titre <span class="text-red-500">*</span>
                </label>
                <input type="text" wire:model.defer="title" id="title" maxlength="190"
                    placeholder="Manuel du délégué — version 3"
                    class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('title') ? ' border-red-500' : '' }} rounded py-3 px-4 leading-tight focus:outline-none focus:bg-white">
                @error('title') <p class="text-red-500 text-sm mt-1">{{ $message }}</p> @enderror
            </div>

            {{-- Description --}}
            <div class="w-full px-3 mb-6">
                <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="description">
                    Description
                </label>
                <textarea wire:model.defer="description" id="description" rows="3" maxlength="1000"
                    placeholder="À qui s'adresse ce guide, ce qu'il couvre."
                    class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('description') ? ' border-red-500' : '' }} rounded py-3 px-4 leading-tight focus:outline-none focus:bg-white"></textarea>
                <p class="text-xs text-gray-400 mt-1">Facultatif. Affichée dans la liste, sous le titre.</p>
                @error('description') <p class="text-red-500 text-sm mt-1">{{ $message }}</p> @enderror
            </div>

            {{-- Le fichier --}}
            <div class="w-full px-3 mb-2">
                <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="document">
                    Fichier PDF @unless($editingId) <span class="text-red-500">*</span> @endunless
                </label>

                @if ($editingId && $currentFileName)
                    {{-- À l'édition, on rappelle le fichier déjà en place : sans ce
                         rappel, le champ vide laisse croire qu'il a été perdu. --}}
                    <p class="text-sm text-gray-600 mb-2">
                        Fichier actuel : <b>{{ $currentFileName }}</b>
                        <span class="text-gray-400">— laissez vide pour le conserver.</span>
                    </p>
                @endif

                {{-- ⚠️ x-data / x-on:livewire-upload-error : LE SEUL ENDROIT OÙ
                     L'ÉCHEC D'UN ENVOI SE VOIT.

                     Quand le fichier dépasse ce que le serveur accepte, il est
                     rejeté AVANT d'arriver au composant : côté serveur, le champ
                     est simplement vide, indiscernable d'un utilisateur qui
                     n'aurait rien choisi. Livewire, lui, émet cet événement dans
                     le navigateur au moment de l'échec. C'est la seule occasion
                     de dire ce qui s'est réellement passé, au moment où ça se
                     passe — au lieu d'attendre le clic sur « Déposer » pour
                     afficher un message trompeur. --}}
                <div x-data="{ uploadFailed: false }"
                     x-on:livewire-upload-error="uploadFailed = true"
                     x-on:livewire-upload-start="uploadFailed = false">

                    <input type="file" wire:model="document" id="document" accept="application/pdf"
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('document') ? ' border-red-500' : '' }} rounded py-3 px-4 leading-tight focus:outline-none focus:bg-white">

                    <p class="text-xs text-gray-400 mt-1">
                        Format PDF uniquement, <b>{{ $maxMegabytes }} Mo au maximum</b>.
                    </p>

                    @if ($cappedByServer)
                        {{-- La limite affichée n'est pas celle de l'application :
                             c'est le serveur qui bride. Le dire ici évite à un
                             administrateur de chercher dans le .env une valeur
                             qui n'y changera rien. --}}
                        <p class="text-xs text-gray-500 mt-1">
                            Cette limite est imposée par le serveur (<code>upload_max_filesize</code> dans
                            son php.ini), et non par l'application : la relever demande une intervention
                            technique.
                        </p>
                    @endif

                    {{-- L'envoi d'un PDF de plusieurs mégaoctets n'est pas instantané.
                         Sans ce témoin, l'utilisateur clique une deuxième fois en
                         croyant que rien ne s'est passé. --}}
                    <div wire:loading wire:target="document" class="text-sm text-gray-500 mt-2">
                        <i class="fa fa-spinner fa-spin" aria-hidden="true"></i> Envoi du fichier en cours…
                    </div>

                    <p x-show="uploadFailed" x-cloak class="text-red-500 text-sm mt-2">
                        Ce fichier n'a pas pu être envoyé : il dépasse {{ $maxMegabytes }} Mo.
                        Choisissez-en un plus léger.
                    </p>

                    @error('document') <p class="text-red-500 text-sm mt-1">{{ $message }}</p> @enderror
                </div>
            </div>
        </x-slot>

        <x-slot name="buttons">
            <span class="flex w-full rounded-md shadow-sm sm:ml-3 sm:w-auto">
                {{-- Désactivé pendant l'envoi du fichier : enregistrer avant la fin
                     de l'envoi produirait une erreur de validation incompréhensible. --}}
                <button class="btn-primary" wire:click="save" type="button"
                        wire:loading.attr="disabled" wire:target="document,save">
                    {{ $editingId ? __('Enregistrer les modifications') : __('Déposer le guide') }}
                </button>
            </span>
            <span class="mt-3 flex w-full rounded-md shadow-sm sm:mt-0 sm:w-auto">
                <button class="btn-cancel" wire:click="$emit('closeModal')" type="button">
                    {{ __('Annuler') }}
                </button>
            </span>
        </x-slot>
    </x-custom-modal>
</div>
