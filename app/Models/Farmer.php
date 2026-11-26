<?php

namespace App\Models;

use App\Actions\GetSelectedYear;

class Farmer extends Model
{
    use RetrievingByTypeTrait;

    public function agribusiness()
    {
        return $this->belongsTo(Agribusiness::class);
    }

    public function delegationRegional()
    {
        return $this->belongsTo(Delegation::class, 'delegation', 'delegation_name');
    }

    public function quotaFarmers()
    {
        return $this->hasMany(QuotaFarmer::class);
    }

    public function getQuotaFarmers($year_id = null)
    {
        $year = (new GetSelectedYear())->run();
        $data = QuotaFarmer::query()
            ->where('farmer_id', '=', $this->id)
            ->where('year_id', '=', $year->id)
            ->get();

        return isset($data[0]) ? $data[0]->quota + 0 : 0;
    }


    public function departementRelation()
    {
        return $this->belongsTo(Departement::class, 'departement', 'name');
    }

    public function buyer()
    {
        return $this->belongsTo(Buyer::class);
    }

    public function plot()
    {
        return $this->hasMany(Plot::class);
    }

    public function purchase()
    {
        return $this->hasMany(Purchase::class);
    }

    public function farmer_amount()
    {
        $amount = 0;

        foreach ($this->purchase()->get() as $purchase):

            foreach ($purchase->purchaseItems()->get() as $purchaseItem):

                $amount += $purchaseItem->amount;

            endforeach;

        endforeach;

        return $amount;
    }

    public function farmer_amount_current_year()
    {
        $amount = 0;
        $year = new Year;
        foreach ($year->enCours()->first()->purchases()->get() as $purchase):

            foreach ($purchase->purchaseItems()->get() as $purchaseItem):

                $amount += $purchaseItem->amount;

            endforeach;

        endforeach;

        return $amount;
    }

    public function totalAmount()
    {
        return $this->purchase()->with('purchaseItems')->get()
            ->reduce(function ($total, $item) {
                return $total + ($item->purchaseItems->reduce(function ($t, $data) {
                    return $t + $data->amount;
                }, 0));
            }, 0);
    }

    public function totalPushAmount()
    {
        return $this->purchase()->with('purchaseItems')->get()
            ->reduce(function ($total, $item) {
                return $total + $item->amount_push;
            }, 0);
    }

    public function totalAmountQuery($id)
    {
        $farmer = Farmer::find($id);

        return $farmer->purchases->reduce(function ($total, $purchase) {
            return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                return $t + $item->amount;
            }, 0));
        }, 0);
    }

    public function totalCashQuery($id)
    {
        $farmer = Farmer::find($id);

        return $farmer->purchases->reduce(function ($total, $purchase) {
            return $total + $purchase->cash_amount;
        }, 0);
    }

    public function purchases()
    {
        return $this->hasMany(Purchase::class);
    }

    /**
     * ========================================================================
     *  PRÉ-ENREGISTREMENT <-> CARTE : LE MÊME PRODUCTEUR, DEUX FICHES
     * ========================================================================
     *
     * Un producteur pré-enregistré depuis le mobile (kyc '-2') qui reçoit ensuite
     * sa carte se retrouve avec une seconde fiche (kyc '0' ou '1'), réinjectée par
     * PUSH. Les deux fiches restent distinctes — on ne les fusionne pas — et le
     * seul lien entre elles est le numéro de téléphone (un numéro vide ne lie rien).
     *
     * ⚠️ kyc est du TEXTE en prod : toujours le comparer en chaîne.
     * ⚠️ Pas d'orderBy ici : withCount()/whereHas() en font des sous-requêtes, où
     * SQL Server refuse un ORDER BY sans TOP. Trier à l'appel quand il le faut.
     */
    public const KYC_PRE_ENREGISTRE = '-2';
    public const KYC_CARTE = ['0', '1'];

    /** Sur une fiche carte : la fiche pré-enregistrée du même producteur. */
    public function preRegistration()
    {
        return $this->hasOne(Farmer::class, 'phone', 'phone')
            ->where('kyc', '=', self::KYC_PRE_ENREGISTRE)
            ->where('phone', '<>', '');
    }

    /** Sur une fiche pré-enregistrée : la fiche carte du même producteur. */
    public function cardFarmer()
    {
        return $this->hasOne(Farmer::class, 'phone', 'phone')
            ->whereIn('kyc', self::KYC_CARTE)
            ->where('phone', '<>', '');
    }

    /**
     * Statut kyc déduit d'une ligne du fichier clients de PUSH : groupe 1 = KYC
     * complet ('1'), tout autre groupe = carte active plafonnée ('0') ; sans
     * groupe, on retombe sur is_verified (null = fiche non vérifiée, '-1').
     */
    public static function kycDepuisLignePush($ligne): string
    {
        if (!is_null($ligne->customer_group_id ?? null)) {
            return $ligne->customer_group_id == 1 ? '1' : '0';
        }
        // Même ordre de comparaison qu'avant (null == 0 vaut vrai en PHP).
        $verifie = $ligne->is_verified ?? null;
        if ($verifie == 0) {
            return '0';
        }
        return $verifie == 1 ? '1' : '-1';
    }

    /**
     * Le kyc à garder quand la synchro PUSH repasse sur une fiche existante :
     * jamais plus bas qu'une carte déjà connue ('0', '1', ...). Une fiche
     * pré-enregistrée ('-2'), non vérifiée ('-1') ou illisible ('(NULL)') prend
     * la valeur de PUSH.
     *
     * ⚠️ La synchro ne RÉTROGRADE jamais une carte déplafonnée ('1' ou plus) :
     * le fichier de PUSH classe hors du groupe 1 des cartes que PUSH plafonne
     * pourtant à 15 M, et chaque synchro remettait à 0 (200 000 F) les cartes
     * déplafonnées sur SNT — 12 478 fiches le 21/11/2026. Une baisse légitime
     * passe par /api/v1/update-farmer-kyc, pas par ce fichier.
     */
    public static function kycApresSynchroPush($actuel, string $push): string
    {
        $actuel = is_null($actuel) ? '' : trim((string) $actuel);
        if (is_numeric($actuel) && (int) $actuel >= 0 && (int) $push < (int) $actuel) {
            return $actuel;
        }
        return $push;
    }

    public function isPreRegistered(): bool
    {
        return (string) $this->kyc === self::KYC_PRE_ENREGISTRE;
    }

    public function hasCard(): bool
    {
        return in_array((string) $this->kyc, self::KYC_CARTE, true);
    }

    /**
     * Tous les numéros Mobile Money que ce producteur a désignés — actifs comme
     * anciens. L'historique complet vit ici depuis le retrait de la colonne
     * phone_mobile_money.
     */
    public function mobileMoneyNumbers()
    {
        return $this->hasMany(FarmerMobileMoneyNumber::class);
    }

    /**
     * Le numéro Mobile Money COURANT du producteur, ou null s'il n'en a aucun.
     *
     * Un seul numéro est actif à la fois (garanti par OtpService + l'index filtré
     * SQL Server), donc « hasOne » est exact : il n'y a jamais d'ambiguïté.
     */
    public function activeMobileMoneyNumber()
    {
        return $this->hasOne(FarmerMobileMoneyNumber::class)
            ->where('status', '=', FarmerMobileMoneyNumber::STATUS_ACTIVE);
    }

    /**
     * Les demandes de confirmation par code SMS de ce producteur — la trace de
     * QUI a désigné chacun de ses numéros, quand, et s'il l'a bien confirmé.
     *
     * mobileMoneyNumbers() dit où va l'argent ; celle-ci dit comment on en est
     * arrivé là. En cas de litige sur un versement, c'est ici qu'on regarde.
     */
    public function otpVerifications()
    {
        return $this->hasMany(OtpVerification::class);
    }

    /**
     * Les paiements « dépôt + transfert Mobile Money » de ce producteur.
     *
     * Nom explicite plutôt que « payouts » : la table couvre aussi bien les
     * versements lancés depuis l'API /farmer-payouts que ceux déclenchés par un
     * achat Mobile Money.
     */
    public function farmerPayouts()
    {
        return $this->hasMany(FarmerPayout::class);
    }

    /** Le numéro Mobile Money actif sous forme de chaîne, ou null. Raccourci de lecture. */
    public function activeMobileMoneyPhone(): ?string
    {
        return optional($this->activeMobileMoneyNumber)->phone;
    }

    /**
     * Représentation du producteur pour l'archive téléchargée par le mobile
     * (/api/v1/farmers-archive) : toutes ses colonnes, plus receiver_reference =
     * son numéro Mobile Money ACTIF (null s'il n'en a aucun). Le mobile s'en sert
     * comme destinataire lors d'un achat réglé par Mobile Money.
     */
    public function toArchiveArray(): array
    {
        $data = $this->toArray();

        // zip:farmer précharge la relation activeMobileMoneyNumber (pour éviter une
        // requête SQL par producteur). Quand une relation est préchargée, toArray()
        // la sérialise automatiquement — ici sous la clé active_mobile_money_number,
        // qui dupliquerait l'information sous forme d'objet. On la retire : dans
        // l'archive, le numéro actif ne doit apparaître QUE via receiver_reference.
        unset($data['active_mobile_money_number']);

        return array_merge($data, [
            'receiver_reference' => $this->activeMobileMoneyPhone(),
        ]);
    }

    public function totalWeigthCorrectQuery($id)
    {
        $farmer = Farmer::find($id);

        return $farmer->purchases->reduce(function ($total, $purchase) {
            return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                return $t + $item->weight;
            }, 0));
        }, 0);
    }

    public function totalPushAmountQuery($id)
    {
        $farmer = Farmer::find($id);

        return $farmer->purchase()->with('purchaseItems')->get()
            ->reduce(function ($total, $item) {
                return $total + $item->amount_push;
            }, 0);
    }

    public function depotventes()
    {
        return $this->hasMany(Depotvente::class);
    }

    public function syncUsers()
    {
        return $this->belongsToMany(User::class, 'farmer_syncs', 'farmer_id', 'user_id')
            ->withPivot(['action', 'synced_at'])
            ->orderBy('farmer_syncs.synced_at', 'desc');
    }

    public function lastSyncUser()
    {
        return $this->syncUsers->first();
    }
}
