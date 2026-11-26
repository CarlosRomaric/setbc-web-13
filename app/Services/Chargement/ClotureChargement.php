<?php

namespace App\Services\Chargement;

use App\Models\Chargement;
use App\Models\ChargementItem;
use App\Models\Sealed;
use App\Models\User;
use App\Services\Sealed\SealedUsage;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

/**
 * ============================================================================
 *  ENREGISTRER LE STATUT D'UN CHARGEMENT ENVOYÉ PAR LE TPE DU MAGASINIER
 * ============================================================================
 *
 * POST demandes-chargements/store : le TPE envoie le statut (« Terminé » le plus
 * souvent) et la liste des sacs qu'il a scannés.
 *
 * ⚠️ LES SACS SONT DÉJÀ EN BASE. Chaque scan (PurchaseController::findByCode)
 * écrit sa ligne chargement_items au moment où il est accepté, et chaque retrait
 * (removeByCode) la supprime. Il ne reste donc ici qu'à poser le statut, de façon
 * synchrone : auparavant StoreChargementJob le faisait depuis la file
 * « chargement », après 15 s d'attente, et le chargement restait à son ancien
 * statut sur le back-office tant que la file ne tournait pas — alors que le TPE
 * avait déjà affiché « enregistré ».
 *
 * Ce que fait cette classe, dans une transaction, chargement verrouillé :
 *
 *   1. Un chargement déjà « Terminé » n'est plus touché : le TPE relance ses
 *      requêtes, et le scan refuse tout ajout après la clôture.
 *   2. RATTRAPAGE : un sac de la liste du TPE absent de chargement_items (scan
 *      tombé en erreur réseau, refus muet de la tolérance…) est ajouté, s'il
 *      appartient à un achat de la coopérative pour ce produit et n'est dans
 *      aucun autre chargement — les règles du scan. Sinon il est ignoré, et
 *      la réponse le dit. La tolérance de 110 % n'est pas rejouée : le
 *      magasinier a chargé ces sacs physiquement.
 *   3. load_quantity = somme des poids EN BASE, pas celle du TPE.
 *   4. end_chargement n'est posé qu'à la première clôture.
 *
 * Un sac en base mais absent de la liste du TPE est laissé : le retrait passe
 * par removeByCode.
 */
class ClotureChargement
{
    public const STATUT_TERMINE = 'Terminé';

    /**
     * Le 19/11/2026, deux mises en pause du même chargement, relâchées en même
     * temps qu'un scan, ont été victimes d'un deadlock (40001) et le TPE a reçu
     * une 500. SQL Server a déjà annulé la transaction : DB::transaction la
     * rejoue en entier (le Redis n'est touché qu'après le commit).
     */
    private const ESSAIS_SUR_INTERBLOCAGE = 3;

    /** @var SealedUsage */
    private $sealedUsage;

    public function __construct(SealedUsage $sealedUsage)
    {
        $this->sealedUsage = $sealedUsage;
    }

    /**
     * @param array $items les sacs du TPE : chargement_id, storage_id, code, weight
     * @return array{chargement: Chargement, deja_termine: bool, rattrapes: string[], ignores: array<string, string>}
     *
     * @throws ChargementIntrouvable
     */
    public function enregistrer(User $magasinier, string $statut, array $items): array
    {
        $chargementId = $items[0]['chargement_id'] ?? null;

        $resultat = DB::transaction(function () use ($magasinier, $statut, $items, $chargementId) {
            $chargement = $chargementId ? Chargement::lockForUpdate()->find($chargementId) : null;

            if (! $chargement) {
                throw new ChargementIntrouvable("Chargement {$chargementId} introuvable.");
            }

            if ($chargement->status === self::STATUT_TERMINE) {
                return ['chargement' => $chargement, 'deja_termine' => true, 'rattrapes' => [], 'ignores' => []];
            }

            [$rattrapes, $ignores] = $this->rattraper($chargement, $magasinier, $items);

            $chargement->status = $statut;
            $chargement->load_quantity = round((float) ChargementItem::where('chargement_id', $chargement->id)->sum('weight'), 2);
            if ($statut === self::STATUT_TERMINE && empty($chargement->end_chargement)) {
                $chargement->end_chargement = $this->maintenantPourLaBase();
            }
            $chargement->save();

            return ['chargement' => $chargement, 'deja_termine' => false, 'rattrapes' => $rattrapes, 'ignores' => $ignores];
        }, self::ESSAIS_SUR_INTERBLOCAGE);

        // Les scans sans référence de chargement ; StoreChargementJob la vidait aussi.
        Redis::del('mag:' . $magasinier->id);

        if (! empty($resultat['rattrapes']) || ! empty($resultat['ignores'])) {
            Log::warning("Chargement {$resultat['chargement']->reference} : liste du TPE différente de la base à l'enregistrement", [
                'chargement_id' => $resultat['chargement']->id,
                'user_id' => $magasinier->id,
                'statut' => $statut,
                'rattrapes' => $resultat['rattrapes'],
                'ignores' => $resultat['ignores'],
            ]);
        }

        return $resultat;
    }

    /**
     * Ajoute les sacs du TPE absents de la base, quand les règles du scan le
     * permettent.
     *
     * @return array{0: string[], 1: array<string, string>} [codes rattrapés, code => motif d'abandon]
     */
    private function rattraper(Chargement $chargement, User $magasinier, array $items): array
    {
        $magasins = [];
        foreach ($items as $item) {
            $magasins[(string) $item['code']] = $item['storage_id'] ?? null;
        }

        $presents = array_flip(array_map('strval', DB::table('chargement_items as ci')
            ->join('sealeds as s', 's.id', '=', 'ci.sealed_id')
            ->where('ci.chargement_id', $chargement->id)
            ->pluck('s.code')
            ->all()));

        $manquants = array_values(array_diff(array_keys($magasins), array_keys($presents)));
        if (empty($manquants)) {
            return [[], []];
        }

        $etat = (new SacsChargeables((string) $magasinier->agribusiness_id, (string) $chargement->speculation_id))
            ->etatDesCodes($manquants);

        $rattrapes = [];
        $ignores = [];

        foreach ($manquants as $code) {
            $sac = $etat[$code] ?? null;

            if (! $sac || ! $sac['perimetre']) {
                $ignores[$code] = 'n\'appartient à aucun achat de la coopérative pour ce produit';
                continue;
            }
            if ($sac['charge']) {
                $ignores[$code] = 'déjà dans le chargement ' . ($sac['chargement'] ?? '(supprimé)');
                continue;
            }

            $scelle = Sealed::where('code', $code)->first() ?? $this->sealedUsage->findOrCreateForPurchasedCode($code, $magasinier->agribusiness);
            if (! $scelle) {
                $ignores[$code] = 'scellé absent de la base, code non conforme';
                continue;
            }

            try {
                // Point de sauvegarde : sur SQL Server, une violation d'index
                // dans la transaction ouverte ne doit pas emporter le reste.
                DB::transaction(function () use ($chargement, $magasinier, $magasins, $code, $scelle, $sac) {
                    ChargementItem::create([
                        'chargement_id' => $chargement->id,
                        'storage_id' => $magasins[$code] ?: optional($chargement->storages()->first())->id,
                        'user_id' => $magasinier->id,
                        'sealed_id' => $scelle->id,
                        'weight' => $sac['poids'],
                    ]);
                });
                $rattrapes[] = $code;
            } catch (QueryException $e) {
                if ((string) $e->getCode() !== '23000') {
                    throw $e;
                }
                $ignores[$code] = 'chargé entre-temps dans un autre chargement';
            }
        }

        return [$rattrapes, $ignores];
    }

    /**
     * Même format que les dates de App\Models\Model : sur SQL Server, une date
     * « Y-m-d H:i:s » est lue selon la langue de la connexion.
     */
    private function maintenantPourLaBase(): string
    {
        return DB::connection()->getDriverName() === 'mysql'
            ? Carbon::now()->format('Y-m-d H:i:s')
            : Carbon::now()->format('Ymd H:i');
    }
}
