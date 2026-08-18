@extends('backend.layouts.app')

@section('section-title')
    <b class="uppercase">Aide et assistance</b>
@endsection

@section('content')
    <div class="py-4">
        <div class="flex justify-end pt-2 pb-4 gap-2">
            {{-- Ouvre le popup du formulaire, en mode « ajout » (sans id de question). --}}
            <a onclick="Livewire.emit('openModal', 'guide.create-guide-question')" class="btn-primary" style="cursor:pointer;">
                Ajouter une question <i class="fa fa-plus" aria-hidden="true"></i>
            </a>
        </div>

        @livewire('guide.guide-question-table')
    </div>
@endsection

{{--
    L'ÉDITEUR DE TEXTE ENRICHI (Trix) — chargé UNIQUEMENT sur cette page.

    Les deux fichiers sont déposés dans public/assets/plugins/trix/ ; ils ne
    passent ni par npm ni par un CDN (voir le README qui les accompagne). On les
    charge ici, et pas dans le gabarit commun, pour ne pas imposer 200 Ko de
    JavaScript à toutes les pages du back-office : le formulaire du guide est le
    seul écran qui en a besoin.
--}}
@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/plugins/trix/trix.css') }}">
    <style>
        .guide-trix-editor { min-height: 180px; }
        .guide-trix-editor:empty::before { color: #9ca3af; }

        /* Les pièces jointes sont refusées côté serveur (aucune image n'est
           autorisée) : on retire le bouton qui laisserait croire le contraire. */
        trix-toolbar .trix-button-group--file-tools { display: none; }

        /*
         * ⚠️ CES RÈGLES NE SONT PAS DÉCORATIVES, ELLES SONT NÉCESSAIRES.
         *
         * resources/css/app.css charge « @tailwind base », dont le reset met
         * « list-style: none » et supprime marges et retrait sur ul/ol — PARTOUT,
         * y compris à l'intérieur de la zone de saisie. Et la feuille de Trix ne
         * contient aucune règle sur les listes : elle compte sur les styles par
         * défaut du navigateur, que Tailwind vient d'effacer.
         *
         * Sans ce bloc, cliquer sur « liste à puces » crée bien le <ul><li> et
         * l'enregistre, mais l'écran ne bouge pas : le rédacteur croit que le
         * bouton ne marche pas.
         *
         * Ces règles reprennent volontairement celles de « .guide-answer », dans
         * resources/views/livewire/interactive-guide.blade.php : ce que l'on voit
         * en écrivant doit correspondre à ce que verra le lecteur. Toute
         * modification ici doit être reportée là-bas, et inversement.
         */
        .guide-trix-editor p { margin: 0 0 10px; }
        .guide-trix-editor strong, .guide-trix-editor b { font-weight: 700; }
        .guide-trix-editor em, .guide-trix-editor i { font-style: italic; }
        .guide-trix-editor u { text-decoration: underline; }
        .guide-trix-editor del, .guide-trix-editor s, .guide-trix-editor strike { text-decoration: line-through; }
        .guide-trix-editor h1 { font-size: 18px; font-weight: 700; margin: 14px 0 8px; }
        .guide-trix-editor h2 { font-size: 16.5px; font-weight: 700; margin: 14px 0 8px; }
        .guide-trix-editor h3, .guide-trix-editor h4 { font-size: 15px; font-weight: 700; margin: 12px 0 6px; }
        .guide-trix-editor ul, .guide-trix-editor ol { margin: 0 0 10px; padding-left: 22px; }
        .guide-trix-editor ul { list-style: disc; }
        .guide-trix-editor ol { list-style: decimal; }
        .guide-trix-editor li { margin-bottom: 4px; }
        /* Une liste imbriquée change de puce, comme le ferait un navigateur. */
        .guide-trix-editor ul ul { list-style: circle; }
        .guide-trix-editor ul ul ul { list-style: square; }
        .guide-trix-editor a { color: #678635; text-decoration: underline; }
        .guide-trix-editor blockquote {
            margin: 0 0 10px; padding: 4px 0 4px 12px;
            border-left: 3px solid #678635; color: #4a5c61;
        }
        .guide-trix-editor pre {
            margin: 0 0 10px; padding: 10px; background: #f2f5f6; border-radius: 6px;
            font-size: 13px; overflow-x: auto; white-space: pre-wrap;
        }
    </style>
@endpush

@push('scripts')
    <script src="{{ asset('assets/plugins/trix/trix.umd.min.js') }}"></script>
    <script>
        /*
         * LE PONT ENTRE TRIX ET LIVEWIRE
         *
         * Trix recopie déjà son HTML dans le champ caché désigné par son attribut
         * « input ». Mais Livewire ne surveille pas ce champ : il n'écoute que
         * l'événement « input », que Trix n'émet pas. Sans ce pont, on tape dans
         * l'éditeur et le serveur ne reçoit jamais rien.
         *
         * L'écoute est posée sur le document, une seule fois au chargement de la
         * page : le formulaire est un popup, il n'existe pas encore à cet instant.
         * Un écouteur posé sur l'éditeur lui-même ne survivrait pas à sa
         * fermeture puis sa réouverture.
         */
        document.addEventListener('trix-change', function (event) {
            var inputId = event.target.getAttribute('input');
            if (!inputId) return;

            var input = document.getElementById(inputId);
            if (!input) return;

            // bubbles: true — Livewire écoute au niveau du composant, pas du champ.
            input.dispatchEvent(new Event('input', { bubbles: true }));
        });

        /*
         * Glisser-déposer d'un fichier dans l'éditeur : on refuse.
         * Trix l'accepterait et insérerait une balise <img> ou un lien de
         * téléchargement — que le nettoyage serveur retirerait ensuite sans rien
         * dire. Mieux vaut bloquer tout de suite, à la source.
         */
        document.addEventListener('trix-file-accept', function (event) {
            event.preventDefault();
        });
    </script>
@endpush
