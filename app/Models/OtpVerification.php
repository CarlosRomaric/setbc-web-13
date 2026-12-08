<?php

namespace App\Models;

use Carbon\Carbon;

/**
 * ============================================================================
 *  UNE DEMANDE DE CODE POUR CONFIRMER UN NUMÉRO MOBILE MONEY
 * ============================================================================
 *
 * Une ligne = un code envoyé par SMS au producteur pour confirmer un numéro
 * Mobile Money, et la trace de ce qu'il est devenu : vérifié ou non, par quel
 * délégué.
 *
 * Le modèle de base (App\Models\Model) fournit déjà l'UUID automatique et
 * $guarded = [] : rien à redéclarer ici.
 *
 * Ce modèle ne DÉCIDE rien : il ne fait que répondre à des questions sur son
 * propre état. Toute la logique (génération, envoi) vit dans
 * App\Services\MobileMoney\OtpService. Un modèle qui envoie des SMS serait
 * impossible à tester sans base ni réseau.
 */
class OtpVerification extends Model
{
    /**
     * ⚠️ Attention : ces casts ne s'appliquent PAS à created_at / updated_at.
     *
     * Le modèle de base (App\Models\Model) définit getCreatedAtAttribute() et
     * getUpdatedAtAttribute(), qui reformatent ces deux dates en CHAÎNE. Un
     * accesseur l'emporte toujours sur un cast : dans tout ce projet,
     * « $model->created_at » est donc du texte, et « ->copy() » ou
     * « ->diffInMinutes() » y lèvent une erreur. Il faut passer par
     * Carbon::parse().
     *
     * Nos colonnes à nous — expires_at et verified_at — n'ont pas d'accesseur :
     * les casts ci-dessous fonctionnent, et ce sont de vrais objets Carbon. C'est
     * pour cela que isExpired() peut écrire « $this->expires_at->isPast() ».
     */
    protected $casts = [
        'expires_at' => 'datetime',
        'verified_at' => 'datetime',
        'farmer_code_verified_at' => 'datetime',
        'mobile_money_code_sent_at' => 'datetime',
        'mobile_money_code_verified_at' => 'datetime',
        'attempts' => 'integer',
        'mobile_money_attempts' => 'integer',
    ];

    public function farmer()
    {
        return $this->belongsTo(Farmer::class);
    }

    /** Le délégué qui a lancé la demande. */
    public function author()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // ------------------------------------------------------------------------
    // L'ÉTAT DE CE CODE — des questions, pas des décisions
    // ------------------------------------------------------------------------

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    /** Essais restants avant que le code ne soit définitivement mort. */
    public function attemptsLeft(int $maxAttempts): int
    {
        return max(0, $maxAttempts - $this->attempts);
    }

    /** Même chose pour le code envoyé au numéro Mobile Money. */
    public function mobileMoneyAttemptsLeft(int $maxAttempts): int
    {
        return max(0, $maxAttempts - $this->mobile_money_attempts);
    }

    // ------------------------------------------------------------------------
    // RECHERCHES
    // ------------------------------------------------------------------------

    /**
     * Le dernier code demandé pour ce couple (producteur, numéro).
     *
     * On trie par date de création décroissante : une nouvelle demande rend la
     * précédente caduque, donc seule la plus récente compte.
     */
    public function scopeForFarmerAndPhone($query, string $farmerId, string $phone)
    {
        return $query->where('farmer_id', '=', $farmerId)
            ->where('mobile_money_phone', '=', $phone)
            ->orderByDesc('created_at');
    }

    /**
     * Les codes encore vivants (non expirés).
     *
     * La date limite est calculée en PHP avec Carbon, puis passée en paramètre —
     * jamais « NOW() » ni « GETDATE() » dans la requête. Ces fonctions n'ont pas
     * le même nom sur MySQL et sur SQL Server : les écrire ici casserait sur l'un
     * des deux moteurs.
     */
    public function scopeStillValid($query)
    {
        return $query->where('expires_at', '>', Carbon::now());
    }
}
