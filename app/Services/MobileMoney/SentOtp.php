<?php

namespace App\Services\MobileMoney;

use App\Models\OtpVerification;

/**
 * ============================================================================
 *  CE QU'UN ENVOI D'OTP LAISSE DERRIÈRE LUI
 * ============================================================================
 *
 * OtpService::send() renvoyait la ligne enregistrée en base (OtpVerification).
 * Elle ne contient PAS le code : seulement son empreinte bcrypt, dont on ne peut
 * rien déduire. C'est voulu — une fuite de la base ne donne aucun code utilisable.
 *
 * Mais les testeurs de la Qualité, eux, ont besoin de LIRE le code sans attendre
 * un SMS. D'où cet objet : il transporte la ligne enregistrée ET le code en
 * clair, le temps d'une requête.
 *
 * ⚠️ POURQUOI UN OBJET À PART, ET PAS UN ATTRIBUT POSÉ SUR LE MODÈLE.
 *
 * La tentation était d'écrire « $otp->plain_code = $code » sur l'OtpVerification.
 * Ça marche — et c'est exactement le genre de raccourci qui fuit : un modèle
 * Eloquent se sérialise tout seul (toArray, toJson, une réponse qui le renvoie
 * directement, un log qui le dump). Le code en clair partirait alors dans des
 * endroits que personne n'a décidés, y compris en production.
 *
 * Ici, le code en clair vit dans une propriété d'un objet ordinaire, que rien ne
 * sérialise automatiquement. Pour qu'il sorte, il faut l'écrire explicitement —
 * et il n'y a qu'UN endroit qui le fasse, sous condition (voir le contrôleur).
 *
 * ⚠️ Cet objet ne doit être ni journalisé, ni mis en cache, ni mis en file
 * d'attente. Il ne vit que le temps de la requête qui l'a produit.
 */
class SentOtp
{
    /** La ligne enregistrée en base : empreinte, expiration, essais. */
    public $verification;

    /**
     * Le code à 5 chiffres, en clair.
     *
     * La SEULE copie en clair qui existe côté serveur, et elle disparaît à la
     * fin de la requête. La base n'a que l'empreinte.
     */
    public $plainCode;

    public function __construct(OtpVerification $verification, string $plainCode)
    {
        $this->verification = $verification;
        $this->plainCode = $plainCode;
    }
}
