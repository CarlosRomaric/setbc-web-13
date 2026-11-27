<?php

namespace App\Services\Signup;

/**
 * Ce que Panelys a répondu à une demande de coopérative.
 *
 * « Acceptée » veut dire : Panelys a répondu en 2xx, avec du JSON, sans
 * `status: false` et sans champ `error` rempli. Tout le reste (refus,
 * erreur HTTP, réponse illisible, Panelys injoignable) est un échec, et le
 * message dit lequel.
 */
final class ReponsePush
{
    /** Longueur maximale du corps gardé (logs, message Nova). */
    private const CORPS_MAX = 2000;

    /** @var bool */
    public $acceptee;

    /** @var int|null Code HTTP, null si Panelys n'a pas répondu. */
    public $statutHttp;

    /** @var string Corps brut de la réponse (tronqué). */
    public $corps;

    /** @var string Résumé lisible, en français. */
    public $message;

    private function __construct(bool $acceptee, ?int $statutHttp, string $corps, string $message)
    {
        $this->acceptee = $acceptee;
        $this->statutHttp = $statutHttp;
        $this->corps = $corps;
        $this->message = $message;
    }

    public static function depuisReponse(int $statutHttp, string $corps): self
    {
        $corps = mb_substr($corps, 0, self::CORPS_MAX);
        $json = json_decode($corps, true);

        if ($statutHttp < 200 || $statutHttp >= 300) {
            return new self(false, $statutHttp, $corps, "Panelys a répondu HTTP {$statutHttp}");
        }

        if (! is_array($json)) {
            return new self(false, $statutHttp, $corps, 'Panelys a répondu, mais pas en JSON');
        }

        $explication = self::explication($json);

        if (($json['status'] ?? null) === false || ! empty($json['error'])) {
            return new self(false, $statutHttp, $corps, 'Panelys a refusé la demande'.($explication !== '' ? " : {$explication}" : ''));
        }

        return new self(true, $statutHttp, $corps, 'Panelys a accepté la demande'.($explication !== '' ? " : {$explication}" : ''));
    }

    public static function injoignable(string $erreur): self
    {
        return new self(false, null, '', "Panelys injoignable : {$erreur}");
    }

    /** Le texte que Panelys met dans sa réponse (code et message), s'il y en a un. */
    private static function explication(array $json): string
    {
        $morceaux = [];

        if (isset($json['code']) && is_scalar($json['code']) && (string) $json['code'] !== '') {
            $morceaux[] = 'code '.$json['code'];
        }

        foreach (['error', 'response', 'message'] as $cle) {
            if (isset($json[$cle]) && is_scalar($json[$cle]) && (string) $json[$cle] !== '') {
                $morceaux[] = (string) $json[$cle];
                break;
            }
        }

        return implode(', ', $morceaux);
    }
}
