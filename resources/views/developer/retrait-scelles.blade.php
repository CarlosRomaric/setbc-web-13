<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Retrait de scellés | SETBC</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">

    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .navbar {
            background: rgba(0, 0, 0, 0.3);
            backdrop-filter: blur(10px);
            box-shadow: 0 2px 20px rgba(0, 0, 0, 0.2);
        }
        .page-header {
            background: rgba(255, 255, 255, 0.1);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 28px;
            margin-bottom: 24px;
            color: white;
        }
        .main-card {
            background: rgba(255, 255, 255, 0.97);
            border-radius: 16px;
            padding: 24px;
            margin-bottom: 24px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
        }
        .etape {
            display: inline-flex; align-items: center; justify-content: center;
            width: 28px; height: 28px; border-radius: 50%;
            background: #5b6fd6; color: white; font-size: 14px; font-weight: 600; margin-right: 8px;
        }
        .liste-defilante { max-height: 380px; overflow-y: auto; border: 1px solid #e3e6ef; border-radius: 8px; }
        .liste-defilante table { margin-bottom: 0; }
        .liste-defilante thead th { position: sticky; top: 0; background: #f4f6fb; z-index: 1; }
        .resultat-chargement { cursor: pointer; }
        .resultat-chargement:hover { background: #f1f3fb; }
        .code { font-family: Consolas, Menlo, monospace; }
        .tuile { border-radius: 12px; padding: 14px 16px; background: #f4f6fb; height: 100%; }
        .tuile .valeur { font-size: 26px; font-weight: 700; line-height: 1.1; }
        .tuile .libelle { color: #6c757d; font-size: 13px; }
        .mode-option { border: 2px solid #e3e6ef; border-radius: 10px; padding: 12px 14px; cursor: pointer; display: block; }
        .mode-option.actif { border-color: #5b6fd6; background: #f1f3fb; }
        .mode-option.danger.actif { border-color: #dc3545; background: #fdf1f2; }
        tr.bloque td { background: #fdf1f2; }
    </style>
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark mb-4">
    <div class="container-fluid">
        <a class="navbar-brand" href="{{ route('developer.dashboard') }}">
            <i class="fas fa-code me-2"></i> SETBC Developer Tools
        </a>
        <div class="ms-auto">
            <a class="btn btn-sm btn-outline-light" href="{{ route('developer.dashboard') }}">
                <i class="fas fa-arrow-left me-1"></i> Retour au portail
            </a>
        </div>
    </div>
</nav>

<div class="container-fluid px-4">
    <div class="page-header">
        <h1 class="h3 mb-2"><i class="fas fa-box-open me-2"></i> Retrait de scellés</h1>
        <p class="mb-0">
            Retirer des sacs d'un chargement parti sans eux, ou supprimer des scellés de leur achat pour ressaisie.
            Chaque opération est journalisée avec son motif et confirmée par e-mail.
        </p>
    </div>

    @unless($journalPret)
        <div class="alert alert-danger">
            <i class="fas fa-triangle-exclamation me-1"></i>
            La table <code>sealed_removals</code> n'existe pas encore : lancez <code>php artisan migrate</code> avant d'utiliser cet outil.
        </div>
    @endunless

    <div class="row">
        {{-- ============================ Étape 1 : chargement ============================ --}}
        <div class="col-lg-7">
            <div class="main-card">
                <h5 class="mb-3"><span class="etape">1</span> Chargement <small class="text-muted fw-normal">(facultatif si vous fournissez les codes)</small></h5>

                <div class="input-group mb-2">
                    <span class="input-group-text"><i class="fas fa-search"></i></span>
                    <input type="text" class="form-control" id="rechercheChargement" autocomplete="off"
                           placeholder="Référence (CHRG-50-00006367-19-80), code ou nom de coopérative">
                </div>
                <div id="resultatsChargement" class="list-group mb-3"></div>

                <div id="chargementChoisi" class="d-none">
                    <div class="alert alert-primary d-flex justify-content-between align-items-start">
                        <div>
                            <div class="fw-bold" id="chgReference"></div>
                            <div class="small" id="chgDetail"></div>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-primary" id="changerChargement">Changer</button>
                    </div>

                    <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
                        <div class="input-group" style="max-width: 360px;">
                            <span class="input-group-text"><i class="fas fa-filter"></i></span>
                            <input type="text" class="form-control" id="filtreScelles" placeholder="Filtrer : scellé, achat, producteur">
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="cocherFiltres">Cocher les scellés affichés</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="toutDecocher">Tout décocher</button>
                        <span class="ms-auto small text-muted" id="compteurCoches"></span>
                    </div>

                    <div class="liste-defilante">
                        <table class="table table-sm table-hover align-middle">
                            <thead>
                            <tr>
                                <th style="width: 36px;"></th>
                                <th>Scellé</th>
                                <th class="text-end">Poids (kg)</th>
                                <th>Achat</th>
                                <th>Producteur</th>
                                <th>Chargé le</th>
                            </tr>
                            </thead>
                            <tbody id="tableScelles"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        {{-- ============================ Étapes 2 à 4 ============================ --}}
        <div class="col-lg-5">
            <div class="main-card">
                <h5 class="mb-3"><span class="etape">2</span> Codes de scellés <small class="text-muted fw-normal">(en plus des cases cochées)</small></h5>

                <textarea class="form-control code mb-2" id="codesSaisis" rows="5"
                          placeholder="Un code par ligne, ou séparés par des virgules&#10;10242500105067&#10;10242500104907"></textarea>

                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <label class="btn btn-outline-primary btn-sm mb-0">
                        <i class="fas fa-file-excel me-1"></i> Importer un fichier Excel
                        <input type="file" id="fichierCodes" class="d-none" accept=".xlsx,.xls,.csv,.txt">
                    </label>
                    <a href="{{ route('developer.retrait-scelles.modele') }}" class="btn btn-link btn-sm">
                        <i class="fas fa-download me-1"></i> Télécharger le modèle
                    </a>
                </div>
                <div class="small text-muted mt-2" id="infoFichier">
                    Colonne lue : celle dont l'en-tête contient « scellé », sinon la première. {{ $maxCodes }} scellés au maximum par opération.
                </div>
            </div>

            <div class="main-card">
                <h5 class="mb-3"><span class="etape">3</span> Opération</h5>

                <label class="mode-option actif mb-2" data-mode="chargement">
                    <input type="radio" name="mode" value="chargement" class="form-check-input me-2" checked>
                    <strong>Retirer du chargement</strong>
                    <div class="small text-muted ms-4">Le sac existe mais n'est pas parti. Il repasse à « non chargé » ; son achat n'est pas touché.</div>
                </label>
                <label class="mode-option danger" data-mode="achat">
                    <input type="radio" name="mode" value="achat" class="form-check-input me-2">
                    <strong class="text-danger">Supprimer de l'achat</strong>
                    <div class="small text-muted ms-4">Le sac est retiré du chargement ET de son achat. Un achat sans sac restant est supprimé. Le scellé redevient utilisable.</div>
                </label>
            </div>

            <div class="main-card">
                <h5 class="mb-3"><span class="etape">4</span> Motif <span class="text-danger">*</span></h5>
                <textarea class="form-control mb-2" id="motif" rows="4" maxlength="2000"
                          placeholder="Qui demande, pourquoi, référence du ticket ou du mail du support…"></textarea>
                <div class="small text-muted mb-3">
                    <i class="fas fa-envelope me-1"></i>
                    Confirmation envoyée à : {{ implode(', ', $destinataires) ?: 'aucun destinataire configuré' }}
                </div>

                <button type="button" class="btn btn-primary w-100" id="boutonAnalyser">
                    <i class="fas fa-magnifying-glass-chart me-1"></i> Analyser <span id="compteurSelection"></span>
                </button>
                <div class="small text-muted mt-2">L'analyse n'écrit rien. Vous confirmez ensuite sur l'aperçu.</div>
            </div>
        </div>
    </div>

    <div id="zoneErreur" class="alert alert-danger d-none"></div>

    {{-- ============================ Aperçu ============================ --}}
    <div class="main-card d-none" id="apercu">
        <h5 class="mb-3"><i class="fas fa-eye me-2"></i> Aperçu <small class="text-muted fw-normal">— rien n'est encore modifié</small></h5>

        <div class="row g-3 mb-3" id="tuiles"></div>
        <div id="avertissements"></div>

        <div id="blocChargements" class="mb-3"></div>
        <div id="blocAchats" class="mb-3"></div>

        <h6>Détail par scellé</h6>
        <div class="liste-defilante mb-3">
            <table class="table table-sm align-middle">
                <thead>
                <tr>
                    <th>Scellé</th>
                    <th>État</th>
                    <th class="text-end">Poids (kg)</th>
                    <th>Chargement</th>
                    <th>Achat</th>
                    <th>Motif du refus</th>
                </tr>
                </thead>
                <tbody id="tableLignes"></tbody>
            </table>
        </div>

        <button type="button" class="btn btn-danger btn-lg" id="boutonConfirmer">
            <i class="fas fa-check me-1"></i> <span id="texteConfirmer"></span>
        </button>
    </div>

    {{-- ============================ Résultat ============================ --}}
    <div class="main-card d-none" id="resultat"></div>

    {{-- ============================ Journal ============================ --}}
    <div class="main-card">
        <h5 class="mb-3"><i class="fas fa-clock-rotate-left me-2"></i> Dernières opérations</h5>
        @if($historique->isEmpty())
            <p class="text-muted mb-0">Aucune opération enregistrée.</p>
        @else
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                    <tr>
                        <th>Date</th>
                        <th>Auteur</th>
                        <th>Opération</th>
                        <th>Chargement</th>
                        <th class="text-end">Scellés</th>
                        <th class="text-end">Poids (kg)</th>
                        <th>Motif</th>
                        <th>Redis</th>
                        <th>E-mail</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($historique as $ligne)
                        <tr>
                            <td class="text-nowrap">{{ \Carbon\Carbon::parse($ligne->created_at)->format('d/m/Y H:i') }}</td>
                            <td>{{ optional($ligne->user)->name }}</td>
                            <td>
                                <span class="badge {{ $ligne->mode === 'achat' ? 'bg-danger' : 'bg-primary' }}">{{ $ligne->mode_label }}</span>
                                @if($ligne->purchases_deleted)
                                    <div class="small text-danger">{{ $ligne->purchases_deleted }} achat(s) supprimé(s)</div>
                                @endif
                            </td>
                            <td class="code small">{{ $ligne->chargement_references }}</td>
                            <td class="text-end">{{ $ligne->sealeds_count }}</td>
                            <td class="text-end">{{ number_format($ligne->weight, 2, ',', ' ') }}</td>
                            <td style="max-width: 360px;">{{ \Illuminate\Support\Str::limit($ligne->reason, 160) }}</td>
                            <td>{!! $ligne->redis_cleaned ? '<i class="fas fa-check text-success"></i>' : '<i class="fas fa-xmark text-danger"></i>' !!}</td>
                            <td>{!! $ligne->mail_sent ? '<i class="fas fa-check text-success"></i>' : '<i class="fas fa-xmark text-danger"></i>' !!}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>

{{-- ============================ Confirmation ============================ --}}
<div class="modal fade" id="modalConfirmation" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-triangle-exclamation text-danger me-2"></i> Confirmer l'opération</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="corpsConfirmation"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annuler</button>
                <button type="button" class="btn btn-danger" id="boutonExecuter">Oui, appliquer</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function () {
    const routes = {
        chargements: @json(route('developer.retrait-scelles.chargements')),
        scelles: @json(route('developer.retrait-scelles.scelles', ['chargement' => '__ID__'])),
        fichier: @json(route('developer.retrait-scelles.fichier')),
        analyser: @json(route('developer.retrait-scelles.analyser')),
        executer: @json(route('developer.retrait-scelles.executer')),
    };
    const csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const $ = (id) => document.getElementById(id);

    const etat = { chargement: null, scelles: [], coches: new Set(), analyse: null, codesAnalyses: [] };

    // ---------------------------------------------------------------- outils
    const esc = (v) => String(v === null || v === undefined ? '' : v)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    const kg = (v) => Number(v || 0).toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const mode = () => document.querySelector('input[name="mode"]:checked').value;

    async function appel(url, options) {
        const reponse = await fetch(url, Object.assign({
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
        }, options || {}));
        let corps = {};
        try { corps = await reponse.json(); } catch (e) { /* réponse non JSON */ }
        if (!reponse.ok || corps.success === false) {
            const details = corps.errors ? Object.values(corps.errors).flat().join(' ') : '';
            throw new Error(corps.message && !details ? corps.message : (details || corps.message || ('Erreur ' + reponse.status)));
        }
        return corps;
    }
    function envoyerJson(url, donnees) {
        return appel(url, {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify(donnees),
        });
    }
    function erreur(message) {
        const zone = $('zoneErreur');
        if (!message) { zone.classList.add('d-none'); return; }
        zone.textContent = message;
        zone.classList.remove('d-none');
        zone.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    // Les codes retenus : cases cochées + codes saisis ou importés.
    function codesSaisis() {
        return $('codesSaisis').value.split(/[\s,;]+/).map((c) => c.trim()).filter(Boolean);
    }
    function codesRetenus() {
        return Array.from(new Set([...etat.coches, ...codesSaisis()]));
    }
    function majCompteurs() {
        const n = codesRetenus().length;
        $('compteurSelection').textContent = n ? '(' + n + ' scellé' + (n > 1 ? 's' : '') + ')' : '';
        $('compteurCoches').textContent = etat.coches.size + ' coché(s) sur ' + etat.scelles.length;
    }
    // Toute modification après une analyse la périme : l'aperçu disparaît.
    function perimerAnalyse() {
        etat.analyse = null;
        $('apercu').classList.add('d-none');
        majCompteurs();
    }

    // ---------------------------------------------------------------- chargement
    let minuterie = null;
    $('rechercheChargement').addEventListener('input', function () {
        clearTimeout(minuterie);
        const q = this.value.trim();
        if (q.length < 3) { $('resultatsChargement').innerHTML = ''; return; }
        minuterie = setTimeout(async () => {
            try {
                const { chargements } = await appel(routes.chargements + '?q=' + encodeURIComponent(q));
                $('resultatsChargement').innerHTML = chargements.length
                    ? chargements.map((c, i) => `
                        <div class="list-group-item resultat-chargement" data-index="${i}">
                            <div class="d-flex justify-content-between">
                                <span class="fw-bold code">${esc(c.reference)}</span>
                                <span class="badge ${c.statut === 'Terminé' ? 'bg-success' : 'bg-warning text-dark'}">${esc(c.statut)}</span>
                            </div>
                            <div class="small text-muted">${esc(c.coop)} — ${c.sacs} sacs, ${kg(c.poids)} kg — créé le ${esc(c.cree_le)}</div>
                        </div>`).join('')
                    : '<div class="list-group-item text-muted">Aucun chargement trouvé.</div>';
                $('resultatsChargement').querySelectorAll('.resultat-chargement').forEach((el) => {
                    el.addEventListener('click', () => choisirChargement(chargements[Number(el.dataset.index)]));
                });
            } catch (e) { erreur(e.message); }
        }, 300);
    });

    async function choisirChargement(chargement) {
        erreur(null);
        etat.chargement = chargement;
        etat.coches.clear();
        $('resultatsChargement').innerHTML = '';
        $('rechercheChargement').value = '';
        $('chgReference').textContent = chargement.reference;
        $('chgDetail').textContent = chargement.coop + ' — ' + chargement.statut + ' — ' + chargement.sacs + ' sacs, ' + kg(chargement.poids) + ' kg';
        $('chargementChoisi').classList.remove('d-none');
        $('tableScelles').innerHTML = '<tr><td colspan="6" class="text-center text-muted py-3">Chargement des scellés…</td></tr>';
        perimerAnalyse();
        try {
            const { scelles } = await appel(routes.scelles.replace('__ID__', encodeURIComponent(chargement.id)));
            etat.scelles = scelles;
            afficherScelles();
        } catch (e) { erreur(e.message); }
    }

    function scellesFiltres() {
        const f = $('filtreScelles').value.trim().toLowerCase();
        if (!f) { return etat.scelles; }
        // Plusieurs termes séparés par des espaces ou des virgules : un scellé est retenu s'il en contient un.
        const termes = f.split(/[\s,;]+/).filter(Boolean);
        return etat.scelles.filter((s) => {
            const texte = (s.code + ' ' + s.achat + ' ' + s.producteur).toLowerCase();
            return termes.some((t) => texte.includes(t));
        });
    }
    function afficherScelles() {
        const lignes = scellesFiltres();
        $('tableScelles').innerHTML = lignes.length ? lignes.map((s) => `
            <tr>
                <td><input type="checkbox" class="form-check-input case-scelle" value="${esc(s.code)}" ${etat.coches.has(s.code) ? 'checked' : ''}></td>
                <td class="code">${esc(s.code)}</td>
                <td class="text-end">${kg(s.poids)}</td>
                <td class="code small">${esc(s.achat)}</td>
                <td class="small">${esc(s.producteur)}</td>
                <td class="small text-muted">${esc(s.charge_le)}</td>
            </tr>`).join('') : '<tr><td colspan="6" class="text-center text-muted py-3">Aucun scellé.</td></tr>';
        $('tableScelles').querySelectorAll('.case-scelle').forEach((caseACocher) => {
            caseACocher.addEventListener('change', () => {
                caseACocher.checked ? etat.coches.add(caseACocher.value) : etat.coches.delete(caseACocher.value);
                perimerAnalyse();
            });
        });
        majCompteurs();
    }
    $('filtreScelles').addEventListener('input', afficherScelles);
    $('cocherFiltres').addEventListener('click', () => { scellesFiltres().forEach((s) => etat.coches.add(s.code)); afficherScelles(); perimerAnalyse(); });
    $('toutDecocher').addEventListener('click', () => { etat.coches.clear(); afficherScelles(); perimerAnalyse(); });
    $('changerChargement').addEventListener('click', () => {
        etat.chargement = null; etat.scelles = []; etat.coches.clear();
        $('chargementChoisi').classList.add('d-none');
        $('rechercheChargement').focus();
        perimerAnalyse();
    });

    // ---------------------------------------------------------------- codes et fichier
    $('codesSaisis').addEventListener('input', perimerAnalyse);
    $('fichierCodes').addEventListener('change', async function () {
        if (!this.files.length) { return; }
        erreur(null);
        const formulaire = new FormData();
        formulaire.append('fichier', this.files[0]);
        const nom = this.files[0].name;
        this.value = '';
        try {
            const lu = await appel(routes.fichier, { method: 'POST', body: formulaire });
            const fusion = Array.from(new Set([...codesSaisis(), ...lu.codes]));
            $('codesSaisis').value = fusion.join('\n');
            $('infoFichier').textContent = nom + ' : ' + lu.codes.length + ' code(s) lus dans la colonne « ' + lu.colonne + ' »'
                + (lu.rejetes.length ? ', ' + lu.rejetes.length + ' valeur(s) ignorée(s) : ' + lu.rejetes.slice(0, 5).join(', ') : '') + '.';
            perimerAnalyse();
        } catch (e) { erreur(e.message); }
    });

    // ---------------------------------------------------------------- mode et motif
    document.querySelectorAll('input[name="mode"]').forEach((radio) => {
        radio.addEventListener('change', () => {
            document.querySelectorAll('.mode-option').forEach((o) => o.classList.toggle('actif', o.dataset.mode === mode()));
            perimerAnalyse();
        });
    });

    // ---------------------------------------------------------------- analyse
    $('boutonAnalyser').addEventListener('click', async function () {
        erreur(null);
        $('resultat').classList.add('d-none');
        const codes = codesRetenus();
        if (!codes.length) { erreur('Cochez des scellés, saisissez des codes ou importez un fichier.'); return; }

        this.disabled = true;
        try {
            const { analyse } = await envoyerJson(routes.analyser, {
                codes: codes, mode: mode(), chargement_id: etat.chargement ? etat.chargement.id : null,
            });
            etat.analyse = analyse;
            etat.codesAnalyses = codes;
            afficherApercu(analyse);
        } catch (e) { erreur(e.message); }
        this.disabled = false;
    });

    function tableauAvantApres(titre, lignes, colonnes) {
        if (!lignes.length) { return ''; }
        return `<h6>${titre}</h6><div class="table-responsive"><table class="table table-sm align-middle">
            <thead><tr>${colonnes.map((c) => `<th class="${c.droite ? 'text-end' : ''}">${c.titre}</th>`).join('')}</tr></thead>
            <tbody>${lignes.map((l) => `<tr>${colonnes.map((c) => `<td class="${c.droite ? 'text-end' : ''} ${c.classe || ''}">${c.valeur(l)}</td>`).join('')}</tr>`).join('')}</tbody>
        </table></div>`;
    }

    function afficherApercu(a) {
        const r = a.resume;
        const tuile = (valeur, libelle, couleur) => `<div class="col-6 col-md-3"><div class="tuile"><div class="valeur ${couleur || ''}">${valeur}</div><div class="libelle">${libelle}</div></div></div>`;
        $('tuiles').innerHTML =
            tuile(r.ok, 'scellé(s) à traiter', 'text-primary') +
            tuile(kg(r.poids) + ' kg', 'poids concerné') +
            tuile(r.bloques, 'scellé(s) refusé(s)', r.bloques ? 'text-danger' : '') +
            (a.mode === 'achat' ? tuile(r.achats_supprimes + ' / ' + r.achats_touches, 'achat(s) supprimé(s) / touché(s)', r.achats_supprimes ? 'text-danger' : '')
                                : tuile(r.lignes_chargement, 'ligne(s) de chargement'));

        $('avertissements').innerHTML = a.avertissements.map((t) =>
            `<div class="alert alert-warning py-2"><i class="fas fa-triangle-exclamation me-1"></i> ${esc(t)}</div>`).join('');

        $('blocChargements').innerHTML = tableauAvantApres('Chargements', a.chargements, [
            { titre: 'Chargement', classe: 'code', valeur: (c) => esc(c.reference) },
            { titre: 'Coopérative', valeur: (c) => esc(c.coop) },
            { titre: 'Statut', valeur: (c) => esc(c.statut) },
            { titre: 'Sacs', droite: true, valeur: (c) => c.sacs_avant + ' → <strong>' + c.sacs_apres + '</strong>' },
            { titre: 'Poids (kg)', droite: true, valeur: (c) => kg(c.poids_avant) + ' → <strong>' + kg(c.poids_apres) + '</strong>' },
        ]);
        $('blocAchats').innerHTML = tableauAvantApres('Achats', a.achats, [
            { titre: 'Achat', classe: 'code', valeur: (p) => esc(p.reference) },
            { titre: 'Sacs', droite: true, valeur: (p) => p.sacs_avant + ' → <strong>' + p.sacs_apres + '</strong>' },
            { titre: 'Poids (kg)', droite: true, valeur: (p) => kg(p.poids_avant) + ' → <strong>' + kg(p.poids_apres) + '</strong>' },
            { titre: '', valeur: (p) => p.supprime ? '<span class="badge bg-danger">Achat supprimé</span>' : '' },
        ]);

        // Les refus en premier : c'est ce qu'il faut lire.
        const lignes = a.lignes.slice().sort((x, y) => (x.etat === y.etat ? 0 : (x.etat === 'bloque' ? -1 : 1)));
        $('tableLignes').innerHTML = lignes.map((l) => `
            <tr class="${l.etat === 'bloque' ? 'bloque' : ''}">
                <td class="code">${esc(l.code)}</td>
                <td>${l.etat === 'ok' ? '<span class="badge bg-success">À traiter</span>' : '<span class="badge bg-danger">Refusé</span>'}</td>
                <td class="text-end">${kg(l.poids)}</td>
                <td class="code small">${esc(l.chargement)} ${l.chargement_statut ? '<span class="text-muted">(' + esc(l.chargement_statut) + ')</span>' : ''}</td>
                <td class="code small">${esc(l.achat)}</td>
                <td class="small text-danger">${esc(l.motif)}</td>
            </tr>`).join('');

        $('boutonConfirmer').disabled = r.ok === 0;
        $('texteConfirmer').textContent = (a.mode === 'achat' ? 'Supprimer de leur achat ' : 'Retirer du chargement ') + r.ok + ' scellé(s)';
        $('apercu').classList.remove('d-none');
        $('apercu').scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    // ---------------------------------------------------------------- confirmation et exécution
    const modal = new bootstrap.Modal($('modalConfirmation'));
    $('boutonConfirmer').addEventListener('click', () => {
        erreur(null);
        const motif = $('motif').value.trim();
        if (motif.length < 10) { erreur('Le motif est obligatoire (10 caractères au minimum).'); $('motif').focus(); return; }
        const a = etat.analyse;
        $('corpsConfirmation').innerHTML = `
            <p><strong>${a.resume.ok} scellé(s)</strong> (${kg(a.resume.poids)} kg) vont être
               ${a.mode === 'achat' ? '<strong class="text-danger">supprimés de leur achat</strong>' : '<strong>retirés du chargement</strong>'}.</p>
            ${a.resume.achats_supprimes ? `<p class="text-danger">${a.resume.achats_supprimes} achat(s) seront supprimés entièrement.</p>` : ''}
            ${a.resume.bloques ? `<p class="text-muted">${a.resume.bloques} scellé(s) refusé(s) ne seront pas traités.</p>` : ''}
            <p class="mb-1 text-muted small">Motif</p>
            <div class="border rounded p-2 small" style="white-space: pre-wrap;">${esc(motif)}</div>`;
        modal.show();
    });

    $('boutonExecuter').addEventListener('click', async function () {
        this.disabled = true;
        try {
            const r = await envoyerJson(routes.executer, {
                codes: etat.codesAnalyses,
                mode: etat.analyse.mode,
                chargement_id: etat.chargement ? etat.chargement.id : null,
                motif: $('motif').value.trim(),
                attendu: etat.analyse.resume.ok,
            });
            modal.hide();
            afficherResultat(r);
        } catch (e) { modal.hide(); erreur(e.message); }
        this.disabled = false;
    });

    function afficherResultat(r) {
        const a = r.analyse;
        $('apercu').classList.add('d-none');
        $('resultat').innerHTML = `
            <div class="alert alert-success mb-3">
                <i class="fas fa-circle-check me-1"></i>
                <strong>${a.resume.ok} scellé(s)</strong> (${kg(a.resume.poids)} kg)
                ${a.mode === 'achat' ? 'supprimés de leur achat' : 'retirés du chargement'}.
                Opération n° <span class="code">${esc(r.retrait_id)}</span>
            </div>
            ${a.chargements.map((c) => `<p class="mb-1"><span class="code">${esc(c.reference)}</span> : ${c.sacs_avant} → <strong>${c.sacs_apres}</strong> sacs, ${kg(c.poids_avant)} → <strong>${kg(c.poids_apres)}</strong> kg</p>`).join('')}
            <p class="mt-3 mb-1">${r.redis.ok
                ? '<i class="fas fa-check text-success me-1"></i> Cache du terminal nettoyé (' + r.redis.retires + ' code(s) retirés de Redis).'
                : '<i class="fas fa-xmark text-danger me-1"></i> <strong>Cache Redis non nettoyé</strong> : ' + esc(r.redis.message) + ' — le terminal peut encore afficher ces sacs.'}</p>
            <p class="mb-3">${r.mail.ok
                ? '<i class="fas fa-check text-success me-1"></i> Confirmation envoyée à ' + esc(r.mail.destinataires.join(', ')) + '.'
                : '<i class="fas fa-xmark text-danger me-1"></i> <strong>E-mail non envoyé</strong> : ' + esc(r.mail.message)}</p>
            <button type="button" class="btn btn-outline-primary" onclick="window.location.reload()">Nouvelle opération</button>`;
        $('resultat').classList.remove('d-none');
        $('resultat').scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    majCompteurs();
})();
</script>
</body>
</html>
