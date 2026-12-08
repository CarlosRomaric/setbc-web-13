<?php

namespace App\Services\Push;

/**
 * ============================================================================
 *  LE SORT D'UN DÉPÔT PUSH, TEL QU'ON PEUT L'AFFIRMER
 * ============================================================================
 *
 * Quatre réponses, pas deux :
 *
 *   PAID       Push a crédité le producteur ; la référence Push est connue.
 *   FAILED     Push a refusé : aucun franc n'a bougé, le paiement est relançable.
 *   UNKNOWN    Push n'a pas répondu, ou a répondu sans trancher (transaction
 *              encore en cours chez le core). Il ne faut NI marquer payé NI
 *              relancer : une relance pourrait payer le producteur deux fois.
 *   NOT_FOUND  Push n'a aucune trace de notre référence. Soit la requête n'est
 *              jamais arrivée, soit le dépôt a échoué et Push a renommé la
 *              référence pour nous laisser rejouer : rien n'a été versé. Mais
 *              juste après un délai dépassé, la ligne peut ne pas être encore
 *              écrite — on ne tranche qu'après un délai de grâce (voir la
 *              commande push:reconcile-unknown-payments).
 *
 * ⚠️ Un « null », un délai dépassé ou un code inattendu ne sont JAMAIS traduits
 * en FAILED. C'est exactement la confusion qui faisait marquer IMPAYE des
 * producteurs déjà crédités, puis relancer leur paiement.
 */
final class DepositOutcome
{
    const PAID = 'PAID';
    const FAILED = 'FAILED';
    const UNKNOWN = 'UNKNOWN';
    const NOT_FOUND = 'NOT_FOUND';

    /** @var string */
    public $etat;

    /** @var string|null Référence Push de la transaction, quand elle est connue. */
    public $transactionId;

    /** @var string|null */
    public $code;

    /** @var string|null */
    public $message;

    /** @var bool true quand le sort vient d'une RELECTURE chez Push, et non de la réponse au dépôt. */
    public $verifie;

    private function __construct(string $etat, ?string $transactionId, ?string $code, ?string $message, bool $verifie)
    {
        $this->etat = $etat;
        $this->transactionId = $transactionId;
        $this->code = $code;
        $this->message = $message;
        $this->verifie = $verifie;
    }

    public static function paid(?string $transactionId, ?string $code, ?string $message, bool $verifie = false): self
    {
        return new self(self::PAID, $transactionId, $code, $message, $verifie);
    }

    public static function failed(?string $code, ?string $message, ?string $transactionId = null, bool $verifie = false): self
    {
        return new self(self::FAILED, $transactionId, $code, $message, $verifie);
    }

    public static function unknown(?string $code, ?string $message, bool $verifie = false): self
    {
        return new self(self::UNKNOWN, null, $code, $message, $verifie);
    }

    public static function notFound(?string $message): self
    {
        return new self(self::NOT_FOUND, null, null, $message, true);
    }

    public function isPaid(): bool
    {
        return $this->etat === self::PAID;
    }

    public function isFailed(): bool
    {
        return $this->etat === self::FAILED;
    }

    public function isUnknown(): bool
    {
        return $this->etat === self::UNKNOWN;
    }

    public function isNotFound(): bool
    {
        return $this->etat === self::NOT_FOUND;
    }

    /** Inconnu au sens large : rien ne permet encore de trancher. */
    public function estIndetermine(): bool
    {
        return $this->isUnknown() || $this->isNotFound();
    }
}
