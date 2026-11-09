<?php

namespace App\Services\Auth;

use App\Models\PhoneCode;
use Carbon\Carbon;
use Illuminate\Cache\RateLimiter;

/**
 * ============================================================================
 *  VÉRIFICATION DU CODE SMS DE RÉINITIALISATION
 * ============================================================================
 *
 * Répond à UNE question : « ce code est-il le bon pour ce numéro ? »
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI CETTE CLASSE EXISTE : LA FORCE BRUTE
 * ----------------------------------------------------------------------------
 *
 * Le code a 5 chiffres, soit 90 000 valeurs. La seule limite était celle de
 * l'API (60 appels par minute), soit 86 400 essais en 24 h : presque tous les
 * codes possibles. Un attaquant pouvait donc trouver le code d'un agent, puis
 * changer son mot de passe.
 *
 * La parade : au bout de MAX_FAILURES codes faux, le code est DÉTRUIT. Il faut en
 * redemander un, et ces demandes sont elles-mêmes plafonnées (PhoneCodeController).
 *
 * ⚠️ Les DEUX portes d'entrée (phone-code/verify et password/reset) acceptent un
 * code : elles passent toutes les deux par ici et partagent le même compteur.
 * Protéger une seule porte ne protégerait rien.
 */
class PasswordResetCodeVerifier
{
    /** Nombre de codes faux tolérés avant de détruire le code. */
    public const MAX_FAILURES = 5;

    /** Durée de vie du code, en heures : c'est ce que promet le SMS. */
    private const VALIDITY_HOURS = 24;

    /** @var RateLimiter */
    private $limiter;

    public function __construct(RateLimiter $limiter)
    {
        $this->limiter = $limiter;
    }

    /**
     * Renvoie le code s'il est bon et encore valable, sinon null.
     *
     * La raison exacte du refus n'est pas donnée : un attaquant n'a pas à savoir
     * si le code était faux ou seulement périmé.
     */
    public function check($phone, $code): ?PhoneCode
    {
        // Une requête forgée peut envoyer un tableau (code[]=…). On refuse sans
        // planter et sans compter d'échec : ce n'est pas un essai de code.
        if (! is_scalar($phone) || ! is_scalar($code)) {
            return null;
        }

        $phoneCode = PhoneCode::query()->where('phone', '=', $phone)->first();

        if ($phoneCode === null) {
            return null;
        }

        // hash_equals compare en temps constant : la durée de la réponse ne
        // révèle pas combien de chiffres sont justes.
        if (! hash_equals((string) $phoneCode->code, (string) $code)) {
            $this->recordFailure($phoneCode);

            return null;
        }

        // On vérifie l'expiration avec addHours plutôt qu'avec diffInHours, qui
        // tronque : 24 h 59 y vaut « 24 » et passerait le contrôle.
        if (Carbon::parse($phoneCode->created_at)->addHours(self::VALIDITY_HOURS)->isPast()) {
            return null;
        }

        $this->resetFailures($phone);

        return $phoneCode;
    }

    /** À appeler quand un nouveau code est émis : il a droit à tous ses essais. */
    public function resetFailures($phone): void
    {
        $this->limiter->clear($this->key($phone));
    }

    private function recordFailure(PhoneCode $phoneCode): void
    {
        $failures = $this->limiter->hit($this->key($phoneCode->phone), self::VALIDITY_HOURS * 3600);

        if ($failures >= self::MAX_FAILURES) {
            $phoneCode->delete();
            $this->resetFailures($phoneCode->phone);
        }
    }

    private function key($phone): string
    {
        return 'password-reset-code-failures:' . $phone;
    }
}
