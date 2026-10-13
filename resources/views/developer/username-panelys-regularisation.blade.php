{{--
    ============================================================================
     PAGE « IDENTIFIANTS PANELYS PARTAGÉS » — /developer/username-panelys
    ============================================================================

    Cette page ne décide rien : elle poste des options à la commande
    users:regulariser-username-panelys et affiche sa sortie BRUTE.
    Aucun chiffre n'est recalculé ici — celui qui lit l'écran voit exactement ce
    que verrait un développeur dans son terminal.

    Les CDN sont servis par cdnjs et non par jsdelivr : ce dernier est bloqué sur
    le réseau de l'entreprise, ce qui rend la page muette en QA sans qu'aucune
    erreur applicative n'apparaisse.
--}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Identifiants Panelys partagés | SETBC</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">

    <style>
        /* ------------------------------------------------------------------
           Jetons de couleur : une seule source pour toute la page, de facon a
           ce qu'un changement de teinte ne se fasse pas a douze endroits.
           ------------------------------------------------------------------ */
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

        .carte-entete {
            padding: 28px 32px 22px;
            border-bottom: 1px solid var(--bordure);
        }

        .carte-entete h1 {
            font-size: 1.5rem;
            font-weight: 650;
            margin: 0 0 6px;
        }

        .carte-corps { padding: 26px 32px 32px; }

        .section-titre {
            font-size: .75rem;
            font-weight: 700;
            letter-spacing: .08em;
            text-transform: uppercase;
            color: var(--encre-douce);
            margin-bottom: 14px;
        }

        /* ------------------------------------------------------------------
           L'ALIGNEMENT DES CHAMPS
           Chaque champ est une colonne de trois etages de hauteur FIXE :
           etiquette, controle, aide. Sans ces hauteurs, une aide de deux lignes
           decalait son voisin vers le bas et la rangee partait en escalier.
           ------------------------------------------------------------------ */
        .champ { display: flex; flex-direction: column; }

        .champ > label {
            font-size: .82rem;
            font-weight: 600;
            color: var(--encre);
            margin-bottom: 6px;
            min-height: 20px;
        }

        .champ .form-control,
        .champ .form-select {
            height: 44px;
            border-color: var(--bordure);
            border-radius: 9px;
            font-size: .9rem;
        }

        .champ .form-control:focus,
        .champ .form-select:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px rgba(74, 91, 212, .14);
        }

        .champ .aide {
            font-size: .76rem;
            color: var(--encre-douce);
            margin-top: 6px;
            min-height: 32px;
            line-height: 1.35;
        }

        .panneau-parametres {
            background: var(--fond-doux);
            border: 1px solid var(--bordure);
            border-radius: 12px;
            padding: 22px 22px 14px;
        }

        .ligne-option {
            border-top: 1px solid var(--bordure);
            margin-top: 6px;
            padding-top: 16px;
        }

        .form-switch .form-check-input { width: 2.4em; height: 1.2em; margin-top: .15em; }
        .form-switch .form-check-input:checked { background-color: var(--accent); border-color: var(--accent); }

        .barre-actions {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 20px;
        }

        .btn-principal {
            background: var(--accent);
            border-color: var(--accent);
            color: #fff;
            font-weight: 600;
            height: 44px;
            padding: 0 22px;
            border-radius: 9px;
        }

        .btn-principal:hover { background: #3c4cba; border-color: #3c4cba; color: #fff; }

        .btn-ecriture {
            height: 44px;
            padding: 0 22px;
            border-radius: 9px;
            font-weight: 600;
            color: var(--danger);
            border: 1px solid var(--danger);
            background: #fff;
        }

        .btn-ecriture:hover { background: var(--danger); color: #fff; }

        .pastille-etat {
            font-size: .82rem;
            color: var(--encre-douce);
            margin-left: auto;
        }

        .zone-ecriture {
            border: 1px solid #f0c36d;
            background: #fffaef;
            border-radius: 12px;
            padding: 18px 20px;
            margin-top: 16px;
        }

        /* ------------------------------------------------------------------
           La console garde sa barre d'entete : le code de sortie doit etre lu
           AVEC la sortie, pas a l'autre bout de la page.
           ------------------------------------------------------------------ */
        .console-cadre {
            border-radius: 12px;
            overflow: hidden;
            border: 1px solid #10131c;
        }

        .console-entete {
            background: #10131c;
            color: #9aa3bd;
            font-size: .78rem;
            padding: 9px 16px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .console {
            background: #1a1d29;
            color: #e6e6e6;
            padding: 18px;
            margin: 0;
            font-family: 'Consolas', 'Courier New', monospace;
            font-size: 12.5px;
            line-height: 1.5;
            min-height: 280px;
            max-height: 560px;
            overflow: auto;
            white-space: pre;
        }

        .table-instantanes th {
            font-size: .72rem;
            text-transform: uppercase;
            letter-spacing: .06em;
            color: var(--encre-douce);
            border-bottom-color: var(--bordure);
        }

        .table-instantanes td { border-bottom-color: var(--bordure); font-size: .88rem; }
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

<div class="container py-4" style="max-width: 1080px;">
    <div class="main-card">

        <div class="carte-entete">
            <h1>Identifiants Panelys partagés</h1>
            <p class="text-muted mb-3" style="max-width: 72ch;">
                Remet <code>username_panelys</code> sur sa valeur attendue. Cette valeur est le
                <code>senderNumber</code> de chaque transfert PUSH : un compte qui porte celle de
                quelqu'un d'autre fait débiter le mauvais compte.
            </p>

            <div class="row g-3">
                <div class="col-md-4">
                    <div class="d-flex gap-2">
                        <i class="fas fa-building-columns mt-1" style="color: var(--accent);"></i>
                        <div>
                            <div class="fw-semibold small">Coopérative</div>
                            <div class="small text-muted"><code>225</code> + téléphone de la coopérative :
                                l'administrateur opère au nom de la structure.</div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="d-flex gap-2">
                        <i class="fas fa-user-tie mt-1" style="color: var(--accent);"></i>
                        <div>
                            <div class="fw-semibold small">Délégué</div>
                            <div class="small text-muted"><code>225</code> + son propre téléphone :
                                il dispose de son compte PUSH.</div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="d-flex gap-2">
                        <i class="fas fa-ban mt-1" style="color: var(--encre-douce);"></i>
                        <div>
                            <div class="fw-semibold small">ADG et magasinier</div>
                            <div class="small text-muted">Aucune valeur : pas de compte de monnaie
                                électronique rattaché. La colonne est vidée.</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="small text-muted mt-3 pt-3" style="border-top: 1px solid var(--bordure);">
                <i class="fas fa-circle-info me-1"></i>
                <strong>Hors périmètre :</strong> <code>COOPERATIVE-SUPERVISEUR</code>, qui hérite
                légitimement du numéro de son administrateur — le corriger le couperait de son compte.
                Sans « Appliquer », rien n'est écrit.
            </div>
        </div>

        <div class="carte-corps">

            <form id="formulaire">
                <div class="section-titre">Paramètres d'exécution</div>

                <div class="panneau-parametres">
                    <div class="row g-3">
                        <div class="col-lg-3 col-md-6">
                            <div class="champ">
                                <label for="profil">Profil</label>
                                <select class="form-select" id="profil">
                                    <option value="cooperative">Coopérative</option>
                                    <option value="delegue">Délégué</option>
                                    <option value="adg">ADG</option>
                                    <option value="magasinier">Magasinier</option>
                                </select>
                                <div class="aide">Décide de la règle de calcul appliquée.</div>
                            </div>
                        </div>

                        <div class="col-lg-3 col-md-6">
                            <div class="champ">
                                <label for="valeur">Identifiant à cibler</label>
                                <input type="text" class="form-control" id="valeur" placeholder="0796000001">
                                <div class="aide">Avec ou sans le préfixe 225. Vide = tous.</div>
                            </div>
                        </div>

                        <div class="col-lg-3 col-md-6">
                            <div class="champ">
                                <label for="reference">Référence de coopérative</label>
                                <input type="text" class="form-control" id="reference" placeholder="SC020134">
                                <div class="aide">Vide = toutes les coopératives.</div>
                            </div>
                        </div>

                        <div class="col-lg-3 col-md-6">
                            <div class="champ">
                                <label for="limite">Limite de comptes</label>
                                <input type="number" class="form-control" id="limite" min="0" max="5000" placeholder="0">
                                <div class="aide">0 = aucune limite. Utile au premier passage.</div>
                            </div>
                        </div>
                    </div>

                    <div class="ligne-option">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="seulement_doublons" checked>
                            <label class="form-check-label small fw-semibold" for="seulement_doublons">
                                Uniquement les numéros partagés par plusieurs comptes
                            </label>
                        </div>
                        <div class="small text-muted ms-5 ps-1">
                            Décoché, la commande corrige aussi les comptes simplement non conformes.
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
                    <span class="pastille-etat" id="etat"></span>
                </div>

                <div class="d-none" id="zone-ecriture-conteneur">
                    <div class="zone-ecriture">
                        <div class="d-flex gap-2 mb-3">
                            <i class="fas fa-triangle-exclamation mt-1" style="color: #d69016;"></i>
                            <div class="small">
                                L'écriture modifie le <code>username_panelys</code> des comptes listés par
                                la simulation. Un instantané CSV des valeurs d'avant est produit
                                automatiquement et proposé au téléchargement : c'est le seul moyen de
                                revenir en arrière ligne à ligne.
                            </div>
                        </div>

                        <div class="champ" style="max-width: 460px;">
                            <label for="confirmation">
                                Recopiez <code>{{ $phraseDeConfirmation }}</code> pour autoriser l'écriture
                            </label>
                            <div class="d-flex gap-2">
                                <input type="text" class="form-control" id="confirmation" autocomplete="off"
                                       placeholder="{{ $phraseDeConfirmation }}">
                                <button type="button" class="btn btn-danger" id="btn-appliquer"
                                        style="height: 44px; border-radius: 9px; white-space: nowrap; font-weight: 600;">
                                    <i class="fas fa-database me-2"></i>Écrire
                                </button>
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
                    <span>users:regulariser-username-panelys</span>
                </div>
                <div class="console" id="console">Lancez une simulation pour voir le rapport.</div>
            </div>

            <div id="lien-instantane" class="mt-3 d-none">
                <a class="btn btn-sm btn-success" id="lien-instantane-a" href="#">
                    <i class="fas fa-download me-2"></i>Télécharger l'instantané de cette exécution
                </a>
            </div>

            @if (! empty($instantanes))
                <div class="section-titre mt-4">Instantanés précédents</div>
                <table class="table table-sm align-middle table-instantanes">
                    <thead>
                        <tr><th>Fichier</th><th>Date</th><th class="text-end">Taille</th><th></th></tr>
                    </thead>
                    <tbody>
                    @foreach ($instantanes as $i)
                        <tr>
                            <td><code>{{ $i['nom'] }}</code></td>
                            <td class="text-muted">{{ $i['date'] }}</td>
                            <td class="text-end text-muted">{{ number_format($i['taille'] / 1024, 1, ',', ' ') }} Ko</td>
                            <td class="text-end">
                                <a class="btn btn-sm btn-outline-secondary" href="{{ $i['url'] }}">
                                    <i class="fas fa-download"></i>
                                </a>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif

        </div>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/js/bootstrap.bundle.min.js"></script>
<script>
    const url = @json(route('developer.username-panelys.run'));
    const jeton = document.querySelector('meta[name="csrf-token"]').content;

    const consoleSortie = document.getElementById('console');
    const etat = document.getElementById('etat');
    const codeSortie = document.getElementById('code-sortie');
    const lienInstantane = document.getElementById('lien-instantane');
    const lienInstantaneA = document.getElementById('lien-instantane-a');

    document.getElementById('btn-ouvrir-ecriture').addEventListener('click', function () {
        document.getElementById('zone-ecriture-conteneur').classList.remove('d-none');
        document.getElementById('confirmation').focus();
    });

    document.getElementById('btn-simuler').addEventListener('click', () => lancer(false));
    document.getElementById('btn-appliquer').addEventListener('click', () => lancer(true));

    function lancer(appliquer) {
        const boutons = document.querySelectorAll('#formulaire button');
        boutons.forEach(b => b.disabled = true);

        etat.textContent = appliquer ? 'Écriture en cours…' : 'Simulation en cours…';
        consoleSortie.textContent = '';
        codeSortie.textContent = '';
        lienInstantane.classList.add('d-none');

        fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': jeton, 'Accept': 'application/json' },
            body: JSON.stringify({
                profil: document.getElementById('profil').value,
                valeur: document.getElementById('valeur').value || null,
                reference: document.getElementById('reference').value || null,
                limite: document.getElementById('limite').value || null,
                seulement_doublons: document.getElementById('seulement_doublons').checked,
                appliquer: appliquer,
                confirmation: document.getElementById('confirmation').value || null,
            }),
        })
        .then(r => r.json().then(d => ({ ok: r.ok, d })))
        .then(({ ok, d }) => {
            if (!ok || !d.success) {
                consoleSortie.textContent = d.message || 'La requête a échoué.';
                etat.textContent = '';
                return;
            }

            // La sortie est posée telle quelle : c'est le rapport de la commande,
            // tableaux compris, et non une reformulation.
            consoleSortie.textContent = d.sortie || '(aucune sortie)';
            codeSortie.textContent = 'code de sortie : ' + d.code_sortie
                + (d.code_sortie === 0 ? '' : " — la commande a refusé d'écrire");
            etat.textContent = d.applique ? 'Écriture terminée.' : "Simulation terminée — rien n'a été modifié.";

            if (d.instantane) {
                lienInstantaneA.href = d.instantane.url;
                lienInstantane.classList.remove('d-none');
            }
        })
        .catch(e => {
            consoleSortie.textContent = 'Erreur réseau : ' + e.message;
            etat.textContent = '';
        })
        .finally(() => {
            boutons.forEach(b => b.disabled = false);
            document.getElementById('confirmation').value = '';
        });
    }
</script>
</body>
</html>
