<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model as EloquentModel;

/**
 * Ce qu'on a déjà vu d'un agrément du Conseil. Voir la migration
 * create_ccc_agrement_states_table pour le pourquoi de cette table.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI CE MODÈLE N'ÉTEND PAS App\Models\Model
 * ----------------------------------------------------------------------------
 *
 * ⚠️ Presque tous les modèles de SETBC étendent App\Models\Model. Pas celui-ci,
 * et ce n'est pas un oubli.
 *
 * La classe de base impose une clé primaire UUID qu'elle génère elle-même dans
 * son boot(), et redéfinit la sérialisation des dates selon le SGBD. Or notre
 * clé n'est pas un UUID : c'est `Agrement_id`, l'identifiant métier du Conseil
 * (« 2026-SC110345-2025 »). C'est justement parce que la clé vient de chez eux
 * qu'elle garantit qu'on ne traitera jamais deux fois le même agrément.
 *
 * Hériter de la classe maison écraserait cette clé par un UUID à la création,
 * et la table miroir perdrait très exactement la propriété pour laquelle elle
 * existe.
 */
class CccAgrementState extends EloquentModel
{
    /** Vue à l'amorçage : ne déclenchera jamais de demande. */
    public const ETAT_AMORCE = 'amorce';

    /** Pas approuvée, ou écartée par une règle d'éligibilité. */
    public const ETAT_IGNORE = 'ignore';

    /** Approuvée : une demande est à créer. C'est la file de travail. */
    public const ETAT_CANDIDAT = 'candidat';

    /** Demande créée. Ne se redéclenchera plus. */
    public const ETAT_CREEE = 'creee';

    /** Un humain a rejeté la demande au back-office : on n'y revient pas. */
    public const ETAT_REJETEE_BO = 'rejetee_bo';

    /** Trop d'échecs successifs : sorti de la file, un humain doit regarder. */
    public const ETAT_ECHEC = 'echec';

    /** L'agrément est accordé. Tri-état {-1, 0, 1} — surtout pas un booléen. */
    public const APPROUVE = 1;

    protected $table = 'ccc_agrement_states';

    protected $primaryKey = 'agrement_id';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    protected $casts = [
        'date_demande' => 'datetime',
        'date_agrement' => 'datetime',
        'approuve_vu_le' => 'datetime',
        'traite_le' => 'datetime',
        'derniere_tentative_le' => 'datetime',
        'premiere_vue_le' => 'datetime',
        'derniere_vue_le' => 'datetime',
        'push_ok' => 'boolean',
    ];

    /** Les lignes qui attendent qu'on leur fabrique une demande. */
    public function scopeEnAttente($query, int $campagne)
    {
        return $query->where('cam_code', $campagne)
            ->where('etat', self::ETAT_CANDIDAT);
    }

    /**
     * Cette ligne a-t-elle déjà connu son heure de gloire ?
     *
     * Une demande créée, rejetée par un humain, ou définitivement en échec ne
     * doit JAMAIS redonner lieu à une nouvelle demande, quoi que dise le Conseil
     * par la suite.
     */
    public function estDefinitive(): bool
    {
        return in_array($this->etat, [self::ETAT_CREEE, self::ETAT_REJETEE_BO, self::ETAT_ECHEC], true);
    }
}
