<?php

namespace App\Http\Controllers;

use App\Models\SealedRemoval;
use App\Services\Chargement\RetraitScelles;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Throwable;

/**
 * ============================================================================
 *  PORTAIL DÉVELOPPEUR — RETRAIT DE SCELLÉS
 * ============================================================================
 *
 * L'écran de l'outil décrit dans App\Services\Chargement\RetraitScelles : on
 * choisit un chargement, on coche des scellés (ou on colle des codes, ou on
 * dépose le fichier Excel du support), on choisit le mode, on écrit le motif,
 * on regarde l'aperçu, on confirme.
 *
 * ⚠️ CHAQUE ACTION vérifie le Gate « viewDeveloper ». Les routes du portail ne
 * portent que le middleware « auth » : sans cette ligne, n'importe quel compte
 * connecté pourrait supprimer des achats.
 */
class RetraitScellesController extends Controller
{
    /** @var RetraitScelles */
    private $retraits;

    public function __construct(RetraitScelles $retraits)
    {
        $this->middleware('auth');
        $this->retraits = $retraits;
    }

    public function index()
    {
        $this->authorize('viewDeveloper');

        // Le journal n'existe qu'une fois la migration passée : l'écran doit
        // s'ouvrir quand même, pour afficher le rappel.
        $journalPret = Schema::hasTable('sealed_removals');
        $historique = $journalPret
            ? SealedRemoval::with('user')->orderByDesc('created_at')->limit(15)->get()
            : collect();

        return view('developer.retrait-scelles', [
            'historique' => $historique,
            'journalPret' => $journalPret,
            'destinataires' => $this->retraits->destinataires(auth()->user()),
            'maxCodes' => RetraitScelles::MAX_CODES,
        ]);
    }

    /** Recherche de chargements par référence (tirets facultatifs) ou par coopérative. */
    public function chargements(Request $request)
    {
        $this->authorize('viewDeveloper');

        $q = trim((string) $request->get('q'));
        if (mb_strlen($q) < 3) {
            return response()->json(['success' => true, 'chargements' => []]);
        }

        // Le support recopie souvent la référence en perdant un tiret
        // (« CHRG-3100007056-29-85 ») : on compare aussi sans les tirets.
        $sansTirets = str_replace(['-', ' '], '', $q);

        $chargements = DB::table('chargements as c')
            ->leftJoin('users as u', 'u.id', '=', 'c.user_id')
            ->leftJoin('agribusinesses as a', 'a.id', '=', 'u.agribusiness_id')
            ->where(function ($w) use ($q, $sansTirets) {
                $w->where('c.reference', 'like', '%' . $q . '%')
                    ->orWhereRaw("REPLACE(c.reference, '-', '') LIKE ?", ['%' . $sansTirets . '%'])
                    ->orWhere('a.reference', 'like', '%' . $q . '%')
                    ->orWhere('a.name', 'like', '%' . $q . '%');
            })
            ->orderByDesc('c.created_at')
            ->limit(20)
            ->get(['c.id', 'c.reference', 'c.status', 'c.quantity', 'c.created_at', 'a.name as coop', 'a.reference as coop_code']);

        $ids = $chargements->map(function ($c) {
            return trim((string) $c->id);
        })->all();

        $totaux = empty($ids) ? collect() : DB::table('chargement_items')
            ->whereIn('chargement_id', $ids)
            ->groupBy('chargement_id')
            ->get(['chargement_id', DB::raw('COUNT(*) as sacs'), DB::raw('SUM(weight) as poids')])
            ->keyBy(function ($t) {
                return trim((string) $t->chargement_id);
            });

        return response()->json([
            'success' => true,
            'chargements' => $chargements->map(function ($c) use ($totaux) {
                $id = trim((string) $c->id);
                $total = $totaux->get($id);

                return [
                    'id' => $id,
                    'reference' => trim((string) $c->reference),
                    'statut' => trim((string) $c->status),
                    'coop' => trim(trim((string) $c->coop_code) . ' ' . trim((string) $c->coop)),
                    'quantite' => (float) $c->quantity,
                    'sacs' => $total ? (int) $total->sacs : 0,
                    'poids' => $total ? round((float) $total->poids, 2) : 0,
                    'cree_le' => (string) $c->created_at,
                ];
            })->values(),
        ]);
    }

    /** Les scellés d'un chargement, avec l'achat et le producteur de chacun. */
    public function scelles(string $chargement)
    {
        $this->authorize('viewDeveloper');

        $lignes = DB::table('chargement_items as ci')
            ->join('sealeds as s', 's.id', '=', 'ci.sealed_id')
            ->where('ci.chargement_id', $chargement)
            ->orderBy('s.code')
            ->get(['s.code', 'ci.weight', 'ci.created_at']);

        $codes = $lignes->map(function ($l) {
            return trim((string) $l->code);
        })->all();

        $achats = [];
        foreach (array_chunk($codes, 500) as $lot) {
            $items = DB::table('purchase_items as pi')
                ->join('purchases as p', 'p.id', '=', 'pi.purchase_id')
                ->leftJoin('farmers as f', 'f.id', '=', 'p.farmer_id')
                ->whereIn('pi.code', $lot)
                ->get(['pi.code', 'p.reference', 'f.lastname', 'f.firstname']);

            foreach ($items as $item) {
                $achats[trim((string) $item->code)][] = [
                    'reference' => trim((string) $item->reference),
                    'producteur' => trim(trim((string) $item->lastname) . ' ' . trim((string) $item->firstname)),
                ];
            }
        }

        return response()->json([
            'success' => true,
            'scelles' => $lignes->map(function ($l) use ($achats) {
                $code = trim((string) $l->code);
                $liste = $achats[$code] ?? [];

                return [
                    'code' => $code,
                    'poids' => (float) $l->weight,
                    'achat' => implode(', ', array_unique(array_column($liste, 'reference'))),
                    'producteur' => implode(', ', array_unique(array_column($liste, 'producteur'))),
                    'charge_le' => (string) $l->created_at,
                ];
            })->values(),
        ]);
    }

    /** Lit les codes d'un fichier Excel ou CSV déposé. Rien n'est écrit. */
    public function fichier(Request $request)
    {
        $this->authorize('viewDeveloper');

        $request->validate([
            'fichier' => 'required|file|max:5120|mimes:xlsx,xls,csv,txt',
        ]);

        try {
            $lus = $this->codesDuFichier($request->file('fichier')->getPathname());
        } catch (Throwable $e) {
            return response()->json(['success' => false, 'message' => 'Fichier illisible : ' . $e->getMessage()], 422);
        }

        $normalises = $this->retraits->normaliser($lus['valeurs']);

        return response()->json([
            'success' => true,
            'colonne' => $lus['colonne'],
            'codes' => $normalises['codes'],
            'rejetes' => $normalises['rejetes'],
        ]);
    }

    /** Le modèle de fichier à remplir. */
    public function modele()
    {
        $this->authorize('viewDeveloper');

        $classeur = new Spreadsheet();
        $feuille = $classeur->getActiveSheet();
        $feuille->setTitle('Scelles');

        $feuille->setCellValue('A1', 'Numero de scellé');
        $feuille->setCellValue('B1', 'Poids net (kg) — facultatif');
        $feuille->setCellValue('C1', 'Commentaire — facultatif');
        $feuille->getStyle('A1:C1')->getFont()->setBold(true);

        // Les codes sont écrits en TEXTE : en nombre, Excel retire le zéro de tête
        // des délégations 01 à 09 et affiche le reste en notation scientifique.
        $exemples = [
            ['10242500105067', 57, 'Sac resté au magasin'],
            ['10242500104907', 29, ''],
            ['06242500230929', 56, ''],
        ];
        foreach ($exemples as $i => $exemple) {
            $ligne = $i + 2;
            $feuille->setCellValueExplicit('A' . $ligne, $exemple[0], DataType::TYPE_STRING);
            $feuille->setCellValue('B' . $ligne, $exemple[1]);
            $feuille->setCellValue('C' . $ligne, $exemple[2]);
        }
        $feuille->getStyle('A2:A2000')->getNumberFormat()->setFormatCode('@');
        foreach (['A' => 24, 'B' => 30, 'C' => 40] as $colonne => $largeur) {
            $feuille->getColumnDimension($colonne)->setWidth($largeur);
        }

        return response()->streamDownload(function () use ($classeur) {
            (new Xlsx($classeur))->save('php://output');
        }, 'modele_retrait_scelles.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /** Aperçu : ce que l'opération ferait. Rien n'est écrit. */
    public function analyser(Request $request)
    {
        $this->authorize('viewDeveloper');

        $donnees = $this->valider($request);

        try {
            $analyse = $this->retraits->analyser($donnees['codes'], $donnees['mode'], $donnees['chargement_id'] ?? null);
        } catch (InvalidArgumentException | DomainException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'analyse' => $analyse]);
    }

    /** Applique le retrait. */
    public function executer(Request $request)
    {
        $this->authorize('viewDeveloper');

        $donnees = $this->valider($request, [
            'motif' => 'required|string|min:10|max:2000',
            'attendu' => 'required|integer|min:1',
        ]);

        try {
            $resultat = $this->retraits->executer(
                $donnees['codes'],
                $donnees['mode'],
                $donnees['chargement_id'] ?? null,
                $donnees['motif'],
                $request->user(),
                (int) $donnees['attendu']
            );
        } catch (InvalidArgumentException | DomainException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            Log::error('Retrait de scellés : échec', ['erreur' => $e->getMessage(), 'user_id' => (string) $request->user()->id]);

            return response()->json(['success' => false, 'message' => 'Erreur : ' . $e->getMessage() . ' — rien n\'a été modifié.'], 500);
        }

        return response()->json(array_merge(['success' => true], $resultat));
    }

    // ------------------------------------------------------------------------

    private function valider(Request $request, array $regles = []): array
    {
        return $request->validate(array_merge([
            'codes' => 'required|array|min:1|max:' . RetraitScelles::MAX_CODES,
            'codes.*' => 'required|string|max:40',
            'mode' => 'required|in:' . RetraitScelles::MODE_CHARGEMENT . ',' . RetraitScelles::MODE_ACHAT,
            'chargement_id' => 'nullable|string|max:36',
        ], $regles), [
            'motif.required' => 'Le motif est obligatoire.',
            'motif.min' => 'Le motif doit faire au moins 10 caractères.',
            'codes.required' => 'Aucun scellé sélectionné.',
            'codes.max' => 'Trop de scellés en une fois (' . RetraitScelles::MAX_CODES . ' au maximum).',
        ]);
    }

    /**
     * Les valeurs de la colonne des scellés.
     *
     * La colonne est celle dont l'en-tête contient « scell » (« Numero de
     * scellé », « N° scellé », « Scellés »…), cherchée dans les cinq premières
     * lignes ; à défaut, la première colonne. Le fichier du support porte aussi
     * un matricule et un code planteur : on ne ramasse donc PAS tout ce qui
     * ressemble à un code.
     *
     * @return array{colonne: string, valeurs: string[]}
     */
    private function codesDuFichier(string $chemin): array
    {
        $lignes = IOFactory::load($chemin)->getActiveSheet()->toArray(null, false, false, false);

        $colonne = 0;
        $debut = 0;
        $titre = 'première colonne';

        foreach (array_slice($lignes, 0, 5) as $numero => $ligne) {
            foreach ($ligne as $index => $cellule) {
                if (is_string($cellule) && preg_match('/sc[eé]ll/iu', $cellule)) {
                    $colonne = $index;
                    $debut = $numero + 1;
                    $titre = trim($cellule);
                    break 2;
                }
            }
        }

        $valeurs = [];
        foreach (array_slice($lignes, $debut) as $ligne) {
            $valeur = $ligne[$colonne] ?? null;
            if ($valeur === null || $valeur === '') {
                continue;
            }

            // Code saisi comme un NOMBRE : Excel a perdu le zéro de tête des
            // délégations 01 à 09 (13 chiffres au lieu de 14).
            if (is_int($valeur) || is_float($valeur)) {
                $valeur = number_format($valeur, 0, '', '');
                if (strlen($valeur) === 13) {
                    $valeur = '0' . $valeur;
                }
            }

            $valeurs[] = (string) $valeur;
        }

        // Sans en-tête reconnu, la première ligne peut être un titre quelconque.
        if ($debut === 0 && isset($valeurs[0]) && ! preg_match('/\d{6,}/', $valeurs[0])) {
            array_shift($valeurs);
        }

        return ['colonne' => $titre, 'valeurs' => $valeurs];
    }
}
