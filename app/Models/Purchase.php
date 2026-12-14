<?php

namespace App\Models;

use App\Actions\GetSelectedYear;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class Purchase extends Model
{
    /**
     * ========================================================================
     *  date_paiement S'ÉCRIT DANS LE FORMAT DU MOTEUR CONNECTÉ
     * ========================================================================
     *
     * La colonne est un DATETIME. Les deux moteurs ne lisent pas les mêmes
     * chaînes :
     *  - MySQL refuse « 20261214 10:0:0 » (l'ancien format 'Ymd H:0:0') :
     *    erreur 500 sur toute machine de dev et dans les tests ;
     *  - SQL Server (production) lit « 2026-12-14 ... » selon la LANGUE de la
     *    session : en français, AAAA-JJ-MM. Un jour > 12 échoue, un jour <= 12
     *    est inversé SANS ERREUR. Seul le format compact « Ymd » est lu pareil
     *    dans toutes les langues.
     *
     * On formate donc selon le pilote réellement connecté, pas selon le nom de
     * la connexion. Accepte un Carbon, une chaîne lisible ou null. La valeur est
     * conservée telle quelle (pas de troncature) : c'est l'appelant qui décide de
     * startOfHour().
     */
    public function setDatePaiementAttribute($value): void
    {
        if ($value === null || $value === '') {
            $this->attributes['date_paiement'] = null;

            return;
        }

        $date = $value instanceof DateTimeInterface ? Carbon::instance($value) : Carbon::parse($value);

        $this->attributes['date_paiement'] = $date->format(
            $this->getConnection()->getDriverName() === 'sqlsrv' ? 'Ymd H:i:s' : 'Y-m-d H:i:s'
        );
    }

    /**
     * Le canal de paiement, tel que le mobile nous le nomme (colonne gateway).
     *
     * Le mobile ne met ce champ QUE pour le Mobile Money, avec la valeur brute
     * « MOBILE MONEY » (deux mots, un espace). Un achat direct (carte push)
     * n'envoie rien : la colonne reste alors NULL. Il n'y a donc qu'une seule
     * valeur nommée à connaître, et c'est celle-ci.
     */
    public const GATEWAY_MOBILE_MONEY = 'MOBILE MONEY';

    /** Le libellé montré à l'utilisateur pour un achat Mobile Money. */
    public const LABEL_MOBILE_MONEY = 'Mobile Money';

    /** Le libellé montré pour un achat direct (gateway vide/NULL). */
    public const LABEL_DIRECT = 'Direct';

    /**
     * Le canal de paiement, prêt à afficher.
     *
     * gateway = « MOBILE MONEY » -> « Mobile Money » ; tout le reste (NULL, vide,
     * anciens achats) -> « Direct ». Un achat direct ne porte aucune valeur de
     * gateway, exactement comme les achats antérieurs à cette fonctionnalité :
     * les deux se lisent donc « Direct » sans cas particulier.
     *
     * Accessible en Blade via {{ $purchase->gateway_label }} dès que la colonne
     * gateway est présente dans le SELECT.
     */
    public function getGatewayLabelAttribute(): string
    {
        return $this->isMobileMoney() ? self::LABEL_MOBILE_MONEY : self::LABEL_DIRECT;
    }

    /** Vrai si l'achat a été payé vers un compte Mobile Money. */
    public function isMobileMoney(): bool
    {
        return $this->gateway === self::GATEWAY_MOBILE_MONEY;
    }

    /**
     * ========================================================================
     *  L'ARGENT EST-IL VRAIMENT ARRIVE CHEZ LE PRODUCTEUR ?
     * ========================================================================
     *
     * C'est la question que pose la colonne « Etat » de la liste des achats, et
     * elle n'a PAS la meme reponse selon le canal de paiement.
     *
     * ------------------------------------------------------------------------
     *  ACHAT CLASSIQUE (carte push) : la reponse est immediate
     * ------------------------------------------------------------------------
     *
     * Le credit de la carte est SYNCHRONE : Panelys repond pendant l'achat, et
     * PurchaseController ecrit aussitot le verdict dans purchases.status —
     * « PAYE » si le transfert a reussi, « IMPAYE » sinon. Rien ne se joue apres :
     * le statut de l'achat SUFFIT a prouver que l'argent est arrive.
     *
     * ------------------------------------------------------------------------
     *  ACHAT MOBILE MONEY : le statut de l'achat NE PROUVE RIEN
     * ------------------------------------------------------------------------
     *
     * C'est le piege que cette methode existe pour eviter.
     *
     * Un achat Mobile Money passe « PAYE » des que le DEPOT a abouti, c'est-a-dire
     * des que l'argent a quitte le compte de la cooperative. Le versement vers le
     * telephone, lui, est ASYNCHRONE et peut tres bien echouer ensuite. Un achat
     * Mobile Money marque « PAYE » avec un producteur qui n'a rien recu n'est donc
     * pas une anomalie d'affichage : c'est un cas normal du systeme.
     *
     * La seule preuve d'arrivee est l'etat du versement dans farmer_payouts, et un
     * seul de ses huit etats la constitue : PAID.
     *
     * ------------------------------------------------------------------------
     *  D'OU VIENT L'ETAT DU VERSEMENT
     * ------------------------------------------------------------------------
     *
     * De la relation farmerPayout(), dont le commentaire precise qu'elle requete a
     * chaque appel et n'a donc sa place que sur un ECRAN DE DETAIL. C'est
     * exactement le cas ici : cet etat n'est plus affiche dans la liste des achats
     * mais dans la fenetre « Etat du paiement », ouverte pour UN achat.
     *
     * L'attribut « etat_versement » reste lu en priorite s'il est present : un
     * appelant qui aurait deja rapproche le versement — par une sous-requete, par
     * exemple — evite ainsi la requete.
     *
     * @return array{libelle:string, ton:string, detail:string}
     *         ton : ok | attente | alerte | echec | neutre
     */
    public function etatVersement(): array
    {
        /**
         * LE DEPOT-VENTE PASSE AVANT LE CANAL, ET CE N'EST PAS UN DETAIL D'ORDRE.
         *
         * En depot-vente, la cooperative emporte la marchandise et paie plus tard.
         * Tant que le reglement n'a pas eu lieu, la question « par quel canal
         * l'argent est-il parti ? » n'a pas encore de sens : il n'est pas parti.
         *
         * Sans ce test en tete, un depot-vente non regle tombait dans la branche
         * carte, ou purchases.status vaut NULL faute de paiement — et s'affichait
         * « Statut inconnu ». Or il n'a rien d'inconnu : on sait exactement ou il
         * en est, il attend son reglement.
         *
         * Une fois le depot-vente regle, PaiementDepotVente ecrit status = 1 sur la
         * ligne depot-vente ET « PAYE » sur l'achat, avec le montant carte. La suite
         * de cette methode le lit alors comme n'importe quel achat carte, ce qui est
         * exact : le reglement passe bien par transferByMatricule().
         */
        if ($this->depotVenteNonRegle()) {
            return $this->etatDepotVenteEnAttente();
        }

        if ($this->isMobileMoney()) {
            return $this->etatVersementMobileMoney();
        }

        return $this->etatVersementCarte();
    }

    /**
     * L'achat est-il un depot-vente dont la cooperative ne s'est pas encore acquittee ?
     *
     * On lit la RELATION CHARGEE, pas « depotventes()->exists() » : cette derniere
     * refait une requete a chaque appel, et l'appel a lieu une fois par ligne
     * affichee. PurchaseListService precharge deja « depotventes » — voir la
     * constante RELATIONS — donc la lecture ne coute rien dans la liste.
     *
     * « status » est une colonne TEXTE dont le defaut est '0' : on compare donc a
     * la chaine '1', et tout ce qui n'est pas '1' compte comme non regle. C'est le
     * sens prudent — devant un statut inattendu, mieux vaut annoncer une dette
     * qu'un paiement.
     */
    private function depotVenteNonRegle(): bool
    {
        if ($this->depotventes->isEmpty()) {
            return false;
        }

        return $this->depotventes->contains(function ($depotvente) {
            return (string) $depotvente->status !== '1';
        });
    }

    /**
     * Le producteur attend son reglement.
     *
     * L'echeance figure dans le detail quand elle est connue : c'est elle qui dit a
     * l'agent si le retard est normal ou non, et elle est deja prechargee avec la
     * relation.
     */
    private function etatDepotVenteEnAttente(): array
    {
        $detail = "La cooperative a emporte la marchandise mais n'a pas encore paye le producteur. "
            . "Le reglement se fait depuis l'ecran des depots-vente.";

        $echeance = optional($this->depotventes->firstWhere('status', '!=', '1'))->due_date;

        if (! empty($echeance)) {
            $detail .= ' Echeance : ' . date('d-m-Y', strtotime($echeance)) . '.';
        }

        return [
            'libelle' => 'Pas encore regle',
            'ton' => 'attente',
            'detail' => $detail,
        ];
    }

    /**
     * Achat classique : le statut de l'achat fait foi.
     *
     * Le cas « aucun montant electronique » est traite a part, et ce n'est pas du
     * zele : un achat regle integralement en especes n'a jamais rien envoye sur une
     * carte. Afficher « credite sur la carte » y serait faux.
     */
    private function etatVersementCarte(): array
    {
        if ((int) $this->amount_push === 0 && (int) $this->cash_amount > 0) {
            return [
                'libelle' => 'Regle en especes',
                'ton' => 'neutre',
                'detail' => "Aucun montant n'est passe par la carte : le producteur a ete paye de la main a la main.",
            ];
        }

        if ($this->status === 'PAYE') {
            return [
                'libelle' => 'Credite sur la carte',
                'ton' => 'ok',
                'detail' => "Push a confirme le transfert pendant l'achat. L'argent est sur la carte du producteur.",
            ];
        }

        /**
         * « IMPAYE » N'EST PAS UNE FIN DE PARCOURS, C'EST UNE FILE D'ATTENTE.
         *
         * Quand le transfert vers la carte est refuse, PurchaseController ecrit
         * « IMPAYE » sur l'achat ET cree une ligne paiement_failed, dans le meme
         * bloc. Cette ligne est precisement ce que le delegue relance depuis son
         * terminal (API /payment-retry), et elle est SUPPRIMEE une fois l'argent
         * parti. Sa presence, donc « IMPAYE », veut dire « il reste quelque chose
         * a faire », pas « c'est perdu ».
         *
         * Le libelle disait « Paiement echoue » : exact sur le fond, trompeur sur
         * la conduite a tenir. Un agent qui lit « echoue » classe la ligne ; il
         * doit au contraire la faire relancer.
         *
         * Le ton passe de « echec » a « alerte » pour la meme raison : le rouge
         * reste reserve aux situations qu'aucun geste depuis le terminal ne
         * denoue.
         */
        if ($this->status === 'IMPAYE') {
            return [
                'libelle' => 'Relance a effectuer',
                'ton' => 'alerte',
                'detail' => "Le transfert vers la carte a ete refuse et le producteur n'a rien recu. "
                    . "Le delegue doit relancer le paiement depuis son terminal ; le motif du refus "
                    . "figure dans les paiements en attente.",
            ];
        }

        return [
            'libelle' => 'Statut inconnu',
            'ton' => 'neutre',
            'detail' => "L'achat ne porte aucun statut de paiement. Cas frequent sur les achats anciens ou non encore traites.",
        ];
    }

    /**
     * L'etat brut du versement : l'attribut prerapproche s'il existe, sinon
     * l'operation Panelys retrouvee par la relation.
     *
     * L'attribut peut valoir null APRES rapprochement — un achat sans operation —
     * d'ou array_key_exists plutot qu'un simple test de nullite : sans lui, un
     * appelant ayant deja etabli qu'il n'y a rien a trouver relancerait la
     * recherche pour rien.
     */
    private function etatVersementBrut(): ?string
    {
        if (array_key_exists('etat_versement', $this->getAttributes())) {
            return $this->getAttributes()['etat_versement'];
        }

        return optional($this->farmerPayout())->state;
    }

    /**
     * Achat Mobile Money : c'est l'etat du VERSEMENT qui fait foi, pas celui de
     * l'achat. Les huit etats sont ceux de FarmerPayout ; leur ordre ci-dessous
     * suit la vie d'une operation, du depart au reglement.
     */
    private function etatVersementMobileMoney(): array
    {
        switch ($this->etatVersementBrut()) {
            case FarmerPayout::STATE_PAID:
                return [
                    'libelle' => 'Recu sur le telephone',
                    'ton' => 'ok',
                    'detail' => "Push a confirme le reglement. C'est le seul etat qui prouve que le producteur a son argent.",
                ];

            case FarmerPayout::STATE_COMPLETED_PENDING_SETTLEMENT:
                return [
                    'libelle' => 'Reglement en cours',
                    'ton' => 'attente',
                    'detail' => "L'argent est sorti et le transfert est lance, mais Push n'a pas encore confirme l'arrivee. Le systeme reverifie tout seul.",
                ];

            case FarmerPayout::STATE_DRAFT:
            case FarmerPayout::STATE_SENT:
                return [
                    'libelle' => 'Envoi en cours',
                    'ton' => 'attente',
                    'detail' => "La demande vient de partir chez Push et n'a pas encore de reponse. Ne rien relancer : le sort de l'operation est inconnu.",
                ];

            case FarmerPayout::STATE_PARTIAL:
            case FarmerPayout::STATE_PAYOUT_FAILED:
                return [
                    'libelle' => 'Sorti, non recu',
                    'ton' => 'alerte',
                    'detail' => "L'argent a quitte le compte de la cooperative mais n'est pas arrive sur le telephone. Le versement est a relancer.",
                ];

            case FarmerPayout::STATE_DEPOSIT_FAILED:
                return [
                    'libelle' => 'Echec du depot',
                    'ton' => 'echec',
                    'detail' => "Rien n'est sorti du compte de la cooperative. Personne n'a perdu d'argent, et le paiement peut etre relance en entier.",
                ];

            case FarmerPayout::STATE_STALE:
                return [
                    'libelle' => 'Sans confirmation',
                    'ton' => 'alerte',
                    'detail' => "L'argent est sorti et Push n'a rien confirme apres 49 heures. Une verification manuelle est necessaire.",
                ];
        }

        return [
            'libelle' => 'Versement introuvable',
            'ton' => 'neutre',
            'detail' => "Aucune operation Push n'a pu etre rapprochee de cet achat. A signaler : un achat Mobile Money devrait toujours en avoir une.",
        ];
    }

    /**
     * Le montant TOTAL de l'achat, prêt à afficher.
     *
     * Deux sources, dans cet ordre :
     *   1. total_amount_purchase — le total tel que le mobile l'a transmis. C'est
     *      la source qui fait foi.
     *   2. la somme des sacs pesés — pour les achats antérieurs à ce champ, qui
     *      l'ont à NULL. Sans ce repli, tout l'historique afficherait 0.
     *
     * Les deux affichages du total (colonne « Montant » de l'historique, ligne
     * « Montant total » du détail) passent par ici, pour qu'ils ne puissent pas
     * diverger.
     */
    public function displayTotalAmount(): float
    {
        if (! is_null($this->total_amount_purchase)) {
            return (float) $this->total_amount_purchase;
        }

        return (float) $this->purchaseItems->reduce(function ($total, $item) {
            return $total + $item->amount;
        }, 0);
    }

    /**
     * Les opérateurs Mobile Money reconnus, identifiés par le préfixe du numéro
     * (numérotation ivoirienne à 10 chiffres) :
     *   07… -> Orange   05… -> MTN   01… -> Moov
     */
    public const MM_OPERATOR_ORANGE = 'ORANGE';
    public const MM_OPERATOR_MTN = 'MTN';
    public const MM_OPERATOR_MOOV = 'MOOV';

    private const MM_OPERATOR_BY_PREFIX = [
        '07' => self::MM_OPERATOR_ORANGE,
        '05' => self::MM_OPERATOR_MTN,
        '01' => self::MM_OPERATOR_MOOV,
    ];

    /**
     * L'opérateur Mobile Money de l'achat, déduit du numéro destinataire
     * (mobile_money_phone), ou null si l'achat n'est pas Mobile Money ou si le
     * préfixe n'est pas reconnu.
     *
     * On normalise d'abord le numéro en sa forme nationale à 10 chiffres : on ne
     * garde que les chiffres puis les 10 derniers (ainsi un éventuel indicatif pays
     * comme 225 est écarté). Le préfixe, ce sont les deux premiers chiffres.
     */
    public function mobileMoneyOperator(): ?string
    {
        if (! $this->isMobileMoney()) {
            return null;
        }

        $digits = preg_replace('/\D/', '', (string) $this->mobile_money_phone);

        if (strlen($digits) < 10) {
            return null;
        }

        $national = substr($digits, -10);
        $prefix = substr($national, 0, 2);

        return self::MM_OPERATOR_BY_PREFIX[$prefix] ?? null;
    }

    /**
     * ========================================================================
     *  RETROUVER L'OPÉRATION PANELYS D'UN ACHAT MOBILE MONEY
     * ========================================================================
     *
     * ⚠️ IL N'Y A PAS DE CLÉ ÉTRANGÈRE, et ce n'est pas un oubli : farmer_payouts
     * sert AUSSI les versements lancés hors achat (API /farmer-payouts), qui n'ont
     * aucun achat à référencer. Le lien se lit donc dans le MOTIF de l'opération,
     * que le contrôleur d'achat écrit « Achat <référence> ».
     *
     * Deux repères, parce qu'aucun ne suffit seul :
     *
     *   1. le motif, bâti sur la référence de l'achat AU MOMENT DE L'ACHAT. C'est
     *      le repère qui fait foi — mais attention, cette référence-là est ensuite
     *      REMPLACÉE sur la ligne d'achat par la référence de dépôt renvoyée par
     *      Panelys ; seule setbc_reference garde l'originale. On essaie donc les
     *      deux colonnes.
     *   2. la référence de dépôt, qui devient justement purchases.reference quand
     *      le dépôt aboutit. Elle rattrape les achats dont le motif serait absent.
     *
     * Le rapprochement est en plus BORNÉ AU PRODUCTEUR de l'achat : sans cela, deux
     * opérations de même montant se ressembleraient assez pour se confondre, et on
     * afficherait le paiement d'un producteur sur l'achat d'un autre.
     *
     * ⚠️ Requête à chaque appel, sans mise en cache : à n'utiliser que sur un écran
     * de DÉTAIL, jamais dans une colonne de liste — ce serait un N+1 sur toute la
     * page.
     */
    public const PAYOUT_REASON_PREFIX = 'Achat ';

    /** L'opération Panelys de CET achat, ou null s'il n'y en a pas. */
    public function farmerPayout(): ?FarmerPayout
    {
        if (! $this->isMobileMoney()) {
            return null;
        }

        $reasons = [];
        foreach ([$this->setbc_reference, $this->reference] as $reference) {
            if (! empty($reference)) {
                $reasons[] = self::PAYOUT_REASON_PREFIX . $reference;
            }
        }
        $reasons = array_values(array_unique($reasons));

        $depositReference = $this->reference;

        if (empty($reasons) && empty($depositReference)) {
            return null;
        }

        $query = FarmerPayout::query();

        if (! empty($this->farmer_id)) {
            $query->where('farmer_id', '=', $this->farmer_id);
        }

        return $query->where(function ($sub) use ($reasons, $depositReference) {
            if (! empty($reasons)) {
                $sub->whereIn('transaction_reason', $reasons);
            }

            if (! empty($depositReference)) {
                $sub->orWhere('deposit_reference', '=', $depositReference);
            }
        })->orderByDesc('id')->first();
    }

    /**
     * Le chemin INVERSE : l'achat à l'origine d'une opération Panelys, ou null si
     * elle n'en vient pas (versement lancé depuis l'API /farmer-payouts).
     *
     * Même règle de rapprochement que farmerPayout(), lue dans l'autre sens. Les
     * deux vivent ici, côte à côte, pour qu'on ne puisse pas en corriger une en
     * oubliant l'autre.
     */
    public static function forFarmerPayout(FarmerPayout $payout): ?self
    {
        $reference = null;
        $reason = (string) $payout->transaction_reason;

        if (strpos($reason, self::PAYOUT_REASON_PREFIX) === 0) {
            $reference = substr($reason, strlen(self::PAYOUT_REASON_PREFIX));
        }

        if (empty($reference) && empty($payout->deposit_reference)) {
            return null;
        }

        $query = self::query();

        if (! empty($payout->farmer_id)) {
            $query->where('farmer_id', '=', $payout->farmer_id);
        }

        return $query->where(function ($sub) use ($reference, $payout) {
            if (! empty($reference)) {
                $sub->where('setbc_reference', '=', $reference)
                    ->orWhere('reference', '=', $reference);
            }

            if (! empty($payout->deposit_reference)) {
                $sub->orWhere('reference', '=', $payout->deposit_reference);
            }
        })->orderByDesc('created_at')->first();
    }

    /**
     * Filtre : les achats réglés par Mobile Money (gateway « MOBILE MONEY »).
     * Utilisable en requête via Purchase::paidByMobileMoney().
     */
    public function scopePaidByMobileMoney(Builder $query): Builder
    {
        return $query->where('purchases.gateway', '=', self::GATEWAY_MOBILE_MONEY);
    }

    /**
     * Filtre : les achats réglés par PUSH, c'est-à-dire tout ce qui n'est PAS
     * Mobile Money — les achats classiques (gateway NULL) comme toute autre valeur.
     *
     * Nommé paidByPush et non « push » : Eloquent réserve déjà Model::push().
     */
    public function scopePaidByPush(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->whereNull('purchases.gateway')
                ->orWhere('purchases.gateway', '!=', self::GATEWAY_MOBILE_MONEY);
        });
    }

    protected $appends = ['purchase_type'];

    public static function boot()
    {
        parent::boot();

        static::deleting(function ($purchase) {
            foreach ($purchase->verifiedPurchase as $verifiedPurchase) {
                $verifiedPurchase->items()->delete();
                $verifiedPurchase->delete();
            }
        });
    }

    public function farmer()
    {
        return $this->belongsTo(Farmer::class);
    }

    public function paiementFaileds()
    {
        return $this->hasMany(PaiementFailed::class, 'reference', 'reference');
    }

    /**
     * L'achat IMPAYE attend-il la réponse de Push plutôt qu'une relance ?
     * Vrai quand sa ligne paiement_failed est « en vérification » : le dépôt a
     * peut-être abouti, personne ne doit le relancer. Le back-office l'affiche
     * en orange, distinct du rouge d'un vrai échec.
     */
    public function paiementEnVerification(): bool
    {
        return $this->paiementFaileds->contains(function (PaiementFailed $ligne) {
            return $ligne->status === 'IMPAYE' && $ligne->isPendingVerification();
        });
    }

    /**
     * « total » ou « mixte » : l'achat a-t-il été réglé entièrement par le canal
     * électronique, ou une part est-elle passée en espèces ?
     *
     * ⚠️ LA PART VERSÉE SUIT LE CANAL DE L'ACHAT.
     *
     * Cette méthode comparait « amount_push » à la somme des pesées. Or sur un
     * achat MOBILE MONEY, amount_push vaut TOUJOURS zéro : rien ne transite par
     * le compte push, tout passe par le dépôt. Zéro n'étant jamais égal au
     * total, TOUT achat Mobile Money était classé « mixte » — y compris ceux
     * réglés à 100 % sur le téléphone, où pas un franc n'a changé de main.
     *
     * ⚠️ ET L'ERREUR VOYAGEAIT. L'attribut est ajouté à chaque sérialisation
     * (voir $appends plus haut) : il partait faux dans les réponses d'API comme
     * à l'écran, sans que rien ne le signale.
     */
    public function getPurchaseTypeAttribute()
    {
        if ($this->depotventes()->exists()) {
            return "depotvente";
        }

        // Les deux montants ne sont jamais renseignés ensemble : c'est l'un OU
        // l'autre, selon le chemin qu'a pris l'argent.
        $partVersee = $this->isMobileMoney() ? $this->deposit_amount : $this->amount_push;
        $totalDesPesees = $this->purchaseItems->sum('amount');

        return (int) $partVersee === (int) $totalDesPesees ? "total" : "mixte";
    }



    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function purchaseItems()
    {
        return $this->hasMany(PurchaseItem::class);
    }

    public function year()
    {
        return $this->belongsTo(Year::class);
    }

    public function verifiedPurchase()
    {
        return $this->hasMany(VerifiedPurchase::class);
    }

    public function scopeFilter($query, array $filters)
    {
        $query->when($filters['search'] ?? null, function ($query, $search) {
            $query->where('reference', 'like', '%' . $search . '%');
            $query->orWhere('created_at', 'like', '%' . $search . '%');
            $query->orWhereHas('user', function (Builder $builder) use ($search) {
                $builder->where('lastname', 'like', '%' . $search . '%');
                $builder->orWhere('firstname', 'like', '%' . $search . '%');
                $builder->orWhere('email', 'like', '%' . $search . '%');
                $builder->orWhere('phone', 'like', '%' . $search . '%');
                $builder->orWhere('username', 'like', '%' . $search . '%');
            });
            $query->orWhereHas('farmer', function (Builder $builder) use ($search) {
                $builder->where('identifier', 'like', '%' . $search . '%');
                $builder->where('lastname', 'like', '%' . $search . '%');
                $builder->orWhere('firstname', 'like', '%' . $search . '%');
                $builder->orWhere('civility', 'like', '%' . $search . '%');
                $builder->orWhere('phone', 'like', '%' . $search . '%');
                $builder->orWhere('birthday', 'like', '%' . $search . '%');
                $builder->orWhere('birth_place', 'like', '%' . $search . '%');
                $builder->orWhere('residence', 'like', '%' . $search . '%');
                $builder->orWhere('delegation', 'like', '%' . $search . '%');
            });
        });
    }

    public function scopeFromYear($query, array $filters)
    {
        $query->when($filters['year_id'] ?? null, function ($query, $yearId) {
            if (is_null($yearId)) {
                $lastYear = Year::enCours()->first();
                if (!$lastYear) {
                    $yearId = $lastYear->id;
                }
            }
            $query->where('year_id', '=', $yearId);
        });
    }

    public static function statPurchaseWeightByMonth($month, $year, $agribuisness_id = null, $delegation_id = null)
    {
        $selectYear = (new GetSelectedYear())->run();

        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {

            return $selectYear->purchases()->whereYear('created_at', $year)->whereMonth('created_at', $month)->get()->reduce(function ($total, $purchase) use ($month, $year, $selectYear) {
                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                    return $t + $item->weight / 1000;
                }, 0));
            }, 0);

        } elseif (auth()->user()->type == 'DELEGATION') {

            return auth()->user()->delegation->agribusiness->reduce(function ($total, $agribusiness) use ($month, $year, $selectYear) {
                return $total + $agribusiness->users->reduce(function ($total, $users) use ($month, $year, $selectYear) {
                    return $total + $users->purchases()->where('year_id', $selectYear->id)->whereYear('created_at', $year)->whereMonth('created_at', $month)->get()->reduce(function ($total, $purchase) {
                        return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                            return $t + $item->weight / 1000;
                        }, 0));
                    }, 0);
                }, 0);
            }, 0);

        } else {

            return auth()->user()->agribusiness->users->reduce(function ($total, $users) use ($month, $year, $selectYear) {
                return $total + $users->purchases()->where('year_id', $selectYear->id)->whereYear('created_at', $year)->whereMonth('created_at', $month)->get()->reduce(function ($total, $purchase) {
                    return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                        return $t + $item->weight / 1000;
                    }, 0));
                }, 0);
            }, 0);
        }
    }

    public static function statPurchaseAmountByMonth($month, $year, $agribuisness_id = null, $delegation_id = null)
    {
        $selectYear = (new GetSelectedYear())->run();

        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {

            return $selectYear->purchases()->whereYear('created_at', $year)->whereMonth('created_at', $month)->get()->reduce(function ($total, $purchase) use ($month, $year, $selectYear) {
                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                    return $t + $item->amount;
                }, 0));
            }, 0);

        } elseif (auth()->user()->type == 'DELEGATION') {

            return auth()->user()->delegation->agribusiness->reduce(function ($total, $agribusiness) use ($month, $year, $selectYear) {
                return $total + $agribusiness->users->reduce(function ($total, $users) use ($month, $year, $selectYear) {
                    return $total + $users->purchases()->where('year_id', $selectYear->id)->whereYear('created_at', $year)->whereMonth('created_at', $month)->get()->reduce(function ($total, $purchase) {
                        return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                            return $t + $item->amount;
                        }, 0));
                    }, 0);
                }, 0);
            }, 0);

        } else {

            return auth()->user()->agribusiness->users->reduce(function ($total, $users) use ($month, $year, $selectYear) {
                return $total + $users->purchases()->where('year_id', $selectYear->id)->whereYear('created_at', $year)->whereMonth('created_at', $month)->get()->reduce(function ($total, $purchase) {
                    return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                        return $t + $item->amount;
                    }, 0));
                }, 0);
            }, 0);
        }
    }

    public static function statPurchaseWeightByDelegation()
    {
        $year = (new GetSelectedYear())->run();

        $data = DB::table('purchase_items')
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->join('users', 'users.id', '=', 'purchases.user_id')
            ->join('agribusinesses', 'agribusinesses.id', '=', 'users.agribusiness_id')
            ->join('delegations', 'delegations.id', '=', 'agribusinesses.delegation_id')
            ->where('year_id', '=', $year->id)
            ->select('delegations.delegation_name as delegation_name', DB::raw('SUM(purchase_items.weight) as total_weight'))
            ->groupBy('delegations.delegation_name')
            ->get();

        return $data;
    }


    public function depotventes()
    {
        return $this->hasMany(Depotvente::class);
    }

    /**
     * Fetch the related monitoring activity on-demand.
     * Use this method explicitly when needed to avoid performance issues.
     *
     * Looks for GENERIC_API_REQUEST activities with path api/v1/purchase/sms/store or api/v1/purchase/store
     */
    public function findMonitoringActivity()
    {
        if (!$this->reference_synchro) {
            return null;
        }

        return MonitoringActivity::where('activity_type', 'GENERIC_API_REQUEST')
            ->where(function ($query) {
                $query->where('activity_input->path', 'like', '%api/v1/purchase/sms/store%')
                      ->orWhere('activity_input->path', 'like', '%api/v1/purchase/store%');
            })
            ->where('activity_input->parameters->id', $this->reference_synchro)
            ->first();
    }

    public static function statPurchaseAmountByYear($year, $compagne_id, $agribusiness_id = null, $delegation_id = null)
    {
        if (is_null($compagne_id)) {
            $selectYear = (new GetSelectedYear())->run();
        } else {
            $selectYear = Year::find($compagne_id);
        }

        $query = DB::table('purchases')
            ->select(DB::raw('MONTH(purchases.created_at) as month, SUM(purchase_items.amount) as total'))
            ->join('purchase_items', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->whereYear('purchases.created_at', $year)
            ->where('purchases.year_id', $selectYear->id)
            ->groupBy(DB::raw('MONTH(purchases.created_at)'));

        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
            // No additional where clauses needed for admin, developer, or panelys agent
        } elseif (auth()->user()->type == 'DELEGATION') {
            $query->whereIn('purchases.user_id', function ($query) use ($delegation_id) {
                $query->select('users.id')
                    ->from('users')
                    ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
                    ->where('agribusinesses.delegation_id', $delegation_id);
            });

        } else {
            $query->whereIn('purchases.user_id', function ($query) use ($agribusiness_id) {
                $query->select('users.id')
                    ->from('users')
                    ->where('users.agribusiness_id', $agribusiness_id);
            });
        }

        return $query->pluck('total', 'month')->toArray();
    }

    public static function statPurchaseWeightByYear($year, $compagne_id, $agribusiness_id = null, $delegation_id = null)
    {
        if (is_null($compagne_id)) {
            $selectYear = (new GetSelectedYear())->run();
        } else {
            $selectYear = Year::find($compagne_id);
        }

        $query = DB::table('purchases')
            ->select(DB::raw('MONTH(purchases.created_at) as month, SUM(purchase_items.weight) / 1000 as total'))
            ->join('purchase_items', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->whereYear('purchases.created_at', $year)
            ->where('purchases.year_id', $selectYear->id)
            ->groupBy(DB::raw('MONTH(purchases.created_at)'));

        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
            // No additional where clauses needed for admin, developer, or panelys agent
        } elseif (auth()->user()->type == 'DELEGATION') {
            $query->whereIn('purchases.user_id', function ($query) use ($delegation_id) {
                $query->select('users.id')
                    ->from('users')
                    ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
                    ->where('agribusinesses.delegation_id', $delegation_id);
            });
        } else {
            $query->whereIn('purchases.user_id', function ($query) use ($agribusiness_id) {
                $query->select('users.id')
                    ->from('users')
                    ->where('users.agribusiness_id', $agribusiness_id);
            });
        }

        return $query->pluck('total', 'month')->toArray();
    }

}
