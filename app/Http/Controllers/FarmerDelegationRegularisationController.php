<?php

namespace App\Http\Controllers;

use App\Exports\StreamingXlsxWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * ============================================================================
 *  ATTRIBUER UNE DÉLÉGATION RÉGIONALE AUX PRODUCTEURS — DEPUIS LE NAVIGATEUR
 * ============================================================================
 *
 * Page /developer/delegations-producteurs. Trois usages :
 *
 *   1. LANCER la commande `farmers:completer-delegations` (simulation, puis
 *      écriture après confirmation) et afficher sa sortie brute ;
 *   2. SUIVRE les producteurs déjà régularisés : le journal
 *      `farmer_delegation_regularisations`, filtrable par exécution (« lot »),
 *      par matricule/nom et par DR attribuée ;
 *   3. EXPORTER ce journal en Excel, avec les mêmes filtres.
 *
 * Aucune règle métier n'est dupliquée ici : c'est la commande qui décide de la
 * DR (département, puis matricule, puis coopérative). L'écran et la ligne de
 * commande disent donc toujours la même chose — même principe que la page
 * /developer/username-panelys, dont celle-ci reprend la structure.
 *
 * ----------------------------------------------------------------------------
 *  CE QUI PROTÈGE L'ÉCRITURE
 * ----------------------------------------------------------------------------
 *
 * - le Gate `viewDeveloper` sur chaque action ;
 * - une phrase à recopier : Artisan::call() n'est pas interactif, la seule
 *   confirmation humaine possible est celle de ce formulaire ;
 * - la liste blanche des options : le navigateur n'envoie jamais une option
 *   Artisan brute, seulement des valeurs validées une à une ;
 * - une trace nominative dans les logs, et le compte qui a lancé l'écriture
 *   recopié dans chaque ligne du journal (`user_id`).
 */
class FarmerDelegationRegularisationController extends Controller
{
    /** La phrase à recopier pour écrire réellement (cf. UsernamePanelysRegularisationController). */
    private const PHRASE_DE_CONFIRMATION = 'REGULARISER';

    /** Statuts KYC proposés. '0' et '1' = carte délivrée ; '-2' = pré-enregistré depuis le mobile. */
    private const KYC_PROPOSES = ['0', '1', '-1', '-2'];

    /**
     * Clé de session où l'on retient les paramètres de la dernière simulation.
     *
     * L'écriture n'est acceptée que si elle porte EXACTEMENT les mêmes
     * paramètres : sinon on pourrait simuler sur KYC 0/1, cocher -2, et écrire
     * sur un périmètre que personne n'a jamais vu. Le bouton est aussi grisé
     * côté navigateur, mais c'est ce contrôle-ci qui fait foi : le JavaScript se
     * contourne, la session non.
     */
    private const SESSION_SIMULATION = 'developer.delegations-producteurs.simulation';

    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request)
    {
        $this->authorize('viewDeveloper');
        $this->validerFiltres($request);

        $lignes = $this->journal($request)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        return view('developer.delegations-producteurs', [
            'phraseDeConfirmation' => self::PHRASE_DE_CONFIRMATION,
            'kycProposes' => self::KYC_PROPOSES,
            'lignes' => $lignes,
            'lots' => $this->lots(),
            'utilisateurs' => $this->nomsUtilisateurs($lignes->pluck('user_id')->all()),
            'delegations' => DB::table('delegations')->orderBy('delegation_name')->pluck('delegation_name'),
            'total' => DB::table('farmer_delegation_regularisations')->count(),
            'filtres' => $request->only(['lot', 'recherche', 'delegation']),
        ]);
    }

    /**
     * Exécute la commande et renvoie sa sortie telle quelle (JSON).
     */
    public function run(Request $request)
    {
        $this->authorize('viewDeveloper');

        $donnees = $request->validate([
            'kyc' => 'nullable|array',
            'kyc.*' => 'string|in:' . implode(',', self::KYC_PROPOSES),
            'matricules' => 'nullable|string|max:20000',
            'hors_referentiel' => 'nullable|boolean',
            'appliquer' => 'nullable|boolean',
            'confirmation' => 'nullable|string',
        ]);

        $appliquer = (bool) ($donnees['appliquer'] ?? false);

        if ($appliquer && trim((string) ($donnees['confirmation'] ?? '')) !== self::PHRASE_DE_CONFIRMATION) {
            return response()->json([
                'success' => false,
                'message' => 'Écriture refusée : la phrase de confirmation ne correspond pas.',
            ], 422);
        }

        $options = [];

        // Triés et dédoublonnés : « 1, 0 » et « 0, 1 » sont le même périmètre,
        // et doivent donner la même empreinte de simulation.
        $kyc = array_values(array_unique($donnees['kyc'] ?? []));
        sort($kyc);
        if ($kyc) {
            $options['--kyc'] = $kyc;
        }

        // Les matricules arrivent collés depuis Excel : séparés par des retours
        // à la ligne, des virgules ou des espaces.
        $saisis = preg_split('/[\s,;]+/', (string) ($donnees['matricules'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);

        // ⚠️ Une valeur invalide est REFUSÉE, jamais retirée en silence. Si on la
        // retirait et qu'elle était la seule saisie, la liste deviendrait vide :
        // pour la commande, « aucun matricule » veut dire « tous les producteurs
        // sans DR ». Viser un producteur en traiterait alors des dizaines de milliers.
        $invalides = array_values(array_filter($saisis, function ($saisi) {
            return ! ctype_digit($saisi);
        }));

        if ($invalides) {
            return response()->json([
                'success' => false,
                'message' => 'Matricules refusés (chiffres uniquement) : '
                    . implode(', ', array_slice($invalides, 0, 20))
                    . (count($invalides) > 20 ? ', …' : ''),
            ], 422);
        }

        $matricules = array_values(array_unique($saisis));
        sort($matricules);
        if ($matricules) {
            $options['--matricule'] = $matricules;
        }

        if (! empty($donnees['hors_referentiel'])) {
            $options['--hors-referentiel'] = true;
        }

        // L'empreinte des paramètres : ce que la simulation a montré, et ce que
        // l'écriture doit reprendre à l'identique.
        $empreinte = hash('sha256', json_encode($options));

        if ($appliquer && $request->session()->get(self::SESSION_SIMULATION) !== $empreinte) {
            return response()->json([
                'success' => false,
                'message' => "Écriture refusée : simulez d'abord avec ces paramètres exacts, puis écrivez sans les modifier.",
            ], 422);
        }

        $lot = null;

        if ($appliquer) {
            // Le lot est fixé ICI, pas par la commande : l'écran peut ainsi
            // proposer tout de suite « voir / exporter les producteurs de cette
            // exécution » sans avoir à relire la sortie console.
            $lot = (string) Str::uuid();
            $options['--appliquer'] = true;
            $options['--lot'] = $lot;
            $options['--utilisateur'] = (string) auth()->id();
            $options['--no-interaction'] = true;
        }

        // Plusieurs dizaines de milliers de producteurs à parcourir : on laisse
        // à PHP davantage que les 30 s par défaut.
        @set_time_limit(600);

        try {
            $code = Artisan::call('farmers:completer-delegations', $options);
            $sortie = Artisan::output();
        } catch (\Throwable $e) {
            Log::error('developer.delegations-producteurs.run: echec', [
                'user_id' => auth()->id(),
                'options' => array_diff_key($options, ['--matricule' => null]),
                'exception' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'La commande a échoué : ' . $e->getMessage(),
            ], 500);
        }

        if (! $appliquer && $code === 0) {
            $request->session()->put(self::SESSION_SIMULATION, $empreinte);
        }

        if ($appliquer) {
            // Une simulation ne vaut que pour UNE écriture : la suivante devra
            // être précédée d'une nouvelle simulation, sur des données à jour.
            $request->session()->forget(self::SESSION_SIMULATION);
        }

        $ecrits = $lot ? DB::table('farmer_delegation_regularisations')->where('lot', $lot)->count() : 0;

        // Une écriture lancée depuis le web doit laisser une trace nominative :
        // la sortie console, elle, disparaît avec l'onglet.
        if ($appliquer) {
            Log::warning('developer.delegations-producteurs.run: ' . ($code === 0 ? 'ECRITURE' : 'ECRITURE REFUSEE'), [
                'user_id' => auth()->id(),
                'email' => optional(auth()->user())->email,
                'options' => array_diff_key($options, ['--matricule' => null]),
                'lot' => $lot,
                'producteurs' => $ecrits,
                'code_sortie' => $code,
            ]);
        }

        // La commande peut se terminer normalement SANS avoir fait son travail : si
        // une autre écriture tient le verrou, elle s'arrête avec le code 1. Répondre
        // « succès » ferait afficher « Écriture terminée » alors que rien n'a été
        // écrit. 409 = conflit : la demande est correcte, mais pas réalisable maintenant.
        if ($code !== 0) {
            return response()->json([
                'success' => false,
                'applique' => false,
                'code_sortie' => $code,
                'message' => trim($sortie) ?: 'La commande a refusé de s\'exécuter (code ' . $code . ').',
            ], 409);
        }

        return response()->json([
            'success' => true,
            'applique' => $appliquer,
            'code_sortie' => $code,
            'sortie' => $sortie,
            // Rien d'écrit = pas de lien : un lot vide n'a rien à montrer.
            'lot' => $ecrits > 0 ? [
                'id' => $lot,
                'producteurs' => $ecrits,
                'voir' => route('developer.delegations-producteurs', ['lot' => $lot]),
                'excel' => route('developer.delegations-producteurs.export', ['lot' => $lot]),
            ] : null,
        ]);
    }

    /**
     * Le journal en Excel, avec les filtres de l'écran.
     *
     * Écrit en flux par StreamingXlsxWriter : une régularisation peut toucher
     * des dizaines de milliers de producteurs, et PhpSpreadsheet meurt vers
     * 7 500 lignes sous 128 Mo (voir l'en-tête de StreamingXlsxWriter).
     */
    public function export(Request $request)
    {
        $this->authorize('viewDeveloper');
        $this->validerFiltres($request);

        @set_time_limit(300);

        $classeur = new StreamingXlsxWriter('Delegations attribuees');
        $classeur->ecrireEntetes([
            'Date', 'Matricule', 'Producteur', 'KYC', 'Délégation avant', 'Délégation attribuée', 'Règle', 'Lancé par', 'Lot',
        ]);

        // Les noms des comptes sont chargés une fois pour toutes : il n'y en a
        // que quelques-uns (les développeurs), contre des milliers de lignes.
        $utilisateurs = $this->nomsUtilisateurs(
            DB::table('farmer_delegation_regularisations')->distinct()->pluck('user_id')->all()
        );

        // lazyById lit par paquets de 1 000 en s'appuyant sur l'id : la mémoire
        // reste constante, quel que soit le nombre de lignes du journal.
        foreach ($this->journal($request)->lazyById(1000, 'id') as $l) {
            $classeur->ecrireLigne([
                (string) $l->created_at,
                // Le matricule reste du TEXTE : en nombre, Excel supprimerait le
                // zéro de tête (« 07… » deviendrait « 7… »).
                $l->identifier,
                $l->farmer_name,
                $l->kyc,
                $l->delegation_avant,
                $l->delegation_apres,
                $l->regle,
                $l->user_id ? ($utilisateurs[$l->user_id] ?? $l->user_id) : 'ligne de commande',
                $l->lot,
            ]);
        }

        // tempnam() CRÉE un fichier vide pour réserver le nom. On écrit à côté,
        // avec l'extension .xlsx, puis on supprime ce fichier vide : sinon
        // chaque export en laisserait un orphelin dans le dossier temporaire.
        $reserve = tempnam(sys_get_temp_dir(), 'dr-');
        $chemin = $reserve . '.xlsx';
        $classeur->fermer($chemin);
        @unlink($reserve);

        $nom = 'delegations-producteurs-'
            . ($request->filled('lot') ? substr($request->get('lot'), 0, 8) . '-' : '')
            . now()->format('Ymd-His') . '.xlsx';

        return response()->download($chemin, $nom)->deleteFileAfterSend(true);
    }

    /**
     * Valide les filtres de l'écran et de l'export.
     *
     * ⚠️ Le lot DOIT être un UUID : la colonne est un `uniqueidentifier` sous
     * SQL Server, et y comparer « abc » lève « Conversion failed when converting
     * from a character string to uniqueidentifier » — une erreur 500 sur un
     * simple lien tronqué. MySQL compare des chaînes sans rien dire : c'est
     * pourquoi seule cette validation protège la QA et la PROD.
     */
    private function validerFiltres(Request $request): void
    {
        // Pas de $request->validate() : sur un GET, Laravel redirigerait vers
        // la page précédente — qui peut être cette même URL fautive, d'où une
        // boucle. Un 422 explicite dit clairement ce qui ne va pas.
        $validation = Validator::make($request->only(['lot', 'delegation', 'recherche']), [
            'lot' => 'nullable|uuid',
            'delegation' => 'nullable|string|max:100',
            'recherche' => 'nullable|string|max:100',
        ]);

        abort_if($validation->fails(), 422, 'Filtre invalide : ' . $validation->errors()->first());
    }

    /**
     * Le journal filtré — partagé par l'écran et l'export, pour que le fichier
     * Excel contienne exactement ce que l'écran montre.
     */
    private function journal(Request $request)
    {
        $requete = DB::table('farmer_delegation_regularisations');

        if ($request->filled('lot')) {
            $requete->where('lot', $request->get('lot'));
        }

        if ($request->filled('delegation')) {
            $requete->where('delegation_apres', $request->get('delegation'));
        }

        if ($request->filled('recherche')) {
            $terme = '%' . trim($request->get('recherche')) . '%';
            $requete->where(function ($q) use ($terme) {
                $q->where('identifier', 'like', $terme)->orWhere('farmer_name', 'like', $terme);
            });
        }

        return $requete;
    }

    /**
     * Les 30 dernières exécutions : un lot, sa date, son auteur et son nombre
     * de producteurs.
     */
    private function lots(): array
    {
        $lots = DB::table('farmer_delegation_regularisations')
            ->select('lot', 'user_id', DB::raw('MIN(created_at) as date'), DB::raw('COUNT(*) as producteurs'))
            ->groupBy('lot', 'user_id')
            ->orderByDesc(DB::raw('MIN(created_at)'))
            ->limit(30)
            ->get();

        $noms = $this->nomsUtilisateurs($lots->pluck('user_id')->all());

        return $lots->map(function ($l) use ($noms) {
            return [
                'id' => $l->lot,
                'date' => $l->date,
                'producteurs' => (int) $l->producteurs,
                'auteur' => $l->user_id ? ($noms[$l->user_id] ?? $l->user_id) : 'ligne de commande',
            ];
        })->all();
    }

    /** @return array<string,string> id du compte => « Prénom Nom » */
    private function nomsUtilisateurs(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if (! $ids) {
            return [];
        }

        return DB::table('users')
            ->whereIn('id', $ids)
            ->get(['id', 'firstname', 'lastname'])
            ->mapWithKeys(function ($u) {
                return [trim((string) $u->id) => trim($u->firstname . ' ' . $u->lastname)];
            })
            ->all();
    }
}
