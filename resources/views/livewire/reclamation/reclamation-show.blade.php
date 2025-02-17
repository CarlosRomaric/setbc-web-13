
<div class="w-full modal-lg z-50">
    <x-custom-modal
        formAction="false"
       
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-1 sm:px-6 sm:flex sm:flex-row-reverse"
    >
        <x-slot name="title">
            <span class="px-3">{{ __('Réclamation') }}</span>
           
        </x-slot>

        <x-slot name="content">
        
        <div style="
            max-width: 600px;
            margin: auto;
            background: #fff;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);">
            
            <!-- Logo Section -->
            <div style="text-align: center; margin-bottom: 20px;">
                <img src="{{ asset('assets/images/embleme_civ.png') }}" alt="Logo" style="width: 80px;">
                <h1 style="color: #1d2939; margin: 10px 0;">SETBC </h1>
            </div>
            
            <!-- Email Content -->
            <div style="line-height: 1.6; font-size: 16px;">

                <p style="margin-bottom: 20px;">
                    Réference : <strong>{{ $reference }}</strong>
                </p>

                <p style="margin-bottom: 20px;">
                    Bonjour,<br><br>
                    M. <strong>{{ $data['fullname'] }}</strong> a initié une réclamation. Vous trouverez ci-dessous les détails de cette demande :
                </p>

                <p>
                <p>
                    - <strong>Informations du démandeur :</strong><br>       
                    <strong class="ml-6">Nom :</strong> {{ $data['fullname'] }}<br>
                    <strong class="ml-6">Contact :</strong> {{ $data['contact'] }}<br>
                    <strong class="ml-6">Email :</strong> {{ $data['email'] }} <br><br>
                </p>
                </p>


                <p>
                    @switch($reclamation->canal)
                        @case('Magasin')
                          - <strong>Informations du Magasin :</strong><br>
                            <strong class="ml-6">Coopérative :</strong> {{ $data['cooperative'] }}<br>
                            <strong class="ml-6">Matricule Coopérative :</strong> {{ $data['matriculeCooperative'] }}<br>
                            <strong class="ml-6">Departement :</strong> {{ $data['departement'] }}<br>
                            <strong class="ml-6">Village :</strong> {{ $data['villageStorage'] }}<br>
                            <strong class="ml-6">Magasin :</strong> {{ $data['nameStorage'] }}<br>
                        @break

                        @case('Delegue')
                        <p>
                            <strong>Informations du délégué :</strong><br><br>

                            - <strong>Coopérative :</strong> {{ $data['cooperative'] }}<br>
                            - <strong>Matricule Coopérative :</strong> {{ $data['matriculeCooperative'] }}<br>
                            - <strong>Matricule :</strong> {{ $data['matriculeDelegue'] }}<br>
                            - <strong>Délégué :</strong> {{ $data['delegueFullname'] }}<br>
                            - <strong>Contact :</strong> {{ $data['contactDelegue'] }}
                        </p>
                        @break

                        @default
                            
                    @endswitch
                   

                </p>

                <!-- Additional Description -->
                <p style="margin-top: 20px;">
                    - <strong>Type de réclamation :</strong> {{ $data['objet'] }}<br><br>
                    - <strong>Description :</strong>{{ $data['description'] }}
                </p>

                <p style="margin-top: 30px;">Cordialement,</p>
            </div>
        </div>

        </x-slot>
		
        <x-slot name="buttons">

            <span class="mt-3 flex w-full rounded-md shadow-sm sm:mt-0 sm:w-auto">
                <button class="btn-cancel" wire:click="$emit('closeModal')" type="button">
                {{ __('Fermer') }}
                </button>
            </span> 
        </x-slot>

    </x-custom-modal>
</div>