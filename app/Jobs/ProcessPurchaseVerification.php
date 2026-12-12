<?php

namespace App\Jobs;

use App\Services\Sealed\SealedFormatPolicy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Models\PurchaseItem;
use App\Models\VerifiedPurchase;
use App\Models\VerifiedPurchaseItem;
use Illuminate\Support\Str;
use Log;

/**
 * Vérification des sacs d'un achat par le magasinier (POST purchase/store-verified).
 *
 * ⚠️ RÉÉCRIT LE 12/12/2026 POUR LE VOLUME, PAS POUR LE COMPORTEMENT.
 *
 * Le mobile renvoie le chargement entier (médiane 423 sacs, jusqu'à 927) à
 * chaque passage. L'ancienne version faisait ~8 requêtes PAR SAC, dont deux
 * sans aucun effet : la recherche du sac dans chargement_items (le statut du
 * scellé était modifié puis jamais enregistré) et le rechargement complet du
 * reçu (achat, producteur, toutes les lignes…) poussé dans une collection
 * jamais lue. Un job dépassait les 60 s du worker, était tué, restait réservé
 * 21 min (retry_after) puis rejoué : 14 743 jobs / 5,8 M de sacs en attente
 * au 11/12/2026, la file ne rattrapait jamais.
 *
 * Désormais : une lecture des lignes d'achat, une lecture des vérifications
 * existantes, une écriture par achat, des insertions par lots. Le résultat en
 * base est le même qu'avant (tests/Feature/Purchase/VerificationAchatEnLotTest).
 *
 * ⚠️ SQL Server refuse plus de 2 100 paramètres par requête : toutes les
 * listes passées en whereIn / insert sont découpées (LOT_LECTURE, LOT_INSERTION).
 */
class ProcessPurchaseVerification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Valeurs par whereIn (marge sous la limite de 2 100 paramètres). */
    public const LOT_LECTURE = 1000;

    /** Lignes par insert : 6 colonnes × 300 = 1 800 paramètres. */
    public const LOT_INSERTION = 300;

    public $request = '';

    public function __construct($request)
    {
        $this->request = $request;
    }

    public function handle()
    {
        $request = $this->request;
        $user = \App\Models\User::findOrFail($request['user_id']);
        app(SealedFormatPolicy::class)->assertItems($request['items'], $user->agribusiness);

        $items = array_map(fn ($item) => (object) $item, $request['items'] ?? []);
        if (empty($items)) {
            return;
        }

        // Ligne d'achat de chaque code : en cas de doublon, la plus récente.
        $codes = array_values(array_unique(array_map(fn ($item) => $item->code ?? null, $items)));
        $codes = array_values(array_filter($codes, fn ($code) => !is_null($code)));
        $purchaseItems = collect();
        foreach (array_chunk($codes, self::LOT_LECTURE) as $lot) {
            $purchaseItems = $purchaseItems->concat(
                PurchaseItem::whereIn('code', $lot)->get(['id', 'code', 'purchase_id', 'created_at'])
            );
        }
        $purchaseItems = $purchaseItems->sortByDesc('created_at')->unique('code')->keyBy('code');

        // Sacs regroupés par achat, dans l'ordre reçu (le dernier sac d'un
        // achat donne magasin et position, comme lorsque chaque sac réécrivait
        // la vérification).
        $parAchat = [];
        foreach ($items as $item) {
            if (!isset($item->code)) {
                Log::error('Error processing item: code manquant');
                continue;
            }
            if (!isset($item->purchase_id) || is_null($item->purchase_id)) {
                $purchaseItem = $purchaseItems->get($item->code);
                if (!is_null($purchaseItem)) {
                    $item->purchase_id = $purchaseItem->purchase_id;
                } else {
                    Log::info("ISSUE with " . $item->code);
                }
            }
            if (!isset($item->status) || is_null($item->status)) {
                $item->status = 'CORRECT';
            }
            if (is_null($item->purchase_id ?? null)) {
                continue;
            }
            if (!property_exists($item, 'storage_id')) {
                Log::error("Error processing item: storage_id manquant pour " . $item->code);
                continue;
            }
            $parAchat[(string) $item->purchase_id][] = $item;
        }

        if (empty($parAchat)) {
            return;
        }

        // Vérifications existantes (une par achat ; firstOrNew prenait la première).
        $verifications = collect();
        foreach (array_chunk(array_keys($parAchat), self::LOT_LECTURE) as $lot) {
            $verifications = $verifications->concat(VerifiedPurchase::whereIn('purchase_id', $lot)->get());
        }
        $verifications = $verifications->unique('purchase_id')->keyBy(fn ($v) => (string) $v->purchase_id);

        $aInserer = [];
        foreach ($parAchat as $purchaseId => $sacs) {
            try {
                $verifiedPurchase = $verifications->get($purchaseId)
                    ?? new VerifiedPurchase(['purchase_id' => $purchaseId]);

                // Numéro de reçu tiré à la création seulement (voir 09/11/2026).
                if (!$verifiedPurchase->exists) {
                    $verifiedPurchase->reference = VerifiedPurchase::nouvelleReference();
                }

                $dernier = end($sacs);
                $verifiedPurchase->fill([
                    'storage_id' => $dernier->storage_id,
                    'user_id' => $request['user_id'],
                    'latitude' => $dernier->latitude ?? 0,
                    'longitude' => $dernier->longitude ?? 0,
                ])->save();

                $existants = $verifiedPurchase->wasRecentlyCreated
                    ? collect()
                    : VerifiedPurchaseItem::where('verified_purchase_id', $verifiedPurchase->id)
                        ->get()
                        ->unique('code')
                        ->keyBy('code');

                // Un même code reçu deux fois : le dernier statut l'emporte.
                $statuts = [];
                foreach ($sacs as $sac) {
                    $purchaseItem = $purchaseItems->get($sac->code);
                    if (is_null($purchaseItem)) {
                        Log::error("Error processing item: aucune ligne d'achat pour " . $sac->code);
                        continue;
                    }
                    $statuts[$sac->code] = ['status' => $sac->status, 'purchase_item_id' => $purchaseItem->id];
                }

                foreach ($statuts as $code => $valeurs) {
                    $existant = $existants->get($code);
                    if ($existant) {
                        $existant->fill($valeurs);
                        if ($existant->isDirty()) {
                            $existant->save();
                        }
                        continue;
                    }

                    $ligne = new VerifiedPurchaseItem(array_merge($valeurs, [
                        'verified_purchase_id' => $verifiedPurchase->id,
                        'code' => (string) $code,
                    ]));
                    $ligne->id = (string) Str::uuid();
                    $ligne->created_at = now();
                    $ligne->updated_at = now();
                    $aInserer[] = $ligne->getAttributes();
                }
            } catch (\Throwable $th) {
                Log::error("Error processing purchase " . $purchaseId . ": " . $th->getMessage());
            }

            if (count($aInserer) >= self::LOT_INSERTION) {
                $this->inserer($aInserer);
                $aInserer = [];
            }
        }

        $this->inserer($aInserer);
    }

    private function inserer(array $lignes): void
    {
        foreach (array_chunk($lignes, self::LOT_INSERTION) as $lot) {
            try {
                VerifiedPurchaseItem::insert($lot);
            } catch (\Throwable $th) {
                Log::error("Error inserting verified items: " . $th->getMessage());
            }
        }
    }
}
