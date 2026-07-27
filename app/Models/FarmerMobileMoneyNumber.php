<?php

namespace App\Models;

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
}
