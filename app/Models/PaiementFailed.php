<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

class PaiementFailed extends Model
{
	protected $table = 'paiement_failed';

    /** Motif affiché tant que Push n'a pas dit si le dépôt est passé. */
    const MOTIF_VERIFICATION = "Verification du paiement en cours chez Panelys : le resultat du transfert n'est pas encore connu. Ne relancez pas ce paiement, il sera mis a jour automatiquement.";

    /** Motif posé après 48 h sans réponse : un humain doit trancher chez Panelys. */
    const MOTIF_VERIFICATION_MANUELLE = "Paiement sans confirmation apres 48 h de verifications : controle manuel requis aupres de Panelys avant toute relance.";

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'pending_verification' => 'boolean',
        'verification_attempts' => 'integer',
        'verification_checked_at' => 'datetime',
        'verification_alerted_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function agribusiness()
    {
        return $this->hasOneThrough(
            Agribusiness::class,
            User::class,
            'id',              // Foreign key on users table
            'id',              // Foreign key on agribusinesses table
            'user_id',         // Local key on paiement_failed table
            'agribusiness_id'  // Local key on users table
        );
    }

    public function delegation()
    {
        return $this->hasOneThrough(
            Delegation::class,
            User::class,
            'id',            // Foreign key on users table
            'id',            // Foreign key on delegations table
            'user_id',       // Local key on paiement_failed table
            'delegation_id'  // Local key on users table
        );
    }

	public function scopeIsUnPaid(Builder $builder)
    {
    	return $builder->where('status', '=', 'IMPAYE');
    }

    /**
     * Les lignes dont le sort est encore INCONNU de Push : ni payées, ni
     * relançables. Voir push:reconcile-unknown-payments.
     */
    public function scopePendingVerification(Builder $builder)
    {
        return $builder->where('pending_verification', '=', true);
    }

    /**
     * Les lignes qu'un délégué PEUT relancer : refusées par Push (solde, compte…),
     * jamais celles dont le sort est encore inconnu. C'est la seule vue que reçoit
     * le mobile : un paiement en vérification n'y apparaît pas.
     */
    public function scopeRelancable(Builder $builder)
    {
        return $builder->where('pending_verification', '=', false);
    }

    public function isPendingVerification(): bool
    {
        return (bool) $this->pending_verification;
    }

    /** Les trois états lisibles d'une ligne : ce que le back-office affiche et filtre. */
    const ETAT_ECHEC = 'ECHEC';
    const ETAT_VERIFICATION = 'VERIFICATION';
    const ETAT_PAYE = 'PAYE';

    const LIBELLES_ETAT = [
        self::ETAT_ECHEC => 'Echec du paiement - a relancer',
        self::ETAT_VERIFICATION => 'En verification chez Push - ne pas relancer',
        self::ETAT_PAYE => 'Paye',
    ];

    /**
     * ECHEC : Push a REFUSÉ (solde, compte…), le délégué peut relancer.
     * VERIFICATION : Push n'a PAS RÉPONDU, le producteur a peut-être été payé,
     * la relance est bloquée jusqu'à la réconciliation. Ce n'est pas un échec.
     */
    public function etat(): string
    {
        if ($this->status === 'PAYE') {
            return self::ETAT_PAYE;
        }

        return $this->isPendingVerification() ? self::ETAT_VERIFICATION : self::ETAT_ECHEC;
    }

    public function libelleEtat(): string
    {
        return self::LIBELLES_ETAT[$this->etat()];
    }

    /** Ne persiste pas : l'appelant sauvegarde. */
    public function marquerEnVerification(?string $motif = null): void
    {
        $this->pending_verification = true;
        $this->reason = $motif ?: self::MOTIF_VERIFICATION;
    }

    /** Push a tranché (ou n'a jamais rien reçu) : la relance redevient possible. Ne persiste pas. */
    public function leverVerification(?string $motif = null): void
    {
        $this->pending_verification = false;
        $this->verification_alerted_at = null;

        if ($motif !== null && $motif !== '') {
            $this->reason = $motif;
        }
    }

	public function scopeFromAgribusinessAndBuyer(Builder $builder)
    {
   		if (auth()->user()->isBuyerAdmin() || auth()->user()->isAgribusinessAdmin()) {
            if (auth()->user()->isBuyerAdmin()) {
                return $builder->whereHas('user', function ($q) {
                    $q->where('buyer_id', '=', auth()->user()->buyer_id);
                });
            }

            if (auth()->user()->isAgribusinessAdmin()) {
                return $builder->whereHas('user', function ($q) {
                    $q->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
                });
            }
        }

   		return $builder;
    }

    public function farmer()
    {
        return $this->belongsTo(Farmer::class,'receiver','phone');
    }

    public function purchase()
    {
        return $this->belongsTo(Purchase::class, 'reference', 'reference');
    }

}
