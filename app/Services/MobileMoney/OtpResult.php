<?php

namespace App\Services\MobileMoney;

/**
 * ============================================================================
 *  LE VERDICT D'UNE VÉRIFICATION D'OTP
 * ============================================================================
 *
 * OtpService::verify() ne renvoie pas « vrai ou faux ». Il renvoie CECI : un
 * verdict qui dit pourquoi.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI PAS UN SIMPLE BOOLÉEN ?
 * ----------------------------------------------------------------------------
 *
 * Parce que « le code est refusé » ne suffit pas à l'application mobile. Elle doit
 * savoir quoi faire ensuite, et ce n'est pas la même chose selon la raison :
 *
 *   - code faux         -> « Il vous reste 2 essais. » L'utilisateur retape.
 *   - code expiré       -> « Demandez un nouveau code. » Retaper ne servirait à rien.
 *   - essais épuisés    -> « Demandez un nouveau code. » Retaper est même bloqué.
 *
 * Avec un booléen, le mobile afficherait « code incorrect » dans les trois cas, et
 * le producteur retaperait indéfiniment un code périmé sans comprendre. Le cahier
 * des charges le demande d'ailleurs explicitement : « si l'OTP est invalide ou
 * expiré, l'API retourne une erreur appropriée ».
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI DES CONSTANTES ET PAS UNE ÉNUMÉRATION ?
 * ----------------------------------------------------------------------------
 *
 * Une énumération PHP serait plus élégante, mais elles n'existent qu'à partir de
 * PHP 8.1. Le composer.json du projet déclare « ^7.3|^8.0 ». On reste donc sur
 * des constantes de classe, qui fonctionnent partout.
 *
 * Ces valeurs sont envoyées telles quelles au mobile dans le champ « error_code »,
 * et il s'appuie dessus pour brancher. Ce sont des noms de code, pas des phrases :
 * on peut réécrire un message pour un humain sans rien casser, mais changer une de
 * ces constantes casse l'application mobile.
 */
class OtpResult
{
    /** Le producteur a dicté le bon code : le paiement peut suivre. */
    public const VALID = 'VALID';

    /** Mauvais code. Il reste peut-être des essais : voir attemptsLeft. */
    public const INVALID = 'OTP_INVALID';

    /** Le code existe mais il est périmé. Inutile de retaper : en redemander un. */
    public const EXPIRED = 'OTP_EXPIRED';

    /** Trop d'essais ratés : le code est mort, même si on tape le bon ensuite. */
    public const MAX_ATTEMPTS = 'OTP_MAX_ATTEMPTS';

    /** Aucune demande en cours pour ce producteur et ce numéro. */
    public const NOT_FOUND = 'OTP_NOT_FOUND';

    /** Code du producteur bon, mais code reçu sur le numéro Mobile Money faux. */
    public const MOBILE_MONEY_INVALID = 'MOBILE_MONEY_OTP_INVALID';

    /** Le code du numéro Mobile Money est attendu et n'a pas été saisi. */
    public const MOBILE_MONEY_REQUIRED = 'MOBILE_MONEY_OTP_REQUIRED';

    /** Le code du numéro Mobile Money est attendu mais n'a jamais été envoyé. */
    public const MOBILE_MONEY_NOT_SENT = 'MOBILE_MONEY_OTP_NOT_SENT';

    private function __construct(
        public string $code,
        public int $attemptsLeft
    ) {
    }

    public static function valid(int $attemptsLeft = 0): self
    {
        return new self(self::VALID, $attemptsLeft);
    }

    public static function invalid(int $attemptsLeft): self
    {
        return new self(self::INVALID, $attemptsLeft);
    }

    public static function mobileMoneyInvalid(int $attemptsLeft): self
    {
        return new self(self::MOBILE_MONEY_INVALID, $attemptsLeft);
    }

    public static function mobileMoneyRequired(int $attemptsLeft): self
    {
        return new self(self::MOBILE_MONEY_REQUIRED, $attemptsLeft);
    }

    public static function mobileMoneyNotSent(int $attemptsLeft): self
    {
        return new self(self::MOBILE_MONEY_NOT_SENT, $attemptsLeft);
    }

    public static function expired(): self
    {
        return new self(self::EXPIRED, 0);
    }

    public static function maxAttempts(): self
    {
        return new self(self::MAX_ATTEMPTS, 0);
    }

    public static function notFound(): self
    {
        return new self(self::NOT_FOUND, 0);
    }

    public function isValid(): bool
    {
        return $this->code === self::VALID;
    }
}
