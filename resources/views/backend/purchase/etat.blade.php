{{--
    ============================================================================
     COLONNE « ÉTAT » — L'ARGENT EST-IL ARRIVÉ CHEZ LE PRODUCTEUR ?
    ============================================================================

    Toute la règle vit dans Purchase::etatVersement() : cette vue ne fait que
    l'habiller. C'est volontaire — une règle métier écrite dans un template ne
    peut pas être testée, et finit recopiée dans le template suivant.

    Le ton renvoyé par le modèle vaut : ok | attente | alerte | echec | neutre.
    Un seul est vert, et c'est le même parti pris que le badge de Nova : tout ce
    qui n'est pas confirmé doit rester visuellement « en cours » ou « en échec »,
    jamais rassurant.
--}}
@php
    $etat = $row->etatVersement();

    $couleurs = [
        'ok'      => 'bg-green-100 text-green-800 border-green-300',
        'attente' => 'bg-yellow-100 text-yellow-800 border-yellow-300',
        'alerte'  => 'bg-orange-100 text-orange-800 border-orange-300',
        'echec'   => 'bg-red-100 text-red-800 border-red-300',
        'neutre'  => 'bg-gray-100 text-gray-700 border-gray-300',
    ];

    $classe = $couleurs[$etat['ton']] ?? $couleurs['neutre'];
@endphp

{{--
    L'attribut « title » reste en place : c'est le repli quand le JavaScript n'a
    pas tourné, et il porte le texte pour les outils qui lisent le HTML brut.
    Le script ci-dessous le retire le temps du survol, sinon l'infobulle native
    du navigateur se superposerait à la nôtre.

    « tabindex=0 » n'est pas décoratif : sans lui, le détail serait accessible à
    la souris seulement. L'infobulle s'ouvre aussi à la tabulation.
--}}
<span class="etat-badge inline-block px-2 py-1 text-xs font-semibold border rounded whitespace-nowrap cursor-help {{ $classe }}"
      tabindex="0"
      role="button"
      aria-label="{{ $etat['libelle'] }} — {{ $etat['detail'] }}"
      title="{{ $etat['detail'] }}"
      data-etat-libelle="{{ $etat['libelle'] }}"
      data-etat-detail="{{ $etat['detail'] }}"
      data-etat-ton="{{ $etat['ton'] }}">
    {{ $etat['libelle'] }}
</span>

<div class="mt-1 text-xs text-gray-500">
    {{ $row->isMobileMoney() ? 'Mobile Money' : 'Carte / espèces' }}
</div>

@once
    @push('scripts')
        {{--
            ====================================================================
             L'INFOBULLE DE LA COLONNE « ÉTAT »
            ====================================================================

            ⚠️ POURQUOI « position: fixed » ET PAS « absolute »

            Le conteneur du tableau porte « overflow-x-auto » ET
            « overflow-hidden » (voir vendor/livewire-tables/tailwind/components/
            table/table.blade.php). Une bulle positionnée en « absolute » dans une
            cellule serait donc DÉCOUPÉE aux deux bords du tableau — c'est le
            piège classique, et il ne se voit qu'en bout de ligne ou en bas de
            page, là où on ne teste jamais.

            « fixed » échappe à tout conteneur : la bulle est placée par rapport à
            la fenêtre, à partir des coordonnées réelles du badge.

            ⚠️ POURQUOI UNE SEULE BULLE, PARTAGÉE

            Une bulle par cellule, ce sont vingt-cinq éléments cachés par page,
            recréés à chaque tri, chaque page et chaque filtre. Ici il n'y en a
            qu'UNE, posée sur « body », et les écouteurs sont DÉLÉGUÉS au
            document : les lignes que Livewire remplace après un tri fonctionnent
            sans qu'on ait à réattacher quoi que ce soit.

            ⚠️ POURQUOI CE BLOC EST DANS « scripts » ET PAS « styles »

            @stack('styles') est rendu dans le <head>, AVANT le contenu de la
            page : une pile poussée depuis une cellule de tableau y arriverait
            trop tard et serait silencieusement perdue. @stack('scripts') est
            rendu après le contenu. Les styles de la bulle sont donc posés en
            JavaScript, sur l'élément lui-même.
        --}}
        <script>
        (function () {
            'use strict';

            var DELAI_OUVERTURE = 120;
            var MARGE = 8;

            // La barre d'accent reprend le ton du badge : la bulle et la pastille
            // se répondent, on ne se demande pas laquelle on est en train de lire.
            var TONS = {
                ok:      '#16a34a',
                attente: '#ca8a04',
                alerte:  '#ea580c',
                echec:   '#dc2626',
                neutre:  '#6b7280'
            };

            var bulle = null;
            var fleche = null;
            var titre = null;
            var corps = null;
            var minuterie = null;
            var cible = null;

            var animationsReduites = window.matchMedia
                && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            function construire() {
                if (bulle) {
                    return;
                }

                bulle = document.createElement('div');
                bulle.setAttribute('role', 'tooltip');
                bulle.style.cssText = [
                    'position:fixed',
                    'z-index:9999',
                    'max-width:320px',
                    'padding:10px 12px 10px 14px',
                    'border-radius:6px',
                    'background:#1f2937',
                    'color:#f9fafb',
                    'font-size:12.5px',
                    'line-height:1.5',
                    'box-shadow:0 8px 24px rgba(0,0,0,.28)',
                    'pointer-events:none',
                    'opacity:0',
                    'visibility:hidden',
                    'left:0',
                    'top:0',
                    animationsReduites ? 'transition:none' : 'transition:opacity .12s ease'
                ].join(';');

                // La barre d'accent, collée au bord gauche.
                var barre = document.createElement('span');
                barre.style.cssText = 'position:absolute;left:0;top:0;bottom:0;width:4px;'
                    + 'border-top-left-radius:6px;border-bottom-left-radius:6px;background:#6b7280';
                bulle.appendChild(barre);

                titre = document.createElement('div');
                titre.style.cssText = 'font-weight:600;margin-bottom:3px;color:#ffffff';
                bulle.appendChild(titre);

                corps = document.createElement('div');
                corps.style.cssText = 'color:#d1d5db';
                bulle.appendChild(corps);

                // La flèche : un carré pivoté, de la même couleur que le fond.
                fleche = document.createElement('span');
                fleche.style.cssText = 'position:absolute;width:9px;height:9px;background:#1f2937;'
                    + 'transform:rotate(45deg)';
                bulle.appendChild(fleche);

                bulle.accent = barre;
                document.body.appendChild(bulle);
            }

            function placer(declencheur) {
                var zone = declencheur.getBoundingClientRect();
                var largeur = bulle.offsetWidth;
                var hauteur = bulle.offsetHeight;

                // Sous le badge par défaut ; au-dessus s'il n'y a plus la place.
                var dessous = zone.bottom + 10;
                var enDessous = (dessous + hauteur + MARGE) <= window.innerHeight;
                var haut = enDessous ? dessous : (zone.top - hauteur - 10);

                // Centrée sur le badge, puis ramenée dans la fenêtre : une ligne en
                // bout de tableau ne doit pas envoyer la bulle hors de l'écran.
                var centre = zone.left + (zone.width / 2);
                var gauche = Math.min(
                    Math.max(centre - (largeur / 2), MARGE),
                    window.innerWidth - largeur - MARGE
                );

                bulle.style.left = Math.round(gauche) + 'px';
                bulle.style.top = Math.round(haut) + 'px';

                // La flèche suit le badge, pas le centre de la bulle : quand celle-ci
                // a été ramenée dans la fenêtre, elle doit continuer de le désigner.
                var xFleche = Math.min(
                    Math.max(centre - gauche - 4.5, 12),
                    largeur - 21
                );
                fleche.style.left = Math.round(xFleche) + 'px';
                fleche.style.top = enDessous ? '-4px' : (hauteur - 5) + 'px';
            }

            function ouvrir(declencheur) {
                construire();

                titre.textContent = declencheur.getAttribute('data-etat-libelle') || '';
                corps.textContent = declencheur.getAttribute('data-etat-detail') || '';
                bulle.accent.style.background = TONS[declencheur.getAttribute('data-etat-ton')] || TONS.neutre;

                // Rendue mesurable avant d'être placée : sans hauteur connue, on ne
                // peut pas savoir si elle tient sous le badge.
                bulle.style.visibility = 'hidden';
                bulle.style.opacity = '0';
                bulle.style.left = '0px';
                bulle.style.top = '0px';

                placer(declencheur);

                bulle.style.visibility = 'visible';
                bulle.style.opacity = '1';
            }

            function fermer() {
                clearTimeout(minuterie);

                if (cible) {
                    // On restitue l'infobulle native retirée à l'ouverture.
                    var natif = cible.getAttribute('data-title-natif');
                    if (natif !== null) {
                        cible.setAttribute('title', natif);
                        cible.removeAttribute('data-title-natif');
                    }
                    cible = null;
                }

                if (bulle) {
                    bulle.style.opacity = '0';
                    bulle.style.visibility = 'hidden';
                }
            }

            function badgeDe(element) {
                return element && element.closest ? element.closest('.etat-badge') : null;
            }

            function survol(evenement) {
                var badge = badgeDe(evenement.target);

                if (!badge || badge === cible) {
                    return;
                }

                fermer();
                cible = badge;

                // L'infobulle native doublerait la nôtre : on la met de côté.
                var natif = badge.getAttribute('title');
                if (natif !== null) {
                    badge.setAttribute('data-title-natif', natif);
                    badge.removeAttribute('title');
                }

                minuterie = setTimeout(function () {
                    if (cible === badge) {
                        ouvrir(badge);
                    }
                }, DELAI_OUVERTURE);
            }

            function sortie(evenement) {
                var badge = badgeDe(evenement.target);

                if (badge && badge === cible) {
                    fermer();
                }
            }

            document.addEventListener('mouseover', survol);
            document.addEventListener('mouseout', sortie);
            document.addEventListener('focusin', survol);
            document.addEventListener('focusout', sortie);

            // La bulle est placée par rapport à la FENÊTRE : si la page défile ou
            // change de taille, ses coordonnées ne veulent plus rien dire.
            window.addEventListener('scroll', fermer, true);
            window.addEventListener('resize', fermer);
            document.addEventListener('keydown', function (evenement) {
                if (evenement.key === 'Escape') {
                    fermer();
                }
            });
        })();
        </script>
    @endpush
@endonce
