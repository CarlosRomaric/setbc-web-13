<?php

namespace App\Services\Push;

use App\Services\PanelysPushClient;
use Illuminate\Support\Str;

/**
 * ============================================================================
 *  « LE DÉPÔT EST-IL PASSÉ ? » — LA SEULE QUESTION QUI DÉCIDE SI L'ACHAT EST PAYÉ
 * ============================================================================
 *
 * Le dépôt par matricule est SYNCHRONE côté Push : la réponse HTTP porte déjà le
 * résultat final (code « 00 » = crédité). Ce qui rendait le sort incertain, ce
 * n'était pas Push, c'était NOTRE lecture : un délai dépassé (5 s depuis la panne
 * du 04/12/2026), un 5xx, ou un « 10001 référence déjà utilisée » à la relance
 * étaient tous rangés dans « échec ». Or dans ces trois cas, l'argent est très
 * souvent parti.
 *
 * Ici, tout ce qui n'est ni « 00 » ni un refus explicite déclenche une RELECTURE
 * chez Push : GET /api/setbc-transactions/check-status/{notre référence}. Push
 * retrouve la transaction par notre référence partenaire, la resynchronise avec
 * son core et renvoie son libellé d'état. Seul SUCCESS ou FAILED tranche ; le
 * reste est INCONNU et sera relu plus tard par la réconciliation.
 */
class DepositOutcomeResolver
{
    /** Codes renvoyés par partner-api-gateway / integration-services. */
    const CODE_SUCCESS = '00';
    const CODE_DUPLICATE_REFERENCE = '10001';
    const CODE_TRANSACTION_IN_PROGRESS = '90074';
    const CODE_ENTITY_NOT_FOUND = '91150';

    const MESSAGE_VERIFICATION_EN_COURS = 'Resultat du paiement inconnu : verification en cours chez Panelys.';

    /** @var PanelysPushClient */
    private $client;

    public function __construct(PanelysPushClient $client)
    {
        $this->client = $client;
    }

    /**
     * Le résultat rendu par Push::transferByMatricule() dit-il « sort inconnu » ?
     * Lisible sur n'importe quel tableau, y compris ceux des faux de test ou de
     * PushPaymentSwitch::failureResult(), qui n'ont pas la clé.
     */
    public static function estInconnu($resultat): bool
    {
        return is_array($resultat) && (($resultat['outcome'] ?? null) === DepositOutcome::UNKNOWN);
    }

    /**
     * Tranche à partir de la réponse normalisée (PanelysPushClient) au dépôt.
     *
     * @param array $reponse Enveloppe PanelysPushClient::normalize()/networkFailure()
     * @param string $partnerReference Notre référence, celle envoyée dans partnerReference
     */
    public function resoudre(array $reponse, string $partnerReference): DepositOutcome
    {
        $networkError = (bool) ($reponse['network_error'] ?? false);
        $code = isset($reponse['code']) ? (string) $reponse['code'] : null;
        $httpStatus = (int) ($reponse['http_status'] ?? 0);
        $transactionId = $reponse['transaction_id'] ?? null;
        $message = $reponse['message'] ?? null;

        if (! $networkError && $code === self::CODE_SUCCESS) {
            return DepositOutcome::paid($transactionId ?: $partnerReference, $code, $message);
        }

        // Tout ce qui laisse planer un doute : pas de réponse, réponse sans code
        // (5xx de la gateway après une exception — le dépôt a pu passer avant),
        // référence déjà utilisée (un envoi précédent a été traité), ou
        // transaction « en cours » chez le core.
        $aVerifier = $networkError
            || $code === null
            || $httpStatus >= 500
            || in_array($code, [self::CODE_DUPLICATE_REFERENCE, self::CODE_TRANSACTION_IN_PROGRESS], true);

        if ($aVerifier) {
            $verification = $this->verifier($partnerReference);

            if ($verification->estIndetermine() && ($verification->message === null || $verification->message === '')) {
                $verification->message = $message ?: self::MESSAGE_VERIFICATION_EN_COURS;
            }

            return $verification;
        }

        // Refus explicite et motivé par Push : rien n'a bougé.
        return DepositOutcome::failed($code, $message, $transactionId);
    }

    /**
     * Relit l'état du dépôt chez Push par notre référence partenaire.
     */
    public function verifier(string $partnerReference): DepositOutcome
    {
        $reponse = $this->client->checkSetbcDepositStatus($partnerReference);

        if (! empty($reponse['network_error'])) {
            return DepositOutcome::unknown(null, $reponse['message'] ?? self::MESSAGE_VERIFICATION_EN_COURS, true);
        }

        $code = isset($reponse['code']) ? (string) $reponse['code'] : null;
        $message = $reponse['message'] ?? null;

        if (! ($reponse['success'] ?? false)) {
            // 91150 sans mention du core : la gateway n'a AUCUNE ligne pour cette
            // référence. Avec la mention « on main core services », la ligne existe
            // chez la gateway mais le core n'a pas répondu : on ne sait rien.
            if ($code === self::CODE_ENTITY_NOT_FOUND && ! Str::contains(strtolower((string) $message), 'main core services')) {
                return DepositOutcome::notFound($message);
            }

            return DepositOutcome::unknown($code, $message, true);
        }

        $libelle = strtoupper((string) ($reponse['transaction_status'] ?? ''));
        $transactionId = $reponse['transaction_id'] ?? null;

        if (Str::contains($libelle, 'SUCCESS')) {
            return DepositOutcome::paid($transactionId ?: $partnerReference, self::CODE_SUCCESS, $message, true);
        }

        if (Str::contains($libelle, 'FAILED')) {
            return DepositOutcome::failed($libelle, $message, $transactionId, true);
        }

        // TRANSACTION INIT / PENDING, ou libellé inattendu : on repassera.
        return DepositOutcome::unknown($libelle !== '' ? $libelle : $code, $message, true);
    }
}
