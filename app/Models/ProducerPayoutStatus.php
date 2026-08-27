<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * ============================================================================
 *  LE PAIEMENT PRODUCTEUR EST-IL OUVERT ?
 * ============================================================================
 *
 * Reflet de l'interrupteur maître de l'écran Push
 * « Paramétrages > Gestion des services > Transfert Producteur ».
 *
 * Push nous prévient par l'événement webhook `producer_payout.availability_changed`,
 * dont la charge utile est un INSTANTANÉ COMPLET (le service ET tous ses
 * opérateurs), jamais un delta — parce qu'un message peut se perdre en route, et
 * qu'un instantané perdu se répare tout seul au suivant.
 *
 * ⚠️ Table alimentée par Push : ne rien y écrire à la main. Pour se resynchroniser,
 * `php artisan push:sync-producer-payout-status`.
 */
class ProducerPayoutStatus extends Model
{
    protected $table = 'producer_payout_status';

    /** La clé sous laquelle l'état d'un service est mis en cache. */
    public const CACHE_KEY_PREFIX = 'producer_payout.status.';

    public const SOURCE_WEBHOOK = 'webhook';
    public const SOURCE_PULL = 'pull';

    // ⚠️ Ne PAS ajouter created_at/updated_at ici : ce serait sans effet. Le
    // modèle de base (App\Models\Model) définit getUpdatedAtAttribute(), et en
    // Eloquent un accesseur l'emporte sur un cast — ces deux colonnes sont donc
    // toujours des CHAÎNES, jamais des Carbon. Voir isStale().
    protected $casts = [
        'is_open' => 'boolean',
        'generated_at' => 'datetime',
    ];

    /**
     * ⚠️ VIDER LE CACHE DÈS QUE L'ÉTAT CHANGE — c'est tout l'intérêt d'être prévenu.
     *
     * Sans ce crochet, Panelys fermerait le paiement et les délégués continueraient
     * à le croire ouvert pendant toute la durée du cache : on aurait reçu
     * l'information en quelques secondes pour la garder pour nous.
     */
    public static function boot()
    {
        parent::boot();

        static::saved(function ($model) {
            Cache::forget(self::cacheKey($model->service_code));
        });

        static::deleted(function ($model) {
            Cache::forget(self::cacheKey($model->service_code));
        });
    }

    public static function cacheKey(?string $serviceCode): string
    {
        return self::CACHE_KEY_PREFIX . ($serviceCode ?? 'unknown');
    }

    /** Le code de service suivi, S0088 par défaut. */
    public static function serviceCode(): string
    {
        return (string) config('producer-payout.service_code', 'S0088');
    }

    // ------------------------------------------------------------------------
    // LECTURE
    // ------------------------------------------------------------------------

    /** L'état du service, ou null si Push ne nous a encore rien dit. */
    public static function current(?string $serviceCode = null): ?self
    {
        $serviceCode = $serviceCode ?: self::serviceCode();
        $seconds = (int) config('producer-payout.cache_seconds', 900);

        return Cache::remember(self::cacheKey($serviceCode), $seconds, function () use ($serviceCode) {
            return self::query()->where('service_code', '=', $serviceCode)->first();
        });
    }

    /**
     * L'état complet, prêt pour l'application mobile.
     *
     * <p>`available` de chaque opérateur vaut DÉJÀ « le paiement est ouvert ET cet
     * opérateur est actif ». On replie ce ET ici, une fois, plutôt que de le confier
     * à chaque client — l'interrupteur maître ferme tout, et l'oublier afficherait
     * MTN disponible alors que le paiement est fermé.
     *
     * <p>Retourne null quand Push ne nous a jamais rien envoyé : c'est « je ne sais
     * pas », et non « c'est fermé ». Le mobile doit alors s'abstenir de conclure
     * plutôt que d'affirmer une fermeture qui n'a peut-être pas lieu d'être.
     */
    public static function snapshotForApi(?string $serviceCode = null): ?array
    {
        $serviceCode = $serviceCode ?: self::serviceCode();
        $status = self::current($serviceCode);

        if ($status === null) {
            return null;
        }

        $isOpen = (bool) $status->is_open;

        $operators = ProducerPayoutOperator::currentFor($serviceCode)->map(function ($operator) use ($isOpen) {
            return [
                'code' => $operator->operator_code,
                'label' => $operator->operator_label,
                'available' => $isOpen && (bool) $operator->is_available,
                'logo' => $operator->logo,
            ];
        })->values()->all();

        return [
            'service_code' => $status->service_code,
            'payment_open' => $isOpen,
            'operators' => $operators,
        ];
    }

    /**
     * Une empreinte de l'état, que l'application mobile conserve avec sa copie locale.
     *
     * À la synchronisation suivante, elle compare : empreinte identique = rien n'a
     * bougé, inutile de retélécharger. Même principe que Fee::version(), et pour la
     * même raison — en brousse, le réseau est l'exception.
     *
     * L'empreinte couvre les opérateurs autant que le service : sans cela, couper
     * MTN ne changerait pas l'empreinte et le mobile garderait sa liste périmée.
     */
    public function version(): string
    {
        $operators = ProducerPayoutOperator::currentFor($this->service_code)
            ->map(function ($operator) {
                return $operator->operator_code . '=' . ((bool) $operator->is_available ? '1' : '0');
            })
            ->implode(',');

        return md5($this->service_code . ':' . ((bool) $this->is_open ? '1' : '0') . ':' . $operators);
    }

    // ------------------------------------------------------------------------
    // ÉCRITURE
    // ------------------------------------------------------------------------

    /**
     * Applique un instantané reçu de Push (webhook ou resynchronisation).
     *
     * Retourne false — SANS RIEN ÉCRIRE — quand l'instantané est plus ancien que
     * celui déjà enregistré.
     *
     * ⚠️ CE GARDE-FOU N'EST PAS UNE PRÉCAUTION THÉORIQUE. La file de messages de
     * Push n'est pas ordonnée et son client webhook réessaie en cas d'échec : une
     * réémission d'une ouverture peut arriver APRÈS la fermeture qui l'a suivie.
     * Sans ce test, on rouvrirait un paiement que Panelys venait de fermer, et
     * personne ne s'en apercevrait avant que les versements ne commencent à
     * échouer.
     *
     * @param array  $object le champ « object » du webhook, ou l'objet de l'API de réconciliation
     * @param string $source self::SOURCE_WEBHOOK | self::SOURCE_PULL
     */
    public static function applySnapshot(array $object, string $source = self::SOURCE_WEBHOOK): bool
    {
        $serviceCode = $object['serviceCode'] ?? null;
        if (empty($serviceCode)) {
            Log::warning('producer payout : instantané sans serviceCode, ignoré', ['source' => $source]);
            return false;
        }

        $generatedAt = self::parseGeneratedAt($object['generatedAt'] ?? null);

        $existing = self::query()->where('service_code', '=', $serviceCode)->first();
        if ($existing !== null && $existing->generated_at !== null && $generatedAt !== null
            && $generatedAt->lessThanOrEqualTo($existing->generated_at)) {
            Log::info('producer payout : instantané plus ancien que celui enregistré, ignoré', [
                'service_code' => $serviceCode,
                'received_generated_at' => $generatedAt->toIso8601String(),
                'stored_generated_at' => $existing->generated_at->toIso8601String(),
                'source' => $source,
            ]);
            return false;
        }

        // `paymentOpen` est l'interrupteur maître. On le lit dans le CORPS du message
        // et jamais dans l'eventId : l'identifiant d'événement est un aiguillage, le
        // corps est la vérité.
        $isOpen = (bool) ($object['paymentOpen'] ?? false);
        $operators = is_array($object['operators'] ?? null) ? $object['operators'] : [];

        DB::transaction(function () use ($serviceCode, $object, $isOpen, $operators, $generatedAt, $source) {
            $status = self::query()->firstOrNew(['service_code' => $serviceCode]);
            $status->service_label = $object['serviceLabel'] ?? $status->service_label;
            $status->is_open = $isOpen;
            $status->generated_at = $generatedAt;
            $status->source = $source;
            $status->payload = json_encode($object, JSON_UNESCAPED_UNICODE);
            $status->save();

            $seenCodes = [];
            foreach ($operators as $operator) {
                $operatorCode = $operator['code'] ?? null;
                if (empty($operatorCode)) {
                    continue;
                }
                $seenCodes[] = $operatorCode;

                $row = ProducerPayoutOperator::query()->firstOrNew([
                    'service_code' => $serviceCode,
                    'operator_code' => $operatorCode,
                ]);
                $row->operator_label = $operator['label'] ?? $row->operator_label;
                // On enregistre l'interrupteur BRUT de l'opérateur, sans le croiser avec
                // is_open : les deux états doivent rester distinguables, sans quoi
                // rouvrir le service réactiverait des opérateurs que Panelys avait coupés.
                $row->is_available = (bool) ($operator['available'] ?? false);
                $row->logo = $operator['logo'] ?? $row->logo;
                $row->generated_at = $generatedAt;
                $row->source = $source;
                $row->save();
            }

            // Un opérateur retiré en amont doit DISPARAÎTRE, et non rester indéfiniment
            // au dernier état connu — sinon le mobile continuerait de le proposer.
            if (!empty($seenCodes)) {
                ProducerPayoutOperator::query()
                    ->where('service_code', '=', $serviceCode)
                    ->whereNotIn('operator_code', $seenCodes)
                    ->delete();
            }
        });

        // Les suppressions de masse ne passent pas par les modèles : leur crochet
        // « deleted » ne se déclenche pas. On vide donc les deux caches ici, sans
        // dépendre de ce détail.
        Cache::forget(self::cacheKey($serviceCode));
        Cache::forget(ProducerPayoutOperator::cacheKey($serviceCode));

        Log::info('producer payout : instantané appliqué', [
            'service_code' => $serviceCode,
            'payment_open' => $isOpen,
            'operators' => count($operators),
            'source' => $source,
        ]);

        return true;
    }

    /**
     * L'état est-il trop vieux pour être crédible sans le relire chez Push ?
     *
     * ⚠️ `updated_at` est une CHAÎNE, pas un Carbon : le modèle de base définit
     * getUpdatedAtAttribute() qui la reformate, et un accesseur l'emporte sur un
     * cast. Appeler une méthode Carbon dessus lève « Call to a member function
     * lessThan() on string » — une 500 que le mobile avale en silence, puisque
     * son service attrape toute DioError et se contente de ne rien enregistrer.
     *
     * En cas de date illisible on répond « périmé » : relire pour rien coûte un
     * appel réseau, servir un état faux coûte un paiement.
     */
    public function isStale(): bool
    {
        $seconds = (int) config('producer-payout.stale_seconds', 900);
        if (empty($this->updated_at)) {
            return true;
        }

        try {
            $updatedAt = Carbon::parse($this->updated_at);
        } catch (\Throwable $e) {
            return true;
        }

        return $updatedAt->lessThan(Carbon::now()->subSeconds($seconds));
    }

    private static function parseGeneratedAt($raw): ?Carbon
    {
        if (empty($raw)) {
            return null;
        }

        try {
            return Carbon::parse($raw);
        } catch (\Throwable $e) {
            Log::warning('producer payout : generatedAt illisible', ['value' => $raw]);
            return null;
        }
    }
}
