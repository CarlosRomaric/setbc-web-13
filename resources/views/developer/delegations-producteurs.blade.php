{{--
    ============================================================================
     PAGE « DÉLÉGATIONS DES PRODUCTEURS » — /developer/delegations-producteurs
    ============================================================================

    Deux moitiés :

      - EN HAUT, le lanceur : il poste des options à la commande
        farmers:completer-delegations et affiche sa sortie BRUTE. Aucun chiffre
        n'est recalculé ici — l'écran montre ce que montrerait le terminal.

      - EN BAS, le suivi : le journal farmer_delegation_regularisations, une
        ligne par producteur régularisé, filtrable et exportable en Excel. Le
        bouton Excel reprend les filtres de l'écran : le fichier contient
        exactement ce qu'on voit (en entier, pas seulement la page affichée).

    Les CDN sont servis par cdnjs et non par jsdelivr : ce dernier est bloqué sur
    le réseau de l'entreprise (page muette en QA sans erreur applicative).
--}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Délégations des producteurs | SETBC</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">

    <style>
        /* Mêmes jetons que la page username-panelys : les deux outils doivent
           se ressembler, puisqu'ils fonctionnent de la même manière. */
        :root {
            --encre: #1b2034;
            --encre-douce: #5a6480;
            --bordure: #e3e7f0;
            --fond-doux: #f6f8fc;
            --accent: #4a5bd4;
            --danger: #c2334d;
        }

        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            color: var(--encre);
        }

        .navbar { background: rgba(0, 0, 0, 0.3); }
        .navbar-brand { color: #fff; font-weight: 600; }

        .main-card {
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 12px 36px rgba(16, 20, 40, 0.22);
            overflow: hidden;
        }

        .carte-entete { padding: 28px 32px 22px; border-bottom: 1px solid var(--bordure); }
        .carte-entete h1 { font-size: 1.5rem; font-weight: 650; margin: 0 0 6px; }
        .carte-corps { padding: 26px 32px 32px; }

        .section-titre {
            font-size: .75rem;
            font-weight: 700;
            letter-spacing: .08em;
            text-transform: uppercase;
            color: var(--encre-douce);
            margin-bottom: 14px;
        }

        .champ { display: flex; flex-direction: column; }
        /* Le legend du groupe KYC prend l'allure d'une étiquette ordinaire
           (Bootstrap le grossit et le fait flotter par défaut). */
        .champ > label,
        .champ > legend { font-size: .82rem; font-weight: 600; margin-bottom: 6px; min-height: 20px; float: none; }
        .champ .form-control, .champ .form-select { border-color: var(--bordure); border-radius: 9px; font-size: .9rem; }
        .champ .form-select, .champ input.form-control { height: 44px; }
        .champ .aide { font-size: .76rem; color: var(--encre-douce); margin-top: 6px; line-height: 1.35; }

        .panneau-parametres {
            background: var(--fond-doux);
            border: 1px solid var(--bordure);
            border-radius: 12px;
            padding: 22px 22px 14px;
        }

        .form-switch .form-check-input { width: 2.4em; height: 1.2em; margin-top: .15em; }
        .form-switch .form-check-input:checked { background-color: var(--accent); border-color: var(--accent); }

        .barre-actions { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-top: 20px; }

        .btn-principal {
            background: var(--accent); border-color: var(--accent); color: #fff;
            font-weight: 600; height: 44px; padding: 0 22px; border-radius: 9px;
        }
        .btn-principal:hover { background: #3c4cba; border-color: #3c4cba; color: #fff; }

        .btn-ecriture {
            height: 44px; padding: 0 22px; border-radius: 9px; font-weight: 600;
            color: var(--danger); border: 1px solid var(--danger); background: #fff;
        }
        .btn-ecriture:hover { background: var(--danger); color: #fff; }

        .pastille-etat { font-size: .82rem; color: var(--encre-douce); margin-left: auto; }

        .zone-ecriture {
            border: 1px solid #f0c36d; background: #fffaef;
            border-radius: 12px; padding: 18px 20px; margin-top: 16px;
        }

        .console-cadre { border-radius: 12px; overflow: hidden; border: 1px solid #10131c; }
        .console-entete {
            background: #10131c; color: #9aa3bd; font-size: .78rem;
            padding: 9px 16px; display: flex; align-items: center; gap: 10px;
        }
        .console {
            background: #1a1d29; color: #e6e6e6; padding: 18px; margin: 0;
            font-family: 'Consolas', 'Courier New', monospace; font-size: 12.5px; line-height: 1.5;
            min-height: 200px; max-height: 480px; overflow: auto; white-space: pre;
        }

        .resultat-lot {
            border: 1px solid #9fd3b0; background: #f0faf3;
            border-radius: 12px; padding: 14px 18px; margin-top: 14px;
        }

        .chiffre { font-size: 1.6rem; font-weight: 650; line-height: 1; }

        .table-journal th {
            font-size: .72rem; text-transform: uppercase; letter-spacing: .06em;
            color: var(--encre-douce); border-bottom-color: var(--bordure); white-space: nowrap;
        }
        .table-journal td { border-bottom-color: var(--bordure); font-size: .86rem; }
        .regle { font-size: .72rem; padding: 2px 8px; border-radius: 20px; background: #eef0fb; color: var(--accent); }
    </style>
</head>
<body>

<nav class="navbar navbar-dark">
    <div class="container">
        <a class="navbar-brand" href="{{ route('developer.dashboard') }}">
            <i class="fas fa-arrow-left me-2"></i> Tableau de bord développeur
        </a>
    </div>
</nav>

<div class="container py-4" style="max-width: 1180px;">
    <div class="main-card">

        <div class="carte-entete">
            <h1>Délégations des producteurs</h1>
            <p class="text-muted mb-3" style="max-width: 78ch;">
                Remplit <code>farmers.delegation</code> pour les producteurs qui n'ont pas de délégation
                régionale. La DR est déduite, dans cet ordre, du <strong>département</strong>, des
                <strong>2 premiers chiffres du matricule</strong> (comparés à <code>delegations.identifier</code>,
                « 15 » valant MAN), puis de la <strong>coopérative</strong>.
            </p>
            <div class="small text-muted pt-3" style="border-top: 1px solid var(--bordure);">
                <i class="fas fa-circle-info me-1"></i>
                Quand le département et le matricule désignent deux DR différentes, le producteur n'est
                <strong>pas</strong> modifié : il est signalé dans la sortie. Sans « Écrire », rien n'est modifié.
            </div>
        </div>

        <div class="carte-corps">

            {{-- ================================================================
                 1. LE LANCEUR
                 ================================================================ --}}
            <form id="formulaire" onsubmit="return false;">
                <div class="section-titre">Lancer la régularisation</div>

                <div class="panneau-parametres">
                    <div class="row g-4">
                        <div class="col-lg-4">
                            {{-- fieldset + legend : un groupe de cases se décrit ainsi pour
                                 les lecteurs d'écran (un <label> doit viser UN champ). --}}
                            <fieldset class="champ">
                                <legend>Statuts KYC</legend>
                                <div class="d-flex flex-wrap gap-3 pt-2">
                                    @foreach ($kycProposes as $k)
                                        <div class="form-check">
                                            {{-- 0 et 1 cochés par défaut : la demande d'origine
                                                 vise les producteurs dont la carte est délivrée. --}}
                                            <input class="form-check-input kyc" type="checkbox" value="{{ $k }}"
                                                   id="kyc{{ $loop->index }}" @if (in_array($k, ['0', '1'], true)) checked @endif>
                                            <label class="form-check-label" for="kyc{{ $loop->index }}">{{ $k }}</label>
                                        </div>
                                    @endforeach
                                </div>
                                <div class="aide">Aucun coché = tous les statuts.</div>
                            </fieldset>
                        </div>

                        <div class="col-lg-8">
                            <div class="champ">
                                <label for="matricules">Matricules à cibler (facultatif)</label>
                                <textarea class="form-control" id="matricules" rows="2"
                                          placeholder="07310105237, 02630101798…"></textarea>
                                <div class="aide">Un par ligne, ou séparés par des virgules. Vide = tous les producteurs sans DR.</div>
                            </div>
                        </div>
                    </div>

                    <div class="mt-3 pt-3" style="border-top: 1px solid var(--bordure);">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="hors_referentiel">
                            <label class="form-check-label small fw-semibold" for="hors_referentiel">
                                Traiter aussi les DR hors référentiel
                            </label>
                        </div>
                        <div class="small text-muted ms-5 ps-1">
                            Coché, la commande corrige aussi les DR mal orthographiées ou qui sont en réalité des départements.
                        </div>
                    </div>
                </div>

                <div class="barre-actions">
                    <button type="button" class="btn btn-principal" id="btn-simuler">
                        <i class="fas fa-eye me-2"></i>Simuler
                    </button>
                    <button type="button" class="btn btn-ecriture" id="btn-ouvrir-ecriture">
                        <i class="fas fa-pen me-2"></i>Appliquer…
                    </button>
                    {{-- aria-live : « Écriture terminée » est annoncé par les lecteurs d'écran. --}}
                    <span class="pastille-etat" id="etat" role="status" aria-live="polite"></span>
                </div>

                <div class="d-none" id="zone-ecriture-conteneur">
                    <div class="zone-ecriture">
                        <div class="d-flex gap-2 mb-3">
                            <i class="fas fa-triangle-exclamation mt-1" style="color: #d69016;"></i>
                            <div class="small">
                                L'écriture remplit la délégation des producteurs listés par la simulation.
                                Chaque producteur modifié est inscrit dans le journal ci-dessous (avec sa
                                valeur d'avant), et un CSV de sauvegarde est laissé sur le serveur.
                            </div>
                        </div>

                        <div class="champ" style="max-width: 460px;">
                            <label for="confirmation">
                                Recopiez <code>{{ $phraseDeConfirmation }}</code> pour autoriser l'écriture
                            </label>
                            <div class="d-flex gap-2">
                                <input type="text" class="form-control" id="confirmation" autocomplete="off"
                                       placeholder="{{ $phraseDeConfirmation }}">
                                <button type="button" class="btn btn-danger" id="btn-appliquer" disabled
                                        aria-describedby="aide-ecrire"
                                        style="height: 44px; border-radius: 9px; white-space: nowrap; font-weight: 600;">
                                    <i class="fas fa-database me-2"></i>Écrire
                                </button>
                            </div>
                            <div class="aide" id="aide-ecrire">
                                Lancez d'abord une simulation : « Écrire » s'active ensuite, tant que les paramètres ne changent pas.
                            </div>
                        </div>
                    </div>
                </div>
            </form>

            <div class="d-flex justify-content-between align-items-center mt-4 mb-2">
                <div class="section-titre mb-0">Sortie de la commande</div>
                <span id="code-sortie" class="small text-muted"></span>
            </div>

            <div class="console-cadre">
                <div class="console-entete">
                    <i class="fas fa-terminal"></i>
                    <span>farmers:completer-delegations</span>
                </div>
                <div class="console" id="console">Lancez une simulation pour voir le rapport.</div>
            </div>

            <div id="resultat-lot" class="resultat-lot d-none">
                <i class="fas fa-circle-check me-2" style="color: #2e8b57;"></i>
                <strong id="resultat-lot-texte"></strong>
                <a class="btn btn-sm btn-outline-secondary ms-2" id="resultat-lot-voir" href="#">
                    <i class="fas fa-list me-1"></i>Voir ces producteurs
                </a>
                <a class="btn btn-sm btn-success ms-1" id="resultat-lot-excel" href="#">
                    <i class="fas fa-file-excel me-1"></i>Rapport Excel
                </a>
                <div class="small text-muted mt-2">
                    Le journal ci-dessous date du chargement de la page :
                    <a href="#" id="actualiser-journal">l'actualiser</a> pour y voir cette exécution.
                </div>
            </div>

            {{-- ================================================================
                 2. LE SUIVI : JOURNAL DES PRODUCTEURS RÉGULARISÉS
                 ================================================================ --}}
            <hr class="my-5">

            <div class="d-flex justify-content-between align-items-end mb-3">
                <div>
                    <div class="section-titre mb-1">Producteurs régularisés</div>
                    <div class="chiffre">{{ number_format($total, 0, ',', ' ') }}</div>
                    <div class="small text-muted">au total, toutes exécutions confondues</div>
                </div>
                <a class="btn btn-success" href="{{ route('developer.delegations-producteurs.export', $filtres) }}">
                    <i class="fas fa-file-excel me-2"></i>Exporter en Excel
                    @if (array_filter($filtres)) <span class="small">(filtres appliqués)</span> @endif
                </a>
            </div>

            <form method="GET" action="{{ route('developer.delegations-producteurs') }}" class="panneau-parametres mb-3">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-4">
                        <div class="champ">
                            <label for="lot">Exécution</label>
                            <select class="form-select" id="lot" name="lot">
                                <option value="">Toutes</option>
                                @foreach ($lots as $l)
                                    <option value="{{ $l['id'] }}" @if (($filtres['lot'] ?? '') === $l['id']) selected @endif>
                                        {{ \Illuminate\Support\Carbon::parse($l['date'])->format('d/m/Y H:i') }}
                                        — {{ $l['producteurs'] }} prod. — {{ $l['auteur'] }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="col-lg-3">
                        <div class="champ">
                            <label for="delegation">DR attribuée</label>
                            <select class="form-select" id="delegation" name="delegation">
                                <option value="">Toutes</option>
                                @foreach ($delegations as $d)
                                    <option value="{{ $d }}" @if (($filtres['delegation'] ?? '') === $d) selected @endif>{{ $d }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="col-lg-3">
                        <div class="champ">
                            <label for="recherche">Matricule ou nom</label>
                            <input type="text" class="form-control" id="recherche" name="recherche"
                                   value="{{ $filtres['recherche'] ?? '' }}" placeholder="0731… ou KOUASSI">
                        </div>
                    </div>
                    <div class="col-lg-2 d-flex gap-2 pb-3">
                        {{-- Boutons sans texte : aria-label donne leur nom aux lecteurs d'écran
                             (title seul n'est pas lu de façon fiable). --}}
                        <button class="btn btn-principal flex-fill" type="submit" title="Filtrer" aria-label="Filtrer"><i class="fas fa-filter" aria-hidden="true"></i></button>
                        <a class="btn btn-outline-secondary d-flex align-items-center" style="height: 44px; border-radius: 9px;"
                           href="{{ route('developer.delegations-producteurs') }}" title="Effacer les filtres" aria-label="Effacer les filtres">
                            <i class="fas fa-xmark"></i>
                        </a>
                    </div>
                </div>
            </form>

            @if ($lignes->isEmpty())
                <div class="text-center text-muted py-5">
                    <i class="fas fa-inbox fa-2x mb-2 d-block"></i>
                    Aucun producteur régularisé
                    @if (array_filter($filtres)) pour ces filtres @else pour l'instant @endif.
                </div>
            @else
                <div class="table-responsive">
                    <table class="table table-sm align-middle table-journal">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Matricule</th>
                                <th>Producteur</th>
                                <th>KYC</th>
                                <th>Avant → DR attribuée</th>
                                <th>Règle</th>
                                <th>Lancé par</th>
                            </tr>
                        </thead>
                        <tbody>
                        @foreach ($lignes as $l)
                            <tr>
                                <td class="text-muted text-nowrap">{{ \Illuminate\Support\Carbon::parse($l->created_at)->format('d/m/Y H:i') }}</td>
                                <td><code>{{ $l->identifier }}</code></td>
                                <td>{{ $l->farmer_name }}</td>
                                <td>{{ $l->kyc }}</td>
                                <td class="text-nowrap">
                                    <span class="text-muted">{{ $l->delegation_avant !== null && $l->delegation_avant !== '' ? $l->delegation_avant : '∅' }}</span>
                                    → <strong>{{ $l->delegation_apres }}</strong>
                                </td>
                                <td><span class="regle">{{ $l->regle }}</span></td>
                                <td class="small text-muted">
                                    {{ $l->user_id ? ($utilisateurs[$l->user_id] ?? $l->user_id) : 'ligne de commande' }}
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <span class="small text-muted">
                        {{ $lignes->firstItem() }}–{{ $lignes->lastItem() }} sur {{ number_format($lignes->total(), 0, ',', ' ') }}
                    </span>
                    {{-- bootstrap-4 : la vue bootstrap-5 n'existe pas dans cette version de
                         Laravel, et le balisage de pagination est le même en Bootstrap 5. --}}
                    {{ $lignes->links('pagination::bootstrap-4') }}
                </div>
            @endif

        </div>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/js/bootstrap.bundle.min.js"></script>
<script>
    const url = @json(route('developer.delegations-producteurs.run'));
    const jeton = document.querySelector('meta[name="csrf-token"]').content;

    const consoleSortie = document.getElementById('console');
    const etat = document.getElementById('etat');
    const codeSortie = document.getElementById('code-sortie');
    const resultatLot = document.getElementById('resultat-lot');
    const btnAppliquer = document.getElementById('btn-appliquer');
    const aideEcrire = document.getElementById('aide-ecrire');

    // ------------------------------------------------------------------
    // L'ÉCRITURE EST LIÉE À LA SIMULATION
    // On retient les paramètres de la dernière simulation réussie ; « Écrire »
    // ne s'active que s'ils sont identiques aux paramètres actuels. C'est du
    // confort : le serveur refuse de toute façon une écriture qui ne suit pas
    // une simulation aux mêmes paramètres (le JavaScript se contourne).
    // ------------------------------------------------------------------
    let parametresSimules = null;

    function parametres() {
        return {
            kyc: Array.from(document.querySelectorAll('.kyc:checked')).map(c => c.value).sort(),
            matricules: document.getElementById('matricules').value || null,
            hors_referentiel: document.getElementById('hors_referentiel').checked,
        };
    }

    // Même normalisation que le serveur (découpage, chiffres seuls, tri) : coller
    // « A, B » ou « B A » désigne le même périmètre et ne doit pas griser le bouton.
    function empreinte(p) {
        const matricules = (p.matricules || '').split(/[\s,;]+/).filter(m => /^\d+$/.test(m));
        return JSON.stringify([p.kyc, [...new Set(matricules)].sort(), p.hors_referentiel]);
    }

    function majBoutonEcrire() {
        const pret = parametresSimules !== null && parametresSimules === empreinte(parametres());
        btnAppliquer.disabled = !pret;
        aideEcrire.textContent = pret
            ? 'Paramètres identiques à la dernière simulation : l’écriture portera sur les producteurs listés.'
            : (parametresSimules === null
                ? "Lancez d'abord une simulation : « Écrire » s'active ensuite, tant que les paramètres ne changent pas."
                : 'Les paramètres ont changé depuis la simulation : relancez-la avant d’écrire.');
    }

    document.querySelectorAll('.kyc, #matricules, #hors_referentiel')
        .forEach(champ => ['input', 'change'].forEach(evt => champ.addEventListener(evt, majBoutonEcrire)));

    document.getElementById('btn-ouvrir-ecriture').addEventListener('click', function () {
        document.getElementById('zone-ecriture-conteneur').classList.remove('d-none');
        document.getElementById('confirmation').focus();
    });

    document.getElementById('actualiser-journal').addEventListener('click', function (e) {
        e.preventDefault();
        window.location.reload();
    });

    document.getElementById('btn-simuler').addEventListener('click', () => lancer(false));
    btnAppliquer.addEventListener('click', () => lancer(true));

    // ------------------------------------------------------------------
    // LIRE LA RÉPONSE SANS SE TROMPER DE MESSAGE
    // Le serveur répond en JSON… sauf quand ce n'est pas lui qui répond : un
    // proxy qui coupe (504) ou une session expirée (419) renvoient du HTML.
    // r.json() échouerait alors avec « Unexpected token < », un message faux et
    // inquiétant au milieu d'une écriture. On traduit ces cas en clair.
    // ------------------------------------------------------------------
    function lireReponse(r, appliquer) {
        const estJson = (r.headers.get('content-type') || '').includes('application/json');

        if (!estJson) {
            let message = 'Réponse inattendue du serveur (HTTP ' + r.status + ').';
            if (r.status === 419) {
                message = 'Session expirée : rechargez la page, puis relancez la simulation.';
            } else if (r.status === 502 || r.status === 503 || r.status === 504) {
                message = 'Délai dépassé côté serveur (HTTP ' + r.status + ').'
                    + (appliquer
                        ? " L'écriture a pu se poursuivre : actualisez le journal AVANT de relancer quoi que ce soit."
                        : ' Réduisez le périmètre (statuts KYC, matricules) et relancez.');
            }
            return Promise.resolve({ ok: false, d: { message } });
        }

        return r.json().then(d => {
            // 422 de validation Laravel : le détail est dans « errors », le
            // « message » générique (« The given data was invalid ») n'apprend rien.
            if (d.errors) {
                d.message = Object.values(d.errors).flat().join('\n');
            }
            return { ok: r.ok, d };
        });
    }

    function lancer(appliquer) {
        const boutons = document.querySelectorAll('#formulaire button');
        boutons.forEach(b => b.disabled = true);

        const p = parametres();

        etat.textContent = appliquer ? 'Écriture en cours…' : 'Simulation en cours… (peut prendre une minute)';
        consoleSortie.textContent = '';
        codeSortie.textContent = '';
        resultatLot.classList.add('d-none');

        fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': jeton, 'Accept': 'application/json' },
            body: JSON.stringify(Object.assign({}, p, {
                appliquer: appliquer,
                confirmation: document.getElementById('confirmation').value || null,
            })),
        })
        .then(r => lireReponse(r, appliquer))
        .then(({ ok, d }) => {
            if (!ok || !d.success) {
                consoleSortie.textContent = d.message || 'La requête a échoué.';
                etat.textContent = '';

                // La commande a tourné mais a refusé d'écrire (verrou) : le serveur
                // a consommé la simulation, le bouton « Écrire » doit donc se griser.
                if (d.code_sortie !== undefined) {
                    parametresSimules = null;
                }
                return;
            }

            // La sortie est posée telle quelle : c'est le rapport de la commande.
            consoleSortie.textContent = d.sortie || '(aucune sortie)';
            codeSortie.textContent = 'code de sortie : ' + d.code_sortie;
            etat.textContent = d.applique ? 'Écriture terminée.' : "Simulation terminée — rien n'a été modifié.";

            // Une simulation réussie arme le bouton pour CES paramètres ; une
            // écriture le désarme : la suivante demandera une nouvelle simulation
            // (le serveur fait de même).
            parametresSimules = (!d.applique && d.code_sortie === 0) ? empreinte(p) : null;

            // Après une écriture : raccourcis vers le journal et l'Excel DE CETTE
            // exécution, pour ne pas avoir à la retrouver dans la liste.
            if (d.lot) {
                document.getElementById('resultat-lot-texte').textContent =
                    d.lot.producteurs + ' producteur(s) régularisé(s) par cette exécution.';
                document.getElementById('resultat-lot-voir').href = d.lot.voir;
                document.getElementById('resultat-lot-excel').href = d.lot.excel;
                resultatLot.classList.remove('d-none');
            }
        })
        .catch(e => {
            consoleSortie.textContent = 'Erreur réseau (connexion interrompue ?) : ' + e.message;
            etat.textContent = '';
        })
        .finally(() => {
            boutons.forEach(b => b.disabled = false);
            document.getElementById('confirmation').value = '';
            // Le bouton « Écrire » suit sa propre règle, pas celle des autres.
            majBoutonEcrire();
        });
    }
</script>
</body>
</html>
