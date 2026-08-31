<?php

namespace App\Http\Controllers;

use App\Models\Agribusiness;
use App\Models\CccAgrementState;
use App\Services\Ccc\CccReader;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * ============================================================================
 *  CONFRONTER LES TROIS SOURCES DE VÉRITÉ SUR L'AGRÉMENT D'UNE COOPÉRATIVE
 * ============================================================================
 *
 * Une même coopérative existe à trois endroits, et rien ne garantit qu'ils
 * s'accordent :
 *
 *   SYDORE   la décision du Conseil (`agrement_op.date_agrement`). Fait foi.
 *   MIROIR   ce que notre import en a retenu (`ccc_agrement_states`). Peut
 *            dater du dernier passage horaire, ou d'un import en panne.
 *   SETBC    l'accès effectif (`agribusinesses.status`). Ce que vit la
 *            coopérative sur le terrain.
 *
 * Un écart entre les deux premiers signale un import qui ne tourne plus. Un
 * écart entre le miroir et SETBC signale que l'alignement horaire n'a pas
 * fait son travail — une coopérative agréée qui n'arrive pas à se connecter.
 * C'est exactement ce que cette page rend visible d'un coup d'œil.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI SYDORE N'EST INTERROGÉ QUE SUR DEMANDE
 * ----------------------------------------------------------------------------
 *
 * La lecture passe par le serveur lié DATA-VM-2, qui n'est pas rapide : la
 * relecture complète d'une campagne prend plusieurs secondes. La page s'ouvre
 * donc sur les deux sources locales, instantanées, et ne va chercher SYDORE
 * que si on le lui demande explicitement. Une page de diagnostic qui met dix
 * secondes à s'afficher n'est pas consultée.
 */
class CccAgrementStatusController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request, CccReader $reader)
    {
        $this->authorize('viewDeveloper');

        $campagne = (int) ($request->query('campagne') ?: config('ccc.campagne'));
        $filtre = (string) $request->query('filtre', 'tous');
        $recherche = trim((string) $request->query('q', ''));
        $avecSydore = $request->boolean('sydore');

        $lignes = [];
        $erreurSydore = null;
        $sydore = [];

        if ($campagne > 0) {
            if ($avecSydore) {
                try {
                    foreach ($reader->agrementsCampagne($campagne) as $a) {
                        $code = strtoupper(trim((string) ($a['CODE_OP'] ?? '')));

                        if ($code !== '') {
                            $sydore[$code] = $a;
                        }
                    }
                } catch (\Throwable $e) {
                    // Le référentiel injoignable n'est pas une raison de ne rien
                    // afficher : les deux sources locales restent utiles, et
                    // savoir QUE SYDORE est coupé est déjà une information.
                    $erreurSydore = $e->getMessage();
                    Log::warning('Page etat agrements : SYDORE injoignable', ['erreur' => $e->getMessage()]);
                }
            }

            $lignes = $this->confronter($campagne, $sydore, $avecSydore);
        }

        $compte = [
            'total' => count($lignes),
            'agrees' => count(array_filter($lignes, function ($l) {
                return $l['agree_miroir'];
            })),
            'incoherentes' => count(array_filter($lignes, function ($l) {
                return $l['incoherence'] !== null;
            })),
        ];

        $lignes = $this->filtrer($lignes, $filtre, $recherche);

        return view('developer.ccc-agrement-status', [
            'lignes' => $lignes,
            'campagne' => $campagne,
            'filtre' => $filtre,
            'recherche' => $recherche,
            'avecSydore' => $avecSydore,
            'erreurSydore' => $erreurSydore,
            'compte' => $compte,
        ]);
    }

    /**
     * Une ligne par agrément du miroir, enrichie de SETBC et, si demandé, de SYDORE.
     *
     * @param array<string, array<string, mixed>> $sydore indexé par CODE_OP
     * @return array<int, array<string, mixed>>
     */
    private function confronter(int $campagne, array $sydore, bool $avecSydore): array
    {
        $miroir = CccAgrementState::where('cam_code', $campagne)->get();

        // Une seule requête pour toutes les coopératives : la table en compte
        // 2 700, la charger d'un bloc coûte moins qu'un aller-retour par ligne.
        $cooperatives = Agribusiness::query()
            ->get(['id', 'reference', 'sigle', 'name', 'status'])
            ->keyBy(function ($a) {
                return strtoupper(trim((string) $a->reference));
            });

        $lignes = [];

        foreach ($miroir as $m) {
            $code = strtoupper(trim((string) $m->code_op));
            $coop = $cooperatives->get($code);

            $agreeMiroir = $m->date_agrement !== null;
            $agreeSydore = null;

            if ($avecSydore && isset($sydore[$code])) {
                $d = $sydore[$code]['date_agrement'] ?? null;
                $agreeSydore = ! ($d === null || $d === '');
            }

            $lignes[] = [
                'code_op' => $code,
                'sigle' => $coop->sigle ?? null,
                'nom' => $coop->name ?? null,
                'existe_setbc' => $coop !== null,
                'statut_setbc' => $coop ? (int) $coop->status : null,
                'agree_miroir' => $agreeMiroir,
                'date_agrement_miroir' => $m->date_agrement,
                'etat_miroir' => $m->etat,
                'motif_miroir' => $m->motif,
                'derniere_vue_le' => $m->derniere_vue_le,
                'agree_sydore' => $agreeSydore,
                'presente_sydore' => $avecSydore ? isset($sydore[$code]) : null,
                'incoherence' => $this->incoherence($coop, $agreeMiroir, $agreeSydore, $avecSydore),
            ];
        }

        // Les incohérences d'abord : c'est ce qu'on vient chercher.
        usort($lignes, function ($a, $b) {
            if (($a['incoherence'] !== null) !== ($b['incoherence'] !== null)) {
                return $a['incoherence'] !== null ? -1 : 1;
            }

            return strcmp($a['code_op'], $b['code_op']);
        });

        return $lignes;
    }

    /**
     * Le désaccord entre les sources, ou null si tout concorde.
     *
     * On ne signale que ce sur quoi on peut AGIR. Une coopérative non agréée et
     * fermée est parfaitement cohérente, même si les deux valeurs diffèrent en
     * apparence : c'est la règle qui s'applique, pas une anomalie.
     */
    private function incoherence($coop, bool $agreeMiroir, ?bool $agreeSydore, bool $avecSydore): ?string
    {
        if ($avecSydore && $agreeSydore !== null && $agreeSydore !== $agreeMiroir) {
            return $agreeSydore
                ? 'Agréée dans SYDORE mais pas dans le miroir : import en retard ou en panne'
                : 'Agréée dans le miroir mais plus dans SYDORE : agrément retiré';
        }

        if ($agreeMiroir && $coop === null) {
            return 'Agréée mais absente de SETBC : aucune coopérative à ouvrir';
        }

        if ($agreeMiroir && $coop !== null && (int) $coop->status !== 1) {
            return 'Agréée mais fermée dans SETBC : alignement non joué';
        }

        if (! $agreeMiroir && $coop !== null && (int) $coop->status === 1) {
            return 'Ouverte dans SETBC sans agrément';
        }

        return null;
    }

    /**
     * @param array<int, array<string, mixed>> $lignes
     * @return array<int, array<string, mixed>>
     */
    private function filtrer(array $lignes, string $filtre, string $recherche): array
    {
        if ($filtre === 'incoherentes') {
            $lignes = array_filter($lignes, function ($l) {
                return $l['incoherence'] !== null;
            });
        } elseif ($filtre === 'agrees') {
            $lignes = array_filter($lignes, function ($l) {
                return $l['agree_miroir'];
            });
        } elseif ($filtre === 'absentes') {
            $lignes = array_filter($lignes, function ($l) {
                return ! $l['existe_setbc'];
            });
        }

        if ($recherche !== '') {
            $q = strtoupper($recherche);
            $lignes = array_filter($lignes, function ($l) use ($q) {
                return strpos($l['code_op'], $q) !== false
                    || strpos(strtoupper((string) $l['sigle']), $q) !== false
                    || strpos(strtoupper((string) $l['nom']), $q) !== false;
            });
        }

        return array_values($lignes);
    }
}
