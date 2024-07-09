<!-- NAV -->
<nav class="absolute md:relative w-64 transform -translate-x-full md:translate-x-0 h-screen overflow-y-scroll bg-customPrimary-light  transition-all duration-300" :class="{'-translate-x-full': !navOpen}">
    <div class="flex flex-col justify-between h-full">
        <div class="py-4 px-2">
            <!-- Logo -->
            <a class="flex items-center bg-customPrimary-normal py-4 pl-2 rounded-lg text-white space-x-4" href="">
                <img src="{{ asset('assets/images/embleme_civ.png') }}" alt="banner" width="30" height="30" alt="Emblème Côte d'Ivoire">
                <span class="text-2xl font-bold">SETBC <span class="text-sm">V {{env('app_version',"1.17.2")}}<span></span>
            </a>
            <!-- NAV LINKS -->
            <div class="py-4 text-gray-400 space-y-1 mt-4">
                <!-- BASIC LINK -->
            @canany(['TABLEAU DE BORD'])
            
           
                <a href="{{ route('backend.years.show',['campagne'=>$campagne]) }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-normal hover:text-white rounded {{ (request()->is('campagnes/'.$campagne->id.'/show*')) ? ' bg-customPrimary-normal' : '' }}">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 8v8m-4-5v5m-4-2v2m-2 4h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                    <span>Tableau de bord</span>
                </a>
            @endcanany
            
            @canany(['CAMPAGNE LISTE', 'CAMPAGNE AJOUT', 'CAMPAGNE EDITION', 'CAMPAGNE SUPPRESSION'])
                <a href="{{ route('backend.years.index') }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-normal hover:text-white rounded ">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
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
                                    <!-- <span class="inline-block bg-red-500 text-white text-xs font-semibold px-4 py-2 mx-1 rounded-full blink">1</span> -->
                                    @if(($banque + $pos)>0)
                                        <span style="background: #f63a03;width: 19px;height: 19px;display: inline-block;border-radius: 50%;padding-left: 6px;font-size: 11px;"  class="blink">{{ $banque + $pos }}</span>
                                    @endif
                              
                            </span>
                        </div>
                        <svg x-show="open" class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7"></path></svg>
                        <svg x-show="!open" class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                    </div>
                    <div x-show="open" class="text-sm border-l-2 border-customPrimary-light ml-6 mr-2 pl-1 my-2.5 flex flex-col gap-y-1">
                        <!-- <a href="{{ route('backend.rechargements.index') }}" class="block py-2 px-2 text-white hover:bg-customPrimary-light hover:text-white rounded" >Demande de rechargement</a> -->
                        <a href="{{ route('backend.years.rechargement', ['campagne'=>$campagne]) }}" class="block py-2 px-2 text-white hover:bg-customPrimary-light hover:text-white rounded">
                            Banque
                        </a>
                        <a href="{{ route('backend.years.rechargement_pos', ['campagne'=>$campagne]) }}" class="block py-2 px-2 text-white hover:bg-customPrimary-light hover:text-white rounded">
                            Points de vente PUSH    
                        </a>
                        
                    </div>
                </div>
                @endcanany
            @endif

            @if(!auth()->user()->isAdmin() && !auth()->user()->isDeveloper() && !auth()->user()->isPanelysAgent())
                @canany(['ACHAT HISTORIQUE'])
                    <a href="{{ route('backend.years.purchases.index', ['campagne'=>$campagne]) }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-normal hover:text-white rounded {{ (request()->is('campagnes/'.$campagne->id.'/purchase/index*')) ? ' bg-customPrimary-normal' : '' }}">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                        </svg>
                        <span>Historique des achats </span>
                    </a>
                @endcanany
            @endif
            @if(!auth()->user()->isAdmin())
               @canany(['LISTE DEPOT VENTE'])
                
                    <a href="{{ route('backend.years.depotventes',['campagne'=>$campagne]) }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-normal hover:text-white rounded {{ (request()->is('campagnes/{$campagne->id}/depotventes*')) ? ' bg-customPrimary-normal' : '' }}">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                        </svg>
                        <span>Dépôt vente</span>
                    </a>
                @endcanany
            @endif

            @canany(['PAIEMENT EN ATTENTE'])
                <a href="{{ route('backend.years.paiement_failed', ['campagne'=>$campagne]) }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('paiement-attente*')) ? ' bg-customPrimary-light' : '' }}">
                    <svg width="24" xmlns="http://www.w3.org/2000/svg" height="24" viewBox="0 0 96 96" fill='#fff' xmlns:xlink="http://www.w3.org/1999/xlink">
						<path d="m73.5,84c.825,0 1.5,.672 1.5,1.5s0,4.5 0,4.5h-57c0,0 0-3.672 0-4.5s.672-1.5 1.5-1.5h5.01c.249-19.974 13.296-26.412 13.296-34.485 0-8.115-13.287-8.655-13.413-34.515h-4.893c-.828,0-1.5-.672-1.5-1.5s0-4.5 0-4.5h57c0,0 0,3.672 0,4.5s-.675,1.5-1.5,1.5h-4.59c-.126,25.86-13.413,26.4-13.413,34.515 0,8.073 13.05,14.511 13.299,34.485h4.704zm-22.167-34.485c0-8.148 13.29-8.655 13.413-34.515h-36.189c.123,25.86 13.413,26.367 13.413,34.515 0,7.833-13.053,14.436-13.299,34.485h2.274c.534-1.779 2.307-3.918 5.37-5.502l3.981-2.031c2.502-1.293 4.002-2.166 4.5-2.616s1.062-1.458 1.692-3.024c.663,1.563 1.23,2.571 1.71,3.024s1.962,1.323 4.452,2.616l3.96,2.031c3.045,1.584 4.812,3.723 5.337,5.502h2.682c-.246-20.049-13.296-26.652-13.296-34.485zm-3.123-4.404c-.36,.708-.663,2.055-.903,4.041-.06,.6-.192,1.503-.405,2.706-.21-1.203-.345-2.106-.405-2.706-.243-1.986-.546-3.33-.909-4.041-.363-.705-1.386-1.974-3.075-3.813l-3.753-4.104c-2.565-2.766-4.209-4.752-4.932-5.952 4.452,2.835 8.799,4.254 13.041,4.254s8.604-1.419 13.086-4.254c-.75,1.2-2.4,3.186-4.947,5.952l-3.738,4.104c-1.68,1.839-2.703,3.108-3.06,3.813z"/>
					</svg>

                    <span>Paiements en attente</span>
                </a>
            @endcanany
            
           
            @canany(['LISTE DES OPERATIONS DELEGUE'])
           
                <a href="{{ route('backend.years.delegue.operation', ['campagne'=>$campagne]) }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-light hover:text-white rounded {{ (request()->is('delegues/operation_delegue*')) ? ' bg-customPrimary-light' : '' }}">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                        </svg>
                    <span>Historique débit - crédit délégués</span>
                </a>
            @endcanany

            @canany(['CHARGEMENT LISTE'])
                <a href="{{ route('backend.years.chargement', ['campagne'=>$year]) }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-normal hover:text-white rounded {{ (request()->is('campagnes/{$campagne}*')) ? ' bg-customPrimary-normal' : '' }}">
                    <svg xmlns="http://www.w3.org/2000/svg" version="1.1" xmlns:xlink="http://www.w3.org/1999/xlink" xmlns:svgjs="http://svgjs.com/svgjs" width="24" height="24" x="0" y="0" viewBox="0 0 1600 1600" style="enable-background:new 0 0 24 24" xml:space="preserve" class=""><g><g fill="#231f20"><path d="M552 1487.9H56c-13.3 0-24-10.7-24-24v-433.1c0-13.3 10.7-24 24-24h496c13.3 0 24 10.7 24 24v433.1c0 13.2-10.7 24-24 24zm-472-48h448v-385.1H80z" fill="#ffffff" data-original="#231f20" class=""></path><path d="M368.6 1184H239.4c-13.3 0-24-10.7-24-24v-129.2c0-13.3 10.7-24 24-24h129.2c13.3 0 24 10.7 24 24V1160c0 13.2-10.7 24-24 24zm-105.2-48h81.2v-81.2h-81.2zM1048 1487.9H552c-13.3 0-24-10.7-24-24v-433.1c0-13.3 10.7-24 24-24h496c13.3 0 24 10.7 24 24v433.1c0 13.2-10.7 24-24 24zm-472-48h448v-385.1H576z" fill="#ffffff" data-original="#231f20" class=""></path><path d="M864.6 1184H735.4c-13.3 0-24-10.7-24-24v-129.2c0-13.3 10.7-24 24-24h129.2c13.3 0 24 10.7 24 24V1160c0 13.2-10.7 24-24 24zm-105.2-48h81.2v-81.2h-81.2zM1544 1487.9h-496c-13.3 0-24-10.7-24-24v-433.1c0-13.3 10.7-24 24-24h496c13.3 0 24 10.7 24 24v433.1c0 13.2-10.7 24-24 24zm-472-48h448v-385.1h-448z" fill="#ffffff" data-original="#231f20" class=""></path><path d="M1360.6 1184h-129.2c-13.3 0-24-10.7-24-24v-129.2c0-13.3 10.7-24 24-24h129.2c13.3 0 24 10.7 24 24V1160c0 13.2-10.7 24-24 24zm-105.2-48h81.2v-81.2h-81.2z" fill="#ffffff" data-original="#231f20" class=""></path></g><path fill="#ffffff" d="M800 1054.7H304c-13.3 0-24-10.7-24-24V899.5c0-13.3 10.7-24 24-24s24 10.7 24 24v107.2h448V621.6h-88.6c-13.3 0-24-10.7-24-24s10.7-24 24-24H800c13.3 0 24 10.7 24 24v433.1c0 13.3-10.7 24-24 24z" data-original="#231f20" class=""></path><g fill="#231f20"><path d="M1296 1054.7H800c-13.3 0-24-10.7-24-24V597.6c0-13.3 10.7-24 24-24h496c13.3 0 24 10.7 24 24v433.1c0 13.3-10.7 24-24 24zm-472-48h448V621.6H824z" fill="#ffffff" data-original="#231f20" class=""></path><path d="M1112.6 750.8H983.4c-13.3 0-24-10.7-24-24V597.6c0-13.3 10.7-24 24-24h129.2c13.3 0 24 10.7 24 24v129.2c0 13.3-10.7 24-24 24zm-105.2-48h81.2v-81.2h-81.2z" fill="#ffffff" data-original="#231f20" class=""></path></g><g fill="#231f20"><path d="M552.5 321.2H287.7c-13.3 0-24-10.7-24-24V210c0-26.1 21.3-47.4 47.4-47.4h38.5c13.3 0 24 10.7 24 24s-10.7 24-24 24h-37.9v62.5h216.8v-62.5h-37.9c-13.3 0-24-10.7-24-24s10.7-24 24-24h38.5c26.1 0 47.4 21.3 47.4 47.4v87.1c0 13.3-10.7 24.1-24 24.1z" fill="#ffffff" data-original="#231f20" class=""></path><path d="M687.4 923.5H152.8c-13.3 0-24-10.7-24-24V229.3c0-13.3 10.7-24 24-24h134.9c13.3 0 24 10.7 24 24s-10.7 24-24 24H176.8v622.2h486.6V253.3H552.5c-13.3 0-24-10.7-24-24s10.7-24 24-24h134.9c13.3 0 24 10.7 24 24v670.2c0 13.3-10.7 24-24 24z" fill="#ffffff" data-original="#231f20" class=""></path><path d="M490.6 244.5h-141c-13.3 0-24-10.7-24-24v-84.4c0-13.3 10.7-24 24-24h141c13.3 0 24 10.7 24 24v84.4c0 13.3-10.7 24-24 24zm-117-48h93v-36.4h-93zM584.8 438.2H384.7c-13.3 0-24-10.7-24-24s10.7-24 24-24h200.1c13.3 0 24 10.7 24 24s-10.8 24-24 24zM272.2 447.9c-6.1 0-12.3-2.3-17-7l-16.7-16.7c-9.4-9.4-9.4-24.6 0-33.9 9.3-9.3 24.3-9.4 33.6-.3l21.7-21.7c9.4-9.4 24.6-9.4 33.9 0 9.4 9.4 9.4 24.6 0 33.9l-38.6 38.6c-4.6 4.7-10.8 7.1-16.9 7.1zM584.8 567.4H384.7c-13.3 0-24-10.7-24-24s10.7-24 24-24h200.1c13.3 0 24 10.7 24 24s-10.8 24-24 24zM272.2 577.1c-6.4 0-12.5-2.5-17-7l-16.7-16.7c-9.4-9.4-9.4-24.6 0-33.9 9.3-9.3 24.3-9.4 33.6-.3l21.7-21.7c9.4-9.4 24.6-9.4 33.9 0 9.4 9.4 9.4 24.6 0 33.9L289.1 570c-4.5 4.5-10.6 7.1-16.9 7.1zM584.8 696.6H384.7c-13.3 0-24-10.7-24-24s10.7-24 24-24h200.1c13.3 0 24 10.7 24 24s-10.8 24-24 24zM272.2 706.3c-6.4 0-12.5-2.5-17-7l-16.7-16.7c-9.4-9.4-9.4-24.6 0-33.9 9.3-9.3 24.3-9.4 33.6-.3l21.7-21.7c9.4-9.4 24.6-9.4 33.9 0 9.4 9.4 9.4 24.6 0 33.9l-38.6 38.6c-4.5 4.5-10.6 7.1-16.9 7.1zM584.8 825.8H384.7c-13.3 0-24-10.7-24-24s10.7-24 24-24h200.1c13.3 0 24 10.7 24 24s-10.8 24-24 24zM272.2 835.4c-6.1 0-12.3-2.3-17-7l-16.7-16.7c-9.4-9.4-9.4-24.6 0-33.9 9.3-9.3 24.3-9.4 33.6-.3l21.7-21.7c9.4-9.4 24.6-9.4 33.9 0s9.4 24.6 0 33.9l-38.6 38.6c-4.6 4.8-10.8 7.1-16.9 7.1z" fill="#ffffff" data-original="#231f20" class=""></path></g></g></svg>
                    <span>Historique de Chargements</span>
                </a>
            @endcanany
            
            @canany(['USER LISTE', 'USER AJOUT', 'USER EDITION', 'USER SUPPRESSION', 'USER ASSIGN ROLE',
                           'PERMISSION LISTE', 'PERMISSION AJOUT', 'PERMISSION EDITION', 'PERMISSION SUPPRESSION',
                           'ROLE LISTE', 'ROLE AJOUT', 'ROLE EDITION', 'ROLE SUPPRESSION', 'ROLE ASSIGN PERMISSION'])
                <div class="block" x-data="{open: false}">
                    <div @click="open = !open" class="flex items-center justify-between hover:bg-customPrimary-normal text-white hover:text-white {{ (request()->is('users*', 'roles*', 'permissions*')) ? ' bg-customPrimary-normal text-white' : '' }} cursor-pointer py-2.5 px-2 rounded">
                        <div class="flex items-center space-x-2">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z" />
                            </svg>
                            <span>Administration</span>
                        </div>
                        <svg x-show="open" class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7"></path></svg>
                        <svg x-show="!open" class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                    </div>
                    <div x-show="open" class="text-sm border-l-2 border-customPrimary-normal ml-6 mr-2 pl-1 my-2.5 flex flex-col gap-y-1">
                        @canany(['USER LISTE', 'USER AJOUT', 'USER EDITION', 'USER SUPPRESSION', 'USER ASSIGN ROLE'])
                            <a href="{{ route('backend.users.index') }}" class="block py-2 px-2 text-white hover:bg-customPrimary-normal hover:text-white rounded {{ (request()->is('users*')) ? ' bg-customPrimary-normal' : '' }}">
                                Utilisateurs
                            </a>
                        @endcanany
                        @canany(['ROLE LISTE', 'ROLE AJOUT', 'ROLE EDITION', 'ROLE SUPPRESSION', 'ROLE ASSIGN PERMISSION'])
                            <a href="{{ route('backend.roles.index') }}" class="block py-2 px-2 text-white hover:bg-customPrimary-normal hover:text-white rounded {{ (request()->is('roles*')) ? ' bg-customPrimary-normal' : '' }}">
                                Rôles
                            </a>
                        @endcanany
                        @canany(['PERMISSION LISTE', 'PERMISSION AJOUT', 'PERMISSION EDITION', 'PERMISSION SUPPRESSION'])
                            <a href="{{ route('backend.permissions.index') }}" class="block py-2 px-2 text-white hover:bg-customPrimary-normal hover:text-white rounded {{ (request()->is('permissions*')) ? ' bg-customPrimary-normal' : '' }}">
                                Permissions
                            </a>
                        @endcanany
                    </div>
                </div>
                @endcanany
                @canany(['UTILITAIRE'])
                    <div class="block" x-data="{open: false}">
                        <div @click="open = !open" class="flex items-center justify-between hover:bg-customPrimary-normal text-white hover:text-white cursor-pointer py-2.5 px-2 rounded {{ (request()->is('authentification-logs*', 'telescope*', 'horizon*')) ? ' bg-customPrimary-normal' : '' }}">
                            <div class="flex items-center space-x-2">
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"></path></svg>
                                <span>Utilitaire</span>
                            </div>
                            <svg x-show="open" class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7"></path></svg>
                            <svg x-show="!open" class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                        </div>
                        <div x-show="open" class="text-sm border-l-2 border-customPrimary-normal ml-6 mr-2 pl-1 my-2.5 flex flex-col gap-y-1">
                            <a href="{{ route('backend.logs.authentification') }}" class="block py-2 px-2 text-white hover:bg-customPrimary-normal hover:text-white rounded {{ (request()->is('authentification-logs*')) ? ' bg-customPrimary-normal' : '' }}">
                                Log des authentifications
                            </a>
                            <a href="{{ url('/telescope') }}" class="block py-2 px-2 text-white hover:bg-customPrimary-normal hover:text-white rounded {{ (request()->is('telescope*')) ? ' bg-customPrimary-normal' : '' }}">
                                TELESCOPE
                            </a>
                            <a href="{{ url('/horizon') }}" class="block py-2 px-2 text-white hover:bg-customPrimary-normal hover:text-white rounded {{ (request()->is('horizon*')) ? ' bg-customPrimary-normal' : '' }}">
                                HORIZON
                            </a>
                        </div>
                    </div>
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
           
       
        <div class="text-gray-200 border-t border-customPrimary-normal rounded flex items-center pl-3 pt-2">
           
                <a href="#" class="block px-2 pt-0 flex items-center space-x-1 text-white">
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
                        <p class="text-sm  pt-5 mr-2 flex flex-col gap-y-1">
                            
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
        
        <div class="text-gray-200 border-t border-customPrimary-normal rounded flex items-center justify-between p-2">
            <div class="flex flex-col items-center space-x-2">
                <!-- AVATAR IMAGE BY FIRST LETTER OF NAME -->
                <h1>{{ auth()->user() ? auth()->user()->lastname." ".auth()->user()->firstname : "" }}</h1>
                <h5 class="text-xs">{{ auth()->user() && auth()->user()->roles ? auth()->user()->roles->first()->name == 'ADG' ? 'Gestionnaire de Chargements': auth()->user()->roles->first()->name  : "" }}</h5>
            </div>
            <a href="{{ route('backend.users.settings') }}">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                </svg>
            </a>
            <a href="{{ route('backend.auth.logout') }}" class="hover:bg-gray-800 hover:text-white p-2 rounded">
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