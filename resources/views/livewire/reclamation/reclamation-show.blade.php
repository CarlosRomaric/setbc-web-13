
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
                    <br>
                    {{ $reclamation->canal }}
                </p>

                <p style="margin-bottom: 20px;">
                    Bonjour,<br><br>
                    M. <strong>{{ $data['fullname'] }}</strong> a initié une réclamation. Vous trouverez ci-dessous les détails de cette demande :
                </p>

                <p>Canal: {{ $reclamation->canal }}</p>
                <p>
                    - <strong>Informations Initiateur :</strong><br>
                    <strong class="ml-6">Nom :</strong> {{ $data['fullname'] }}<br>
                    <strong class="ml-6">Contact :</strong> {{ $data['contact'] }}<br>
                    <strong class="ml-6">Email :</strong> {{ $data['email'] }} <br><br>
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
                         - <strong>Informations du délégué :</strong><br>

                            <strong class="ml-5">Coopérative :</strong> {{ $data['cooperative'] }}<br>
                            <strong class="ml-5">Matricule Coopérative :</strong> {{ $data['matriculeCooperative'] }}<br>
                            <strong class="ml-5">Matricule :</strong> {{ $data['matriculeDelegue'] }}<br>
                            <strong class="ml-5">Délégué :</strong> {{ $data['delegueFullname'] }}<br>
                            <strong class="ml-5">Contact :</strong> {{ $data['contactDelegue'] }}
                        </p>
                        @break

                        @case('Chargement')

                        <p>
                          - <strong class="">Informations du chargement :</strong><br>

                            <strong class="ml-5">Référence du chargement :</strong> {{ $data['referenceChargement'] }}<br>
                            <strong class="ml-5">Quantité demandé :</strong> {{ $data['poids'] }} kg<br>
                            <strong class="ml-5">Statut :</strong> {{ $data['statut'] }}<br>
                            <strong class="ml-5">Produit :</strong> {{ $data['produit'] }}<br>
                            <strong class="ml-5">Magasin :</strong> {{ $data['storage'] }}<br>
                            <strong class="ml-5">Matricule Coopérative :</strong> {{ $data['matriculeCooperative'] }}<br>
                            <strong class="ml-5">cooperative :</strong> {{ $data['cooperative'] }}<br>

                        </p>
                        @break

                        @case('Gestionnaire de chargement')

                        <p>
                            - <strong>Informations du  Gestionnaire de chargement :</strong><br>

                              <strong class="ml-5">Matricule:</strong> {{ $data['matriculeAdg'] }} <br>
                              <strong class="ml-5">Gestionnaire de chargement :</strong> {{ $data['adgFullname'] }}<br>
                              <strong class="ml-5">Contact :</strong> {{ $data['contactAdg'] }}<br>
                              <strong class="ml-5">Matricule Coopérative :</strong> {{ $data['matriculeCooperative'] }}<br>
                              <strong class="ml-5">cooperative :</strong> {{ $data['cooperative'] }}<br>

                        </p>

                        @break

                        @case('Administration')
                        <p>
                            -<strong>Informations de l'utilisateur :</strong><br>

                             <strong class="ml-5">Matricule:</strong> {{ $data['matriculeUser'] }} <br>
                             <strong class="ml-5">Gestionnaire de chargement :</strong> {{ $data['userFullname'] }}<br>
                             <strong class="ml-5">Contact :</strong> {{ $data['contactUser'] }}<br>
                             <strong class="ml-5">Matricule Coopérative :</strong> {{ $data['matriculeCooperative'] }}<br>
                             <strong class="ml-5">cooperative :</strong> {{ $data['cooperative'] }}<br>

                        </p>
                        @break

                        @case('Historique des achats')
                        @if(!empty($data['motif']))
                        <p>- <strong>Motif :</strong> {{ $data['motif'] }}</p>
                        @endif
                        <p>
                            - <strong>Informations sur la transaction :</strong><br>

                             <strong class="ml-5">Référence transaction :</strong> {{ $data['reference'] }}<br>
                             <strong class="ml-5">Date de la transaction :</strong> {{ $data['dateTransaction'] }}<br>
                             <strong class="ml-5">Produit :</strong> {{ $data['produit'] }} <br>
                             <strong class="ml-5">Poids :</strong> {{ $data['poids'] }} kg<br>
                             <strong class="ml-5">Mode d'achat :</strong> {{ $data['modeAchat'] }} <br>
                             <strong class="ml-5">Type d'achat :</strong> {{ $data['typeAchat'] }} <br><br>
                        </p>
                        <p>
                            - <strong>Informations du producteur :</strong><br>

                             <strong class="ml-5">Matricule :</strong> {{ $data['matriculeProducteur'] }}<br>
                             <strong class="ml-5">Producteur :</strong> {{ $data['producteur'] }}<br>
                             <strong class="ml-5">Contact :</strong> {{ $data['contactProducteur'] }}<br><br>
                        </p>
                        <p>
                            - <strong>Informations du délégué :</strong><br>

                             <strong class="ml-5">Matricule :</strong> {{ $data['matriculeDelegue'] }}<br>
                             <strong class="ml-5">Délégué :</strong> {{ $data['delegue'] }}<br>
                             <strong class="ml-5">Contact :</strong> {{ $data['contactDelegue'] }}
                        </p>
                        @break

                        @case('Rechargement')

                        <p>
                            - <strong>Informations du Rechargement :</strong><br>
                              <strong class="ml-5">Référence du Rechargement :</strong> {{ $data['referenceRechargement'] }}<br>
                              <strong class="ml-5">Montant du Rechargement :</strong> {{ $data['montant'] }} FCFA<br>
                              <strong class="ml-5">Date du Rechargement :</strong> {{ $data['dateRechargement'] }}<br>
                              <strong class="ml-5">Coopérative :</strong> {{ $data['cooperative'] }}<br>
                              <strong class="ml-5">Matricule Coopérative :</strong> {{ $data['matriculeCooperative'] }}<br>

                        </p>

                        @break

                        @case('Rechargement POS')

                        <p>
                            - <strong>Informations du Rechargement :</strong><br>

                            <strong class="ml-5">Coopérative :</strong> {{ $data['cooperative'] }}<br>
                            <strong class="ml-5">Matricule Coopérative :</strong> {{ $data['matriculeCooperative'] }}<br>

                        </p>

                        @break


                        @case('Paiement en Attente')
                        @if(!empty($data['motif']))
                        <p>- <strong>Motif :</strong> {{ $data['motif'] }}</p>
                        @endif
                        <p>
                            - <strong>Informations sur la transaction :</strong><br>

                             <strong class="ml-5">Référence transaction :</strong> {{ $data['reference'] }}<br>
                             <strong class="ml-5">Date de la transaction :</strong> {{ $data['dateTransaction'] }}<br>
                             <strong class="ml-5">Produit :</strong> {{ $data['produit'] }} <br>
                             <strong class="ml-5">Poids :</strong> {{ $data['poids'] }} kg<br>
                             <strong class="ml-5">Mode d'achat :</strong> {{ $data['modeAchat'] }} <br>
                             <strong class="ml-5">Type d'achat :</strong> {{ $data['typeAchat'] }} <br><br>
                        </p>
                        <p>
                            - <strong>Informations du producteur :</strong><br>

                             <strong class="ml-5">Matricule :</strong> {{ $data['matriculeProducteur'] }}<br>
                             <strong class="ml-5">Producteur :</strong> {{ $data['producteur'] }}<br>
                             <strong class="ml-5">Contact :</strong> {{ $data['contactProducteur'] }}<br><br>
                        </p>
                        <p>
                            - <strong>Informations du délégué :</strong><br>

                             <strong class="ml-5">Matricule :</strong> {{ $data['matriculeDelegue'] }}<br>
                             <strong class="ml-5">Délégué :</strong> {{ $data['delegue'] }}<br>
                             <strong class="ml-5">Contact :</strong> {{ $data['contactDelegue'] }}
                        </p>
                        @break

                        @case('Dépôt Vente')
                        @if(!empty($data['motif']))
                        <p>- <strong>Motif :</strong> {{ $data['motif'] }}</p>
                        @endif
                        <p style="margin-top: 16px;">
                            - <strong>Informations sur la transaction :</strong><br>
                            <strong class="ml-5">Référence :</strong> {{ $data['reference'] }}<br>
                            <strong class="ml-5">Date de la transaction :</strong> {{ $data['dateTransaction'] }}<br>
                            <strong class="ml-5">Date d'échéance :</strong> {{ $data['dateEcheance'] }}<br>
                            <strong class="ml-5">Produit :</strong> {{ $data['produit'] }}<br>
                            <strong class="ml-5">Montant :</strong> {{ $data['montant'] }} FCFA<br>
                            <strong class="ml-5">Poids :</strong> {{ $data['poids'] }} kg<br>
                        </p>
                        <p style="margin-top: 16px;">
                            - <strong>Informations du producteur :</strong><br>
                            <strong class="ml-5">Matricule :</strong> {{ $data['matriculeProducteur'] }}<br>
                            <strong class="ml-5">Producteur :</strong> {{ $data['producteur'] }}<br>
                            <strong class="ml-5">Contact :</strong> {{ $data['contactProducteur'] }}<br>
                        </p>
                        <p style="margin-top: 16px;">
                            - <strong>Informations du délégué :</strong><br>
                            <strong class="ml-5">Matricule :</strong> {{ $data['matriculeDelegue'] }}<br>
                            <strong class="ml-5">Délégué :</strong> {{ $data['delegue'] }}<br>
                            <strong class="ml-5">Contact :</strong> {{ $data['contactDelegue'] }}<br>
                        </p>
                        @break

                        @case('BO Reclamation')
                        <p>
                            - <strong>Informations de la coopérative :</strong><br>
                            <strong class="ml-5">Coopérative :</strong> {{ $data['cooperative'] }}<br>
                            <strong class="ml-5">Matricule :</strong> {{ $data['matriculeCoop'] }}<br>
                            <strong class="ml-5">Département :</strong> {{ $data['departement'] }}<br>
                            <strong class="ml-5">Délégation :</strong> {{ $data['delegation'] }}<br><br>
                        </p>
                        @if(!empty($data['motif']))
                        <p>- <strong>Motif :</strong> {{ $data['motif'] }}</p>
                        @endif
                        @break

                        @default

                    @endswitch


                </p>
                </p>

                <!-- Additional Description -->
                <div style="margin-top: 20px;">
                    - <strong>Type de réclamation :</strong> {{ $data['objet'] }}<br><br>
                    <div class="flex mt-5">
                        - <strong class="w-1/4 ml-2">Description :</strong>
                        <span class="w-3/4">{{ $data['description'] }}</span>
                    </div>
                </div>

                @if(!empty($reclamation->attachment))
                <div style="margin-top: 20px;">
                    - <strong>Pièce jointe :</strong>
                    @if(!empty($data['attachmentPath']))
                        <a href="{{ asset('storage/' . $data['attachmentPath']) }}" target="_blank" class="text-blue-600 underline ml-1">
                            {{ $reclamation->attachment }}
                        </a>
                    @else
                        <span class="ml-1">{{ $reclamation->attachment }}</span>
                    @endif
                </div>
                @endif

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
