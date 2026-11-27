<?php

namespace App\Services\Push;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * ============================================================================
 *  INTERRUPTEUR DES PAIEMENTS PUSH
 * ============================================================================
 *
 * Basculé depuis le portail développeur (Gate « viewDeveloper »). Coupé, il
 * fait échouer SANS appeler Panelys tout paiement qui passe par Push :
 *
 *   - achat payé en total ou en mixte sur la carte  (purchase/store, purchase/sms/store)
 *   - achat Mobile Money (dépôt sur le compte Push puis cash-out)
 *   - relance d'un paiement en échec               (payment-retry)
 *       → ces trois-là sont enregistrés dans paiement_failed, comme une panne
 *         Push ordinaire : on les relance une fois les paiements rétablis.
 *
 *   - règlement d'un dépôt-vente depuis le back-office
 *   - création d'un dépôt-vente par le mobile        (depotvente/store)
 *       → refusés, et RIEN n'est écrit dans paiement_failed.
 *
 * L'état est lu en base (table feature_switches) et gardé quelques secondes
 * en cache : un achat ne coûte pas une requête de plus, et une bascule se
 * propage à tous les serveurs en moins de CACHE_SECONDS.
 *
 * ⚠️ EN CAS DE DOUTE, ON LAISSE PAYER. Si la table est illisible (migration
 * pas encore passée, base indisponible), l'interrupteur se considère ouvert :
 * il doit pouvoir couper les paiements, jamais les bloquer par accident.
 */
class PushPaymentSwitch
{
    public const KEY = 'push_payments';

    public const MESSAGE = 'Les paiements Push sont temporairement suspendus : '
        . 'aucun paiement ne peut être effectué pour le moment.';

    /**
     * Paiements en attente renvoyés au mobile (GET payment-failed), que les
     * paiements soient coupés ou non. Le mobile bloque l'achat au-delà de 5 :
     * on reste en dessous pour que les délégués continuent d'acheter.
     */
    public const PENDING_VISIBLE = 2;

    private const CACHE_KEY = 'feature-switch:push_payments';
    private const CACHE_SECONDS = 10;

    public static function isEnabled(): bool
    {
        try {
            return (bool) Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, function () {
                $row = DB::table('feature_switches')->where('key', self::KEY)->first();

                // Entier plutôt que booléen : un « false » en cache se distingue
                // mieux d'une absence de valeur selon le driver.
                return is_null($row) ? 1 : ((int) $row->enabled ? 1 : 0);
            });
        } catch (Throwable $e) {
            Log::error('PushPaymentSwitch illisible, paiements laissés ouverts : ' . $e->getMessage());

            return true;
        }
    }

    public static function isDisabled(): bool
    {
        return ! self::isEnabled();
    }

    /**
     * L'état complet, pour l'écran du portail développeur.
     */
    public static function state(): array
    {
        $row = null;

        try {
            $row = DB::table('feature_switches')->where('key', self::KEY)->first();
        } catch (Throwable $e) {
            // Table absente : on affiche « activé », comme isEnabled().
        }

        return [
            'enabled' => is_null($row) ? true : (bool) (int) $row->enabled,
            'reason' => optional($row)->reason,
            'updated_at' => optional($row)->updated_at,
            'updated_by' => $row && $row->updated_by ? User::find($row->updated_by) : null,
        ];
    }

    public static function set(bool $enabled, ?string $reason, User $by): void
    {
        $now = Carbon::now();

        $exists = DB::table('feature_switches')->where('key', self::KEY)->exists();

        $values = [
            'enabled' => $enabled,
            'reason' => $reason,
            'updated_by' => $by->id,
            'updated_at' => $now,
        ];

        if ($exists) {
            DB::table('feature_switches')->where('key', self::KEY)->update($values);
        } else {
            DB::table('feature_switches')->insert($values + ['key' => self::KEY, 'created_at' => $now]);
        }

        Cache::forget(self::CACHE_KEY);

        Log::warning('Paiements Push ' . ($enabled ? 'RÉACTIVÉS' : 'DÉSACTIVÉS'), [
            'par' => $by->id . ' ' . $by->username,
            'motif' => $reason,
        ]);
    }

    /**
     * Le résultat d'un transfert refusé, au format que renvoie
     * Panelys\Push\Push::transferByMatricule() en cas d'échec : les chemins
     * d'échec existants (paiement_failed, statut IMPAYE, SMS) le traitent sans
     * changement, et le motif enregistré est ce message.
     */
    public static function failureResult(): array
    {
        return [
            'success' => false,
            'message' => self::MESSAGE,
            'data' => ['msg' => self::MESSAGE],
        ];
    }
}
