<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Opération « dépôt producteur + transfert mobile money » Panelys.
 *
 * Machine à états locale :
 * DRAFT → SENT → { COMPLETED_PENDING_SETTLEMENT | PARTIAL | DEPOSIT_FAILED } → PAID | PAYOUT_FAILED
 * (STALE si aucun règlement confirmé après la fenêtre de polling)
 *
 * Règle d'idempotence : partner_reference est générée et persistée AVANT tout appel
 * réseau et n'est jamais régénérée pour la même opération, y compris au retry.
 */
class FarmerPayout extends Model
{
    use HasFactory;

    const STATE_DRAFT = 'DRAFT';
    const STATE_SENT = 'SENT';
    const STATE_COMPLETED_PENDING_SETTLEMENT = 'COMPLETED_PENDING_SETTLEMENT';
    const STATE_PARTIAL = 'PARTIAL';
    const STATE_DEPOSIT_FAILED = 'DEPOSIT_FAILED';
    const STATE_PAID = 'PAID';
    const STATE_PAYOUT_FAILED = 'PAYOUT_FAILED';
    const STATE_STALE = 'STALE';

    const PANELYS_CODE_SUCCESS = '00';
    const PANELYS_CODE_PARTIAL_SUCCESS = '91151';
    const PANELYS_CODE_DUPLICATE_REFERENCE = '10001';
    const PANELYS_CODE_MISSING_FIELD = '91105';
    const PANELYS_CODE_UNKNOWN_MATRICULE = '91144';

    const GATEWAY_MOBILE_MONEY = 'MOBILE MONEY';
    const GATEWAY_WAVE = 'WAVE';

    /** Réponse de la relance Mobile Money tant que producer-payout.retry_enabled est faux. */
    const MESSAGE_RELANCE_INDISPONIBLE = "La relance du transfert Mobile Money n'est pas encore disponible : Panelys n'a pas livre l'API de relance. L'operation reste suivie automatiquement ; rapprochez-vous du support si elle reste en echec.";

    protected $fillable = [
        'partner_reference',
        'farmer_id',
        'matricule',
        'delegue_id',
        'sender_number',
        'pos_id',
        'deposit_amount',
        'payout_amount',
        'receiver_prefix',
        'receiver_reference',
        'gateway',
        'transaction_reason',
        'deposit_reference',
        'payout_reference',
        'state',
        'panelys_code',
        'panelys_message',
        'raw_response',
        'payout_retryable',
        'attempts',
        'sent_at',
        'last_checked_at',
        'settled_at',
    ];

    protected $casts = [
        'pos_id' => 'integer',
        'deposit_amount' => 'integer',
        'payout_amount' => 'integer',
        'raw_response' => 'array',
        'payout_retryable' => 'boolean',
        'attempts' => 'integer',
        'sent_at' => 'datetime',
        'last_checked_at' => 'datetime',
        'settled_at' => 'datetime',
    ];

    public function farmer()
    {
        return $this->belongsTo(Farmer::class);
    }

    public function delegue()
    {
        return $this->belongsTo(User::class, 'delegue_id');
    }

    public function scopePendingSettlement($query)
    {
        return $query->where('state', self::STATE_COMPLETED_PENDING_SETTLEMENT);
    }

    public function scopeForDelegue($query, $delegueId)
    {
        return $query->where('delegue_id', $delegueId);
    }

    public function isPendingSettlement(): bool
    {
        return $this->state === self::STATE_COMPLETED_PENDING_SETTLEMENT;
    }

    public function canRetryPayout(): bool
    {
        return in_array($this->state, [self::STATE_PARTIAL, self::STATE_PAYOUT_FAILED], true);
    }

    public function needsStatusRefresh(int $seconds = 30): bool
    {
        return $this->isPendingSettlement()
            && !empty($this->payout_reference)
            && (is_null($this->last_checked_at) || $this->last_checked_at->lte(now()->subSeconds($seconds)));
    }

    /**
     * ULID (26 caractères, Crockford base32) : trié par temps et unique,
     * généré localement car symfony/uid n'est pas disponible sous Laravel 8.
     */
    public static function generatePartnerReference(): string
    {
        $alphabet = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

        $time = (int) (microtime(true) * 1000);
        $timePart = '';
        for ($i = 0; $i < 10; $i++) {
            $timePart = $alphabet[$time % 32].$timePart;
            $time = intdiv($time, 32);
        }

        $randomPart = '';
        for ($i = 0; $i < 16; $i++) {
            $randomPart .= $alphabet[random_int(0, 31)];
        }

        return $timePart.$randomPart;
    }

    public static function normalizeSenderNumber(string $phone): string
    {
        $phone = preg_replace('/\D/', '', $phone);

        return strlen($phone) === 10 ? '225'.$phone : $phone;
    }

    /**
     * Corps de requête Panelys. Déterministe : le même enregistrement produit
     * toujours le même corps (exigé pour le re-POST après panne réseau et le retry).
     */
    public function toApiPayload(): array
    {
        return [
            'senderNumber' => $this->sender_number,
            'matricule' => $this->matricule,
            'posId' => (int) $this->pos_id,
            'partnerReference' => $this->partner_reference,
            'depositAmount' => (int) $this->deposit_amount,
            'payoutAmount' => (int) $this->payout_amount,
            'receiverPrefix' => $this->receiver_prefix,
            'receiverReference' => $this->receiver_reference,
            'gateway' => $this->gateway,
            // cardType volontairement ABSENT : la gateway Panelys applique alors
            // son défaut farmer-payout (CCC_PHYSICAL) — la même carte que celle
            // créditée par le volet dépôt. L'ancien 'VIRTUAL' forcé ici faisait
            // débiter le cash-out sur la carte virtuelle alors que le dépôt
            // arrivait sur la CCC (incohérence de soldes, masquée par le mock).
            'transactionReason' => $this->transaction_reason ?: 'Paiement producteur SETBC',
            'metadata' => json_encode([
                'farmerId' => $this->farmer_id,
                'matricule' => $this->matricule,
                'delegueId' => $this->delegue_id,
                'source' => 'SETBC',
            ]),
        ];
    }

    /**
     * Applique la réponse de depositWithMomoPayout ou de momo-payout/retry
     * (enveloppe normalisée de PanelysPushClient) à la machine à états.
     * Ne persiste pas : l'appelant doit sauvegarder.
     */
    public function applyOperationResult(array $result): void
    {
        if ($result['network_error']) {
            // Résultat inconnu : ne jamais régénérer la référence. Une opération
            // en cours de création reste SENT ; un retry conserve son état.
            if ($this->state === self::STATE_DRAFT) {
                $this->state = self::STATE_SENT;
            }
            $this->panelys_message = $result['message'];

            return;
        }

        $this->panelys_code = $result['code'];
        $this->panelys_message = $result['message'];
        $this->raw_response = $result['raw'];

        $deposit = is_array($result['deposit']) ? $result['deposit'] : [];
        $payout = is_array($result['payout']) ? $result['payout'] : [];

        if (!empty($deposit['transactionReference'])) {
            $this->deposit_reference = $deposit['transactionReference'];
        }

        if (!empty($payout['transactionReference'])) {
            $this->payout_reference = $payout['transactionReference'];
        }

        if (array_key_exists('retryable', $payout)) {
            $this->payout_retryable = (bool) $payout['retryable'];
        }

        if ($result['code'] === self::PANELYS_CODE_DUPLICATE_REFERENCE) {
            // La référence a déjà été traitée côté Panelys : on n'écrase pas
            // l'état local, une vérification manuelle tranchera.
            return;
        }

        $depositStatus = $deposit['status'] ?? null;
        $payoutStatus = $payout['status'] ?? null;

        if ($result['success'] && $payoutStatus === 'INITIATED') {
            // INITIATED = transfert LANCÉ, pas réglé : le règlement est asynchrone.
            $this->state = self::STATE_COMPLETED_PENDING_SETTLEMENT;

            return;
        }

        // ⚠️ UN « FAILED » EXPLICITE L'EMPORTE SUR TOUTE DÉDUCTION.
        //
        // Panelys renvoie une « transactionReference » MÊME quand le dépôt a
        // échoué : elle dit qu'une transaction a été ENREGISTRÉE, pas qu'elle a
        // ABOUTI. Sans ce test, la déduction « une référence existe donc le
        // dépôt est passé » quelques lignes plus bas transformait un refus en
        // PAYOUT_FAILED — un état que PurchaseController range parmi les
        // « dépôt OK », si bien que l'achat était marqué PAYE et que l'API
        // répondait 200. Le producteur n'avait rien reçu, et l'application
        // affirmait le contraire. Constaté en QA (code 900118, « Le transfert
        // producteur est momentanément indisponible »).
        if ($depositStatus === 'FAILED') {
            $this->state = self::STATE_DEPOSIT_FAILED;

            return;
        }

        // La déduction par la référence reste nécessaire AU RETRY : la réponse de
        // « momo-payout/retry » ne contient aucun volet dépôt, alors que l'argent
        // a bien été déposé lors de l'appel précédent. Sans elle, un retry ferait
        // régresser l'opération en DEPOSIT_FAILED.
        $depositSucceeded = $depositStatus === 'SUCCESS'
            || $result['code'] === self::PANELYS_CODE_PARTIAL_SUCCESS
            || !empty($this->deposit_reference)
            || $this->canRetryPayout();

        if ($depositSucceeded) {
            $this->state = $this->payout_retryable ? self::STATE_PARTIAL : self::STATE_PAYOUT_FAILED;

            return;
        }

        $this->state = self::STATE_DEPOSIT_FAILED;
    }

    /**
     * Applique la réponse de check-status (enveloppe normalisée).
     * Ne persiste pas : l'appelant doit sauvegarder.
     */
    public function applyCheckStatusResult(array $result): void
    {
        $this->last_checked_at = now();

        if ($result['network_error']) {
            return;
        }

        if (!is_null($result['message'])) {
            $this->panelys_message = $result['message'];
        }

        if (!is_null($result['retryable'])) {
            $this->payout_retryable = (bool) $result['retryable'];
        }

        if ($result['payout_status'] === 'SUCCESS') {
            $this->state = self::STATE_PAID;
            $this->settled_at = now();
        } elseif ($result['payout_status'] === 'FAILED') {
            $this->state = self::STATE_PAYOUT_FAILED;
        }
    }

    public function stateLabel(): string
    {
        $labels = [
            self::STATE_DRAFT => 'Brouillon',
            self::STATE_SENT => 'Envoyée — confirmation Panelys en attente',
            self::STATE_COMPLETED_PENDING_SETTLEMENT => 'Dépôt effectué — transfert Mobile Money en cours de règlement',
            self::STATE_PARTIAL => 'Dépôt effectué — transfert Mobile Money à relancer',
            self::STATE_DEPOSIT_FAILED => 'Échec du dépôt',
            self::STATE_PAID => 'Payé — transfert Mobile Money réglé',
            self::STATE_PAYOUT_FAILED => 'Transfert Mobile Money en échec',
            self::STATE_STALE => 'Sans confirmation — vérification manuelle requise',
        ];

        return $labels[$this->state] ?? $this->state;
    }
}
