<?php

namespace App\Services\MobileMoney;

use App\Models\Farmer;
use App\Models\FarmerMobileMoneyNumber;
use App\Models\OtpVerification;
use App\Models\User;
use App\Services\Sms\SmsGateway;
use App\Services\Sms\SmsGatewayException;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * ============================================================================
 *  TOUTE LA LOGIQUE DE L'OTP MOBILE MONEY, À UN SEUL ENDROIT
 * ============================================================================
 *
 * Un délégué saisit le numéro Mobile Money que le producteur souhaite utiliser.
 * Avant qu'un franc ne parte vers ce numéro, il faut la preuve que le PRODUCTEUR
 * l'a bien désigné. Cette classe orchestre cette preuve :
 *
 *   send()   -> tire un code, l'envoie par SMS au producteur, l'enregistre haché
 *   verify() -> le producteur a dicté le code : est-il le bon ?
 *   verifyMobileMoney() -> même question pour le code du numéro Mobile Money
 *
 * Quand tous les codes attendus sont bons, le numéro devient le numéro Mobile Money
 * ACTIF du producteur (table farmer_mobile_money_numbers).
 *
 * Une fois le numéro actif, l'achat le lit directement là (voir
 * PurchaseController::store) : il n'y a rien à « consommer », une confirmation
 * vaut pour tous les achats suivants tant que le producteur ne change pas de
 * numéro. C'est pourquoi ce service ne porte plus de méthode côté achat.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ LE CODE PART SUR LE TÉLÉPHONE DU PRODUCTEUR, PAS SUR LE NUMÉRO SAISI
 * ----------------------------------------------------------------------------
 *
 * C'est le cœur du dispositif, et ce n'est pas un détail d'implémentation.
 *
 * Envoyer le code au NUMÉRO MOBILE MONEY saisi ne prouverait qu'une chose : que
 * quelqu'un détient cette carte SIM. Rien n'empêcherait un délégué de saisir SON
 * propre numéro, de recevoir le code lui-même et de détourner les paiements — le
 * producteur n'aurait jamais rien vu passer.
 *
 * En l'envoyant sur farmers.phone — le numéro du producteur, déjà connu et unique
 * en base — on prouve ce qui compte vraiment : que le PRODUCTEUR consent à ce que
 * son argent parte vers ce compte. Il reçoit le code, le lit, et le dicte.
 *
 * Corollaire : le SMS DOIT rappeler le numéro Mobile Money concerné. Sans cela le
 * producteur approuverait à l'aveugle, et le dispositif ne vaudrait plus rien.
 *
 * Ce code-là ne dit pas si la SIM Mobile Money est active. C'est le rôle du SECOND
 * code, envoyé au numéro saisi (sendToMobileMoney) : il S'AJOUTE au premier et ne
 * le remplace jamais, pour la raison exposée ci-dessus.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI UN SERVICE, ET PAS TOUT ÇA DANS LE CONTRÔLEUR ?
 * ----------------------------------------------------------------------------
 *
 * Parce que le contrôleur a un autre métier : lire une requête HTTP et écrire une
 * réponse JSON. Cette classe, elle, ne sait rien du HTTP — on lui passe des objets,
 * elle répond des objets. Résultat : on peut la tester sans monter de requête, et
 * PurchaseController::store peut lui poser sa question sans dupliquer une ligne de
 * cette logique.
 *
 * Elle ne sait pas non plus comment part un SMS : elle demande ça à un SmsGateway,
 * qu'on lui injecte. En test, c'est un faux ; en production, Panelys. Elle n'a pas
 * à connaître la différence.
 */
class OtpService
{
    public function __construct(private SmsGateway $sms, private OtpSmsQuota $quota)
    {
    }

    // ------------------------------------------------------------------------
    // ENVOI
    // ------------------------------------------------------------------------

    /**
     * Tire un code, l'envoie par SMS, et l'enregistre.
     *
     * ⚠️ L'ORDRE DES OPÉRATIONS EST DÉLIBÉRÉ, ne l'inversez pas.
     *
     * On envoie le SMS AVANT d'écrire en base. Pourquoi ? Parce que si l'envoi
     * échoue, on veut que rien n'ait bougé : l'ancien code reste valable, aucune
     * ligne fantôme ne traîne, et le producteur n'a pas reçu de code qui ne
     * servira à rien. L'inverse — écrire puis envoyer — laisserait une ligne
     * inutilisable derrière chaque panne de la passerelle.
     *
     * On aurait pu tout mettre dans une transaction, mais il ne faut JAMAIS tenir
     * une transaction ouverte pendant un appel réseau : la base garderait ses
     * verrous le temps que la passerelle réponde (ou expire).
     *
     * Reste un cas résiduel, assumé : si l'écriture échoue APRÈS l'envoi, le
     * producteur reçoit un code qui ne vérifiera pas. C'est rare (panne de base),
     * et le remède est simple pour lui : redemander un code.
     *
     * @throws OtpThrottledException            si un code vient d'être envoyé, ou plafond atteint
     * @throws \App\Services\Sms\SmsGatewayException si le SMS n'a pas pu partir
     */
    public function send(Farmer $farmer, string $mobileMoneyPhone, User $delegate): SentOtp
    {
        // Refuser AVANT d'envoyer : un SMS facturé pour un numéro qu'on
        // n'accepterait pas de toute façon serait de l'argent jeté.
        $this->guardAgainstTakenNumber($farmer, $mobileMoneyPhone);

        $this->guardAgainstFlooding($farmer, $mobileMoneyPhone);

        $code = $this->generateCode();

        // 1. Le SMS d'abord : s'il ne part pas, une exception remonte et rien
        //    n'est écrit.
        //
        //    ⚠️ La CIBLE est « $farmer->phone », jamais « $mobileMoneyPhone » —
        //    voir l'explication en tête de classe. Inverser ces deux variables
        //    ferait sauter toute la sécurité du parcours sans casser un seul test
        //    de forme : c'est la ligne à relire deux fois.
        $this->deliver($farmer->phone, $this->message($code, $mobileMoneyPhone), $delegate);

        // 2. Le SMS est parti : le code précédent n'a plus lieu d'être. On le fait
        //    expirer plutôt que de le supprimer — une preuve ne s'efface pas, elle
        //    se périme.
        $this->expirePrevious($farmer, $mobileMoneyPhone);

        // 3. Et on enregistre le nouveau. « Hash::make » applique bcrypt : la base
        //    ne contient donc pas le code, mais une empreinte dont on ne peut pas
        //    le déduire. Une fuite de la base ne donne aucun code utilisable —
        //    contrairement à la table phone_codes, où ils sont en clair.
        $verification = OtpVerification::create([
            'farmer_id' => $farmer->id,
            'farmer_phone' => $farmer->phone,
            'mobile_money_phone' => $mobileMoneyPhone,
            'code_hash' => Hash::make($code),
            'expires_at' => Carbon::now()->addMinutes((int) config('otp.ttl_minutes')),
            'attempts' => 0,
            'created_by' => $delegate->id,
        ]);

        // 4. On rend la ligne ET le code en clair. Ce dernier n'existe nulle part
        //    ailleurs — la base n'a que l'empreinte — et il disparaît à la fin de
        //    la requête. Seul l'appelant décide s'il en fait quelque chose ; voir
        //    SentOtp pour pourquoi ce n'est PAS un attribut posé sur le modèle.
        return new SentOtp($verification, $code);
    }

    /**
     * Envoie le SECOND code, au numéro Mobile Money lui-même.
     *
     * Il complète la demande en cours du producteur : même ligne, même expiration,
     * mais ses propres essais. Le renvoyer ne redonne ni temps ni essais. Et
     * redemander le code du producteur ouvre une nouvelle demande : il faut alors
     * renvoyer celui-ci aussi.
     *
     * Une exception : si le producteur a DÉJÀ validé son code et que seuls les
     * essais du second code sont épuisés, le renvoi repart avec un code neuf et
     * tous ses essais. L'accord du producteur est acquis pour CE numéro : lui
     * redemander un code (send) ne prouverait rien de plus. La relance reste bornée
     * par l'expiration commune, le délai de renvoi et les plafonds de SMS.
     *
     * ⚠️ Cela ne vaut QUE pour le même numéro. Un numéro corrigé est une autre
     * demande (le SMS du producteur cite le numéro) : l'accord ne le suit pas,
     * sinon un délégué ferait valider le vrai numéro puis « corrigerait » vers le
     * sien.
     *
     * Comme dans send(), le SMS part AVANT l'écriture : s'il échoue, le code
     * précédent reste valable.
     *
     * @throws MobileMoneyPhoneTakenException    si le numéro est à un autre producteur
     * @throws OtpNotPendingException            si le producteur n'a pas de code en cours
     * @throws MobileMoneyCodeNotNeededException si c'est le téléphone du producteur
     * @throws OtpThrottledException             si ce numéro vient de recevoir un code, ou plafond atteint
     * @throws \App\Services\Sms\SmsGatewayException si le SMS n'a pas pu partir
     */
    public function sendToMobileMoney(Farmer $farmer, string $mobileMoneyPhone, User $delegate): SentOtp
    {
        $this->guardAgainstTakenNumber($farmer, $mobileMoneyPhone);

        $otp = $this->latestFor($farmer, $mobileMoneyPhone);
        $maxAttempts = (int) config('otp.max_attempts');

        // Producteur validé, second code ni validé ni vérifiable : on relance le
        // second code seul, avec ses essais remis à zéro (voir le docblock).
        $restartMobileMoney = $otp !== null
            && $otp->farmer_code_verified_at !== null
            && $otp->mobile_money_code_verified_at === null
            && $otp->mobileMoneyAttemptsLeft($maxAttempts) === 0;

        if ($otp === null
            || $otp->isVerified()
            || $otp->isExpired()
            || ($this->isBlocked($otp) && ! $restartMobileMoney)
            // Code déjà vérifié, mais au dernier essai : le nouveau serait invérifiable.
            || ($otp->mobileMoneyAttemptsLeft($maxAttempts) === 0 && ! $restartMobileMoney)) {
            throw new OtpNotPendingException();
        }

        if ($otp->farmer_phone === $mobileMoneyPhone) {
            throw new MobileMoneyCodeNotNeededException();
        }

        $this->guardAgainstFloodingMobileMoney($mobileMoneyPhone);

        // Le contrôle ci-dessus lit la base : des requêtes simultanées le passent
        // toutes. La réservation, atomique, n'en laisse partir qu'une.
        $this->quota->reserveSlot($mobileMoneyPhone);

        $code = $this->generateCode();

        try {
            $this->deliver($mobileMoneyPhone, $this->mobileMoneyMessage($code), $delegate);
        } catch (OtpThrottledException $e) {
            // Plafond atteint, rien n'est parti : un délégué bloqué ne doit pas
            // occuper le créneau d'un numéro au détriment des autres.
            $this->quota->releaseSlot($mobileMoneyPhone);

            throw $e;
        } catch (SmsGatewayException $e) {
            $this->quota->shortenSlot($mobileMoneyPhone);

            throw $e;
        }

        // Seul le dernier code envoyé compte, même si le précédent était vérifié. UPDATE
        // direct et non save() : $otp a été lu avant le SMS, et Eloquent n'écrirait pas
        // le null si l'ancien code a été vérifié entre-temps.
        $values = [
            'mobile_money_code_hash' => Hash::make($code),
            'mobile_money_code_sent_at' => Carbon::now(),
            'mobile_money_code_verified_at' => null,
            'updated_at' => Carbon::now(),
        ];

        $query = OtpVerification::query()
            ->whereKey($otp->getKey())
            ->whereNull('verified_at')
            ->where('expires_at', '>', Carbon::now());

        if ($restartMobileMoney) {
            // Nouveau code, nouveaux essais. Les conditions sont rejouées dans
            // l'UPDATE : l'état a pu changer pendant l'envoi du SMS.
            $values['mobile_money_attempts'] = 0;
            $query->whereNotNull('farmer_code_verified_at');
        }

        $updated = $query->update($values);

        if ($updated === 0) {
            throw new OtpNotPendingException();
        }

        return new SentOtp($otp->refresh(), $code);
    }

    // ------------------------------------------------------------------------
    // VÉRIFICATION
    // ------------------------------------------------------------------------

    /**
     * Le producteur a dicté SON code au délégué : est-ce le bon ?
     *
     * L'ordre des contrôles compte, lui aussi : on regarde d'abord si le code est
     * mort (essais épuisés, expiré) AVANT de le comparer. Sans ça, un attaquant
     * pourrait continuer d'essayer des codes sur une ligne déjà condamnée.
     *
     * Si un second code est attendu (numéro Mobile Money), le numéro n'est pas
     * encore enregistré : voir verifyMobileMoney() et OtpResult::$confirmed. Ce
     * second code peut n'être envoyé qu'APRÈS cette vérification : c'est le
     * parcours normal (send, verify, send-mobile-money, verify-mobile-money).
     */
    public function verify(Farmer $farmer, string $mobileMoneyPhone, string $code): OtpResult
    {
        // Contrôlé AVANT tout le reste : un numéro entre-temps rattaché à un autre
        // producteur ne doit pas consommer un essai, ni pouvoir être enregistré.
        $this->guardAgainstTakenNumber($farmer, $mobileMoneyPhone);

        $otp = $this->latestFor($farmer, $mobileMoneyPhone);

        if ($otp === null) {
            return OtpResult::notFound();
        }

        if ($otp->attemptsLeft((int) config('otp.max_attempts')) === 0 || $this->isBlocked($otp)) {
            return OtpResult::maxAttempts();
        }

        if ($otp->isExpired()) {
            return OtpResult::expired();
        }

        if (! $this->consumeAttempt($otp, 'attempts')) {
            return OtpResult::maxAttempts();
        }

        // La comparaison se fait EN PHP, jamais en SQL. Deux raisons : le code
        // n'existe qu'en version hachée en base (donc « where code = ? » ne
        // trouverait rien), et Hash::check compare en temps constant, ce qui ne
        // laisse pas deviner le code par la durée des réponses. Accessoirement,
        // cela rend la collation de SQL Server (sensible ou non à la casse) sans
        // aucun effet sur la sécurité.
        if (! Hash::check($code, $otp->code_hash)) {
            return OtpResult::invalid($otp->attemptsLeft((int) config('otp.max_attempts')));
        }

        $otp->farmer_code_verified_at = Carbon::now();
        $otp->save();

        return $this->confirmIfComplete($farmer, $otp);
    }

    /**
     * Le code reçu sur le numéro Mobile Money est-il le bon ?
     *
     * Ce code a son propre compteur d'essais. Il ne suffit JAMAIS seul : sans le
     * code du producteur, le numéro n'est pas enregistré. L'ordre des deux
     * vérifications est libre.
     *
     * @throws MobileMoneyPhoneTakenException    si le numéro est à un autre producteur
     * @throws MobileMoneyCodeNotNeededException si c'est le téléphone du producteur
     */
    public function verifyMobileMoney(Farmer $farmer, string $mobileMoneyPhone, string $code): OtpResult
    {
        $this->guardAgainstTakenNumber($farmer, $mobileMoneyPhone);

        $otp = $this->latestFor($farmer, $mobileMoneyPhone);

        if ($otp === null) {
            return OtpResult::notFound();
        }

        if ($otp->farmer_phone === $mobileMoneyPhone) {
            throw new MobileMoneyCodeNotNeededException();
        }

        $attemptsLeft = $otp->mobileMoneyAttemptsLeft((int) config('otp.max_attempts'));

        if ($attemptsLeft === 0 || $this->isBlocked($otp)) {
            return OtpResult::maxAttempts();
        }

        if ($otp->isExpired()) {
            return OtpResult::expired();
        }

        if ($otp->mobile_money_code_hash === null) {
            return OtpResult::mobileMoneyNotSent($attemptsLeft);
        }

        if (! $this->consumeAttempt($otp, 'mobile_money_attempts')) {
            return OtpResult::maxAttempts();
        }

        if (! Hash::check($code, $otp->mobile_money_code_hash)) {
            return OtpResult::mobileMoneyInvalid($otp->mobileMoneyAttemptsLeft((int) config('otp.max_attempts')));
        }

        // Condition sur l'empreinte : si un nouveau code a été envoyé pendant la
        // comparaison, celui-ci ne vaut plus rien.
        OtpVerification::query()
            ->whereKey($otp->getKey())
            ->where('mobile_money_code_hash', '=', $otp->mobile_money_code_hash)
            ->update(['mobile_money_code_verified_at' => Carbon::now(), 'updated_at' => Carbon::now()]);

        // On relit au lieu de compter les lignes modifiées : MySQL en annonce 0 quand
        // un rejeu réécrit la même seconde.
        if ($otp->fresh()->mobile_money_code_hash !== $otp->mobile_money_code_hash) {
            return OtpResult::mobileMoneyInvalid($otp->mobileMoneyAttemptsLeft((int) config('otp.max_attempts')));
        }

        return $this->confirmIfComplete($farmer, $otp);
    }

    /**
     * Décompte un essai. Faux s'il n'en restait plus.
     *
     * L'essai est décompté AVANT de savoir s'il est bon : sinon, il suffirait
     * d'essayer indéfiniment tant qu'on se trompe. C'est le compteur qui rend un
     * code à 5 chiffres acceptable (3 chances sur 90 000). La condition est dans
     * l'UPDATE : des requêtes simultanées ne peuvent pas dépasser le maximum.
     */
    private function consumeAttempt(OtpVerification $otp, string $column): bool
    {
        $consumed = OtpVerification::query()
            ->whereKey($otp->getKey())
            ->where($column, '<', (int) config('otp.max_attempts'))
            ->increment($column);

        $otp->refresh();

        return $consumed > 0;
    }

    /**
     * Un des deux codes a épuisé ses essais sans être confirmé : la demande ne
     * pourra plus aboutir, il faut en ouvrir une nouvelle.
     */
    private function isBlocked(OtpVerification $otp): bool
    {
        $maxAttempts = (int) config('otp.max_attempts');

        return ($otp->farmer_code_verified_at === null && $otp->attemptsLeft($maxAttempts) === 0)
            || ($otp->mobile_money_code_verified_at === null && $otp->mobileMoneyAttemptsLeft($maxAttempts) === 0);
    }

    /**
     * Enregistre le numéro si TOUS les codes attendus sont confirmés.
     *
     * Le DERNIER choix du producteur prime : une demande n'enregistre son numéro
     * qu'une fois, et périme alors toutes ses autres demandes. Sinon, un ancien code
     * rejoué remettrait en place un numéro que le producteur a remplacé.
     *
     * Tout est relu sous verrou. Celui du producteur met en file ses confirmations :
     * si les deux vérifications arrivent en même temps, la dernière voit forcément le
     * résultat de l'autre.
     */
    private function confirmIfComplete(Farmer $farmer, OtpVerification $otp): OtpResult
    {
        // Repérées AVANT la transaction, puis périmées par clé primaire : un UPDATE filtré
        // sur expires_at pourrait, sur SQL Server, verrouiller les demandes d'autres
        // producteurs et provoquer un interblocage.
        $otherIds = OtpVerification::query()
            ->where('farmer_id', '=', $farmer->id)
            ->whereKeyNot($otp->getKey())
            ->where('expires_at', '>', Carbon::now())
            ->pluck('id')
            ->all();

        return DB::transaction(function () use ($farmer, $otp, $otherIds) {
            // Relue à chaque tentative : la transaction peut être rejouée.
            $farmer->unsetRelation('activeMobileMoneyNumber');

            Farmer::query()->whereKey($farmer->getKey())->lockForUpdate()->first();
            $otp = OtpVerification::query()->lockForUpdate()->findOrFail($otp->getKey());

            // Appel rejoué (réponse perdue) : on répond, sans jamais réactiver le numéro.
            if ($otp->isVerified()) {
                $stillActive = $farmer->activeMobileMoneyNumber()
                    ->where('phone', '=', $otp->mobile_money_phone)
                    ->exists();

                return $stillActive ? OtpResult::valid(true) : OtpResult::expired();
            }

            // Périmée entre-temps par la confirmation d'un autre numéro.
            if ($otp->isExpired()) {
                return OtpResult::expired();
            }

            if ($otp->farmer_code_verified_at === null
                || ($otp->mobile_money_code_verified_at === null && $this->requiresMobileMoneyCode($otp))) {
                return OtpResult::valid(false);
            }

            $otp->verified_at = Carbon::now();
            $otp->save();

            // Le producteur vient de confirmer : ce numéro devient SON compte Mobile
            // Money actif. C'est ici, et pas à l'achat, que l'enregistrement a lieu —
            // la confirmation est le seul moment où l'on a la preuve de son accord. On
            // rattache l'auteur de la demande (le délégué), lu sur la ligne d'OTP.
            $this->registerConfirmedNumber($farmer, $otp->mobile_money_phone, $otp->created_by);

            OtpVerification::query()
                ->whereKey($otherIds)
                ->update(['expires_at' => Carbon::now(), 'updated_at' => Carbon::now()]);

            return OtpResult::valid(true);
        }, 3);
    }

    /**
     * Le second code est-il exigé pour cette demande ?
     *
     *   - il a été envoyé -> oui, toujours : on ne l'ignore pas après coup ;
     *   - sinon           -> selon otp.require_mobile_money_code, sauf si le numéro
     *                        Mobile Money est le téléphone du producteur.
     */
    private function requiresMobileMoneyCode(OtpVerification $otp): bool
    {
        if ($otp->mobile_money_code_hash !== null) {
            return true;
        }

        return config('otp.require_mobile_money_code')
            && $otp->farmer_phone !== $otp->mobile_money_phone;
    }

    /**
     * Fait de ce numéro le numéro Mobile Money ACTIF du producteur.
     *
     * Trois cas, un seul invariant en sortie : le producteur a exactement un numéro
     * ACTIVE, et c'est celui-ci.
     *
     *   1. c'est déjà son actif   -> rien à faire (idempotent, pas de updated_at sali) ;
     *   2. il figure en INACTIVE  -> on le réactive (le producteur y revient) ;
     *   3. il est inconnu         -> on l'ajoute en ACTIVE.
     *
     * Dans les cas 2 et 3, l'ancien actif — s'il existait — bascule d'abord en
     * INACTIVE. Le tout dans une TRANSACTION : sur MySQL, c'est le seul rempart
     * contre deux actifs simultanés (l'index filtré n'existe que sur SQL Server).
     * Sans elle, un incident entre la bascule et l'activation laisserait le
     * producteur soit sans numéro, soit avec deux.
     */
    private function registerConfirmedNumber(Farmer $farmer, string $mobileMoneyPhone, ?string $createdBy): void
    {
        $current = $farmer->activeMobileMoneyNumber;

        if ($current && $current->phone === $mobileMoneyPhone) {
            return;
        }

        DB::transaction(function () use ($farmer, $mobileMoneyPhone, $createdBy) {
            FarmerMobileMoneyNumber::query()
                ->where('farmer_id', '=', $farmer->id)
                ->where('status', '=', FarmerMobileMoneyNumber::STATUS_ACTIVE)
                ->update([
                    'status' => FarmerMobileMoneyNumber::STATUS_INACTIVE,
                    'updated_at' => Carbon::now(),
                ]);

            $existing = FarmerMobileMoneyNumber::query()
                ->where('farmer_id', '=', $farmer->id)
                ->where('phone', '=', $mobileMoneyPhone)
                ->first();

            if ($existing) {
                $existing->status = FarmerMobileMoneyNumber::STATUS_ACTIVE;
                $existing->save();

                return;
            }

            FarmerMobileMoneyNumber::create([
                'farmer_id' => $farmer->id,
                'phone' => $mobileMoneyPhone,
                'status' => FarmerMobileMoneyNumber::STATUS_ACTIVE,
                'created_by' => $createdBy,
            ]);
        });

        // La relation mise en cache sur l'objet est devenue fausse (on vient de
        // changer les lignes en base) : on la recharge pour que la suite de la
        // requête lise le bon numéro actif.
        $farmer->unsetRelation('activeMobileMoneyNumber');
    }

    // ------------------------------------------------------------------------
    // ROUAGES INTERNES
    // ------------------------------------------------------------------------

    /**
     * Envoie un SMS en le comptant dans les plafonds (voir OtpSmsQuota).
     *
     * @throws OtpThrottledException si un plafond est atteint : rien n'est envoyé
     * @throws SmsGatewayException   si le SMS n'a pas pu partir
     */
    private function deliver(string $recipient, string $message, User $delegate): void
    {
        $this->quota->consume($recipient, $delegate);

        try {
            $this->sms->send($recipient, $message);
        } catch (SmsGatewayException $e) {
            $this->quota->refundRecipient($recipient);

            throw $e;
        }
    }

    /**
     * Tire un code numérique de la longueur configurée.
     *
     * random_int() et non rand() : c'est un générateur adapté à la cryptographie.
     * rand() est prévisible — connaissant quelques tirages, on devine les suivants,
     * ce qui suffirait à fabriquer le code d'un autre producteur.
     *
     * Aucun contrôle d'unicité, et c'est VOULU : deux producteurs peuvent très bien
     * recevoir « 12345 », cela n'a aucune importance puisqu'un code n'est valable
     * que pour un couple (producteur, numéro) précis. La table phone_codes, elle,
     * impose une unicité GLOBALE sur 90 000 valeurs — ce qui finit fatalement en
     * collision, et son generateCode() se rappelle alors lui-même sans « return »,
     * donc renvoie quand même le code en collision. On ne reproduit pas ça.
     */
    private function generateCode(): string
    {
        $length = (int) config('otp.length');
        $min = (int) str_pad('1', $length, '0');       // 5 -> 10000
        $max = (int) str_pad('9', $length, '9');       // 5 -> 99999

        return (string) random_int($min, $max);
    }

    /**
     * Le texte du SMS reçu par le producteur.
     *
     * ⚠️ Le numéro Mobile Money y figure EXPRÈS. Le producteur doit pouvoir lire
     * ce qu'il autorise avant de dicter le code : sans ce rappel, il confirmerait
     * un numéro qu'il n'a jamais vu, et la confirmation ne prouverait plus rien.
     *
     * Pas d'accents : les passerelles SMS basculent en encodage UCS-2 dès qu'un
     * caractère non-GSM apparaît, ce qui divise par deux la longueur utile et
     * coupe le message en deux SMS facturés.
     */
    private function message(string $code, string $mobileMoneyPhone): string
    {
        $appName = config('app.name');

        return "[$appName] Code $code pour confirmer le numero Mobile Money "
            . "$mobileMoneyPhone comme destinataire de vos paiements. "
            . "Valable " . (int) config('otp.ttl_minutes') . " minutes. "
            . "Ne le communiquez qu'a l'agent qui vous accompagne.";
    }

    /**
     * Le texte du SMS reçu sur le numéro Mobile Money.
     *
     * Ni nom ni téléphone du producteur : tant que le numéro n'est pas confirmé, il
     * peut appartenir à un inconnu (faute de frappe). Sans accents, comme message().
     */
    private function mobileMoneyMessage(string $code): string
    {
        return '[' . config('app.name') . "] Code $code pour verifier ce numero Mobile Money. "
            . "Donnez-le seulement a l'agent present avec vous. "
            . "Sinon, ignorez ce message.";
    }

    /** La demande la plus récente pour ce couple (producteur, numéro). */
    private function latestFor(Farmer $farmer, string $mobileMoneyPhone): ?OtpVerification
    {
        return OtpVerification::query()
            ->forFarmerAndPhone($farmer->id, $mobileMoneyPhone)
            ->first();
    }

    /**
     * Refuse si ce numéro Mobile Money appartient déjà à un AUTRE producteur.
     *
     * Le « whereKeyNot » est essentiel : re-confirmer SON PROPRE numéro doit
     * rester possible (le producteur peut refaire le parcours, ou changer d'avis
     * puis revenir). Sans cette exclusion, on lui interdirait son propre compte.
     *
     * @throws MobileMoneyPhoneTakenException
     */
    private function guardAgainstTakenNumber(Farmer $farmer, string $mobileMoneyPhone): void
    {
        // On ne regarde que les numéros ACTIFS : un numéro qu'un autre producteur a
        // eu par le passé (désormais INACTIVE) est libre. Seul l'actif d'un autre
        // producteur bloque — c'est lui qui recevrait l'argent.
        $taken = FarmerMobileMoneyNumber::query()
            ->where('phone', '=', $mobileMoneyPhone)
            ->where('status', '=', FarmerMobileMoneyNumber::STATUS_ACTIVE)
            ->where('farmer_id', '!=', $farmer->getKey())
            ->exists();

        if ($taken) {
            throw new MobileMoneyPhoneTakenException();
        }
    }

    /**
     * Refuse d'envoyer si un code vient de partir.
     *
     * @throws OtpThrottledException
     */
    private function guardAgainstFlooding(Farmer $farmer, string $mobileMoneyPhone): void
    {
        $last = $this->latestFor($farmer, $mobileMoneyPhone);

        if ($last === null) {
            return;
        }

        $delay = (int) config('otp.resend_delay_seconds');

        // ⚠️ Carbon::parse() est OBLIGATOIRE ici, et ce n'est pas de la prudence
        // superflue : dans ce projet, « $model->created_at » n'est PAS un objet
        // Carbon mais une CHAÎNE. Le modèle de base (App\Models\Model) définit un
        // accesseur getCreatedAtAttribute() qui reformate la date en texte, et cet
        // accesseur écrase le cast « datetime ». Écrire « $last->created_at->copy() »
        // lève donc « Call to a member function copy() on string ».
        //
        // Le piège vaut pour created_at, updated_at, date et birthday — sur TOUS les
        // modèles de l'application. Nos colonnes à nous (expires_at, verified_at)
        // n'ont pas d'accesseur et restent, elles, de vrais objets Carbon.
        $nextAllowedAt = Carbon::parse($last->created_at)->addSeconds($delay);

        if ($nextAllowedAt->isFuture()) {
            throw new OtpThrottledException(
                max(1, Carbon::now()->diffInSeconds($nextAllowedAt, false))
            );
        }
    }

    /**
     * Refuse d'écrire à un numéro Mobile Money qui vient de recevoir un code.
     *
     * Le contrôle porte sur le NUMÉRO, tous producteurs confondus : ce numéro est
     * une saisie libre, on pourrait sinon harceler un inconnu en changeant de
     * producteur à chaque envoi.
     *
     * @throws OtpThrottledException
     */
    private function guardAgainstFloodingMobileMoney(string $mobileMoneyPhone): void
    {
        $last = OtpVerification::query()
            ->where('mobile_money_phone', '=', $mobileMoneyPhone)
            ->whereNotNull('mobile_money_code_sent_at')
            ->orderByDesc('mobile_money_code_sent_at')
            ->first();

        if ($last === null) {
            return;
        }

        $nextAllowedAt = $last->mobile_money_code_sent_at->copy()
            ->addSeconds((int) config('otp.resend_delay_seconds'));

        if ($nextAllowedAt->isFuture()) {
            throw new OtpThrottledException(
                max(1, Carbon::now()->diffInSeconds($nextAllowedAt, false))
            );
        }
    }

    /**
     * Périme les codes précédents pour ce couple.
     *
     * Demander un nouveau code doit invalider l'ancien : sinon deux codes vivraient
     * en parallèle, et l'un d'eux traînerait dans un SMS déjà lu par-dessus l'épaule
     * de quelqu'un. On ne supprime pas les lignes — elles restent comme trace de ce
     * qui s'est passé.
     *
     * La date est calculée en PHP avec Carbon, jamais avec NOW() : cette fonction
     * ne porte pas le même nom sur MySQL et sur SQL Server.
     */
    private function expirePrevious(Farmer $farmer, string $mobileMoneyPhone): void
    {
        OtpVerification::query()
            ->where('farmer_id', '=', $farmer->id)
            ->where('mobile_money_phone', '=', $mobileMoneyPhone)
            ->where('expires_at', '>', Carbon::now())
            ->update([
                'expires_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ]);
    }
}
