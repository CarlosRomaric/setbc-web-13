

<!-- NAV -->
<nav class="absolute z-30 w-64 h-screen overflow-y-scroll transition-all duration-300 transform -translate-x-full md:relative md:translate-x-0 bg-customPrimary-normal" :class="{'-translate-x-full': !navOpen}">
    <div class="flex flex-col justify-between h-full">
        <div class="px-2 py-4">
            <!-- Logo -->
            <a class="flex items-center py-4 pl-2 space-x-4 text-white rounded-lg bg-customPrimary-light" href="">
                <img src="{{ asset('assets/images/embleme_civ.png') }}" alt="banner" width="30" height="30" alt="Emblème Côte d'Ivoire">
                <span class="text-2xl font-bold">SNT <span class="text-sm">V {{env('app_version',"1.28.0")}}<span></span>
            </a>
            <!-- NAV LINKS -->
            <div class="py-4 mt-4 space-y-1 text-gray-400">
                <!-- BASIC LINK -->
            @canany(['TABLEAU DE BORD'])
                <a href="{{ route('backend.dashboard') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('tableau-bord*')) ? ' bg-customPrimary-light' : '' }}">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 8v8m-4-5v5m-4-2v2m-2 4h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                    <span>Tableau de bord</span>
                </a>
            @endcanany
            @canany(['STATISTIQUES KPI'])
                <a href="{{ route('backend.kpi.statistics') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('kpi-statistics*')) ? ' bg-customPrimary-light' : '' }}">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path></svg>
                    <span>Statistiques KPI</span>
                </a>
            @endcanany
            @canany(['SETBC POS ALERT ACTIVITY'])
                <a href="{{ route('backend.pos.alert.activity') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('pos-alert-activity*')) ? ' bg-customPrimary-light' : '' }}">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"></path></svg>
                    <span>POS Alert Activity</span>
                </a>
            @endcanany
            @if(auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent())
                @canany(['NOTIFICATION ADMIN'])
				<div class="block" x-data="{open: false}">
                    <div @click="open = !open" class="flex items-center justify-between hover:bg-customPrimary-light text-white hover:text-white {{ (request()->is('alertes*')) ? ' bg-customPrimary-light text-white' : '' }} cursor-pointer py-2.5 px-2 rounded">
                        <div class="flex items-center space-x-2">
                            <svg  height="24" version="1.1" id="Capa_1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" x="0px" y="0px"
                            viewBox="0 0 611.999 611.999" style="enable-background:new 0 0 611.999 611.999;" xml:space="preserve">

                                    <path fill="#fff" d="M570.107,500.254c-65.037-29.371-67.511-155.441-67.559-158.622v-84.578c0-81.402-49.742-151.399-120.427-181.203
                                        C381.969,34,347.883,0,306.001,0c-41.883,0-75.968,34.002-76.121,75.849c-70.682,29.804-120.425,99.801-120.425,181.203v84.578
                                        c-0.046,3.181-2.522,129.251-67.561,158.622c-7.409,3.347-11.481,11.412-9.768,19.36c1.711,7.949,8.74,13.626,16.871,13.626
                                        h164.88c3.38,18.594,12.172,35.892,25.619,49.903c17.86,18.608,41.479,28.856,66.502,28.856
                                        c25.025,0,48.644-10.248,66.502-28.856c13.449-14.012,22.241-31.311,25.619-49.903h164.88c8.131,0,15.159-5.676,16.872-13.626
                                        C581.586,511.664,577.516,503.6,570.107,500.254z M484.434,439.859c6.837,20.728,16.518,41.544,30.246,58.866H97.32
                                        c13.726-17.32,23.407-38.135,30.244-58.866H484.434z M306.001,34.515c18.945,0,34.963,12.73,39.975,30.082
                                        c-12.912-2.678-26.282-4.09-39.975-4.09s-27.063,1.411-39.975,4.09C271.039,47.246,287.057,34.515,306.001,34.515z
                                        M143.97,341.736v-84.685c0-89.343,72.686-162.029,162.031-162.029s162.031,72.686,162.031,162.029v84.826
                                        c0.023,2.596,0.427,29.879,7.303,63.465H136.663C143.543,371.724,143.949,344.393,143.97,341.736z M306.001,577.485
                                        c-26.341,0-49.33-18.992-56.709-44.246h113.416C355.329,558.493,332.344,577.485,306.001,577.485z"/>
                                    <path fill="#fff" d="M306.001,119.235c-74.25,0-134.657,60.405-134.657,134.654c0,9.531,7.727,17.258,17.258,17.258
                                        c9.531,0,17.258-7.727,17.258-17.258c0-55.217,44.923-100.139,100.142-100.139c9.531,0,17.258-7.727,17.258-17.258
                                        C323.259,126.96,315.532,119.235,306.001,119.235z"/>
                            </svg>

                            <span>
                                Notification
                                @php $data = App\Models\Alert::where('state','=',0)->get() @endphp
                                @php $new_user = App\Models\User::where([['first_activation','=',0],['type','=','DELEGUE']])->get() @endphp
                                {{--
                                @if($data->count()+$new_user->count() > 0)
                                    <span class="inline-block px-4 py-2 mx-1 text-xs font-semibold text-white bg-red-500 rounded-full blink">{{$data->count() + $new_user->count()}}</span>
                                @endif
                                --}}
                                @if($new_user->count() > 0)
                                    <span class="inline-block px-4 py-2 mx-1 text-xs font-semibold text-white bg-red-500 rounded-full blink">{{ $new_user->count()}}</span>
                                @endif
                            </span>
                        </div>
                        <svg x-show="open" class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7"></path></svg>
                        <svg x-show="!open" class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                    </div>
                    <div x-show="open" class="text-sm border-l-2 border-customPrimary-light ml-6 mr-2 pl-1 my-2.5 flex flex-col gap-y-1">
                        {{--<a href="{{ route('backend.alerts.index') }}" class="block px-2 py-2 text-white rounded hover:bg-customPrimary-light hover:text-white">
                            Demande de scellé
                            @if($data->count() > 0)
                             	<span style="background: #f63a03;width: 19px;height: 19px;display: inline-block;border-radius: 50%;padding-left: 6px;font-size: 11px;"  class="blink">{{ $data->count() }}</span>
                            @endif
                        </a>--}}
                        <a href="{{ route('backend.alerts.activation') }}" class="block px-2 py-2 text-white rounded hover:bg-customPrimary-light hover:text-white">
                            Activation compte
                            @if($new_user->count() > 0)
                             	<span style="background: #f63a03;width: 19px;height: 19px;display: inline-block;border-radius: 50%;padding-left: 6px;font-size: 11px;" class=" blink">{{ $new_user->count() }}</span>
                            @endif
                        </a>
                    </div>
                </div>
                @endcanany
            @endif

            {{--
                ================================================================
                 SOUS-MENU « COMPTES DÉLÉGUÉS » — L'ARGENT DES AGENTS DE TERRAIN
                ================================================================

                Deux écrans qui parlent du MÊME compte : ce qu'on y met (la
                demande de rechargement) et ce qui s'y passe (l'historique
                débit-crédit). Ils vivaient à 160 lignes d'écart dans ce fichier.

                ⚠️ « COMPTES » ET NON « RECHARGEMENTS ». L'un des deux enfants est
                un historique de débits ET de crédits : un parent nommé
                « Rechargements » serait plus étroit que ce qu'il contient. Et
                « Comptes délégués » se distingue de l'entrée « Délégués » plus
                bas, qui gère les PERSONNES, pas leur argent.

                ⚠️ « DÉLÉGUÉ » N'EST PAS UN MOT STABLE ICI. Chez un acheteur, les
                mêmes agents s'appellent des PISTEURS — c'est la référence de la
                structure qui tranche (préfixe « SC » = coopérative). Le titre
                suit donc exactement la même condition que l'entrée historique,
                sans quoi un acheteur lirait « Comptes délégués » au-dessus d'un
                « Historique … pisteur ».

                ⚠️ LA PASTILLE REMONTE SUR LE PARENT, ET C'EST INDISPENSABLE.
                Repliée dans un menu fermé, l'alerte des demandes en attente
                deviendrait invisible et une demande passerait inaperçue. Le
                sous-menu « Rechargements » applique déjà ce principe.

                Chaque enfant garde SA propre condition, et le parent n'apparaît
                que si l'un des deux au moins est visible : sans cela, un profil
                n'ayant droit qu'à l'un verrait un menu qui s'ouvre sur du vide.
            --}}
            @php
                $peutVoirLesDemandes = (auth()->user()->isAgribusinessAdmin() || auth()->user()->isAgribusinessAdminSupervieur())
                    && ! auth()->user()->isADG();
                $peutVoirLesOperations = auth()->user()->can('LISTE DES OPERATIONS DELEGUE');

                // Le compteur n'est calculé que s'il peut être affiché : cette
                // méthode interroge la base, inutile de la payer pour rien.
                $demandesEnAttente = $peutVoirLesDemandes
                    ? App\Models\RechargeRequest::getAlertRechargeAgribusiness(auth()->user()->agribusiness_id)
                    : 0;

                $surUnEcranDuMenu = request()->is('alerte-recharges*') || request()->is('delegues/operation_delegue*');

                // Même test que l'entrée historique : préfixe « SC » = coopérative.
                $agentsAppelesDelegues = auth()->user()->agribusiness
                    && str_starts_with(auth()->user()->agribusiness->reference ?? '', 'SC');
            @endphp

            @if($peutVoirLesDemandes || $peutVoirLesOperations)
                <div class="block" x-data="{open: {{ $surUnEcranDuMenu ? 'true' : 'false' }}}">
                    <div @click="open = !open" class="flex items-center justify-between hover:bg-customPrimary-light text-white hover:text-white {{ $surUnEcranDuMenu ? ' bg-customPrimary-light text-white' : '' }} cursor-pointer py-2.5 px-2 rounded">
                        <div class="flex items-center space-x-2">
                            {{-- ⚠️ LA PASTILLE EST POSÉE SUR L'ICÔNE, PAS À LA SUITE DU LIBELLÉ.

                                 Placée après le texte, elle se retrouvait à une distance variable
                                 du bord selon la longueur du titre — « Comptes délégués » et
                                 « Comptes pisteurs » n'ont pas la même largeur — et elle se
                                 confondait avec le mot qui la précédait. Sur l'icône, elle se lit
                                 comme la pastille d'une application : toujours au même endroit,
                                 repérable sans lire.

                                 Le positionnement absolu exige un parent positionné : c'est le rôle
                                 du « relative » sur le span qui enveloppe l'icône. Sans lui, la
                                 pastille se calerait sur le premier ancêtre positionné — ici la
                                 barre latérale entière — et partirait dans un coin de l'écran.

                                 min-width plutôt que width : à deux chiffres, une largeur fixe
                                 rognerait le nombre. La pastille s'élargit, elle ne tronque pas. --}}
                            <span class="relative inline-flex flex-shrink-0">
                                <svg  height="24" version="1.1" id="Capa_1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" x="0px" y="0px"
                    viewBox="0 0 611.999 611.999" style="enable-background:new 0 0 611.999 611.999;" xml:space="preserve">

                            <path fill="#fff" d="M570.107,500.254c-65.037-29.371-67.511-155.441-67.559-158.622v-84.578c0-81.402-49.742-151.399-120.427-181.203
                                C381.969,34,347.883,0,306.001,0c-41.883,0-75.968,34.002-76.121,75.849c-70.682,29.804-120.425,99.801-120.425,181.203v84.578
                                c-0.046,3.181-2.522,129.251-67.561,158.622c-7.409,3.347-11.481,11.412-9.768,19.36c1.711,7.949,8.74,13.626,16.871,13.626
                                h164.88c3.38,18.594,12.172,35.892,25.619,49.903c17.86,18.608,41.479,28.856,66.502,28.856
                                c25.025,0,48.644-10.248,66.502-28.856c13.449-14.012,22.241-31.311,25.619-49.903h164.88c8.131,0,15.159-5.676,16.872-13.626
                                C581.586,511.664,577.516,503.6,570.107,500.254z M484.434,439.859c6.837,20.728,16.518,41.544,30.246,58.866H97.32
                                c13.726-17.32,23.407-38.135,30.244-58.866H484.434z M306.001,34.515c18.945,0,34.963,12.73,39.975,30.082
                                c-12.912-2.678-26.282-4.09-39.975-4.09s-27.063,1.411-39.975,4.09C271.039,47.246,287.057,34.515,306.001,34.515z
                                M143.97,341.736v-84.685c0-89.343,72.686-162.029,162.031-162.029s162.031,72.686,162.031,162.029v84.826
                                c0.023,2.596,0.427,29.879,7.303,63.465H136.663C143.543,371.724,143.949,344.393,143.97,341.736z M306.001,577.485
                                c-26.341,0-49.33-18.992-56.709-44.246h113.416C355.329,558.493,332.344,577.485,306.001,577.485z"/>
                            <path fill="#fff" d="M306.001,119.235c-74.25,0-134.657,60.405-134.657,134.654c0,9.531,7.727,17.258,17.258,17.258
                                c9.531,0,17.258-7.727,17.258-17.258c0-55.217,44.923-100.139,100.142-100.139c9.531,0,17.258-7.727,17.258-17.258
                                C323.259,126.96,315.532,119.235,306.001,119.235z"/>
                	</svg>
                                @if($demandesEnAttente > 0)
                                    <span class="blink" style="position:absolute;top:-5px;right:-7px;min-width:18px;height:18px;padding:0 4px;background:#f63a03;color:#fff;border-radius:9999px;font-size:11px;line-height:18px;font-weight:600;text-align:center;box-shadow:0 0 0 2px rgba(0,0,0,.25);">{{ $demandesEnAttente }}</span>
                                @endif
                            </span>
                            <span>{{ $agentsAppelesDelegues ? 'Comptes délégués' : 'Comptes pisteurs' }}</span>
                        </div>
                        <svg x-show="open" class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7"></path></svg>
                        <svg x-show="!open" class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                    </div>
                    <div x-show="open" class="text-sm border-l-2 border-customPrimary-light ml-6 mr-2 pl-1 my-2.5 flex flex-col gap-y-1">
                        @if($peutVoirLesDemandes)
                            {{-- ⚠️ « Notifications » ne dit pas où ce lien mène : il ouvre les
                                 demandes de rechargement des délégués (/alerte-recharges), et la
                                 pastille compte ces demandes-là, rien d'autre. Le libellé a été
                                 « Demande de rechargement délégué » un temps, puis remis à
                                 « Notifications » sur décision métier — c'est le mot que les
                                 utilisateurs connaissent.

                                 ⚠️ Une AUTRE entrée « Notification », AU SINGULIER, vit plus haut
                                 dans ce fichier : elle mène à l'activation des comptes délégués et
                                 s'adresse aux profils ADMIN / DEVELOPER / PANELYS. Un seul « s »
                                 les sépare, et un rechercher-remplacer emporterait les deux. Les
                                 tests s'appuient donc sur la ROUTE — voir tests/Feature/Sidebar. --}}
                            <a href="{{ route('backend.recharge-requests.index') }}" class="block px-2 py-2 text-white rounded hover:bg-customPrimary-light hover:text-white {{ request()->is('alerte-recharges*') ? ' bg-customPrimary-light' : '' }}">
                                Notifications
                                @if($demandesEnAttente > 0)
                                    <span class="inline-block px-4 py-2 mx-1 text-xs font-semibold text-white bg-red-500 rounded-full blink">{{ $demandesEnAttente }}</span>
                                @endif
                            </a>
                        @endif

                        @if($peutVoirLesOperations)
                            {{-- Le mot « délégué » est porté par le titre du sous-menu : le
                                 répéter ici le ferait lire deux fois dans la même colonne. --}}
                            <a href="{{ route('backend.delegues.operations') }}" class="block px-2 py-2 text-white rounded hover:bg-customPrimary-light hover:text-white {{ request()->is('delegues/operation_delegue*') ? ' bg-customPrimary-light' : '' }}">
                                Historique débit - crédit
                            </a>
                        @endif
                    </div>
                </div>
            @endif

            @canany(['CAMPAGNE LISTE', 'CAMPAGNE AJOUT', 'CAMPAGNE EDITION', 'CAMPAGNE SUPPRESSION'])
                <a href="{{ route('backend.years.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('campagnes*')) ? ' bg-customPrimary-light' : '' }}">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                    </svg>
                    <span>Campagnes</span>
                </a>
            @endcanany
            @if(!auth()->user()->isAdmin() && !auth()->user()->isDeveloper() && !auth()->user()->isPanelysAgent())
                @canany(['RECHARGEMENT AJOUT','RECHARGEMENT LISTE'])
                <div class="block" x-data="{open: false}">
                    <div @click="open = !open" class="flex items-center justify-between hover:bg-customPrimary-light text-white hover:text-white {{ (request()->is('rechargements*')) ? ' bg-customPrimary-light text-white' : '' }} cursor-pointer py-2.5 px-2 rounded">
                        <div class="flex items-center space-x-2">
                            <svg version="1.1" height="24" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" xmlns:xlink="http://www.w3.org/1999/xlink" enable-background="new 0 0 512 512">

                            <path fill="#fff" d="m473.6,256.6c0-99.3-67.1-185.9-163.3-210.6-9.2-2.4-18.6,3.2-20.9,12.4-2.4,9.2 3.2,18.6 12.4,20.9 80.9,20.7 137.4,93.7 137.4,177.3 0,73.7-43.9,139-109.6,167.7l15.9-37c3.7-8.7-0.3-18.8-9-22.6-8.7-3.7-18.8,0.3-22.6,9l-31,72.2c-3.7,8.7 0.3,18.8 9,22.6l72.2,31c10.8,3.8 19.8-2.5 22.6-9 3.7-8.7-0.3-18.8-9-22.6l-31.4-13.5c76.5-34.6 127.3-111.4 127.3-197.8z"/>
                            <path fill="#fff" d="m210.4,433.9c-80.9-20.8-137.4-93.7-137.4-177.3 0-72.7 42.7-137.2 106.9-166.5l-14.9,34.6c-3.7,8.7 0.1,19.2 9,22.6 10.4,3.9 19.2-0.8 22.6-9l31-72.3c3-7 2.9-17.5-9-22.6l-72.2-31c-8.7-3.7-18.8,0.3-22.6,9-3.7,8.7 0.3,18.8 9,22.6l33.6,14.4c-76.8,34.7-127.8,111.6-127.8,198.2 7.10543e-15,99.3 67.2,185.8 163.3,210.6 11.6,3 18.9-4.6 20.9-12.4 2.3-9.2-3.2-18.5-12.4-20.9z"/>
                            <path fill="#fff" d="m296.6,321.4c8.8-9.2 13.2-20.8 13.2-34.6 0-6.3-1.1-12.1-3.2-17.5-2.1-5.4-5.1-10-9-14-3.9-3.9-9-7.2-15.2-10-3.3-1.4-9.9-3.4-20-5.9v-57.4c6.5,1.3 11.6,4.1 15.4,8.3 3.7,4.2 6.2,10.2 7.4,18l20.6-3.1c-1.8-12.6-7-22.6-15.7-29.8-6.8-5.7-16-9.1-27.6-10.2v-9.5h-11.8v9.5c-13.2,1.3-23.2,5-29.9,10.9-10.1,8.8-15.1,20.3-15.1,34.5 0,8 1.7,15.1 5.2,21.4 3.4,6.3 8.3,11.2 14.7,14.7 8.6,4.8 17,8 25.2,9.5v63.5c-7.8-0.8-14.6-4.8-20.2-11.9-3.9-5-6.7-12.9-8.2-23.6l-20.1,3.8c0.7,10.3 3.4,19.1 7.9,26.3 4.5,7.2 9.9,12.4 16.2,15.6 6.2,3.2 14.4,5.4 24.3,6.7v19.9h11.8v-20.2c14-0.7 25.4-5.7 34.1-14.9zm-45.8-84.5c-9.1-2.7-15.5-6.4-19.3-11-3.8-4.6-5.7-10.3-5.7-17.1 0-6.9 2.2-12.8 6.7-17.8 4.5-5 10.6-8.1 18.3-9.3v55.2zm30.9,72.6c-5.1,5.8-11.5,9.1-19.2,10.1v-60.7c10.7,3.5 17.9,7.4 21.5,11.8 3.6,4.4 5.4,10.2 5.4,17.5-0.1,8.4-2.6,15.6-7.7,21.3z"/>

                            </svg>
                            <span>
                            Rechargements
                            @php $banque = App\Models\Rechargement::getNewAskBank(auth()->user()->agribusiness_id) @endphp
                            @php $pos = App\Models\Rechargement::getNewAskPos(auth()->user()->agribusiness_id) @endphp
                                    <!-- <span class="inline-block px-4 py-2 mx-1 text-xs font-semibold text-white bg-red-500 rounded-full blink">1</span> -->
                                    @if(($banque + $pos)>0)
                                    <span style="background: #f63a03;width: 19px;height: 19px;display: inline-block;border-radius: 50%;padding-left: 6px;font-size: 11px;"  class="blink">{{ $banque + $pos }}</span>
                                    @endif

                            </span>
                        </div>
                        <svg x-show="open" class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7"></path></svg>
                        <svg x-show="!open" class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                    </div>
                    <div x-show="open" class="text-sm border-l-2 border-customPrimary-light ml-6 mr-2 pl-1 my-2.5 flex flex-col gap-y-1">
                        <!-- <a href="{{ route('backend.rechargements.index') }}" class="block px-2 py-2 text-white rounded hover:bg-customPrimary-light hover:text-white" >Demande de rechargement</a> -->
                        <a href="{{ route('backend.rechargements.show') }}" class="block px-2 py-2 text-white rounded hover:bg-customPrimary-light hover:text-white">
                            Banque



                        </a>
                        <a href="{{ route('backend.rechargements.rechargement_pos') }}" class="block px-2 py-2 text-white rounded hover:bg-customPrimary-light hover:text-white">
                            Points de vente PUSH

                        </a>

                    </div>
                </div>
                    <!-- <a href="{{ route('backend.rechargements.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light {{ (request()->is('rechargements*')) ? ' bg-customPrimary-light' : '' }} hover:text-white rounded ">

                        <svg version="1.1" height="24" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" xmlns:xlink="http://www.w3.org/1999/xlink" enable-background="new 0 0 512 512">

                        <path fill="#fff" d="m473.6,256.6c0-99.3-67.1-185.9-163.3-210.6-9.2-2.4-18.6,3.2-20.9,12.4-2.4,9.2 3.2,18.6 12.4,20.9 80.9,20.7 137.4,93.7 137.4,177.3 0,73.7-43.9,139-109.6,167.7l15.9-37c3.7-8.7-0.3-18.8-9-22.6-8.7-3.7-18.8,0.3-22.6,9l-31,72.2c-3.7,8.7 0.3,18.8 9,22.6l72.2,31c10.8,3.8 19.8-2.5 22.6-9 3.7-8.7-0.3-18.8-9-22.6l-31.4-13.5c76.5-34.6 127.3-111.4 127.3-197.8z"/>
                        <path fill="#fff" d="m210.4,433.9c-80.9-20.8-137.4-93.7-137.4-177.3 0-72.7 42.7-137.2 106.9-166.5l-14.9,34.6c-3.7,8.7 0.1,19.2 9,22.6 10.4,3.9 19.2-0.8 22.6-9l31-72.3c3-7 2.9-17.5-9-22.6l-72.2-31c-8.7-3.7-18.8,0.3-22.6,9-3.7,8.7 0.3,18.8 9,22.6l33.6,14.4c-76.8,34.7-127.8,111.6-127.8,198.2 7.10543e-15,99.3 67.2,185.8 163.3,210.6 11.6,3 18.9-4.6 20.9-12.4 2.3-9.2-3.2-18.5-12.4-20.9z"/>
                        <path fill="#fff" d="m296.6,321.4c8.8-9.2 13.2-20.8 13.2-34.6 0-6.3-1.1-12.1-3.2-17.5-2.1-5.4-5.1-10-9-14-3.9-3.9-9-7.2-15.2-10-3.3-1.4-9.9-3.4-20-5.9v-57.4c6.5,1.3 11.6,4.1 15.4,8.3 3.7,4.2 6.2,10.2 7.4,18l20.6-3.1c-1.8-12.6-7-22.6-15.7-29.8-6.8-5.7-16-9.1-27.6-10.2v-9.5h-11.8v9.5c-13.2,1.3-23.2,5-29.9,10.9-10.1,8.8-15.1,20.3-15.1,34.5 0,8 1.7,15.1 5.2,21.4 3.4,6.3 8.3,11.2 14.7,14.7 8.6,4.8 17,8 25.2,9.5v63.5c-7.8-0.8-14.6-4.8-20.2-11.9-3.9-5-6.7-12.9-8.2-23.6l-20.1,3.8c0.7,10.3 3.4,19.1 7.9,26.3 4.5,7.2 9.9,12.4 16.2,15.6 6.2,3.2 14.4,5.4 24.3,6.7v19.9h11.8v-20.2c14-0.7 25.4-5.7 34.1-14.9zm-45.8-84.5c-9.1-2.7-15.5-6.4-19.3-11-3.8-4.6-5.7-10.3-5.7-17.1 0-6.9 2.2-12.8 6.7-17.8 4.5-5 10.6-8.1 18.3-9.3v55.2zm30.9,72.6c-5.1,5.8-11.5,9.1-19.2,10.1v-60.7c10.7,3.5 17.9,7.4 21.5,11.8 3.6,4.4 5.4,10.2 5.4,17.5-0.1,8.4-2.6,15.6-7.7,21.3z"/>

                        </svg>

                        <span>Rechargement</span>
                    </a> -->
                @endcanany
            @endif
            @if(!auth()->user()->isAdmin() && !auth()->user()->isDeveloper() && !auth()->user()->isPanelysAgent())
                @canany(['ACHAT HISTORIQUE'])
                    <a href="{{ route('backend.purchases.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('historique-achats*')) ? ' bg-customPrimary-light' : '' }}">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                        </svg>
                        <span>Historique des achats</span>
                    </a>
                @endcanany
            @endif
            @if(!auth()->user()->isAdmin())
               @canany(['LISTE DEPOT VENTE'])

                    <a href="{{ route('backend.depot-vente.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('depot-vente*')) ? ' bg-customPrimary-light' : '' }}">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                        </svg>
                        <span>Dépôt vente</span>
                    </a>
                @endcanany
            @endif

            @canany(['PAIEMENT EN ATTENTE'])
                <a href="{{ route('backend.paiement-failed.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('paiement-attente*')) ? ' bg-customPrimary-light' : '' }}">
                    <svg width="24" xmlns="http://www.w3.org/2000/svg" height="24" viewBox="0 0 96 96" fill='#fff' xmlns:xlink="http://www.w3.org/1999/xlink">
						<path d="m73.5,84c.825,0 1.5,.672 1.5,1.5s0,4.5 0,4.5h-57c0,0 0-3.672 0-4.5s.672-1.5 1.5-1.5h5.01c.249-19.974 13.296-26.412 13.296-34.485 0-8.115-13.287-8.655-13.413-34.515h-4.893c-.828,0-1.5-.672-1.5-1.5s0-4.5 0-4.5h57c0,0 0,3.672 0,4.5s-.675,1.5-1.5,1.5h-4.59c-.126,25.86-13.413,26.4-13.413,34.515 0,8.073 13.05,14.511 13.299,34.485h4.704zm-22.167-34.485c0-8.148 13.29-8.655 13.413-34.515h-36.189c.123,25.86 13.413,26.367 13.413,34.515 0,7.833-13.053,14.436-13.299,34.485h2.274c.534-1.779 2.307-3.918 5.37-5.502l3.981-2.031c2.502-1.293 4.002-2.166 4.5-2.616s1.062-1.458 1.692-3.024c.663,1.563 1.23,2.571 1.71,3.024s1.962,1.323 4.452,2.616l3.96,2.031c3.045,1.584 4.812,3.723 5.337,5.502h2.682c-.246-20.049-13.296-26.652-13.296-34.485zm-3.123-4.404c-.36,.708-.663,2.055-.903,4.041-.06,.6-.192,1.503-.405,2.706-.21-1.203-.345-2.106-.405-2.706-.243-1.986-.546-3.33-.909-4.041-.363-.705-1.386-1.974-3.075-3.813l-3.753-4.104c-2.565-2.766-4.209-4.752-4.932-5.952 4.452,2.835 8.799,4.254 13.041,4.254s8.604-1.419 13.086-4.254c-.75,1.2-2.4,3.186-4.947,5.952l-3.738,4.104c-1.68,1.839-2.703,3.108-3.06,3.813z"/>
					</svg>

                    <span>Paiements en attente</span>
                </a>
            @endcanany
            @if(auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent())
            	@canany(['COOPERATIVE LISTE', 'COOPERATIVE AJOUT', 'COOPERATIVE EDITION', 'COOPERATIVE SUPPRESSION'])
                	<a href="{{ route('backend.delegations.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('delegations*')) ? ' bg-customPrimary-light' : '' }}">
                   		<svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    	    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z" />
                    	</svg>
                    	<span>Délégations régionales</span>
                	</a>
           		@endcanany
            @endif
            @canany(['COOPERATIVE LISTE', 'COOPERATIVE AJOUT', 'COOPERATIVE EDITION', 'COOPERATIVE SUPPRESSION'])
                <a href="{{ route('backend.agribusinesses.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('agribusinesses*')) ? ' bg-customPrimary-light' : '' }}">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z" />
                    </svg>
                    <span>Coopératives</span>
                </a>
            @endcanany
            @canany(['DEMANDE COOPERATIVE LISTE'])
                <a href="{{ route('backend.agribusinesses.agribusinesses_sign') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('agribusinesses*')) ? ' bg-customPrimary-light' : '' }}">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z" />
                    </svg>
                    <span>Demandes Coopératives</span>
                </a>
            @endcanany
            @canany(['DELEGUE DEMANDE CREATION LISTE'])

                <a href="{{ route('backend.delegue-saves.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('delegue-saves*')) ? ' bg-customPrimary-light' : '' }}">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                    </svg>
                    <span>
                        @if(auth()->user()->agribusiness && str_starts_with(auth()->user()->agribusiness->reference ?? '', 'SC'))
                            Demande de création délégué
                        @else
                             @if(in_array(auth()->user()->type, ['AUTRES', 'DELEGATION', 'CONSEIL']))
                                Demande de création délégué / Pisteur
                            @else
                                Demande de création pisteur
                            @endif
                        @endif
                    </span>
                </a>

            @endcanany
            @canany(['DELEGUE LISTE', 'DELEGUE AJOUT', 'DELEGUE EDITION', 'DELEGUE SUPPRESSION'])

              @if( !in_array(auth()->user()->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG'])
                    ||

                    (
                         in_array(auth()->user()->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG']) &&
                         !str_starts_with(auth()->user()->agribusiness->reference ?? '', 'A')
                    )
                )
                    <a href="{{ route('backend.delegues.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ ( request()->is('delegues*') && request()->is('delegues/operation_delegue*')==false) ? ' bg-customPrimary-light' : '' }}">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                        </svg>
                        <span>Délégués</span>
                    </a>
                @endif
            @endcanany

            @if(!in_array(auth()->user()->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG']))
            	@canany(['ACHETEUR LISTE', 'ACHETEUR AJOUT', 'ACHETEUR EDITION', 'ACHETEUR SUPPRESSION'])
                	<a href="{{ route('backend.buyers.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('acheteurs*')) ? ' bg-customPrimary-light' : '' }}">
                   		<svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    	    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                    	</svg>
                    	<span>Acheteurs</span>
                	</a>
            	@endcanany
            @endif
            @canany(['PISTEUR LISTE', 'PISTEUR AJOUT', 'PISTEUR EDITION', 'PISTEUR SUPPRESSION'])

                @if( !in_array(auth()->user()->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG'])
                    ||
                    (
                         in_array(auth()->user()->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG']) &&
                         !str_starts_with(auth()->user()->agribusiness->reference ?? '', 'SC')
                    )
                )

                <a href="{{ route('backend.pisteurs.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('pisteurs*')) ? ' bg-customPrimary-light' : '' }}">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                    </svg>
                    <span>Pisteurs</span>
                </a>

                @endif
            @endcanany
            @canany(['MAGASIN LISTE', 'MAGASIN AJOUT', 'MAGASIN EDITION', 'MAGASIN SUPPRESSION'])
                <a href="{{ route('backend.storages.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('magasins*')) ? ' bg-customPrimary-light' : '' }}">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                    </svg>
                    <span>Magasins</span>
                </a>
            @endcanany
            @canany(['MAGASIN LISTE'])
                <a href="{{ route('backend.magasiniers.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('magasiniers*')) ? ' bg-customPrimary-light' : '' }}">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                    </svg>
                    <span>Magasiniers</span>
                </a>
            @endcanany
            @canany(['ADG LISTE'])
                <a href="{{ route('backend.adgs.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('adgs*')) ? ' bg-customPrimary-light' : '' }}">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                    </svg>
                    <span>Gestionnaire de chargements</span>
                </a>
            @endcanany
            @canany(['CHARGEMENT LISTE'])
                <a href="{{ route('backend.chargements.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('chargements*')) ? ' bg-customPrimary-light' : '' }}">
                    <svg xmlns="http://www.w3.org/2000/svg" version="1.1" xmlns:xlink="http://www.w3.org/1999/xlink" xmlns:svgjs="http://svgjs.com/svgjs" width="24" height="24" x="0" y="0" viewBox="0 0 1600 1600" style="enable-background:new 0 0 24 24" xml:space="preserve" class=""><g><g fill="#231f20"><path d="M552 1487.9H56c-13.3 0-24-10.7-24-24v-433.1c0-13.3 10.7-24 24-24h496c13.3 0 24 10.7 24 24v433.1c0 13.2-10.7 24-24 24zm-472-48h448v-385.1H80z" fill="#ffffff" data-original="#231f20" class=""></path><path d="M368.6 1184H239.4c-13.3 0-24-10.7-24-24v-129.2c0-13.3 10.7-24 24-24h129.2c13.3 0 24 10.7 24 24V1160c0 13.2-10.7 24-24 24zm-105.2-48h81.2v-81.2h-81.2zM1048 1487.9H552c-13.3 0-24-10.7-24-24v-433.1c0-13.3 10.7-24 24-24h496c13.3 0 24 10.7 24 24v433.1c0 13.2-10.7 24-24 24zm-472-48h448v-385.1H576z" fill="#ffffff" data-original="#231f20" class=""></path><path d="M864.6 1184H735.4c-13.3 0-24-10.7-24-24v-129.2c0-13.3 10.7-24 24-24h129.2c13.3 0 24 10.7 24 24V1160c0 13.2-10.7 24-24 24zm-105.2-48h81.2v-81.2h-81.2zM1544 1487.9h-496c-13.3 0-24-10.7-24-24v-433.1c0-13.3 10.7-24 24-24h496c13.3 0 24 10.7 24 24v433.1c0 13.2-10.7 24-24 24zm-472-48h448v-385.1h-448z" fill="#ffffff" data-original="#231f20" class=""></path><path d="M1360.6 1184h-129.2c-13.3 0-24-10.7-24-24v-129.2c0-13.3 10.7-24 24-24h129.2c13.3 0 24 10.7 24 24V1160c0 13.2-10.7 24-24 24zm-105.2-48h81.2v-81.2h-81.2z" fill="#ffffff" data-original="#231f20" class=""></path></g><path fill="#ffffff" d="M800 1054.7H304c-13.3 0-24-10.7-24-24V899.5c0-13.3 10.7-24 24-24s24 10.7 24 24v107.2h448V621.6h-88.6c-13.3 0-24-10.7-24-24s10.7-24 24-24H800c13.3 0 24 10.7 24 24v433.1c0 13.3-10.7 24-24 24z" data-original="#231f20" class=""></path><g fill="#231f20"><path d="M1296 1054.7H800c-13.3 0-24-10.7-24-24V597.6c0-13.3 10.7-24 24-24h496c13.3 0 24 10.7 24 24v433.1c0 13.3-10.7 24-24 24zm-472-48h448V621.6H824z" fill="#ffffff" data-original="#231f20" class=""></path><path d="M1112.6 750.8H983.4c-13.3 0-24-10.7-24-24V597.6c0-13.3 10.7-24 24-24h129.2c13.3 0 24 10.7 24 24v129.2c0 13.3-10.7 24-24 24zm-105.2-48h81.2v-81.2h-81.2z" fill="#ffffff" data-original="#231f20" class=""></path></g><g fill="#231f20"><path d="M552.5 321.2H287.7c-13.3 0-24-10.7-24-24V210c0-26.1 21.3-47.4 47.4-47.4h38.5c13.3 0 24 10.7 24 24s-10.7 24-24 24h-37.9v62.5h216.8v-62.5h-37.9c-13.3 0-24-10.7-24-24s10.7-24 24-24h38.5c26.1 0 47.4 21.3 47.4 47.4v87.1c0 13.3-10.7 24.1-24 24.1z" fill="#ffffff" data-original="#231f20" class=""></path><path d="M687.4 923.5H152.8c-13.3 0-24-10.7-24-24V229.3c0-13.3 10.7-24 24-24h134.9c13.3 0 24 10.7 24 24s-10.7 24-24 24H176.8v622.2h486.6V253.3H552.5c-13.3 0-24-10.7-24-24s10.7-24 24-24h134.9c13.3 0 24 10.7 24 24v670.2c0 13.3-10.7 24-24 24z" fill="#ffffff" data-original="#231f20" class=""></path><path d="M490.6 244.5h-141c-13.3 0-24-10.7-24-24v-84.4c0-13.3 10.7-24 24-24h141c13.3 0 24 10.7 24 24v84.4c0 13.3-10.7 24-24 24zm-117-48h93v-36.4h-93zM584.8 438.2H384.7c-13.3 0-24-10.7-24-24s10.7-24 24-24h200.1c13.3 0 24 10.7 24 24s-10.8 24-24 24zM272.2 447.9c-6.1 0-12.3-2.3-17-7l-16.7-16.7c-9.4-9.4-9.4-24.6 0-33.9 9.3-9.3 24.3-9.4 33.6-.3l21.7-21.7c9.4-9.4 24.6-9.4 33.9 0 9.4 9.4 9.4 24.6 0 33.9l-38.6 38.6c-4.6 4.7-10.8 7.1-16.9 7.1zM584.8 567.4H384.7c-13.3 0-24-10.7-24-24s10.7-24 24-24h200.1c13.3 0 24 10.7 24 24s-10.8 24-24 24zM272.2 577.1c-6.4 0-12.5-2.5-17-7l-16.7-16.7c-9.4-9.4-9.4-24.6 0-33.9 9.3-9.3 24.3-9.4 33.6-.3l21.7-21.7c9.4-9.4 24.6-9.4 33.9 0 9.4 9.4 9.4 24.6 0 33.9L289.1 570c-4.5 4.5-10.6 7.1-16.9 7.1zM584.8 696.6H384.7c-13.3 0-24-10.7-24-24s10.7-24 24-24h200.1c13.3 0 24 10.7 24 24s-10.8 24-24 24zM272.2 706.3c-6.4 0-12.5-2.5-17-7l-16.7-16.7c-9.4-9.4-9.4-24.6 0-33.9 9.3-9.3 24.3-9.4 33.6-.3l21.7-21.7c9.4-9.4 24.6-9.4 33.9 0 9.4 9.4 9.4 24.6 0 33.9l-38.6 38.6c-4.5 4.5-10.6 7.1-16.9 7.1zM584.8 825.8H384.7c-13.3 0-24-10.7-24-24s10.7-24 24-24h200.1c13.3 0 24 10.7 24 24s-10.8 24-24 24zM272.2 835.4c-6.1 0-12.3-2.3-17-7l-16.7-16.7c-9.4-9.4-9.4-24.6 0-33.9 9.3-9.3 24.3-9.4 33.6-.3l21.7-21.7c9.4-9.4 24.6-9.4 33.9 0s9.4 24.6 0 33.9l-38.6 38.6c-4.6 4.8-10.8 7.1-16.9 7.1z" fill="#ffffff" data-original="#231f20" class=""></path></g></g></svg>
                    <span>Historique de Chargements</span>
                </a>
            @endcanany

            @canany(['PRODUCTEUR LISTE', 'PRODUCTEUR AJOUT', 'PRODUCTEUR EDITION', 'PRODUCTEUR SUPPRESSION'])
                <a href="{{ route('backend.farmers.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('producteurs')) ? ' bg-customPrimary-light' : '' }}">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                    </svg>
                    <span>Producteurs</span>
                </a>
            @endcanany

            @canany(['PRODUCTEUR-PRE-ENREGISTRER LISTE'])
                <a href="{{ route('backend.farmers-pre-register.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('producteurs-pre-enregistrer')) ? ' bg-customPrimary-light' : '' }}">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                    </svg>
                    <span>Producteurs pré-enregistrés</span>
                </a>
            @endcanany

            @canany(['PRODUCTEUR-IMPACTEES LISTE'])
                <a href="{{ route('backend.farmers-impacted.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('producteurs-impactes*')) ? ' bg-customPrimary-light' : '' }}">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                    </svg>
                    <span>Producteurs actifs</span>
                </a>
            @endcanany

            @canany(['PRODUCTEUR KO'])
                <a href="{{ route('backend.farmers-ko.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('producteurs-ko')) ? ' bg-customPrimary-light' : '' }}">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                    </svg>
                    <span>Producteurs KO</span>
                </a>
            @endcanany
            @canany(['PRODUCTEUR IMPORTATION'])
                    <a href="{{ route('backend.farmers-import.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('producteurs-importation')) ? ' bg-customPrimary-light' : '' }}">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                        </svg>
                        <span>Producteurs Import</span>
                    </a>
            @endcanany



            @canany(['SPECULATION LISTE', 'SPECULATION AJOUT', 'SPECULATION EDITION', 'SPECULATION SUPPRESSION'])
                <!-- <a href="{{ route('backend.speculations.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('speculations*')) ? ' bg-customPrimary-light' : '' }}">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 15.546c-.523 0-1.046.151-1.5.454a2.704 2.704 0 01-3 0 2.704 2.704 0 00-3 0 2.704 2.704 0 01-3 0 2.704 2.704 0 00-3 0 2.704 2.704 0 01-3 0 2.701 2.701 0 00-1.5-.454M9 6v2m3-2v2m3-2v2M9 3h.01M12 3h.01M15 3h.01M21 21v-7a2 2 0 00-2-2H5a2 2 0 00-2 2v7h18zm-3-9v-2a2 2 0 00-2-2H8a2 2 0 00-2 2v2h12z" />
                    </svg>
                    <span>Spéculations</span>
                </a> -->
            @endcanany
            @canany(['CERTIFICATION LISTE', 'CERTIFICATION AJOUT', 'CERTIFICATION EDITION', 'CERTIFICATION SUPPRESSION'])
                <a href="{{ route('backend.certifications.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('certifications*')) ? ' bg-customPrimary-light' : '' }}">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 15.546c-.523 0-1.046.151-1.5.454a2.704 2.704 0 01-3 0 2.704 2.704 0 00-3 0 2.704 2.704 0 01-3 0 2.704 2.704 0 00-3 0 2.704 2.704 0 01-3 0 2.701 2.701 0 00-1.5-.454M9 6v2m3-2v2m3-2v2M9 3h.01M12 3h.01M15 3h.01M21 21v-7a2 2 0 00-2-2H5a2 2 0 00-2 2v7h18zm-3-9v-2a2 2 0 00-2-2H8a2 2 0 00-2 2v2h12z" />
                    </svg>
                    <span>Certifications</span>
                </a>
            @endcanany

            @canany(['PARCELLE LISTE', 'PARCELLE AJOUT', 'PARCELLE EDITION', 'PARCELLE SUPPRESSION'])
                <!-- <a href="{{ route('backend.plots.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('parcelles*')) ? ' bg-customPrimary-light' : '' }}">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7" />
                    </svg>
                    <span>Parcelles</span>
                </a> -->
            @endcanany

            <!-- @canany(['CHARGEMENT DETAIL LISTE'])
                <a href="{{ route('backend.chargement_items.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('historique-chargements*')) ? ' bg-customPrimary-light' : '' }}">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                    </svg>
                    <span>Historique des chargements </span>
                </a>
            @endcanany -->
           @canany(['RECLAMATION LISTE'])
           <a href="{{ route('backend.reclamations.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded">
                <svg xmlns="http://www.w3.org/2000/svg" x="0px" y="0px" width="24" height="24" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" fill="none" stroke="#ffffff">
                    <g id="SVGRepo_bgCarrier" stroke-width="0"></g>
                    <g id="SVGRepo_tracerCarrier" stroke-linecap="round" stroke-linejoin="round"></g>
                    <g id="SVGRepo_iconCarrier"> <path fill="#ffffff" fill-rule="evenodd" d="M10 3a7 7 0 100 14 7 7 0 000-14zm-9 7a9 9 0 1118 0 9 9 0 01-18 0zm10.01 4a1 1 0 01-1 1H10a1 1 0 110-2h.01a1 1 0 011 1zM11 6a1 1 0 10-2 0v5a1 1 0 102 0V6z"></path> </g>
                </svg>
                <span>Reclamations</span>
           </a>
           @endcanany

           @canany(['DEPLOYMENT LOGS'])
           <a href="{{ route('backend.deployment.logs') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ request()->routeIs('backend.deployment.logs') ? 'bg-customPrimary-light' : '' }}">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 9l3 3-3 3m5 0h3M5 20h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                </svg>
                <span>Logs de déploiement</span>
           </a>
           @endcanany

           @canany(['COOPERATIVES ACTIVES'])
           <a href="{{ route('backend.cooperatives-active.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ request()->routeIs('backend.cooperatives-active.index') ? 'bg-customPrimary-light' : '' }}">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                </svg>
                <span>Coopératives actives</span>
           </a>
           @endcanany

            @canany(['LISTE DES SCELLES'])
            <a href="{{ route('backend.lots.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('generer-scelles*')) ? ' bg-customPrimary-light' : '' }}">
                <svg xmlns="http://www.w3.org/2000/svg" x="0px" y="0px" width="24" height="24" viewBox="0 0 172 172" style=" fill:#000000;">
                    <g fill="none" fill-rule="nonzero" stroke="none" stroke-width="1" stroke-linecap="butt" stroke-linejoin="miter" stroke-miterlimit="10" stroke-dasharray="" stroke-dashoffset="0" font-family="none" font-weight="none" font-size="none" text-anchor="none" style="mix-blend-mode: normal"><path d="M0,172v-172h172v172z" fill="none"></path><g fill="#ffffff"><path d="M10.32,30.96v110.08h6.88v-110.08zM24.08,30.96v110.08h10.32v-110.08zM41.28,30.96v110.08h27.52v-110.08zM75.68,30.96v110.08h6.88v-110.08zM89.44,30.96v110.08h10.32v-110.08zM106.64,30.96v110.08h6.88v-110.08zM120.4,30.96v110.08h13.76v-110.08zM141.04,30.96v110.08h6.88v-110.08zM154.8,30.96v110.08h6.88v-110.08z"></path></g></g>
                </svg>
                <span>Scellés</span>
            </a>
            @endcanany

            @if(auth()->user()->isDeveloper() || auth()->user()->isDelegation())
            <a href="{{ route('backend.sealeds.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ request()->is('gestion-scelles*') && !request()->routeIs('backend.sealeds.formats') ? ' bg-customPrimary-light' : '' }}">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                </svg>
                <span>Gestion des Scellés</span>
            </a>
            @endif

            @can('manageSealedFormats')
            <a href="{{ route('backend.sealeds.formats') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ request()->routeIs('backend.sealeds.formats') ? 'bg-customPrimary-light' : '' }}">
                <span>Règles des scellés</span>
            </a>
            @endcan

            {{-- Gestion de l'aide et assistance — pilotée par la permission GUIDE GESTION
                 (la porte réelle est dans le contrôleur/composant ; ce @canany masque
                 juste le lien), comme les autres entrées du menu.

                 ⚠️ Le LIBELLÉ affiché a changé (« Guide interactif » → « Aide et
                 assistance ») mais PAS le nom de la permission ni la route : ces
                 deux-là sont des identifiants, stockés en base (permissions) et
                 dans les liens. Les renommer casserait l'accès en production. --}}
            @canany(['GUIDE GESTION'])
            <a href="{{ route('backend.guide.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('guide*')) ? ' bg-customPrimary-light' : '' }}">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <span>Aide et assistance</span>
            </a>
            @endcanany

            {{-- Guide utilisateur — les manuels au format PDF déposés sur le
                 serveur. UNE seule permission, MANUEL UTILISATEUR CONSULTATION
                 (voir App\Support\UserManualAccess), parce qu'il n'y a qu'un
                 seul geste : consulter. Rien ne s'ajoute ni ne se supprime depuis
                 l'application.

                 ⚠️ Deux rappels qui ont déjà coûté du temps sur ce projet :
                 1. ce @canany ne fait que MASQUER le lien ; la porte réelle est
                    dans UserManualController (et dans les composants Livewire) ;
                 2. une permission absente de la table `permissions` de CET
                    environnement n'a pas de Gate → @canany répond faux pour TOUT
                    LE MONDE, administrateurs compris, et le lien disparaît sans
                    la moindre erreur. Passer UserManualPermissionSeeder sur
                    chaque environnement. --}}
            @canany(['MANUEL UTILISATEUR CONSULTATION'])
            <a href="{{ route('backend.user-manuals.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('guide-utilisateur*')) ? ' bg-customPrimary-light' : '' }}">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
                </svg>
                <span>Guide utilisateur</span>
            </a>
            @endcanany

            {{-- Frais — pilotée par la permission FRAIS GESTION (la porte réelle est
                 dans le contrôleur/composant ; ce @canany masque juste le lien),
                 comme les autres entrées du menu. --}}
            @canany(['FRAIS GESTION'])
            <a href="{{ route('backend.fees.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('frais*')) ? ' bg-customPrimary-light' : '' }}">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <span>Frais</span>
            </a>
            @endcanany

            {{-- Serveur MCP (Claude) — la porte réelle est dans le contrôleur et
                 les composants ; ce @canany masque seulement les liens. --}}
            @canany(['MCP ACCES', 'MCP JOURNAL'])
            <a href="{{ route('backend.mcp.connections') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('mcp/connexions*')) ? ' bg-customPrimary-light' : '' }}">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" />
                </svg>
                <span>Connexions MCP</span>
            </a>
            @endcanany
            @canany(['MCP JOURNAL'])
            <a href="{{ route('backend.mcp.journal') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('mcp/journal*')) ? ' bg-customPrimary-light' : '' }}">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                <span>Journal MCP</span>
            </a>
            @endcanany


            @canany(['USER LISTE', 'USER AJOUT', 'USER EDITION', 'USER SUPPRESSION', 'USER ASSIGN ROLE',
                           'PERMISSION LISTE', 'PERMISSION AJOUT', 'PERMISSION EDITION', 'PERMISSION SUPPRESSION',
                           'ROLE LISTE', 'ROLE AJOUT', 'ROLE EDITION', 'ROLE SUPPRESSION', 'ROLE ASSIGN PERMISSION'])
                <div class="block" x-data="{open: false}">
                    <div @click="open = !open" class="flex items-center justify-between hover:bg-customPrimary-light text-white hover:text-white {{ (request()->is('users*', 'roles*', 'permissions*')) ? ' bg-customPrimary-light text-white' : '' }} cursor-pointer py-2.5 px-2 rounded">
                        <div class="flex items-center space-x-2">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z" />
                            </svg>
                            <span>Administration</span>
                        </div>
                        <svg x-show="open" class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7"></path></svg>
                        <svg x-show="!open" class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                    </div>
                    <div x-show="open" class="text-sm border-l-2 border-customPrimary-light ml-6 mr-2 pl-1 my-2.5 flex flex-col gap-y-1">
                        @canany(['USER LISTE', 'USER AJOUT', 'USER EDITION', 'USER SUPPRESSION', 'USER ASSIGN ROLE'])
                            <a href="{{ route('backend.users.index') }}" class="block py-2 px-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('users*')) ? ' bg-customPrimary-light' : '' }}">
                                Utilisateurs
                            </a>
                        @endcanany
                        @canany(['ROLE LISTE', 'ROLE AJOUT', 'ROLE EDITION', 'ROLE SUPPRESSION', 'ROLE ASSIGN PERMISSION'])
                            <a href="{{ route('backend.roles.index') }}" class="block py-2 px-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('roles*')) ? ' bg-customPrimary-light' : '' }}">
                                Rôles
                            </a>
                        @endcanany
                        @canany(['PERMISSION LISTE', 'PERMISSION AJOUT', 'PERMISSION EDITION', 'PERMISSION SUPPRESSION'])
                            <a href="{{ route('backend.permissions.index') }}" class="block py-2 px-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('permissions*')) ? ' bg-customPrimary-light' : '' }}">
                                Permissions
                            </a>
                        @endcanany
                    </div>
                </div>
                @endcanany
                @canany(['TPE LISTE'])
                <a href="{{ route('backend.tpe.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('tpe*')) ? ' bg-customPrimary-light' : '' }}">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"></path>
                    </svg>
                    <span>Gestion des TPE</span>
                </a>
                @endcanany
                @canany(['BACKUP LISTE'])
                @if(\Route::has('backend.backup.index'))
                <a href="{{ route('backend.backup.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('backup*')) ? ' bg-customPrimary-light' : '' }}">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7v10c0 2.21 3.582 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.582 4 8 4s8-1.79 8-4M4 7c0-2.21 3.582-4 8-4s8 1.79 8 4m0 5c0 2.21-3.582 4-8 4s-8-1.79-8-4"></path>
                    </svg>
                    <span>Sauvegardes de données du TPE</span>
                </a>
                @endif
                @endcanany
                @canany(['UTILITAIRE'])
                    <div class="block" x-data="{open: false}">
                        <div @click="open = !open" class="flex items-center justify-between hover:bg-customPrimary-light text-white hover:text-white cursor-pointer py-2.5 px-2 rounded {{ (request()->is('authentification-logs*', 'telescope*', 'horizon*')) ? ' bg-customPrimary-light' : '' }}">
                            <div class="flex items-center space-x-2">
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"></path></svg>
                                <span>Utilitaire</span>
                            </div>
                            <svg x-show="open" class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7"></path></svg>
                            <svg x-show="!open" class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                        </div>
                        <div x-show="open" class="text-sm border-l-2 border-customPrimary-light ml-6 mr-2 pl-1 my-2.5 flex flex-col gap-y-1">
                            <a href="{{ route('backend.logs.authentification') }}" class="block py-2 px-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('authentification-logs*')) ? ' bg-customPrimary-light' : '' }}">
                                Log des authentifications
                            </a>
                            <a href="{{ url('/telescope') }}" class="block py-2 px-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('telescope*')) ? ' bg-customPrimary-light' : '' }}">
                                TELESCOPE
                            </a>
                            <a href="{{ url('/horizon') }}" class="block py-2 px-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('horizon*')) ? ' bg-customPrimary-light' : '' }}">
                                HORIZON
                            </a>
                        </div>
                    </div>
                @endcanany
                @canany(['CHARGEMENTS STATISTIQUES'])
                <a href="{{ route('agribusiness.stats') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('dev/agribusiness-stats*')) ? ' bg-customPrimary-light' : '' }}">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path>
                    </svg>
                    <span>Chargements Statistiques</span>
                </a>
                @endcanany
            </div>
        </div>
        @if( auth()->check() && auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent())
        <?php
                // use Panelys\Sms\Sms;
                // $sms = new Sms();
                // $balance_sms = $sms->balance();


        ?>

        @canany(['NOMBRE SMS RESTANTS'])


        <div class="flex items-center pt-2 pl-3 text-gray-200 border-t rounded border-customPrimary-light">

                <a href="#" class="flex items-center block px-2 pt-0 space-x-1 text-white">
                        <svg fill="#ffffff" class="pt-0" height="24" version="1.1" id="Capa_1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 490 490" xml:space="preserve" stroke="#ffffff">
                            <g id="SVGRepo_bgCarrier" stroke-width="0"></g>
                            <g id="SVGRepo_tracerCarrier" stroke-linecap="round" stroke-linejoin="round"></g>
                            <g id="SVGRepo_iconCarrier"> <g>
                            <g>
                                <path d="M410.103,458.74L281.861,353.511H105.453C47.313,353.511,0,305.166,0,245.755V139.016 C0,79.606,47.313,31.26,105.453,31.26h279.094C442.687,31.26,490,79.606,490,139.016v106.739 c0,49.99-33.511,92.697-79.897,104.511V458.74z M105.453,61.886c-41.257,0-74.828,34.603-74.828,77.131v106.739 c0,42.528,33.571,77.131,74.828,77.131h187.354l86.671,71.104v-70.043l13.518-1.6c37.848-4.456,66.379-37.384,66.379-76.592 V139.016c0-42.528-33.571-77.131-74.828-77.131H105.453z"></path>
                            </g>
                            <g>
                                <path d="M87.284,210.524c5.458,3.32,16.778,7.223,25.556,7.223c8.972,0,12.681-3.125,12.681-8c0-4.89-2.931-7.223-14.041-10.931 c-19.709-6.639-27.32-17.361-27.126-28.681c0-17.75,15.223-31.208,38.82-31.208c11.125,0,21.085,2.527,26.931,5.458l-5.264,20.486 c-4.292-2.348-12.486-5.473-20.681-5.473c-7.223,0-11.32,2.931-11.32,7.806c0,4.486,3.708,6.834,15.417,10.931 c18.139,6.236,25.75,15.417,25.945,29.459c0,17.75-14.042,30.819-41.362,30.819c-12.486,0-23.612-2.722-30.819-6.624 L87.284,210.524z"></path>
                                <path d="M172.131,171.496c0-11.888-0.389-22.042-0.778-30.431h24.973l1.361,12.875h0.583c4.097-6.041,12.486-15.013,28.875-15.013 c12.292,0,22.042,6.236,26.139,16.18h0.389c3.514-4.875,7.806-8.778,12.292-11.499c5.279-3.125,11.125-4.68,18.154-4.68 c18.333,0,32.195,12.875,32.195,41.347v56.196h-28.875V184.58c0-13.862-4.501-21.862-14.056-21.862 c-6.819,0-11.709,4.68-13.653,10.348c-0.778,2.138-1.166,5.264-1.166,7.611v55.792h-28.875V183.01 c0-12.098-4.292-20.292-13.668-20.292c-7.596,0-12.098,5.862-13.847,10.737c-0.972,2.333-1.166,5.069-1.166,7.417v55.598h-28.875 V171.496z"></path>
                                <path d="M339.686,210.524c5.458,3.32,16.778,7.223,25.556,7.223c8.972,0,12.681-3.125,12.681-8c0-4.89-2.931-7.223-14.042-10.931 c-19.709-6.639-27.32-17.361-27.126-28.681c0-17.75,15.223-31.208,38.82-31.208c11.125,0,21.07,2.527,26.931,5.458l-5.264,20.486 c-4.292-2.348-12.486-5.473-20.681-5.473c-7.223,0-11.32,2.931-11.32,7.806c0,4.486,3.708,6.834,15.417,10.931 c18.139,6.236,25.75,15.417,25.945,29.459c0,17.75-14.041,30.819-41.362,30.819c-12.486,0-23.612-2.722-30.819-6.624 L339.686,210.524z"></path>
                            </g>
                            </g>
                            </g>
                        </svg>
                        <p class="flex flex-col pt-5 mr-2 text-sm gap-y-1">

                            <h1>
                            Sms restants<br>

                              @livewire('sms.sms-component')

                            </h1>
                        </p>

                </a>


        </div>

        @endcanany
        @endif

        <!-- PROFILE -->

        <div class="flex items-center justify-between p-2 text-gray-200 border-t rounded border-customPrimary-light">
            <div class="flex flex-col items-center space-x-2">
                <!-- AVATAR IMAGE BY FIRST LETTER OF NAME -->
                <h1>{{ auth()->user() ? auth()->user()->lastname." ".auth()->user()->firstname : "" }}</h1>
                {{--
                    🐞 CETTE LIGNE FAISAIT TOMBER TOUT LE BACK-OFFICE POUR UN
                    COMPTE SANS RÔLE.

                    Le test « auth()->user()->roles » portait sur une COLLECTION :
                    vide, elle reste un objet, donc TRUTHY. Le ternaire passait
                    alors à « ->first()->name » avec un first() à null — soit
                    « Attempt to read property "name" on null », une erreur 500
                    sur CHAQUE page, la barre latérale étant dans le gabarit
                    commun.

                    ⚠️ Un compte sans rôle n'est pas un cas d'école : les comptes
                    d'intégration et les comptes fraîchement créés en sont
                    dépourvus, et c'est exactement dans ce cas qu'on a besoin
                    d'atteindre l'écran pour leur en attribuer un.

                    « optional() » plutôt qu'un test de count() : le libellé
                    devient simplement vide, comme dans les autres branches.
                --}}
                {{-- Le rôle technique NOVA (accès à /admin) se cumule au rôle métier : on affiche ce dernier. --}}
                @php($roleAffiche = optional(optional(optional(auth()->user())->roles)->firstWhere('name', '!=', \App\Support\NovaAccess::ROLE))->name)
                <h5 class="text-xs">{{ $roleAffiche === 'ADG' ? 'Gestionnaire de Chargements' : $roleAffiche }}</h5>
            </div>
            <a href="{{ route('backend.users.settings') }}">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                </svg>
            </a>
            <a href="{{ route('backend.auth.logout') }}" class="p-2 rounded hover:bg-gray-800 hover:text-white">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path>
                </svg>
            </a>
        </div>

    </div>
</nav>
<!-- END OF NAV -->

<style>
    .blink {
        animation: blinker 2s linear infinite;
    }

    @keyframes blinker {
        50% {
            opacity: 0;
        }
    }
</style>
