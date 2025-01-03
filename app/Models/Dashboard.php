<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Dashboard extends Model
{
    use HasFactory;

    /**
     * The database connection that should be used by the model.
     *
     * @var string
     */
    protected $connection = 'sqlite';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'stats',
    ];

    /**
     * The attributes that should be cast to native types.
     *
     * @var array
     */
    protected $casts = [
        'stats' => 'array',
    ];

    /**
     * Get the value of DemandeCooperative from stats.
     *
     * @return mixed
     */
    public function getDemandeCooperativeAttribute()
    {
        return $this->stats['DemandeCooperative'] ?? null;
    }

    /**
     * Get the value of DemandeDelegue from stats.
     *
     * @return mixed
     */
    public function getDemandeDelegueAttribute()
    {
        return $this->stats['DemandeDelegue'] ?? null;
    }

    /**
     * Get the value of NewRechargement from stats.
     *
     * @return mixed
     */
    public function getNewRechargementAttribute()
    {
        return $this->stats['NewRechargement'] ?? null;
    }

    /**
     * Get the value of NewPurchases from stats.
     *
     * @return mixed
     */
    public function getNewPurchasesAttribute()
    {
        return $this->stats['NewPurchases'] ?? null;
    }

    /**
     * Get the value of PurchaseSum from stats.
     *
     * @return mixed
     */
    public function getPurchaseSumAttribute()
    {
        return $this->stats['PurchaseSum'] ?? null;
    }

    /**
     * Get the value of SumRechargement from stats.
     *
     * @return mixed
     */
    public function getSumRechargementAttribute()
    {
        return $this->stats['SumRechargement'] ?? null;
    }

    /**
     * Get the value of RechargementBank from stats.
     *
     * @return mixed
     */
    public function getRechargementBankAttribute()
    {
        return $this->stats['RechargementBank'] ?? null;
    }

    /**
     * Get the value of PaiementFailed from stats.
     *
     * @return mixed
     */
    public function getPaiementFailedAttribute()
    {
        return $this->stats['PaiementFailed'] ?? null;
    }

    /**
     * Get the value of NombreRechargementBanque from stats.
     *
     * @return mixed
     */
    public function getNombreRechargementBanqueAttribute()
    {
        return $this->stats['NombreRechargementBanque'] ?? null;
    }

    /**
     * Get the value of NombreRechargementPOS from stats.
     *
     * @return mixed
     */
    public function getNombreRechargementPOSAttribute()
    {
        return $this->stats['NombreRechargementPOS'] ?? null;
    }

    /**
     * Get the value of NombreRechargementBanqueValides from stats.
     *
     * @return mixed
     */
    public function getNombreRechargementBanqueValidesAttribute()
    {
        return $this->stats['NombreRechargementBanqueValides'] ?? null;
    }

    /**
     * Get the value of MontantRechargeBank from stats.
     *
     * @return mixed
     */
    public function getMontantRechargeBankAttribute()
    {
        return $this->stats['MontantRechargeBank'] ?? null;
    }

    /**
     * Get the value of MontantRechargePOS from stats.
     *
     * @return mixed
     */
    public function getMontantRechargePOSAttribute()
    {
        return $this->stats['MontantRechargePOS'] ?? null;
    }

    /**
     * Get the value of ProducteursTransactes from stats.
     *
     * @return mixed
     */
    public function getProducteursTransactesAttribute()
    {
        return $this->stats['ProducteursTransactes'] ?? null;
    }

    /**
     * Get the value of CooperativesTransactes from stats.
     *
     * @return mixed
     */
    public function getCooperativesTransactesAttribute()
    {
        return $this->stats['CooperativesTransactes'] ?? null;
    }

    /**
     * Get the value of MontantEspeces from stats.
     *
     * @return mixed
     */
    public function getMontantEspecesAttribute()
    {
        return $this->stats['MontantEspeces'] ?? null;
    }

    /**
     * Get the keys of the stats attribute.
     *
     * @return array
     */
    public function getStatsKeys()
    {
        return array_keys($this->stats);
    }
}
