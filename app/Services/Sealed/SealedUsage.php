<?php

namespace App\Services\Sealed;

use App\Models\Delegation;
use App\Models\Agribusiness;
use App\Models\PurchaseContentious;
use App\Models\PurchaseItem;
use App\Models\Sealed;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Passe à « USED » le scellé d'un sac qui vient d'être enregistré.
 *
 * Seul point d'entrée pour cette opération : la même logique était recopiée
 * dans PurchaseController et DepotventeController, et les copies avaient
 * divergé — celle du dépôt vente plantait sur un scellé inconnu, APRÈS avoir
 * enregistré l'achat. D'où des achats « DV-… » sans ligne dans depotventes.
 *
 * ⚠️ CETTE MÉTHODE NE LÈVE JAMAIS D'EXCEPTION. Le sac est déjà en base quand on
 * l'appelle : un problème de scellé ne doit jamais faire échouer l'achat.
 *
 * Quatre cas :
 *   - scellé déjà USED           → litige « DOUBLON DE SCELLE » ;
 *   - scellé existant, NO USED   → passé à USED ;
 *   - scellé absent, code valide → créé à la volée, USED, daté auto_created_at ;
 *   - scellé absent, code invalide (DR ou campagne inconnue) → rien n'est créé,
 *     litige « SCELLE INCONNU » pour revue.
 *
 * Au chargement, findOrCreateForPurchasedCode applique la même règle de
 * structure : un scellé absent n'est recréé que si son code est conforme.
 */
class SealedUsage
{
    public const DOUBLON = 'DOUBLON DE SCELLE';
    public const INCONNU = 'SCELLE INCONNU';

    private const CODE_PATTERN = '/^(\d{2})(\d{4})\d{8}$/';

    public function markUsed($user, string $code, $purchaseItemId = null): void
    {
        try {
            $this->withLock($code, function () use ($user, $code, $purchaseItemId) {
                $this->mark($user, $code, $purchaseItemId);
            });
        } catch (Throwable $e) {
            Log::error("Scellé {$code} : statut non mis à jour", [
                'user_id' => optional($user)->id,
                'purchase_item_id' => $purchaseItemId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Scellé d'un sac déjà acheté, au moment du chargement (scan ou
     * constitution depuis les achats).
     *
     * Un scellé absent de la base (lot créé en retard ou jamais créé) est
     * recréé à la MÊME condition qu'à l'achat (voir mark()) : le code doit
     * suivre la structure officielle de isValidCode — format historique, ou
     * plage supplémentaire pour une coopérative autorisée. Un code non conforme n'est pas recréé, même
     * si un achat le porte : c'est probablement une erreur de lecture, que
     * l'achat a déjà signalée en litige « SCELLE INCONNU ».
     *
     * Un même code peut figurer dans plusieurs achats — c'est le cas des
     * demi-sacs. Le scellé n'est créé qu'une fois.
     *
     * Renvoie null si le code ne figure dans aucun achat, s'il n'est pas
     * conforme, ou en cas d'erreur.
     */
    public function findOrCreateForPurchasedCode(string $code, ?Agribusiness $agribusiness = null): ?Sealed
    {
        if (SealedFormatPolicy::isNewFormat($code)
            && (! SealedFormatPolicy::isValid($code) || ! app(SealedFormatPolicy::class)->enabled($agribusiness, $code))) {
            return null;
        }
        $sealed = Sealed::where('code', $code)->first();

        if ($sealed) {
            return $sealed;
        }

        if (! $this->isValidCode($code)) {
            Log::warning("Scellé {$code} absent de la base et non conforme : non recréé au chargement");

            return null;
        }

        try {
            $this->withLock($code, function () use ($code) {
                // Relu sous verrou : un autre scan a pu le créer entre-temps.
                if (Sealed::where('code', $code)->exists() || ! PurchaseItem::where('code', $code)->exists()) {
                    return;
                }

                Sealed::create([
                    'code' => $code,
                    'statut' => 'USED',
                    'auto_created_at' => now(),
                ]);

                Log::info("Scellé {$code} créé au chargement (acheté, absent de la base)");
            });
        } catch (Throwable $e) {
            Log::error("Scellé {$code} : création au chargement impossible", ['error' => $e->getMessage()]);

            return null;
        }

        return Sealed::where('code', $code)->first();
    }

    /**
     * Validation structurelle : format historique (DR, campagne, séquence),
     * ou format supplémentaire. L'autorisation supplémentaire est contrôlée séparément.
     *
     * La DR du code n'a PAS à être celle de l'agent : un agent peut
     * légitimement utiliser un scellé d'une autre délégation.
     */
    public function isValidCode(string $code): bool
    {
        if (SealedFormatPolicy::isNewFormat($code)) {
            return SealedFormatPolicy::isValid($code);
        }
        if (! preg_match(self::CODE_PATTERN, $code, $parts)) {
            return false;
        }

        return in_array($parts[2], config('sealeds.campaign_codes'), true)
            && in_array($parts[1], $this->delegationCodes(), true);
    }

    /**
     * Parmi ces codes, ceux que findOrCreateForPurchasedCode ne recréerait
     * pas : absents de « sealeds » ET non conformes. Leurs sacs ne peuvent pas
     * être chargés tant que le scellé n'est pas créé par l'administration.
     *
     * La structure est testée d'abord, en PHP : seuls les codes non conformes
     * — rares — coûtent une requête.
     *
     * @return string[]
     */
    public function absentsNonConformes(array $codes): array
    {
        $nonConformes = array_values(array_filter(array_unique(array_map('strval', $codes)), function ($code) {
            return ! $this->isValidCode($code);
        }));

        $presents = [];
        // Par paquets : SQL Server refuse plus de 2100 paramètres par requête.
        foreach (array_chunk($nonConformes, 1000) as $paquet) {
            foreach (Sealed::whereIn('code', $paquet)->pluck('code') as $code) {
                $presents[(string) $code] = true;
            }
        }

        return array_values(array_filter($nonConformes, function ($code) use ($presents) {
            return ! isset($presents[$code]);
        }));
    }

    private function mark($user, string $code, $purchaseItemId): void
    {
        if (SealedFormatPolicy::isNewFormat($code)
            && (! SealedFormatPolicy::isValid($code) || ! app(SealedFormatPolicy::class)->enabled(optional($user)->agribusiness, $code))) {
            $this->contentious($user, $code, self::INCONNU);

            return;
        }
        if (Sealed::where('code', $code)->where('statut', 'USED')->exists()) {
            $this->contentious($user, $code, self::DOUBLON);

            return;
        }

        $sealed = Sealed::where('code', $code)->first();

        if ($sealed) {
            $sealed->statut = 'USED';
            $sealed->save();

            return;
        }

        if ($this->isValidCode($code)) {
            Sealed::create([
                'code' => $code,
                'statut' => 'USED',
                'auto_created_at' => now(),
            ]);

            Log::info("Scellé {$code} créé à l'usage (absent de la base)", [
                'user_id' => optional($user)->id,
                'purchase_item_id' => $purchaseItemId,
            ]);

            return;
        }

        $this->contentious($user, $code, self::INCONNU);

        Log::warning("Scellé {$code} inconnu et non conforme : non créé", [
            'user_id' => optional($user)->id,
            'purchase_item_id' => $purchaseItemId,
        ]);
    }

    private function contentious($user, string $code, string $comment): void
    {
        PurchaseContentious::create([
            'code' => $code,
            'comment' => $comment,
            'user_id' => optional($user)->id,
        ]);
    }

    /**
     * Deux sacs portant le même code, synchronisés au même instant, créeraient
     * deux lignes : la table n'a pas d'index unique sur « code » (il existe déjà
     * des doublons). Le verrou sérialise les traitements d'un même code.
     *
     * Si le verrou ne vient pas, on traite quand même : un doublon de ligne est
     * un moindre mal qu'un scellé resté inconnu.
     */
    private function withLock(string $code, callable $callback): void
    {
        if (! Cache::getStore() instanceof LockProvider) {
            $callback();

            return;
        }

        try {
            Cache::lock('sealeds:usage:' . $code, 10)->block(5, $callback);
        } catch (LockTimeoutException $e) {
            Log::warning("Scellé {$code} : verrou indisponible, traitement sans verrou");
            $callback();
        }
    }

    /**
     * Identifiants à deux chiffres des délégations existantes (« 01 »…« 13 »).
     * Lus en base pour qu'une nouvelle délégation soit acceptée sans
     * déploiement ; mis en cache car appelés à chaque sac inconnu.
     */
    private function delegationCodes(): array
    {
        return Cache::remember('sealeds:delegation_codes', 600, function () {
            return Delegation::pluck('identifier')
                ->map(fn ($identifier) => trim((string) $identifier))
                ->filter(fn ($identifier) => preg_match('/^\d{2}$/', $identifier))
                ->values()
                ->all();
        });
    }
}
