<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ config('app.name') }}@yield('title')</title>

    <link rel="shortcut icon" type="image/png" href="{{ asset('assets/images/favicon.png') }}" alt="banner" />
    <meta name="csrf_token" content="{{ csrf_token() }}" id="csrf_token" data-turbolinks-permanent>

    <link href="{{ asset('css/app.css').'?asset_version='.config('app.asset_version') }}" rel="stylesheet">
    <link href="{{ asset('assets/css/font-awesome-all.min.css').'?asset_version='.config('app.asset_version') }}" rel="stylesheet" />
	{{-- Select2 et SweetAlert sont servis depuis public/assets/vendor/, JAMAIS depuis
	     le CDN jsdelivr : le réseau de l'entreprise coupe ce domaine. Voir
	     tests/Feature/Layout/AssetsLocauxGabaritAdministrationTest.php. --}}
	<link href="{{ asset('assets/vendor/select2-4.1.0-rc.0/css/select2.min.css').'?asset_version='.config('app.asset_version') }}" rel="stylesheet" />
	<script src="{{ asset('assets/vendor/select2-4.1.0-rc.0/js/select2.min.js').'?asset_version='.config('app.asset_version') }}"></script>

    @livewireStyles
    <style>
		@media (min-width: 768px) {
			.md\:px-6 {
    			padding-left: 1rem;
    			padding-right: 1rem;
			}
		}

		td {
        	font-weight:bolder;
        }

        [x-cloak] { display: none !important; }
        .text-gray-500 {
    		color: #000 !important;
    		font-weight: bolder;
		}
		.btn-green {
        	background: #678635;
    		color: #f9fafb;
        	font-size:12px
        }
        .btn-red {
        	background: #dc2626;
    		color: #f9fafb;
        	font-size:12px
        }
        .btn-red:hover {
    		color: #dc2626;
        }
		.btn-green:hover {
    		color: #678635;
        }
        .md\:py-4 {
            padding-top: 1rem;
            padding-bottom: 1rem;
            font-size: 1rem;
            text-transform: uppercase;
        }
        .swal-button {
            background-color: #042229;
            color: #fff;
            border: none;
            box-shadow: none;
            border-radius: 5px;
            font-weight: 600;
            font-size: 14px;
            padding: 10px 24px;
            margin: 0;
            cursor: pointer;
        }
        .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 26px;
            position: absolute;
            top: 1px;
            right: 1px;
            width: 20px;
            display: none;
        }

        .select2-container--default .select2-selection--single {
            background-color: #fff;
            border: 1px solid #aaa;
            border-radius: 4px;
            height: 48px;
            padding: 10px;
        }

        .custom-popup-class {
            width: 600;
        }

        @media (max-width: 768px) {
            table {
                display: block;
            }
            thead {
                display: none;
            }
            tbody tr {
                display: block;
                margin-bottom: 1rem;
            }
            tbody td {
                display: flex;
                justify-content: space-between;
                padding: 0.5rem;
                border-bottom: 1px solid #e5e7eb;
            }
            tbody td::before {
                content: attr(data-label);
                font-weight: bold;
                text-transform: uppercase;
            }
        }




    </style>
    @include('backend.layouts.partials.spinner-chargement')
    @stack('styles')
</head>
<body class="antialiased bg-gray-50">
<style>
    .alert-success {
        color: #155724;
        background-color: #d4edda;
        border-color: #c3e6cb;
    }
    .alert {
        margin-top:30px;
        position: relative;
        padding: 0.75rem 1.25rem;
        margin-bottom: 1rem;
        border: 1px solid transparent;
        border-radius: 0.25rem;
    }
    .alert-danger {
        color: #721c24;
        background-color: #f8d7da;
        border-color: #f5c6cb;
    }
    .text-gray-500 {
        --tw-text-opacity: 1;
        color: rgba(107, 114, 128, var(--tw-text-opacity));
        text-align: left;
    }
	.btn-primary:hover{
    	color: #063844 !important;
    	background: #ebebeb !important;
     }
    .swal-button--Traiter {
        background-color: #678635;
    }
    .swal-button--Traiter:hover {
        background-color: #3d5020;
    }

	.swal-button--cancel:hover {
    	color: #555;
    	background-color: #3d5020;
	}

    .swal-button--Refuser {
        background-color: #063844;
    }
    .swal-footer {
        text-align: center;
    }
    .swal2-styled.swal2-confirm {
        border: 0;
        border-radius: 0.25em;
        background: initial;
        background-color: #678635;
        color: #fff;
        font-size: 1em;
    }
    .swal2-styled.swal2-deny {
        border: 0;
        border-radius: 0.25em;
        background: initial;
        background-color: #063844;
        color: #fff;
        font-size: 1em;
    }
</style>
<div class="relative flex" x-data="{navOpen: false}">
<?php
 use Panelys\Sms\Sms;
// if (auth()->user()->isDeveloper() || auth()->user()->isAdmin() || auth()->user()->isPanelysAgent()) {
//     try {
//         $sms = new Sms();
//         $balance_sms = json_decode($sms->balance());
//     } catch (\Exception $e){

//         //echo 'Une erreur est survenue lors de la récupération du solde SMS : ' . $e->getMessage();
//         $balance_sms = 'service insponible';
//     }
// }





?>
    @if(isset($campagne))
        @include('backend.partials.campagne')
    @else
         @include('backend.partials.sidebar')
    @endif
    <!-- PAGE CONTENT -->
    <main class="flex-1 h-screen overflow-x-hidden overflow-y-scroll">
        <div class="flex items-center justify-between text-white bg-customPrimary-normal md:hidden">
            <h1 class="px-4 text-2xl font-bold">SNT <span class="text-sm font-normal">V {{ env('app_version', '1.28.0') }}</span></h1>
            <button @click="navOpen = !navOpen" class="p-4 btn focus:outline-none hover:bg-gray-800">
                <!-- <img src="{{ asset('assets/images/embleme_civ.png') }}" alt="banner" width="24" height="24" alt="Emblème Côte d'Ivoire"> -->
                <svg class="w-6 h-6 fill-current" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16m-7 6h7"></path></svg>
            </button>
        </div>
        <!-- max-w-7xl -->
        <section class="w-full px-5 py-4 mx-auto">
            <div class="flex items-center justify-between border-b border-gray-300">
                <h1 class="pt-2 pb-6 text-2xl font-semibold">
                    @if (count(explode('/',url()->current()))>4)
                        <button onclick="go_back()" class="btn btn-primary btn-sm"> <i class="fa fa-arrow-left"></i> </button>
                    @endif
                    @yield('section-title')
                </h1>
                <div class="flex items-center gap-4">
                    @if (auth()->user()->isAgribusinessAdmin() || auth()->user()->isDelegue() || auth()->user()->isAgribusinessAdminSupervieur())
                        <div class="flex flex-col items-end justify-center">
                            <h1 class="text-base font-semibold uppercase">{{ auth()->user()->agribusiness ? auth()->user()->agribusiness->name : "" }}</h1>
                            @if(auth()->user()->agribusiness && auth()->user()->agribusiness->reference)
                                <span class="text-xs font-bold tracking-wider text-gray-600">{{ auth()->user()->agribusiness->reference }}</span>
                            @endif
                        </div>
                    @endif
                    @if (auth()->user()->isAgribusinessAdg())
                        <div class="flex flex-col items-end justify-center">
                            <h1 class="text-base font-semibold uppercase">{{ auth()->user()->agribusiness ? auth()->user()->agribusiness->name : "" }}</h1>
                            @if(auth()->user()->agribusiness && auth()->user()->agribusiness->reference)
                                <span class="text-xs font-bold tracking-wider text-gray-600">{{ auth()->user()->agribusiness->reference }}</span>
                            @endif
                        </div>
                    @endif
                    @if (auth()->user()->isBuyerAdmin() || auth()->user()->isPisteur())
                        <h1 class="pt-2 pb-6 text-base font-semibold uppercase">{{ auth()->user()->buyer ? (auth()->user()->buyer->name ?: auth()->user()->buyer->lastname.' '.auth()->user()->buyer->firstname) : "" }}</h1>
                    @endif
                    @if (auth()->user()->isAdmin())
                        <h1 class="pt-2 pb-6 text-base font-semibold" style="text-align: center;padding:0px" ></h1> <div><img style="width:200px; transform: scaleX(1.5);" class="pr-5" src="{{asset('assets/images/banner-hm-3.png')}}" alt="banner"></div>
                    @endif
                    @if (auth()->user()->isPanelysAgent())
                        <h1 class="pt-2 pb-6 text-base font-semibold">PANELYS</h1>
                    @endif
                    @if (auth()->user()->isDeveloper())
                        <h1 class="pt-2 pb-6 text-base font-semibold">DEVELOPERS</h1>
                    @endif
                    @if (auth()->user()->type=="DELEGATION")
                        <h1 class="pt-2 pb-6 text-base font-semibold">DELEGATION REGIONALE  {{ auth()->user()->delegation ? auth()->user()->delegation->delegation_name : "N/A" }}</h1>
                    @endif
                </div>
            </div>

			{{-- LE SÉLECTEUR « Sélectionner le produit » (la spéculation : cacao,
			     café…). Il s'affiche par DÉFAUT sur toute page, et disparaît
			     seulement si le segment d'URL figure dans une des listes
			     ci-dessous.

			     ⚠️ C'est une liste d'EXCLUSION, donc un écran nouveau hérite du
			     sélecteur sans que personne l'ait demandé — et il n'y filtre
			     rien, puisque rien ne le lit. Y ajouter son URL fait partie de
			     la création d'un écran qui ne concerne pas une spéculation.

			     ⚠️ La comparaison porte sur le segment ENTIER, pas sur un
			     préfixe : « guide » ne couvre pas « guide-utilisateur ». Les
			     deux doivent être listés séparément. --}}
			@php
				$link = explode('/',url()->current())[5] ?? '';
				$link2 =  explode('/',url()->current())[3] ?? '';
				$link3 =  explode('/',url()->current())[4] ?? '';
				$link2_array = ['demandes-creations-delegues', 'users', 'chargements', 'historique-chargements', 'adgs', 'roles', 'acheteurs', 'historique-achat', 'generer-scelles', 'rechargements', 'alertes', 'campagnes','delegues', 'delegations', 'delegation', 'magasins', 'paiement-attente', 'magasiniers', 'alerte-recharges', 'fournisseurs', 'permissions', 'producteurs-importation', 'producteurs-ko', 'cooperatives', 'pisteurs', 'producteurs','certifications','gestion-scelles','producteurs-pre-enregistrer','backup','guide','guide-utilisateur'];
				$link_array = ['show', 'permissions'];
				$link3_array = ['show', 'permissions', 'agribusinesses_sign'];
			@endphp
			@if(!in_array($link, $link_array) && !in_array($link2, $link2_array) && !in_array($link3, $link3_array))
            @if(!isset($campagne))
            <p style="padding-top: 10px;font-weight: 700;">Sélectionner le produit</p>
			<select id="speculation" style="width:250px;margin-top:10px" class="block w-full px-4 py-3 mb-1 leading-tight text-gray-700 bg-gray-100 border rounded appearance-none focus:outline-none focus:bg-white">

				@foreach(App\Models\Speculation::All() as $speculation)
    				<option value="{{ $speculation->id }}" class="uppercase" {{ (session()->get('speculation_id') == $speculation->id || (!session()->has('speculation_id') && $loop->first)) ? 'selected' : '' }}>{{ $speculation->speculation_name }}</option>
   				 @endforeach
                    <option value="tout" class="uppercase" {{session()->get('speculation_id') == 'tout' ? 'selected' : ''}}>TOUT</option>

  			</select>
            @endif
			@endif
            @include('backend.partials.campagne-precedente')

            {{-- Les exports que le mail n'a pas pu livrer : voir FichiersEnAttente. --}}
            @livewire('export-file.fichiers-en-attente')

            @yield('content')
        </section>
    </main>
    <!-- END OF PAGE CONTENT -->
</div>

<script src="https://unpkg.com/imask"></script>
<script src="https://code.jquery.com/jquery-3.6.0.js" integrity="sha256-H+K7U5CnXl1h5ywQfKtSj8PCmoN9aaq30gDh27Xc0jk=" crossorigin="anonymous"></script>

<script src="{{ asset('assets/vendor/select2-4.1.0-rc.0/js/select2.min.js') }}"></script>
<script>
  (function () {
    /**
     * Input mask
     */
    var maskElementList = [].slice.call(document.querySelectorAll('[data-mask]'))
    maskElementList.map(function (maskEl) {
      return new IMask(maskEl, {
        mask: maskEl.dataset.mask,
        lazy: maskEl.dataset['mask-visible'] === 'true'
      })
    });
  })();
</script>

@livewireScripts
@livewire('livewire-ui-modal')

{{-- ⚠️ SweetAlert DOIT être chargé : livewire-alert appelle Swal.fire() sans vérifier
     qu'il existe. Sans lui, aucune popup Livewire ne s'affiche, sans message d'erreur
     visible — c'est ce qui bloquait le rechargement des délégués en QA (29/10/2026). --}}
<script src="{{ asset('assets/vendor/sweetalert2-11.7.3/sweetalert2.all.min.js') }}"></script>

<x-livewire-alert::scripts />
<script src="{{ asset('js/app.js').'?asset_version='.config('app.asset_version') }}"></script>

<script>
function go_back(){
   history.back();
}

function popup_year(){
    Swal.fire({
        title: "Création de campagne",
        text: "Vous êtes sur le point de créer une campagne, voulez vous continuer?",
        icon: "warning",
        buttons: true,
        dangerMode: true,
        buttons: ["Oui", "Non"],
	    showCancelButton: true,
  		confirmButtonText: 'Oui',
  		cancelButtonText: 'Non',
     }).then((is_true) => {
           if (is_true.isConfirmed) {
               Livewire.emit('openModal', 'year.create-year');
           }
     })
}

  // $('.disabled').parent().parent().parent().parent().parent().css('background',"#b7b7b7");

  function enable_year(url){
       Swal.fire({
           title: "Activation de campagne",
           text: "Vous êtes sur le point de activer cette campagne, voulez vous continuer?",
           icon: "warning",
           buttons: true,
           dangerMode: true,
           buttons: ["Oui", "Non"],
           showDenyButton: true,
  		   confirmButtonText: 'Oui',
  		   denyButtonText: 'Non',
          }).then((is_true) => {
              if (is_true) {
                  window.location=url;
              }
       });
   }

   function no_seade(message) {
		Swal.fire(message);
   }

    $(document).on('click', '.SwalBtn1', function() {
        if ($('.SwalBtn1').attr('alt')=='') {
            window.location=$('.SwalBtn2').attr('alt')+'?state=1';
        } else {
			Livewire.emit('openModal', 'delegue.recharger-delegue',{user:$('.SwalBtn1').attr('alt'),recharge_request:$('.SwalBtn1').data('id')});
        }
	    swal.clickConfirm();
    });

    $(document).on('click', '.SwalBtn2', function() {
        window.location=$('.SwalBtn2').attr('alt')+'?state=3';
    	swal.clickConfirm();
    });

    $(document).on('click', '.SwalBtn3', function() {
        //Some code 2
    	swal.clickConfirm();
    });

   function sweet_confirm(text,url,id='',idRequest='') {
       Swal.fire({
           title: 'Confirmation',
           text: text,
           icon: "warning",html: text +
            "<br><br>" +
            '<button type="button" role="button" tabindex="0"  alt="'+id+'" data-id="'+idRequest+'" class="SwalBtn1 swal2-confirm swal2-styled" style="background:#678635">' +' Valider' + '</button>' +
            '<button type="button"  role="button" tabindex="0" alt="'+url+'" class="SwalBtn2 customSwalBtn swal2-cancel swal2-styled">' + 'Refuser' + '</button>' +
            '<button type="button" role="button" tabindex="0" class="SwalBtn3 customSwalBtn swal2-cancel swal2-styled" style="background:#063844">' + 'Annuler' + '</button>',
        	showCancelButton: false,
        	showConfirmButton: false});
    }

    function sweet_confirm_dp(text,url,id='',idRequest='') {
       Swal.fire({
           title: 'Confirmation',
           text: text,
           icon: "warning",html: text +
            "<br><br>" +
            '<button type="button" role="button" tabindex="0"  alt="'+id+'" data-id="'+idRequest+'" class="SwalBtn1 swal2-confirm swal2-styled" style="background:#678635">' +' Valider' + '</button>' +
            '<button type="button" role="button" tabindex="0" class="SwalBtn3 customSwalBtn swal2-cancel swal2-styled" style="background:#063844">' + 'Annuler' + '</button>',
        	showCancelButton: false,
        	showConfirmButton: false});
    }

    function sweet_destroy_confirm(text,url,id='',idRequest='') {
       Swal.fire({
           title: 'Confirmation',
           text: text,
           icon: "warning",html: text +
            "<br><br>" +
            '<button type="button" role="button" tabindex="0"  alt="'+id+'" data-id="'+idRequest+'" class="SwalBtn1 swal2-confirm swal2-styled" style="background:#678635">' + url +' Valider' + '</button>' +
            '<button type="button" role="button" tabindex="0" class="SwalBtn3 customSwalBtn swal2-cancel swal2-styled" style="background:#063844">' + 'Annuler' + '</button>',
        	showCancelButton: false,
        	showConfirmButton: false});
    }

	$('#speculation').on('change',()=> {
    	window.location='/dashboard-speculation'+'?speculation_id='+$('#speculation').val();
    });

	function confirm_status(link, title, message) {

     	Swal.fire({
           title: title,
           text: message,
           icon: "warning",
           buttons: true,
           dangerMode: true,
           buttons: ["Oui", "Non"],
           showDenyButton: true,
  		   confirmButtonText: 'Oui',
  		   denyButtonText: 'Non',
          }).then((is_true) => {
              if (is_true.isConfirmed) {
                 window.location=link;
              }
       })
    }

</script>
@stack('scripts')

{{--
    Guide interactif : volet d'aide flottant. On ne le monte QUE pour qui a la
    permission GUIDE CONSULTATION (ou GUIDE GESTION, pour l'aperçu du rédacteur) —
    inutile de charger ses questions pour les autres. La règle d'accès vit dans
    App\Support\GuideAudience::canSee, au même endroit que celle du composant.
--}}
@auth
    @if (\App\Support\GuideAudience::canSee(auth()->user()))
        @livewire('interactive-guide')
    @endif
@endauth
</body>

</html>
