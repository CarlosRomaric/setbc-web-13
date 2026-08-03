<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * ============================================================================
 *  UN BARÈME DE FRAIS
 * ============================================================================
 *
 * Ce que coûte un règlement selon le canal : « fees_mobile_money » pour un
 * versement Mobile Money, « fees_push » pour un versement sur la carte push.
 * L'application mobile les affiche avant la validation d'un achat.
 *
 * Un règlement MIXTE (une partie push, une partie Mobile Money) additionne les
 * deux : c'est ce que renvoie feesMixte(). On ne stocke pas ce total, il se
 * déduit — une donnée dérivée rangée en base, c'est une donnée qui finit par
 * contredire celles dont elle vient.
 *
 * ⚠️ Ces frais sont INFORMATIFS : rien n'est retranché, rien n'est facturé. Voir
 * la migration create_fees_table pour ce qu'il faudrait ajouter le jour où ils
 * seraient réellement prélevés.
 *
 * ----------------------------------------------------------------------------
 *  UN SEUL BARÈME EN VIGUEUR
 * ----------------------------------------------------------------------------
 *
 * On ne corrige pas un barème sur place : on en saisit un nouveau, et l'ancien
 * bascule en inactif (activate()). L'historique de ce qui a été affiché aux
 * producteurs est ainsi conservé, ce qu'un simple UPDATE effacerait.
 */
class Fee extends Model
{
    protected $table = 'fees';

    /** La clé sous laquelle le barème en vigueur est mis en cache. */
    public const CACHE_KEY = 'fees.current';

    protected $casts = [
        'fees_mobile_money' => 'integer',
        'fees_push' => 'integer',
        'is_active' => 'boolean',
    ];

    /**
     * ⚠️ VIDER LE CACHE DÈS QUE LE BARÈME CHANGE.
     *
     * Le barème est mis en cache : chaque appareil le télécharge à la
     * synchronisation. Sans ce crochet, un gestionnaire corrigerait les frais et
     * les délégués continueraient à voir les anciens pendant une heure — sans
     * comprendre pourquoi, et sans qu'aucune erreur ne se produise nulle part.
     */
    public static function boot()
    {
        parent::boot();

        static::saved(function () {
            Cache::forget(self::CACHE_KEY);
        });

        static::deleted(function () {
            Cache::forget(self::CACHE_KEY);
        });
    }

    // ------------------------------------------------------------------------
    // LECTURE
    // ------------------------------------------------------------------------

    /**
     * Le barème en vigueur, ou null si aucun n'a encore été saisi.
     *
     * Null et non un barème à zéro : zéro est une AFFIRMATION (« c'est gratuit »),
     * que le producteur croirait. Null dit « je ne sais pas », et le mobile masque
     * simplement la ligne des frais.
     *
     * Mis en cache parce qu'il est relu à chaque synchronisation de chaque
     * appareil, pour une donnée qui change quelques fois par an. Le cache est vidé
     * dès qu'un barème est enregistré ou supprimé (crochet ci-dessus) : la durée
     * n'est qu'un filet de sécurité.
     */
    public static function current(): ?self
    {
        $seconds = (int) config('fees.cache_seconds', 3600);

        return Cache::remember(self::CACHE_KEY, $seconds, function () {
            return self::query()->active()->orderByDesc('created_at')->first();
        });
    }

    /**
     * Les frais d'un règlement MIXTE : une partie sur la carte push, une partie
     * sur le compte Mobile Money. Les deux canaux sont sollicités, donc les deux
     * frais s'appliquent.
     */
    public function feesMixte(): int
    {
        return (int) $this->fees_mobile_money + (int) $this->fees_push;
    }

    /**
     * Une empreinte du barème, que l'application mobile conserve avec sa copie
     * locale.
     *
     * À la synchronisation suivante, elle compare : empreinte identique = rien n'a
     * bougé, inutile de retélécharger. C'est ce qui permet au délégué de travailler
     * hors ligne — en brousse, le réseau est l'exception — tout en étant certain de
     * repérer un changement dès qu'il retrouve du signal.
     */
    public function version(): string
    {
        return md5($this->id . ':' . (string) $this->updated_at);
    }

    // ------------------------------------------------------------------------
    // ÉCRITURE
    // ------------------------------------------------------------------------

    /**
     * Faire de CE barème le seul en vigueur.
     *
     * On bascule d'abord tout autre barème actif en inactif, PUIS on active
     * celui-ci — dans cet ordre, et dans une transaction, pour ne jamais avoir
     * deux barèmes actifs en même temps (ce que l'index unique filtré de SQL
     * Server refuserait de toute façon). Sur MySQL, c'est ce code qui tient la
     * règle. Même stratégie que FarmerMobileMoneyNumber::activate().
     */
    public function activate(): void
    {
        DB::transaction(function () {
            self::query()
                ->where('id', '!=', $this->id)
                ->where('is_active', '=', true)
                ->update([
                    'is_active' => false,
                    'updated_at' => Carbon::now(),
                ]);

            $this->is_active = true;
            $this->save();
        });

        // L'update() de masse ci-dessus ne passe PAS par les modèles, donc le
        // crochet « saved » ne se déclenche pas pour les barèmes désactivés. On
        // vide le cache ici pour ne pas dépendre de ce détail.
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Retirer ce barème. Plus aucun barème n'est alors en vigueur : le mobile
     * masquera la ligne des frais tant qu'un nouveau n'est pas activé.
     */
    public function deactivate(): void
    {
        $this->is_active = false;
        $this->save();
    }

    // ------------------------------------------------------------------------
    // FILTRES DE LECTURE (scopes)
    // ------------------------------------------------------------------------

    /** Seulement le barème en vigueur. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', '=', true);
    }
}
