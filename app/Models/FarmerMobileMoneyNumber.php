<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * ============================================================================
 *  UN NUMÉRO MOBILE MONEY DÉSIGNÉ PAR UN PRODUCTEUR
 * ============================================================================
 *
 * Une ligne = un numéro Mobile Money que le producteur a, un jour, désigné comme
 * destinataire de ses paiements. Le champ « status » dit si c'est celui d'AUJOURD'HUI
 * (ACTIVE) ou un ancien qu'on garde comme trace (INACTIVE).
 *
 * Le numéro porte aussi ses infos de ROUTAGE — receiver_prefix (préfixe pays) et
 * pos_id (point de vente) — que le mobile transmet à l'achat et qui serviront au
 * versement Mobile Money le jour où l'API de cash-out sera disponible.
 *
 * Règle métier : un seul numéro ACTIVE par producteur à la fois. Cette règle est
 * garantie en base sur SQL Server (index unique filtré) et tenue par le code sur
 * MySQL — voir la migration et OtpService, qui bascule l'ancien actif avant
 * d'activer le nouveau, dans une transaction.
 *
 * Le modèle de base (App\Models\Model) fournit l'UUID automatique et $guarded = [].
 */
class FarmerMobileMoneyNumber extends Model
{
    protected $table = 'farmer_mobile_money_numbers';

    /** Les deux seuls statuts possibles. Source unique des valeurs écrites en base. */
    public const STATUS_ACTIVE = 'ACTIVE';
    public const STATUS_INACTIVE = 'INACTIVE';

    public function farmer()
    {
        return $this->belongsTo(Farmer::class);
    }

    /** Le délégué qui a fait confirmer ce numéro. */
    public function author()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Ne garde que le numéro actif. */
    public function scopeActive($query)
    {
        return $query->where('status', '=', self::STATUS_ACTIVE);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * Faire de CE numéro le seul numéro actif du producteur.
     *
     * On bascule d'abord tout autre numéro actif du même producteur en INACTIVE,
     * PUIS on active celui-ci — dans cet ordre, et dans une transaction, pour ne
     * jamais avoir deux numéros actifs en même temps (ce que l'index unique filtré
     * de SQL Server refuserait de toute façon). Sur MySQL, c'est ce code qui tient
     * la règle « un seul actif à la fois ».
     */
    public function activate(): void
    {
        if ($this->isActive()) {
            return;
        }

        DB::transaction(function () {
            self::query()
                ->where('farmer_id', '=', $this->farmer_id)
                ->where('id', '!=', $this->id)
                ->where('status', '=', self::STATUS_ACTIVE)
                ->update([
                    'status' => self::STATUS_INACTIVE,
                    'updated_at' => Carbon::now(),
                ]);

            $this->status = self::STATUS_ACTIVE;
            $this->save();
        });
    }

    /**
     * Désactiver ce numéro. Le producteur se retrouve alors sans numéro actif :
     * un achat Mobile Money sera refusé tant qu'il n'en réactive pas un.
     */
    public function deactivate(): void
    {
        if (! $this->isActive()) {
            return;
        }

        $this->status = self::STATUS_INACTIVE;
        $this->save();
    }
}
