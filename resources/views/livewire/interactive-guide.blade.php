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
    icônes en SVG en ligne. Si l'utilisateur n'a aucune question, on n'affiche RIEN.
--}}
<div>
    @if ($questions->isNotEmpty())
        <style>
            .guide-root { --guide-accent:#678635; --guide-accent-d:#526b2a; --guide-ink:#15292f; --guide-line:#e4eaeb; }

            .guide-fab {
                position:fixed; right:22px; bottom:22px; z-index:9998;
                display:flex; align-items:center; gap:9px;
                background:var(--guide-accent); color:#fff; border:none; cursor:pointer;
                padding:13px 18px; border-radius:40px;
                box-shadow:0 6px 20px rgba(82,107,42,.38);
                font-family:'Segoe UI',Arial,sans-serif; font-size:15px; font-weight:600;
                transition:transform .12s ease, background .12s ease;
            }
            .guide-fab:hover { background:var(--guide-accent-d); transform:translateY(-1px); }
            .guide-fab svg { width:22px; height:22px; flex:none; }
            .guide-root.is-open .guide-fab { display:none; }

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
            .guide-answer { font-size:14.5px; line-height:1.6; color:#2c3f44; white-space:pre-line; }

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

        <div class="guide-root" data-guide>

            {{-- Bouton flottant --}}
            <button type="button" class="guide-fab" data-guide-open aria-label="Ouvrir le guide d'aide">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                     stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/>
                </svg>
                <span>Besoin d'aide&nbsp;?</span>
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
                            <div class="guide-answer" data-guide-answer>{{ $q->answer }}</div>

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

        <script>
            (function () {
                function initGuide(root) {
                    if (root.__guideReady) return;   // ne pas ré-attacher deux fois
                    root.__guideReady = true;

                    var fab = root.querySelector('[data-guide-open]');
                    var closeBtn = root.querySelector('[data-guide-close]');
                    var list = root.querySelector('[data-guide-list]');
                    var subtitle = root.querySelector('[data-guide-subtitle]');
                    var details = root.querySelectorAll('[data-guide-detail]');
                    var supportsTTS = ('speechSynthesis' in window);
                    var speakingBtn = null;

                    // ---- Recherche (filtre côté client) --------------------
                    var searchInput = root.querySelector('[data-guide-search]');   // absent si liste courte
                    var noResults = root.querySelector('[data-guide-no-results]');
                    var qButtons = root.querySelectorAll('[data-guide-select]');

                    // On enlève accents + casse des DEUX côtés : « delegue » retrouve
                    // « Délégué ». (NFD sépare la lettre de son accent, qu'on efface.)
                    function normalize(s) {
                        return (s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
                    }
                    function applyFilter() {
                        if (!searchInput) return;
                        var query = normalize(searchInput.value.trim());
                        var visible = 0;
                        qButtons.forEach(function (b) {
                            var match = (query === '') || (normalize(b.textContent).indexOf(query) !== -1);
                            b.style.display = match ? '' : 'none';   // '' = revient au flex de la feuille de style
                            if (match) visible++;
                        });
                        if (noResults) noResults.style.display = (visible === 0) ? 'block' : 'none';
                    }
                    function resetSearch() {
                        if (searchInput) searchInput.value = '';
                        applyFilter();
                    }
                    if (searchInput) searchInput.addEventListener('input', applyFilter);

                    function stopSpeak() {
                        if (supportsTTS) window.speechSynthesis.cancel();
                        if (speakingBtn) { setSpeaking(speakingBtn, false); speakingBtn = null; }
                    }
                    function showList() {
                        list.classList.remove('is-hidden');
                        details.forEach(function (d) { d.classList.remove('is-current'); });
                        if (subtitle) subtitle.textContent = 'Choisissez une question';
                        stopSpeak();
                    }
                    function showDetail(id) {
                        list.classList.add('is-hidden');
                        details.forEach(function (d) {
                            d.classList.toggle('is-current', d.getAttribute('data-guide-detail') === id);
                        });
                        if (subtitle) subtitle.textContent = 'Réponse';
                        stopSpeak();
                    }
                    function openPanel() { root.classList.add('is-open'); }
                    function closePanel() { root.classList.remove('is-open'); showList(); resetSearch(); }

                    fab.addEventListener('click', openPanel);
                    closeBtn.addEventListener('click', closePanel);
                    root.querySelectorAll('[data-guide-select]').forEach(function (b) {
                        b.addEventListener('click', function () { showDetail(b.getAttribute('data-guide-select')); });
                    });
                    root.querySelectorAll('[data-guide-back]').forEach(function (b) {
                        b.addEventListener('click', showList);
                    });

                    // ---- Lecture vocale ------------------------------------
                    function setSpeaking(btn, on) {
                        btn.classList.toggle('is-speaking', on);
                        var lbl = btn.querySelector('[data-guide-listen-label]');
                        if (lbl) lbl.textContent = on ? 'Arrêter la lecture' : 'Écouter la réponse';
                    }
                    root.querySelectorAll('[data-guide-listen]').forEach(function (btn) {
                        if (!supportsTTS) {
                            btn.style.display = 'none';
                            var hint = btn.parentNode.querySelector('[data-guide-voice-hint]');
                            if (hint) hint.style.display = 'block';
                            return;
                        }
                        btn.addEventListener('click', function () {
                            if (speakingBtn === btn) { stopSpeak(); return; }
                            stopSpeak();
                            var answer = btn.parentNode.querySelector('[data-guide-answer]').textContent;
                            var u = new SpeechSynthesisUtterance(answer);
                            u.lang = 'fr-FR';
                            var fr = window.speechSynthesis.getVoices().find(function (v) {
                                return v.lang && v.lang.toLowerCase().indexOf('fr') === 0;
                            });
                            if (fr) u.voice = fr;
                            u.onend = function () { setSpeaking(btn, false); speakingBtn = null; };
                            u.onerror = function () { setSpeaking(btn, false); speakingBtn = null; };
                            speakingBtn = btn;
                            setSpeaking(btn, true);
                            window.speechSynthesis.speak(u);
                        });
                    });
                }

                function boot() {
                    document.querySelectorAll('[data-guide]').forEach(initGuide);
                }
                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', boot);
                } else {
                    boot();
                }
            })();
        </script>
    @endif
</div>
