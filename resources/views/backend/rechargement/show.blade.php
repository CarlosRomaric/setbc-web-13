@extends('backend.layouts.app')
@section('section-title') 
    <b class="uppercase">Historique des demandes (Banque)</b>
@endsection
@section('content')
	<div class="py-5">
		{{-- « flex », pas « d-flex ».

		     d-flex et me-2 sont des classes BOOTSTRAP, et Bootstrap n'est pas
		     chargé ici (vérifié dans public/css/app.css et custom.css : aucune
		     des deux n'y figure). Ce conteneur n'était donc PAS un conteneur
		     flex : les trois boutons étaient posés comme du texte, alignés sur
		     leur ligne de base. Le bouton « Exporter » est en inline-flex, ses
		     voisins sont des <a> en inline — trois façons différentes de calculer
		     une ligne de base, donc un décalage vertical.

		     Effet de bord : « gap-2 » ne servait à rien non plus, une gouttière
		     n'existant que dans un vrai conteneur flex ou grid. C'est pour ça que
		     l'espacement était rattrapé à la main par un « mx-2 » sur un seul des
		     liens — retiré, la gouttière s'en charge désormais pour les trois, de
		     façon uniforme.

		     Le float:right est conservé : il place le groupe à droite et laisse le
		     filtre de statut remonter à sa gauche. Un élément flotté reste une
		     boîte de bloc, display:flex s'y applique sans rien déranger. --}}
		<div class="flex items-center gap-2 pt-2 pb-4" style="float:right">
			<button
                onclick="Livewire.emit('triggerExport')"
                type="button"
                {{-- MÊME GABARIT QUE « btn-primary », LES DEUX BOUTONS D'À CÔTÉ.

                     px-6 py-3 / text-sm / font-bold / whitespace-nowrap : ce sont
                     exactement les valeurs de .btn-primary (resources/css/app.css).
                     Le bouton faisait auparavant px-4 py-2 et font-medium, donc
                     plus court et moins épais que ses deux voisins de la même
                     ligne — l'alignement des trois s'en ressentait.

                     ⚠️ On ne peut pas simplement écrire class="btn-primary" :
                     cette classe impose bg-customPrimary-normal (#063844), ce qui
                     écraserait la couleur propre du bouton. On reprend donc ses
                     mesures, pas sa couleur. Toutes les classes de COULEUR
                     ci-dessous (texte, bordure, survol, focus) et l'icône sont
                     inchangées. --}}
                class="inline-flex items-center px-6 py-3 text-sm font-bold whitespace-nowrap text-white transition-all duration-200 rounded-md shadow-sm btn-green hover:bg-white hover:text-[#678635] hover:border-[#678635] border border-gray-400 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2"
            >
                <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                </svg>
                Exporter
            </button>
			<a onclick="Livewire.emit('openModal', 'rechargement.rib-panelys')" class="btn-primary">Obtenir un RIB <i class="fa fa-plus"></i></a>
			<a onclick="Livewire.emit('openModal', 'rechargement.create-rechargement')" class="btn-primary">Demander rechargement <i class="fa fa-plus"></i></a>
		</div>
		

	
		@livewire('rechargement.dropdown-status-component')
		
    	@livewire('rechargement.rechargement-table')
	</div>
@endsection
