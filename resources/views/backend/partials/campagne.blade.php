<!-- NAV -->
<nav class="absolute z-30 md:relative w-64 transform -translate-x-full md:translate-x-0 h-screen overflow-y-scroll bg-customPrimary-light  transition-all duration-300" :class="{'-translate-x-full': !navOpen}">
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
                @canany(['ACHAT HISTORIQUE'])
                    <a href="{{ route('backend.years.purchases.index', ['campagne'=>$campagne]) }}" class="block py-2.5 px-2 flex items-center space-x-2 text-white hover:bg-customPrimary-normal hover:text-white rounded {{ (request()->is('campagnes/'.$campagne->id.'/purchase/index*')) ? ' bg-customPrimary-normal' : '' }}">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                        </svg>
                        <span>Historique des achats </span>
                    </a>
                @endcanany
            @endif
           

           
            
           
           

         
            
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
                {{-- Le rôle technique NOVA (accès à /admin) se cumule au rôle métier : on affiche ce dernier. --}}
                @php($roleAffiche = optional(optional(optional(auth()->user())->roles)->firstWhere('name', '!=', \App\Support\NovaAccess::ROLE))->name)
                <h5 class="text-xs">{{ $roleAffiche === 'ADG' ? 'Gestionnaire de Chargements' : $roleAffiche }}</h5>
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