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
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .navbar { background: rgba(0, 0, 0, 0.3); }
        .navbar-brand { color: #fff; font-weight: 600; }

        .main-card {
            background: #fff;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
        }

        .console {
            background: #1a1d29;
            color: #e6e6e6;
            padding: 20px;
            border-radius: 10px;
            font-family: 'Courier New', monospace;
            font-size: 13px;
            min-height: 280px;
            max-height: 560px;
            overflow: auto;
            white-space: pre;
        }

        .zone-ecriture {
            border: 1px solid #f0c36d;
            background: #fff9e6;
            border-radius: 10px;
            padding: 16px;
        }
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

<div class="container py-4">
    <div class="main-card">

        <h2 class="mb-1">Identifiants Panelys partagés</h2>
        <p class="text-muted">
            Remet <code>username_panelys</code> sur sa valeur attendue. Cette valeur est le
            <code>senderNumber</code> de chaque transfert PUSH : un compte qui porte celle de quelqu'un
            d'autre fait débiter le mauvais compte.
        </p>

        <div class="alert alert-info small mb-2">
            <strong>La règle dépend du profil</strong>, parce que le compte PUSH n'appartient pas à la
            même personne :
            <ul class="mb-0 mt-1">
                <li><strong>Coopérative</strong> — <code>225</code> + le téléphone de la
                    <em>coopérative</em> : l'administrateur opère au nom de la structure.</li>
                <li><strong>Délégué</strong> — <code>225</code> + le téléphone <em>du délégué</em> :
                    il dispose de son propre compte PUSH.</li>
                <li><strong>ADG et magasinier</strong> — <em>aucune valeur</em> : ces profils n'ont
                    pas de compte de monnaie électronique rattaché au système, donc toute valeur
                    présente est celle de quelqu'un d'autre. La colonne est vidée.</li>
            </ul>
        </div>

        <div class="alert alert-secondary small">
            <strong>Hors périmètre :</strong> <code>COOPERATIVE-SUPERVISEUR</code>, qui hérite
            légitimement du numéro de son administrateur — le corriger le couperait de son compte.
            Sans « Appliquer », rien n'est écrit.
        </div>

        <form id="formulaire" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label" for="profil">Profil</label>
                <select class="form-select" id="profil">
                    <option value="cooperative">Coopérative — 225 + tél. de la coopérative</option>
                    <option value="delegue">Délégué — 225 + tél. du délégué</option>
                    <option value="adg">ADG — aucune valeur</option>
                    <option value="magasinier">Magasinier — aucune valeur</option>
                </select>
                <div class="form-text">Décide de la règle de calcul.</div>
            </div>

            <div class="col-md-3">
                <label class="form-label" for="valeur">Identifiant à cibler</label>
                <input type="text" class="form-control" id="valeur" placeholder="ex. 0796000001">
                <div class="form-text">Les deux formes sont acceptées (avec ou sans 225).</div>
            </div>

            <div class="col-md-3">
                <label class="form-label" for="reference">Référence de coopérative</label>
                <input type="text" class="form-control" id="reference" placeholder="toutes (ex. SC020134)">
                <div class="form-text">Vide = toutes les coopératives.</div>
            </div>

            <div class="col-md-3">
                <label class="form-label" for="limite">Limite de comptes</label>
                <input type="number" class="form-control" id="limite" min="0" max="5000" placeholder="0 = aucune">
                <div class="form-text">Pour un premier passage borné.</div>
            </div>

            <div class="col-md-5">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="seulement_doublons" checked>
                    <label class="form-check-label" for="seulement_doublons">
                        Uniquement les numéros partagés par plusieurs comptes
                    </label>
                </div>
                <div class="form-text">
                    Décoché, la commande corrige aussi les comptes simplement non conformes.
                </div>
            </div>

            <div class="col-12">
                <button type="button" class="btn btn-primary" id="btn-simuler">
                    <i class="fas fa-eye me-1"></i> Simuler
                </button>
                <button type="button" class="btn btn-outline-danger ms-2" id="btn-ouvrir-ecriture">
                    <i class="fas fa-pen me-1"></i> Appliquer…
                </button>
                <span class="ms-3 text-muted small" id="etat"></span>
            </div>

            <div class="col-12 d-none" id="zone-ecriture-conteneur">
                <div class="zone-ecriture">
                    <p class="mb-2">
                        <i class="fas fa-triangle-exclamation text-warning me-1"></i>
                        L'écriture modifie le numéro PUSH des comptes listés par la simulation.
                        Un instantané CSV des valeurs d'avant est produit automatiquement et proposé au
                        téléchargement : c'est le seul moyen de revenir en arrière ligne à ligne.
                    </p>
                    <label class="form-label" for="confirmation">
                        Recopiez <code>{{ $phraseDeConfirmation }}</code> pour autoriser l'écriture
                    </label>
                    <div class="d-flex gap-2">
                        <input type="text" class="form-control" id="confirmation" autocomplete="off"
                               placeholder="{{ $phraseDeConfirmation }}" style="max-width: 260px;">
                        <button type="button" class="btn btn-danger" id="btn-appliquer">
                            <i class="fas fa-database me-1"></i> Écrire réellement
                        </button>
                    </div>
                </div>
            </div>
        </form>

        <hr class="my-4">

        <div class="d-flex justify-content-between align-items-center mb-2">
            <h5 class="mb-0">Sortie de la commande</h5>
            <span id="code-sortie" class="small text-muted"></span>
        </div>
        <div class="console" id="console">Lancez une simulation pour voir le rapport.</div>

        <div id="lien-instantane" class="mt-3 d-none">
            <a class="btn btn-sm btn-success" id="lien-instantane-a" href="#">
                <i class="fas fa-download me-1"></i> Télécharger l'instantané de cette exécution
            </a>
        </div>

        @if (! empty($instantanes))
            <hr class="my-4">
            <h5>Instantanés précédents</h5>
            <table class="table table-sm align-middle">
                <thead>
                    <tr><th>Fichier</th><th>Date</th><th>Taille</th><th></th></tr>
                </thead>
                <tbody>
                @foreach ($instantanes as $i)
                    <tr>
                        <td><code>{{ $i['nom'] }}</code></td>
                        <td>{{ $i['date'] }}</td>
                        <td>{{ number_format($i['taille'] / 1024, 1, ',', ' ') }} Ko</td>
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
