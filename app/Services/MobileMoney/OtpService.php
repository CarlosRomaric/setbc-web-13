<?php

namespace App\Services\MobileMoney;

use App\Models\Farmer;
use App\Models\OtpVerification;
use App\Models\User;
use App\Services\Sms\SmsGateway;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;

/**
 * ============================================================================
 *  TOUTE LA LOGIQUE DE L'OTP MOBILE MONEY, À UN SEUL ENDROIT
 * ============================================================================
 *
 * Un délégué saisit un numéro Mobile Money qui n'est pas celui du producteur.
 * Avant qu'un franc ne parte vers ce numéro, il faut la preuve que le producteur
 * le contrôle. Cette classe orchestre cette preuve :
 *
 *   send()             -> tire un code, l'envoie par SMS, l'enregistre haché
 *   verify()           -> le producteur a dicté le code : est-il le bon ?
 *   authorizationFor() -> « ce numéro a-t-il été confirmé ? » (posée par l'achat)
 *   consume()          -> l'achat a utilisé la confirmation : elle est éteinte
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
    public function __construct(private SmsGateway $sms)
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
     * @throws OtpThrottledException            si un code vient déjà d'être envoyé
     * @throws \App\Services\Sms\SmsGatewayException si le SMS n'a pas pu partir
     */
    public function send(Farmer $farmer, string $mobileMoneyPhone, User $delegate): OtpVerification
    {
        $this->guardAgainstFlooding($farmer, $mobileMoneyPhone);

        $code = $this->generateCode();

        // 1. Le SMS d'abord : s'il ne part pas, une exception remonte et rien
        //    n'est écrit.
        $this->sms->send($mobileMoneyPhone, $this->message($code));

        // 2. Le SMS est parti : le code précédent n'a plus lieu d'être. On le fait
        //    expirer plutôt que de le supprimer — une preuve ne s'efface pas, elle
        //    se périme.
        $this->expirePrevious($farmer, $mobileMoneyPhone);

        // 3. Et on enregistre le nouveau. « Hash::make » applique bcrypt : la base
        //    ne contient donc pas le code, mais une empreinte dont on ne peut pas
        //    le déduire. Une fuite de la base ne donne aucun code utilisable —
        //    contrairement à la table phone_codes, où ils sont en clair.
        return OtpVerification::create([
            'farmer_id' => $farmer->id,
            'farmer_phone' => $farmer->phone,
            'mobile_money_phone' => $mobileMoneyPhone,
            'code_hash' => Hash::make($code),
            'expires_at' => Carbon::now()->addMinutes((int) config('otp.ttl_minutes')),
            'attempts' => 0,
            'created_by' => $delegate->id,
        ]);
    }

    // ------------------------------------------------------------------------
    // VÉRIFICATION
    // ------------------------------------------------------------------------

    /**
     * Le producteur a dicté un code au délégué : est-ce le bon ?
     *
     * L'ordre des contrôles compte, lui aussi : on regarde d'abord si le code est
     * mort (essais épuisés, expiré) AVANT de le comparer. Sans ça, un attaquant
     * pourrait continuer d'essayer des codes sur une ligne déjà condamnée.
     */
    public function verify(Farmer $farmer, string $mobileMoneyPhone, string $code): OtpResult
    {
        $otp = $this->latestFor($farmer, $mobileMoneyPhone);

        if ($otp === null) {
            return OtpResult::notFound();
        }

        $maxAttempts = (int) config('otp.max_attempts');

        if ($otp->attemptsLeft($maxAttempts) === 0) {
            return OtpResult::maxAttempts();
        }

        if ($otp->isExpired()) {
            return OtpResult::expired();
        }

        // Un code déjà consommé par un achat ne peut pas resservir. Sans ce
        // contrôle, une seule confirmation autoriserait une série de paiements —
        // le défaut exact de phone_codes, dont le code n'est jamais consommé.
        if ($otp->isConsumed()) {
            return OtpResult::notFound();
        }

        // L'essai est décompté AVANT de savoir s'il est bon : sinon, il suffirait
        // d'essayer indéfiniment tant qu'on se trompe. C'est le compteur qui rend
        // un code à 5 chiffres acceptable (3 chances sur 90 000).
        $otp->increment('attempts');

        // La comparaison se fait EN PHP, jamais en SQL. Deux raisons : le code
        // n'existe qu'en version hachée en base (donc « where code = ? » ne
        // trouverait rien), et Hash::check compare en temps constant, ce qui ne
        // laisse pas deviner le code par la durée des réponses. Accessoirement,
        // cela rend la collation de SQL Server (sensible ou non à la casse) sans
        // aucun effet sur la sécurité.
        if (! Hash::check($code, $otp->code_hash)) {
            return OtpResult::invalid($otp->fresh()->attemptsLeft($maxAttempts));
        }

        $otp->verified_at = Carbon::now();
        $otp->save();

        return OtpResult::valid();
    }

    // ------------------------------------------------------------------------
    // CE QUE L'ACHAT VIENT DEMANDER
    // ------------------------------------------------------------------------

    /**
     * « Ce numéro a-t-il été confirmé par le producteur, et puis-je m'en servir ? »
     *
     * C'est la question que PurchaseController::store posera avant de laisser
     * partir un paiement vers un numéro qui n'est pas celui du producteur. Renvoie
     * la confirmation utilisable, ou null s'il n'y en a pas.
     *
     * Toute la règle tient dans authorizesPayment() : confirmé, non consommé, non
     * expiré.
     */
    public function authorizationFor(Farmer $farmer, string $mobileMoneyPhone): ?OtpVerification
    {
        $otp = $this->latestFor($farmer, $mobileMoneyPhone);

        return ($otp !== null && $otp->authorizesPayment()) ? $otp : null;
    }

    /**
     * L'achat s'est servi de cette confirmation : elle est éteinte.
     *
     * Renvoie false si quelqu'un a été plus rapide — c'est-à-dire si la
     * confirmation avait déjà été consommée entre-temps. La mise à jour est
     * CONDITIONNELLE (« where purchase_reference is null ») et c'est le point
     * essentiel : c'est la base de données qui arbitre, en une seule opération
     * atomique. Deux requêtes simultanées ne peuvent donc pas consommer le même
     * OTP — la seconde verra zéro ligne modifiée. Un « if (déjà consommé) » en PHP
     * suivi d'un « save() » laisserait, lui, une fenêtre entre les deux.
     */
    public function consume(OtpVerification $otp, string $purchaseReference): bool
    {
        $updated = OtpVerification::query()
            ->where('id', '=', $otp->id)
            ->whereNull('purchase_reference')
            ->update([
                'purchase_reference' => $purchaseReference,
                'updated_at' => Carbon::now(),
            ]);

        return $updated === 1;
    }

    // ------------------------------------------------------------------------
    // ROUAGES INTERNES
    // ------------------------------------------------------------------------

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

    private function message(string $code): string
    {
        $appName = config('app.name');

        return "[$appName] Code de confirmation de votre numero Mobile Money : $code. "
            . "Valable " . (int) config('otp.ttl_minutes') . " minutes. "
            . "Ne le communiquez qu'a l'agent qui vous accompagne.";
    }

    /** La demande la plus récente pour ce couple (producteur, numéro). */
    private function latestFor(Farmer $farmer, string $mobileMoneyPhone): ?OtpVerification
    {
        return OtpVerification::query()
            ->forFarmerAndPhone($farmer->id, $mobileMoneyPhone)
            ->first();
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
            ->whereNull('purchase_reference')
            ->where('expires_at', '>', Carbon::now())
            ->update([
                'expires_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ]);
    }
}
