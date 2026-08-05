{{--
    ========================================================================
     LE VOLET DU GUIDE INTERACTIF (vue)
    ========================================================================

    Un seul élément racine pour Livewire (le <div> extérieur). À l'intérieur, du
    HTML rendu par le SERVEUR (questions et réponses en clair, lisibles par un
    lecteur d'écran) et un petit script en JavaScript NATIF pour l'interactivité.

    Pourquoi pas Alpine ici ? Parce que Alpine.start() (dans app.js) s'exécute
    AVANT que ce volet ne soit inséré en fin de page : Alpine ne le prendrait pas
    en charge de façon fiable, et le panneau resterait ouvert et vide. Du JS natif
    qui s'attache lui-même au chargement n'a pas ce problème.

    État par défaut = FERMÉ (le panneau est masqué en CSS tant que la racine n'a
    pas la classe « is-open »). Rien ne s'ouvre tout seul.

    Style AUTONOME (classes « guide-* ») pour survivre à un « purge » Tailwind ;
    icônes en SVG en ligne.

    ⚠️ Le MARKUP du volet est conditionnel (rien à afficher = pas de bouton), mais
    le <style> et le <script> restent TOUJOURS présents. Pourquoi ? L'aperçu du
    rédacteur se met à jour tout seul : quand il ajoute la 1re question, Livewire
    re-rend ce composant et le volet apparaît — or Livewire n'exécute PAS un
    <script> ré-inséré. En laissant le script hors du @if, il est déjà chargé au
    premier rendu de la page et pilote le volet quel qu'en soit le moment.

    ⚠️ Interactivité en DÉLÉGATION D'ÉVÉNEMENT sur le document (un seul écouteur) :
    les questions ré-injectées par un re-render restent cliquables sans ré-init.
--}}
<div>
    <style>
            .guide-root { --guide-accent:#678635; --guide-accent-d:#526b2a; --guide-ink:#15292f; --guide-line:#e4eaeb; }

            /*
             * Le bouton flottant est une PASTILLE RONDE : au repos, on ne voit que
             * l'icône. Son libellé se déplie au survol.
             *
             * ⚠️ Ne pas recopier le texte du libellé dans ces commentaires : ce
             * bloc <style> est rendu sur TOUTE page, même quand le bouton ne l'est
             * pas. Un test qui cherche la phrase la trouverait ici et croirait le
             * bouton présent.
             *
             * ⚠️ Pas de « gap » ici. Un gap s'applique dès qu'il y a deux enfants,
             * même si le second est replié à zéro : la pastille garderait 9 px de
             * vide à droite de l'icône et ne serait plus ronde. L'espacement est
             * donc porté par la marge du libellé, qui s'anime avec lui.
             *
             * Le padding est symétrique (13 px) pour que largeur et hauteur soient
             * égales : 22 px d'icône + 26 px = une pastille de 48 px.
             */
            .guide-fab {
                position:fixed; right:22px; bottom:22px; z-index:9998;
                display:flex; align-items:center;
                background:var(--guide-accent); color:#fff; border:none; cursor:pointer;
                padding:13px; border-radius:40px;
                box-shadow:0 6px 20px rgba(82,107,42,.38);
                font-family:'Segoe UI',Arial,sans-serif; font-size:15px; font-weight:600;
                transition:transform .12s ease, background .12s ease;
            }
            .guide-fab:hover { background:var(--guide-accent-d); transform:translateY(-1px); }
            .guide-fab svg { width:22px; height:22px; flex:none; }
            .guide-root.is-open .guide-fab { display:none; }

            /*
             * Le libellé, replié au repos.
             *
             * Il reste DANS LE DOCUMENT (ni display:none, ni visibility:hidden) :
             * seule sa largeur est ramenée à zéro. C'est ce qui permet de l'animer,
             * et c'est aussi ce qui le laisse accessible à la recherche du
             * navigateur. Le bouton porte de toute façon un aria-label, donc un
             * lecteur d'écran l'annonce, déplié ou non.
             *
             * white-space:nowrap est indispensable : sans lui, le texte se casserait
             * lettre par lettre pendant que la largeur grandit.
             *
             * max-width plutôt que width : on ne connaît pas la largeur exacte du
             * texte, et une valeur haute (160 px) suffit — le libellé s'arrête à sa
             * largeur naturelle.
             */
            .guide-fab-label {
                max-width:0; margin-left:0; opacity:0;
                overflow:hidden; white-space:nowrap;
                transition:max-width .22s ease, margin-left .22s ease, opacity .16s ease;
            }
            .guide-fab:hover .guide-fab-label { max-width:160px; margin-left:9px; opacity:1; }

            /*
             * Au clavier, il n'y a pas de survol : sans cette règle, l'utilisateur
             * qui atteint le bouton en tabulant ne verrait jamais le libellé.
             *
             * ⚠️ Règle SÉPARÉE, et non ajoutée à la précédente par une virgule. Un
             * navigateur qui ne connaît pas :focus-visible rejette le sélecteur — et
             * s'il était dans une liste, il emporterait toute la règle avec lui,
             * survol compris.
             */
            .guide-fab:focus-visible .guide-fab-label { max-width:160px; margin-left:9px; opacity:1; }

            /* Réglage système « réduire les animations » : on déplie sans transition. */
            @media (prefers-reduced-motion: reduce) {
                .guide-fab, .guide-fab-label { transition:none; }
            }

            .guide-panel {
                display:none;                 /* fermé par défaut — rien ne s'ouvre tout seul */
                position:fixed; right:22px; bottom:22px; z-index:9999;
                width:360px; max-width:calc(100vw - 32px); height:520px; max-height:calc(100vh - 44px);
                background:#fff; border-radius:16px; overflow:hidden;
                box-shadow:0 16px 44px rgba(15,41,47,.28);
                flex-direction:column;
                font-family:'Segoe UI',Arial,sans-serif; color:var(--guide-ink);
            }
            .guide-root.is-open .guide-panel { display:flex; }

            .guide-head { background:var(--guide-accent); color:#fff; padding:16px 18px; display:flex; align-items:center; gap:11px; }
            .guide-head .guide-title { font-size:16px; font-weight:700; line-height:1.2; }
            .guide-head .guide-badge {
                display:inline-block; margin-left:6px; vertical-align:middle;
                background:#f0b429; color:#3d2f00; font-size:10px; font-weight:700;
                padding:2px 7px; border-radius:10px; letter-spacing:.03em;
            }
            .guide-head .guide-sub { font-size:11.5px; opacity:.85; margin-top:1px; }
            .guide-head .guide-close {
                margin-left:auto; background:rgba(255,255,255,.16); border:none; color:#fff;
                width:30px; height:30px; border-radius:50%; cursor:pointer; font-size:17px; line-height:1;
            }
            .guide-head .guide-close:hover { background:rgba(255,255,255,.3); }

            .guide-body { flex:1; overflow-y:auto; padding:12px; }

            .guide-list.is-hidden { display:none; }

            /* Champ de recherche : filtre la liste au fil de la frappe (JS natif). */
            .guide-search { position:relative; margin-bottom:12px; }
            .guide-search svg {
                position:absolute; left:12px; top:50%; transform:translateY(-50%);
                width:16px; height:16px; color:#9aa9ad; pointer-events:none;
            }
            .guide-search input {
                width:100%; box-sizing:border-box;              /* box-sizing explicite : ne pas dépendre d'un reset */
                padding:11px 12px 11px 36px;                    /* place à gauche pour la loupe */
                border:1px solid var(--guide-line); border-radius:11px;
                font-family:inherit; font-size:14px; color:var(--guide-ink);
                background:#fff; outline:none;
                transition:border-color .1s ease;
            }
            .guide-search input:focus { border-color:var(--guide-accent); }
            .guide-search input::placeholder { color:#9aa9ad; }

            /* Message affiché quand la recherche ne renvoie aucune question. */
            .guide-no-results { padding:18px 6px; font-size:13.5px; color:#8a999d; text-align:center; }

            .guide-q {
                display:flex; align-items:center; gap:10px; width:100%; text-align:left;
                background:#f5f8f8; border:1px solid var(--guide-line); border-radius:11px;
                padding:13px 14px; margin-bottom:9px; cursor:pointer;
                font-size:14.5px; color:var(--guide-ink); line-height:1.35;
                transition:background .1s ease, border-color .1s ease;
            }
            .guide-q:hover { background:#eaf3f4; border-color:#bfdde1; }
            .guide-q .guide-q-ico { color:var(--guide-accent); flex:none; }
            .guide-q .guide-q-chevron { margin-left:auto; color:#9aa9ad; flex:none; }

            .guide-detail { display:none; }
            .guide-detail.is-current { display:block; }

            .guide-back {
                display:inline-flex; align-items:center; gap:6px; background:none; border:none;
                color:var(--guide-accent); font-weight:600; font-size:13.5px; cursor:pointer;
                padding:4px 0; margin-bottom:10px;
            }
            .guide-question-title { font-size:16px; font-weight:700; line-height:1.3; margin-bottom:10px; }

            /*
             * La réponse est du HTML mis en forme dans l'éditeur enrichi.
             *
             * ⚠️ PAS de white-space:pre-line ici. Cette règle servait quand la
             * réponse était du texte brut : elle transformait les retours à la
             * ligne en sauts visibles. Avec de vrais <p>, elle doublerait tous les
             * espacements.
             *
             * ⚠️ Les règles ci-dessous ne sont pas décoratives, elles sont
             * NÉCESSAIRES. Le reset de Tailwind supprime puces, marges et graisses
             * par défaut : sans elles, une liste s'afficherait comme des lignes
             * nues, sans puces, et les titres auraient la taille du texte courant.
             */
            .guide-answer { font-size:14.5px; line-height:1.6; color:#2c3f44; }
            .guide-answer > *:first-child { margin-top:0; }
            .guide-answer > *:last-child { margin-bottom:0; }
            .guide-answer p { margin:0 0 10px; }
            .guide-answer strong, .guide-answer b { font-weight:700; }
            .guide-answer em, .guide-answer i { font-style:italic; }
            .guide-answer u { text-decoration:underline; }
            .guide-answer del, .guide-answer s, .guide-answer strike { text-decoration:line-through; }
            .guide-answer h1 { font-size:18px; font-weight:700; margin:14px 0 8px; }
            .guide-answer h2 { font-size:16.5px; font-weight:700; margin:14px 0 8px; }
            .guide-answer h3, .guide-answer h4 { font-size:15px; font-weight:700; margin:12px 0 6px; }
            .guide-answer ul, .guide-answer ol { margin:0 0 10px; padding-left:22px; }
            .guide-answer ul { list-style:disc; }
            .guide-answer ol { list-style:decimal; }
            .guide-answer li { margin-bottom:4px; }
            /* Une liste imbriquée change de puce, comme le ferait un navigateur. */
            .guide-answer ul ul { list-style:circle; }
            .guide-answer ul ul ul { list-style:square; }
            .guide-answer a { color:var(--guide-accent); text-decoration:underline; }
            .guide-answer blockquote {
                margin:0 0 10px; padding:4px 0 4px 12px;
                border-left:3px solid var(--guide-accent); color:#4a5c61;
            }
            .guide-answer pre {
                margin:0 0 10px; padding:10px; background:#f2f5f6; border-radius:6px;
                font-size:13px; overflow-x:auto; white-space:pre-wrap;
            }
            .guide-answer code { font-family:monospace; font-size:13px; }

            .guide-listen {
                display:inline-flex; align-items:center; gap:8px; margin-top:16px;
                background:var(--guide-accent); color:#fff; border:none; cursor:pointer;
                padding:11px 16px; border-radius:30px; font-size:14px; font-weight:600;
            }
            .guide-listen:hover { background:var(--guide-accent-d); }
            .guide-listen.is-speaking { background:#b23b3b; }
            .guide-listen svg { width:18px; height:18px; }
            .guide-voice-hint { font-size:11.5px; color:#8a999d; margin-top:8px; }
        </style>

        @if ($questions->isNotEmpty())
        <div class="guide-root" data-guide>

            {{-- Bouton flottant --}}
            <button type="button" class="guide-fab" data-guide-open aria-label="Ouvrir le guide d'aide">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                     stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/>
                </svg>
                <span class="guide-fab-label">Besoin d'aide&nbsp;?</span>
            </button>

            {{-- Panneau --}}
            <div class="guide-panel" role="dialog" aria-label="Guide interactif">

                <div class="guide-head">
                    <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor"
                         stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/>
                        <circle cx="12" cy="12" r="10"/>
                    </svg>
                    <div>
                        <div class="guide-title">
                            Guide interactif
                            @if (! empty($isPreview))
                                <span class="guide-badge">Aperçu</span>
                            @endif
                        </div>
                        <div class="guide-sub" data-guide-subtitle>Choisissez une question</div>
                    </div>
                    <button type="button" class="guide-close" data-guide-close aria-label="Fermer">&times;</button>
                </div>

                <div class="guide-body">

                    {{-- LISTE (rendue par le serveur) --}}
                    <div class="guide-list" data-guide-list>

                        {{-- Recherche : inutile sur une liste courte, on ne l'affiche qu'à
                             partir de 6 questions (au moment où le défilement commence). --}}
                        @if ($questions->count() > 5)
                            <div class="guide-search">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                     stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                                </svg>
                                <input type="text" data-guide-search
                                       placeholder="Rechercher une question…"
                                       aria-label="Rechercher une question">
                            </div>

                            <div class="guide-no-results" data-guide-no-results style="display:none">
                                Aucune question ne correspond à votre recherche.
                            </div>
                        @endif

                        @foreach ($questions as $q)
                            <button type="button" class="guide-q" data-guide-select="{{ $q->id }}">
                                <svg class="guide-q-ico" viewBox="0 0 24 24" width="18" height="18" fill="none"
                                     stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/>
                                    <line x1="12" y1="17" x2="12.01" y2="17"/>
                                </svg>
                                <span>{{ $q->question }}</span>
                                <svg class="guide-q-chevron" viewBox="0 0 24 24" width="16" height="16" fill="none"
                                     stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <polyline points="9 18 15 12 9 6"/>
                                </svg>
                            </button>
                        @endforeach
                    </div>

                    {{-- DÉTAIL : un bloc par question, masqué jusqu'à sa sélection --}}
                    @foreach ($questions as $q)
                        <div class="guide-detail" data-guide-detail="{{ $q->id }}">
                            <button type="button" class="guide-back" data-guide-back>
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor"
                                     stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <polyline points="15 18 9 12 15 6"/>
                                </svg>
                                Retour aux questions
                            </button>

                            <div class="guide-question-title">{{ $q->question }}</div>
                            {{--
                                Affichage NON échappé, seul cas de l'application. La réponse
                                est du HTML mis en forme par l'éditeur enrichi. Elle est
                                nettoyée deux fois — à l'enregistrement et ici même, via
                                GuideQuestion::answerHtml(). Ne jamais remplacer cet appel
                                par $q->answer : ce serait afficher du HTML non vérifié.
                            --}}
                            <div class="guide-answer" data-guide-answer>{!! $q->answerHtml() !!}</div>

                            <button type="button" class="guide-listen" data-guide-listen>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                     stroke-linecap="round" stroke-linejoin="round">
                                    <polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"/>
                                    <path d="M15.54 8.46a5 5 0 0 1 0 7.07M19.07 4.93a10 10 0 0 1 0 14.14"/>
                                </svg>
                                <span data-guide-listen-label>Écouter la réponse</span>
                            </button>
                            <div class="guide-voice-hint" data-guide-voice-hint style="display:none">
                                La lecture vocale n'est pas disponible sur cet appareil.
                            </div>
                        </div>
                    @endforeach

                </div>
            </div>
        </div>
        @endif

        <script>
            (function () {
                // Une seule fois par page : le script vit hors du bloc conditionnel,
                // il est chargé au premier rendu et jamais ré-exécuté par Livewire.
                if (window.__guideDelegated) return;
                window.__guideDelegated = true;

                var supportsTTS = ('speechSynthesis' in window);
                var speakingBtn = null;
                var panelOpen = false;   // mémorisé pour ré-appliquer l'état après un re-render

                // On enlève accents + casse des DEUX côtés : « delegue » retrouve
                // « Délégué ». (NFD sépare la lettre de son accent, qu'on efface.)
                function normalize(s) {
                    return (s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
                }
                function setSpeaking(btn, on) {
                    btn.classList.toggle('is-speaking', on);
                    var lbl = btn.querySelector('[data-guide-listen-label]');
                    if (lbl) lbl.textContent = on ? 'Arrêter la lecture' : 'Écouter la réponse';
                }
                function stopSpeak() {
                    if (supportsTTS) window.speechSynthesis.cancel();
                    if (speakingBtn) { setSpeaking(speakingBtn, false); speakingBtn = null; }
                }
                function showList(root) {
                    var list = root.querySelector('[data-guide-list]');
                    if (list) list.classList.remove('is-hidden');
                    root.querySelectorAll('[data-guide-detail]').forEach(function (d) { d.classList.remove('is-current'); });
                    var sub = root.querySelector('[data-guide-subtitle]');
                    if (sub) sub.textContent = 'Choisissez une question';
                    stopSpeak();
                }
                function showDetail(root, id) {
                    var list = root.querySelector('[data-guide-list]');
                    if (list) list.classList.add('is-hidden');
                    root.querySelectorAll('[data-guide-detail]').forEach(function (d) {
                        d.classList.toggle('is-current', d.getAttribute('data-guide-detail') === id);
                    });
                    var sub = root.querySelector('[data-guide-subtitle]');
                    if (sub) sub.textContent = 'Réponse';
                    stopSpeak();
                }
                function applyFilter(root) {
                    var input = root.querySelector('[data-guide-search]');
                    if (!input) return;
                    var query = normalize(input.value.trim());
                    var visible = 0;
                    root.querySelectorAll('[data-guide-select]').forEach(function (b) {
                        var match = (query === '') || (normalize(b.textContent).indexOf(query) !== -1);
                        b.style.display = match ? '' : 'none';   // '' = revient au flex de la feuille de style
                        if (match) visible++;
                    });
                    var nr = root.querySelector('[data-guide-no-results]');
                    if (nr) nr.style.display = (visible === 0) ? 'block' : 'none';
                }
                function resetSearch(root) {
                    var input = root.querySelector('[data-guide-search]');
                    if (input) { input.value = ''; applyFilter(root); }
                }

                // ---- CLICS : un seul écouteur délégué, il survit aux re-render ----
                document.addEventListener('click', function (e) {
                    var t = e.target;
                    if (!t || !t.closest) return;
                    var root = t.closest('[data-guide]');
                    if (!root) return;

                    if (t.closest('[data-guide-open]'))  { panelOpen = true;  root.classList.add('is-open'); return; }
                    if (t.closest('[data-guide-close]')) { panelOpen = false; root.classList.remove('is-open'); showList(root); resetSearch(root); return; }
                    if (t.closest('[data-guide-back]'))  { showList(root); return; }

                    var sel = t.closest('[data-guide-select]');
                    if (sel) { showDetail(root, sel.getAttribute('data-guide-select')); return; }

                    var listen = t.closest('[data-guide-listen]');
                    if (listen) {
                        if (!supportsTTS) return;
                        if (speakingBtn === listen) { stopSpeak(); return; }
                        stopSpeak();
                        var ans = listen.parentNode.querySelector('[data-guide-answer]');
                        /*
                         * innerText et non textContent : la réponse est du HTML mis
                         * en forme. textContent recolle les blocs sans séparateur —
                         * « <p>Un</p><p>Deux</p> » se lirait « UnDeux ». innerText
                         * tient compte du rendu et insère les retours à la ligne, ce
                         * qui donne à la synthèse vocale ses respirations.
                         * textContent reste en repli pour les navigateurs anciens.
                         */
                        var spoken = ans ? (ans.innerText || ans.textContent) : '';
                        var u = new SpeechSynthesisUtterance(spoken);
                        u.lang = 'fr-FR';
                        var fr = window.speechSynthesis.getVoices().find(function (v) {
                            return v.lang && v.lang.toLowerCase().indexOf('fr') === 0;
                        });
                        if (fr) u.voice = fr;
                        u.onend = function () { setSpeaking(listen, false); speakingBtn = null; };
                        u.onerror = function () { setSpeaking(listen, false); speakingBtn = null; };
                        speakingBtn = listen;
                        setSpeaking(listen, true);
                        window.speechSynthesis.speak(u);
                        return;
                    }
                });

                // ---- RECHERCHE : écouteur délégué (filtre au fil de la frappe) ----
                document.addEventListener('input', function (e) {
                    if (e.target && e.target.matches && e.target.matches('[data-guide-search]')) {
                        var root = e.target.closest('[data-guide]');
                        if (root) applyFilter(root);
                    }
                });

                // Sans synthèse vocale : masquer les boutons « Écouter » (au chargement
                // ET après chaque re-render, car de nouveaux boutons peuvent apparaître).
                function hideUnsupportedTTS() {
                    if (supportsTTS) return;
                    document.querySelectorAll('[data-guide-listen]').forEach(function (btn) {
                        btn.style.display = 'none';
                        var hint = btn.parentNode.querySelector('[data-guide-voice-hint]');
                        if (hint) hint.style.display = 'block';
                    });
                }
                hideUnsupportedTTS();

                // Après un re-render Livewire (ajout / édition / (dé)publication /
                // suppression), le volet est re-rendu FERMÉ et sur la liste. On
                // ré-applique l'état ouvert si l'utilisateur l'avait ouvert, et on
                // re-masque les boutons vocaux si besoin.
                function onProcessed() {
                    var root = document.querySelector('[data-guide]');
                    if (root) root.classList.toggle('is-open', panelOpen);
                    hideUnsupportedTTS();
                }
                function hookLivewire() {
                    if (window.Livewire && window.Livewire.hook) {
                        window.Livewire.hook('message.processed', onProcessed);
                        return true;
                    }
                    return false;
                }
                if (!hookLivewire()) {
                    document.addEventListener('livewire:load', hookLivewire);
                }
            })();
        </script>
</div>
