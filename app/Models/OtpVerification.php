<?php

namespace App\Models;

use Carbon\Carbon;

/**
 * ============================================================================
 *  UNE DEMANDE DE CODE POUR CONFIRMER UN NUMÉRO MOBILE MONEY
 * ============================================================================
 *
 * Une ligne = un code envoyé par SMS à un numéro Mobile Money, et la trace de ce
 * qu'il est devenu : vérifié ou non, utilisé par quel achat, par quel délégué.
 *
 * Le modèle de base (App\Models\Model) fournit déjà l'UUID automatique et
 * $guarded = [] : rien à redéclarer ici.
 *
 * Ce modèle ne DÉCIDE rien : il ne fait que répondre à des questions sur son
 * propre état. Toute la logique (génération, envoi, consommation) vit dans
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
        'attempts' => 'integer',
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

    /**
     * Cet OTP a-t-il déjà servi à payer un achat ?
     *
     * C'est la référence d'achat qui fait foi : dès qu'elle est renseignée, le
     * code a rempli son office et ne peut plus resservir. C'est ce qui empêche
     * qu'une seule confirmation autorise deux paiements — le défaut n°2 de
     * phone_codes, dont le code n'est jamais consommé.
     */
    public function isConsumed(): bool
    {
        return $this->purchase_reference !== null;
    }

    /**
     * Cet OTP autorise-t-il un paiement, ici et maintenant ?
     *
     * Les trois conditions se lisent d'un coup, et c'est voulu : c'est la règle
     * de sécurité du dispositif, elle doit tenir en une phrase. Le producteur a
     * confirmé (verified_at), personne ne s'en est déjà servi (isConsumed), et la
     * confirmation n'est pas vieille (isExpired).
     *
     * L'expiration s'applique donc AUSSI après vérification : un code confirmé il
     * y a trois semaines n'autorise rien aujourd'hui. Entre la confirmation et le
     * paiement, il ne s'écoule normalement que quelques secondes.
     */
    public function authorizesPayment(): bool
    {
        return $this->isVerified() && ! $this->isConsumed() && ! $this->isExpired();
    }

    /** Essais restants avant que le code ne soit définitivement mort. */
    public function attemptsLeft(int $maxAttempts): int
    {
        return max(0, $maxAttempts - $this->attempts);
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
