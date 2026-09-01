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

    /**
     * Aucun agrément daté d'avant ce plancher n'est repris.
     *
     * Il joue deux rôles :
     *
     *   1. il écarte les dates sentinelles de SYDORE — deux lignes de la
     *      campagne 2025 sont datées du 1er janvier 1900 et passeraient
     *      autrement pour des agréments ;
     *   2. il fixe le point de départ de la reprise : le 31 août 2026, jour où
     *      le Conseil a délivré les tout premiers agréments de la campagne
     *      2026-2027 (les 13 premiers entre 13h11 et 13h17).
     *
     * ⚠️ Conséquence à connaître : tout agrément antérieur est invisible pour la
     * détection, y compris les 2 799 de la campagne 2025. Rejouer une campagne
     * passée avec ce plancher ne produirait aucun candidat.
     */
    public const PLANCHER_DATE_AGREMENT = '2026-08-31';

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

    /**
     * ------------------------------------------------------------------------
     *  LE SEUL CRITÈRE D'AGRÉMENT ACCORDÉ
     * ------------------------------------------------------------------------
     *
     * ⚠️ Ce n'est PAS `validation_agrement`, malgré son nom.
     *
     * Cette colonne vaut 1 DÈS LE DÉPÔT de la demande : relevé en production le
     * 31/08/2026, une demande déposée à 11h22 portait déjà `validation_agrement
     * = 1`, avec `control_agrem = 0` et `date_agrement` vide. Sur la campagne
     * 2026, elle valait 1 pour 1 933 lignes sur 1 933 — dont 13 seulement
     * étaient réellement agréées.
     *
     * `control_agrem` ne convient pas davantage : à la clôture d'une campagne,
     * le Conseil remet `validation_agrement` ET `control_agrem` à -1 (campagne
     * 2024 : 4 235 lignes en -1/-1, dont 4 228 gardent pourtant leur date). Les
     * deux drapeaux sont donc effacés, alors que la date, elle, survit.
     *
     * Le déroulé réel chez le Conseil est :
     *
     *     DATE_demande                                    dépôt
     *         └─▶ date_controle + ag_control + control_agrem = 1   instruction
     *                 └─▶ date_agrement + ag_approbat              AGRÉMENT
     *
     * `ag_approbat` le confirme : sans agrément il recopie le `CODE_OP` de la
     * coopérative, avec agrément il porte l'identifiant de l'agent instructeur.
     *
     * @param \DateTimeInterface|string|null $dateAgrement
     */
    public static function estUnAgrementAccorde($dateAgrement): bool
    {
        if ($dateAgrement === null || $dateAgrement === '') {
            return false;
        }

        if ($dateAgrement instanceof \DateTimeInterface) {
            $horodatage = $dateAgrement->getTimestamp();
        } else {
            $horodatage = strtotime((string) $dateAgrement);

            // Une date illisible n'est pas un agrément. Mieux vaut ne rien
            // reprendre que reprendre sur une valeur qu'on n'a pas su lire.
            if ($horodatage === false) {
                return false;
            }
        }

        return $horodatage >= strtotime(self::PLANCHER_DATE_AGREMENT);
    }

    /** Le Conseil a-t-il accordé l'agrément, dans l'état qu'on a mémorisé ? */
    public function estAgree(): bool
    {
        return static::estUnAgrementAccorde($this->date_agrement);
    }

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
