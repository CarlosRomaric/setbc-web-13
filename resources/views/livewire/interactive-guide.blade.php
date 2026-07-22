{{--
    ========================================================================
     LE VOLET DU GUIDE INTERACTIF (vue)
    ========================================================================

    Un seul élément racine pour Livewire (le <div> extérieur). À l'intérieur,
    Alpine.js pilote uniquement l'AFFICHAGE (ouvrir/fermer, liste ↔ réponse) et
    la lecture vocale. Le CONTENU (questions, réponses) est rendu par le serveur,
    en vrai HTML — pas dans un blob JavaScript.

    Pourquoi ce choix ? Parce que ce guide s'adresse à des utilisateurs peu à
    l'aise avec l'outil : le texte doit être lisible par un lecteur d'écran et
    présent dans la page, pas caché dans un tableau JS. Alpine ne fait que
    montrer/masquer des blocs déjà écrits.

    Style AUTONOME (bloc <style>, classes « guide-* ») pour survivre à un « purge »
    Tailwind ; icônes en SVG en ligne, aucune dépendance à une police d'icônes.

    Si l'utilisateur n'a aucune question visible, on n'affiche RIEN.
--}}
<div>
    @if ($questions->isNotEmpty())
        <style>
            .guide-root { --guide-teal:#0b6b7a; --guide-teal-d:#075462; --guide-ink:#15292f; --guide-line:#e4eaeb; }
            [x-cloak] { display:none !important; }

            .guide-fab {
                position:fixed; right:22px; bottom:22px; z-index:9998;
                display:flex; align-items:center; gap:9px;
                background:var(--guide-teal); color:#fff; border:none; cursor:pointer;
                padding:13px 18px; border-radius:40px;
                box-shadow:0 6px 20px rgba(7,84,98,.35);
                font-family:'Segoe UI',Arial,sans-serif; font-size:15px; font-weight:600;
                transition:transform .12s ease, background .12s ease;
            }
            .guide-fab:hover { background:var(--guide-teal-d); transform:translateY(-1px); }
            .guide-fab svg { width:22px; height:22px; flex:none; }

            .guide-panel {
                position:fixed; right:22px; bottom:84px; z-index:9999;
                width:360px; max-width:calc(100vw - 32px); height:520px; max-height:calc(100vh - 120px);
                background:#fff; border-radius:16px; overflow:hidden;
                box-shadow:0 16px 44px rgba(15,41,47,.28);
                display:flex; flex-direction:column;
                font-family:'Segoe UI',Arial,sans-serif; color:var(--guide-ink);
            }
            .guide-head { background:var(--guide-teal); color:#fff; padding:16px 18px; display:flex; align-items:center; gap:11px; }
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

            .guide-q {
                display:flex; align-items:center; gap:10px; width:100%; text-align:left;
                background:#f5f8f8; border:1px solid var(--guide-line); border-radius:11px;
                padding:13px 14px; margin-bottom:9px; cursor:pointer;
                font-size:14.5px; color:var(--guide-ink); line-height:1.35;
                transition:background .1s ease, border-color .1s ease;
            }
            .guide-q:hover { background:#eaf3f4; border-color:#bfdde1; }
            .guide-q .guide-q-ico { color:var(--guide-teal); flex:none; }
            .guide-q .guide-q-chevron { margin-left:auto; color:#9aa9ad; flex:none; }

            .guide-back {
                display:inline-flex; align-items:center; gap:6px; background:none; border:none;
                color:var(--guide-teal); font-weight:600; font-size:13.5px; cursor:pointer;
                padding:4px 0; margin-bottom:10px;
            }
            .guide-question-title { font-size:16px; font-weight:700; line-height:1.3; margin-bottom:10px; }
            .guide-answer { font-size:14.5px; line-height:1.6; color:#2c3f44; white-space:pre-line; }

            .guide-listen {
                display:inline-flex; align-items:center; gap:8px; margin-top:16px;
                background:var(--guide-teal); color:#fff; border:none; cursor:pointer;
                padding:11px 16px; border-radius:30px; font-size:14px; font-weight:600;
            }
            .guide-listen:hover { background:var(--guide-teal-d); }
            .guide-listen.is-speaking { background:#b23b3b; }
            .guide-listen svg { width:18px; height:18px; }
            .guide-voice-hint { font-size:11.5px; color:#8a999d; margin-top:8px; }
        </style>

        <div class="guide-root" x-data="guideWidget()">

            {{-- Bouton flottant --}}
            <button type="button" class="guide-fab" @click="open = true" x-show="!open"
                    aria-label="Ouvrir le guide d'aide">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                     stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/>
                </svg>
                <span>Besoin d'aide ?</span>
            </button>

            {{-- Panneau --}}
            <div class="guide-panel" x-show="open" x-cloak x-transition.opacity role="dialog" aria-label="Guide interactif">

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
                        <div class="guide-sub" x-text="current ? 'Réponse' : 'Choisissez une question'"></div>
                    </div>
                    <button type="button" class="guide-close" @click="closePanel()" aria-label="Fermer">&times;</button>
                </div>

                <div class="guide-body">

                    {{-- LISTE (rendue par le serveur) --}}
                    <div x-show="current === null">
                        @foreach ($questions as $q)
                            <button type="button" class="guide-q" @click="stop(); current = '{{ $q->id }}'">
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

                    {{-- DÉTAIL : un bloc par question, montré selon la sélection --}}
                    @foreach ($questions as $q)
                        <div x-show="current === '{{ $q->id }}'" x-cloak>
                            <button type="button" class="guide-back" @click="stop(); current = null">
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor"
                                     stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <polyline points="15 18 9 12 15 6"/>
                                </svg>
                                Retour aux questions
                            </button>

                            <div class="guide-question-title">{{ $q->question }}</div>
                            <div class="guide-answer">{{ $q->answer }}</div>

                            <button type="button" class="guide-listen" :class="{ 'is-speaking': speaking }"
                                    @click="toggleSpeech(@js($q->answer))" x-show="voiceAvailable">
                                <template x-if="!speaking">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                         stroke-linecap="round" stroke-linejoin="round">
                                        <polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"/>
                                        <path d="M15.54 8.46a5 5 0 0 1 0 7.07M19.07 4.93a10 10 0 0 1 0 14.14"/>
                                    </svg>
                                </template>
                                <template x-if="speaking">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                         stroke-linecap="round" stroke-linejoin="round">
                                        <rect x="6" y="5" width="4" height="14"/><rect x="14" y="5" width="4" height="14"/>
                                    </svg>
                                </template>
                                <span x-text="speaking ? 'Arrêter la lecture' : 'Écouter la réponse'"></span>
                            </button>
                            <div class="guide-voice-hint" x-show="!voiceAvailable">
                                La lecture vocale n'est pas disponible sur cet appareil.
                            </div>
                        </div>
                    @endforeach

                </div>
            </div>
        </div>

        <script>
            function guideWidget() {
                return {
                    open: false,
                    current: null,
                    speaking: false,
                    // Le bouton d'écoute n'apparaît que si le navigateur sait parler.
                    voiceAvailable: ('speechSynthesis' in window),

                    closePanel() { this.stop(); this.open = false; this.current = null; },

                    toggleSpeech(text) { this.speaking ? this.stop() : this.speak(text); },

                    speak(text) {
                        if (!this.voiceAvailable || !text) return;
                        window.speechSynthesis.cancel();
                        const u = new SpeechSynthesisUtterance(text);
                        u.lang = 'fr-FR';
                        const fr = window.speechSynthesis.getVoices().find(v => v.lang && v.lang.toLowerCase().startsWith('fr'));
                        if (fr) u.voice = fr;
                        u.onend = () => { this.speaking = false; };
                        u.onerror = () => { this.speaking = false; };
                        this.speaking = true;
                        window.speechSynthesis.speak(u);
                    },

                    stop() {
                        if (this.voiceAvailable) window.speechSynthesis.cancel();
                        this.speaking = false;
                    },
                };
            }
        </script>
    @endif
</div>
