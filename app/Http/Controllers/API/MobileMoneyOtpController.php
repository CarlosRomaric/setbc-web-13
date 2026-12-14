<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\MobileMoney\SendOtpRequest;
use App\Http\Requests\MobileMoney\VerifyOtpRequest;
use App\Models\Farmer;
use App\Services\Farmer\PurchaseFarmerResolver;
use App\Models\OtpVerification;
use App\Services\MobileMoney\MobileMoneyCodeNotNeededException;
use App\Services\MobileMoney\MobileMoneyPhoneTakenException;
use App\Services\MobileMoney\OtpNotPendingException;
use App\Services\MobileMoney\OtpResult;
use App\Services\MobileMoney\OtpService;
use App\Services\MobileMoney\SentOtp;
use App\Services\MobileMoney\OtpThrottledException;
use App\Services\Sms\SmsGatewayException;
use Illuminate\Http\JsonResponse;

/**
 * ============================================================================
 *  LES QUATRE PORTES D'ENTRÉE DE LA CONFIRMATION MOBILE MONEY
 * ============================================================================
 *
 * Le délégué saisit le numéro Mobile Money que le producteur veut utiliser. Avant
 * qu'un franc ne parte, on veut la preuve que le PRODUCTEUR l'a bien désigné :
 *
 *   POST /api/v1/mobile-money/otp/send    -> un code part par SMS au TÉLÉPHONE
 *                                            DU PRODUCTEUR (farmers.phone)
 *   POST /api/v1/mobile-money/otp/send-mobile-money
 *                                         -> un SECOND code part au numéro Mobile
 *                                            Money saisi, en plus du premier
 *   POST /api/v1/mobile-money/otp/verify  -> le code du PRODUCTEUR est-il bon ?
 *   POST /api/v1/mobile-money/otp/verify-mobile-money
 *                                         -> le code du numéro MOBILE MONEY est-il bon ?
 *
 * Quand tous les codes attendus sont bons (« confirmed » : true), le numéro devient
 * le numéro Mobile Money ACTIF du producteur (table farmer_mobile_money_numbers).
 *
 * ⚠️ Le code du numéro Mobile Money ne suffit JAMAIS à lui seul : cela ne prouverait
 * que la détention d'une SIM, pas l'accord du producteur. Voir OtpService.
 *
 * Ce contrôleur ne DÉCIDE rien. Il lit une requête, pose la question à OtpService,
 * et traduit la réponse en JSON. Toute la logique — génération, hachage,
 * expiration, essais — vit dans le service, où elle se teste sans HTTP.
 */
class MobileMoneyOtpController extends Controller
{
    /**
     * ⚠️ CETTE LIGNE EST LA SÉCURITÉ DE L'ENDPOINT, NE LA SUPPRIMEZ PAS.
     *
     * Dans routes/api.php, le groupe « v1/ » ne porte AUCUN middleware
     * d'authentification : chaque contrôleur doit le déclarer lui-même. C'est
     * inhabituel, et c'est un piège — l'oublier ne provoque aucune erreur, aucun
     * avertissement. L'endpoint devient simplement public, et n'importe qui sur
     * Internet peut faire envoyer des SMS à n'importe quel numéro, aux frais de la
     * plateforme.
     *
     * Un test le vérifie : MobileMoneyOtpSendTest::test_un_appel_non_authentifie_est_refuse.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    // ------------------------------------------------------------------------
    // ENVOI
    // ------------------------------------------------------------------------

    public function send(SendOtpRequest $request, OtpService $service): JsonResponse
    {
        // ⚠️ validated() et SURTOUT PAS get() — le piège nous a déjà mordus.
        //
        // prepareForValidation() nettoie le numéro (« +2250700000001 » devient
        // « 0700000001 ») via merge(), qui écrit dans la source d'entrée JSON. Or
        // $request->get() ne lit PAS cette source : il lit le sac de paramètres figé
        // à la création de la requête. Résultat : la validation voyait bien le
        // numéro normalisé et l'acceptait, pendant que le contrôleur récupérait le
        // « +225… » d'origine — et cherchait un OTP pour un numéro qui n'existait
        // nulle part. Un 404 incompréhensible, sur un parcours parfaitement correct.
        //
        // validated() ne peut renvoyer que ce qui est passé par les règles, donc
        // toujours la version nettoyée.
        $data = $request->validated();

        $farmer = $this->findFarmer($data['phone']);

        if ($farmer === null) {
            return $this->error('FARMER_NOT_FOUND', 'Ce producteur est introuvable.', 404);
        }

        try {
            $sent = $service->send(
                $farmer,
                $data['mobile_money_phone'],
                $request->user()
            );
        } catch (OtpThrottledException $e) {
            // 429 « trop de requêtes » : le mobile peut griser son bouton et
            // afficher un décompte, plutôt que de laisser marteler.
            return $this->error(
                'RESEND_THROTTLED',
                $e->getMessage(),
                429,
                ['retry_after' => $e->retryAfter]
            );
        } catch (MobileMoneyPhoneTakenException $e) {
            // 409 « conflit » : la demande est bien formée, mais elle se heurte à
            // l'état actuel des données — ce numéro appartient à quelqu'un d'autre.
            // Aucun SMS n'a été envoyé.
            return $this->error('MOBILE_MONEY_PHONE_TAKEN', $e->getMessage(), 409);
        } catch (SmsGatewayException $e) {
            // Le SMS n'est PAS parti, et on le dit. C'est tout l'intérêt d'avoir
            // une passerelle qui lève une exception au lieu de l'enterrer dans un
            // log : sans cela, on répondrait « code envoyé » et le délégué
            // attendrait, avec le producteur, un SMS qui n'arrivera jamais.
            //
            // 502 et non 500 : ce n'est pas nous qui sommes en panne, c'est le
            // service en amont.
            return $this->error(
                'SMS_SEND_FAILED',
                "L'envoi du SMS a échoué. Veuillez réessayer dans un instant.",
                502
            );
        }

        return response()->json([
            'success' => true,
            // ⚠️ On annonce le téléphone DU PRODUCTEUR, car c'est là que le code
            // est parti — et non le numéro Mobile Money saisi. Afficher ce dernier
            // ferait attendre le délégué devant le mauvais téléphone.
            'message' => "Un code à " . (int) config('otp.length') . " chiffres a été envoyé au "
                . "{$farmer->phone} (téléphone du producteur). Demandez-le-lui.",
            'data' => $this->sendPayload($sent),
        ], 200);
    }

    /** Le second code, envoyé au numéro Mobile Money. À appeler APRÈS send(). */
    public function sendToMobileMoney(SendOtpRequest $request, OtpService $service): JsonResponse
    {
        // validated() et pas get() : voir l'explication dans send().
        $data = $request->validated();

        $farmer = $this->findFarmer($data['phone']);

        if ($farmer === null) {
            return $this->error('FARMER_NOT_FOUND', 'Ce producteur est introuvable.', 404);
        }

        try {
            $sent = $service->sendToMobileMoney($farmer, $data['mobile_money_phone'], $request->user());
        } catch (OtpNotPendingException $e) {
            return $this->error(OtpResult::NOT_FOUND, $e->getMessage(), 404);
        } catch (MobileMoneyCodeNotNeededException $e) {
            return $this->error('MOBILE_MONEY_OTP_NOT_NEEDED', $e->getMessage(), 409);
        } catch (MobileMoneyPhoneTakenException $e) {
            return $this->error('MOBILE_MONEY_PHONE_TAKEN', $e->getMessage(), 409);
        } catch (OtpThrottledException $e) {
            return $this->error('RESEND_THROTTLED', $e->getMessage(), 429, ['retry_after' => $e->retryAfter]);
        } catch (SmsGatewayException $e) {
            return $this->error(
                'SMS_SEND_FAILED',
                "L'envoi du SMS a échoué. Veuillez réessayer dans un instant.",
                502
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Un code à ' . (int) config('otp.length') . ' chiffres a été envoyé au '
                . "{$data['mobile_money_phone']} (numéro Mobile Money).",
            // Renvoyer ce code ne redonne pas d'essais : on annonce ce qu'il en
            // reste vraiment, pas le maximum.
            'data' => array_merge($this->sendPayload($sent), [
                'attempts_left' => $sent->verification->mobileMoneyAttemptsLeft((int) config('otp.max_attempts')),
            ]),
        ], 200);
    }

    // ------------------------------------------------------------------------
    // VÉRIFICATION
    // ------------------------------------------------------------------------

    /** Le code reçu sur le téléphone du PRODUCTEUR. */
    public function verify(VerifyOtpRequest $request, OtpService $service): JsonResponse
    {
        return $this->check(
            $request,
            [$service, 'verify'],
            'Code du producteur correct. Saisissez maintenant le code reçu sur le numéro Mobile Money.'
        );
    }

    /** Le code reçu sur le numéro MOBILE MONEY. */
    public function verifyMobileMoney(VerifyOtpRequest $request, OtpService $service): JsonResponse
    {
        return $this->check(
            $request,
            [$service, 'verifyMobileMoney'],
            'Code du numéro Mobile Money correct. Saisissez maintenant le code reçu par le producteur.'
        );
    }

    /** @param string $pendingMessage affiché quand ce code est bon mais que l'autre manque encore */
    private function check(VerifyOtpRequest $request, callable $verify, string $pendingMessage): JsonResponse
    {
        // validated() et pas get() : voir l'explication dans send().
        $data = $request->validated();

        $farmer = $this->findFarmer($data['phone']);

        if ($farmer === null) {
            return $this->error('FARMER_NOT_FOUND', 'Ce producteur est introuvable.', 404);
        }

        try {
            $result = $verify($farmer, $data['mobile_money_phone'], $data['code']);
        } catch (MobileMoneyCodeNotNeededException $e) {
            return $this->error('MOBILE_MONEY_OTP_NOT_NEEDED', $e->getMessage(), 409);
        } catch (MobileMoneyPhoneTakenException $e) {
            // Le numéro a été rattaché à un autre producteur entre l'envoi et la
            // vérification : on refuse sans consommer d'essai.
            return $this->error('MOBILE_MONEY_PHONE_TAKEN', $e->getMessage(), 409);
        }

        if ($result->isValid()) {
            return response()->json([
                'success' => true,
                'message' => $result->confirmed
                    ? 'Numéro Mobile Money confirmé et enregistré pour ce producteur. '
                        . 'Le paiement peut se poursuivre.'
                    : $pendingMessage,
                'data' => [
                    // Le numéro NORMALISÉ : c'est celui que le mobile devra
                    // transmettre à l'achat, et il doit être identique à celui que
                    // nous avons enregistré. Renvoyer la saisie brute inviterait le
                    // mobile à nous repasser un « +225… » qui ne correspondrait à
                    // aucune confirmation.
                    'mobile_money_phone' => $data['mobile_money_phone'],
                    // false : ce code est bon, mais l'autre reste à vérifier. Le
                    // mobile ne doit pas lancer l'achat.
                    'confirmed' => $result->confirmed,
                ],
            ], 200);
        }

        return $this->error(
            $result->code,
            $this->messageFor($result),
            $this->statusFor($result),
            in_array($result->code, [
                OtpResult::INVALID,
                OtpResult::MOBILE_MONEY_INVALID,
                OtpResult::MOBILE_MONEY_NOT_SENT,
            ], true) ? ['attempts_left' => $result->attemptsLeft] : []
        );
    }

    // ------------------------------------------------------------------------
    // ROUAGES
    // ------------------------------------------------------------------------

    /**
     * Retrouve le producteur par son numéro de téléphone.
     *
     * Pourquoi le numéro et non le matricule ? Parce que l'équipe mobile a demandé
     * à ne plus transporter le matricule dans ces deux appels.
     *
     * ⚠️ farmers.phone n'est PAS unique en prod (l'index n'est pas appliqué). En
     * particulier, un producteur pré-enregistré (kyc '-2') peut avoir une fiche
     * carte au même numéro : on confirme alors le numéro sur la fiche carte, celle
     * que retiendra l'achat (voir PurchaseFarmerResolver).
     *
     * ⚠️ Le numéro reçu est déjà normalisé par prepareForValidation(). Ne cherchez
     * jamais avec la saisie brute : « +2250500000000 » ne correspond à aucune ligne
     * de farmers.phone, qui stocke des numéros à 10 chiffres.
     */
    private function findFarmer(string $phone): ?Farmer
    {
        return PurchaseFarmerResolver::resolve(Farmer::query()->where('phone', '=', $phone)->first());
    }

    /**
     * La date d'expiration, en ISO 8601, formatée EXPLICITEMENT.
     *
     * ⚠️ Ne renvoyez jamais « $otp->expires_at » directement dans un JSON. Le
     * modèle de base (App\Models\Model) redéfinit serializeDate() ainsi :
     *
     *     config('database.default') == 'mysql' ? 'Y-m-d H:i:s' : 'Ymd H:i'
     *
     * Or ce projet tourne sur MySQL en local et sur SQL Server en qualité et en
     * production. La même réponse d'API renverrait donc « 2026-07-16 10:15:00 »
     * chez nous et « 20260716 10:15 » en production : le parseur du mobile
     * marcherait en développement et casserait en production — le pire moment pour
     * s'en apercevoir.
     *
     * En formatant ici, la réponse ne dépend plus du moteur de base de données.
     */
    /**
     * Le bloc « data » de la réponse d'envoi.
     *
     * ⚠️ LE CODE N'Y FIGURE QUE POUR LES TESTS, ET JAMAIS EN PRODUCTION.
     *
     * Le principe d'un OTP est qu'il voyage par un canal SÉPARÉ — le SMS, reçu
     * par le seul producteur. C'est ce qui prouve qu'il est présent et d'accord.
     * S'il figure aussi dans cette réponse, l'application du délégué l'a
     * directement : le délégué peut confirmer seul un numéro Mobile Money, y
     * compris le sien, et détourner le paiement d'un producteur qui n'aura rien
     * reçu ni rien su.
     *
     * D'où DEUX conditions, pas une :
     *
     *   1. le réglage otp.expose_code (OTP_EXPOSE_CODE dans le .env) ;
     *   2. un environnement qui n'est PAS la production — OU un serveur dont
     *      l'APP_URL figure dans RECETTE_HOSTS.
     *
     * Pourquoi l'exception RECETTE_HOSTS : le serveur de QA (qaccc) tourne avec
     * APP_ENV=production, et changer APP_ENV y modifierait d'autres
     * comportements (Telescope, Horizon, e-mails…). La liste est écrite ICI, dans
     * le code, et non dans le .env : pour l'étendre il faut un commit, pas une
     * ligne de configuration. On lit l'APP_URL de la configuration, jamais l'hôte
     * de la requête : l'en-tête Host est fourni par le client, qui pourrait
     * envoyer « qaccc.setbc.ci » à la production.
     *
     * La seconde ne se contourne pas par un .env. Poser OTP_EXPOSE_CODE=true sur
     * le serveur de production — par erreur, par copie d'un .env de QA — ne
     * suffirait pas à faire sortir le code. C'est exactement le genre d'erreur
     * qui arrive, et le genre dont on ne s'aperçoit jamais : la réponse
     * contiendrait un champ de plus, rien ne planterait, et le dispositif serait
     * vidé de son sens en silence.
     *
     * Deux tests fixent les deux conditions (MobileMoneyOtpSendTest).
     */
    private function sendPayload(SentOtp $sent): array
    {
        $payload = [
            'expires_at' => $this->isoDate($sent->verification),
            'attempts_left' => (int) config('otp.max_attempts'),
        ];

        if (config('otp.expose_code') && $this->exposureAllowedHere()) {
            $payload['otp_code'] = $sent->plainCode;
        }

        return $payload;
    }

    /**
     * Serveurs de recette où le code peut sortir même avec APP_ENV=production.
     * Ne JAMAIS y ajouter un hôte de production (setbc.ci, prodccc…).
     */
    private const RECETTE_HOSTS = ['qaccc.setbc.ci'];

    private function exposureAllowedHere(): bool
    {
        if (! app()->environment('production')) {
            return true;
        }

        $host = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));

        return in_array($host, self::RECETTE_HOSTS, true);
    }

    private function isoDate(OtpVerification $otp): string
    {
        return $otp->expires_at->toIso8601String();
    }

    private function statusFor(OtpResult $result): int
    {
        // Chaque motif a son propre code HTTP : le mobile peut brancher dessus
        // sans lire le texte du message.
        switch ($result->code) {
            case OtpResult::MAX_ATTEMPTS:
                return 429;   // trop d'essais : ce n'est plus une erreur de saisie
            case OtpResult::NOT_FOUND:
                return 404;   // aucune demande en cours pour ce couple
            default:
                return 422;   // code faux ou périmé : la saisie est en cause
        }
    }

    private function messageFor(OtpResult $result): string
    {
        switch ($result->code) {
            case OtpResult::EXPIRED:
                return 'Ce code a expiré. Demandez un nouveau code au producteur.';
            case OtpResult::MAX_ATTEMPTS:
                return "Trop d'essais incorrects. Demandez un nouveau code.";
            case OtpResult::NOT_FOUND:
                return "Aucun code n'est en cours pour ce numéro. Envoyez-en un d'abord.";
            case OtpResult::MOBILE_MONEY_INVALID:
                return 'Le code reçu sur le numéro Mobile Money est incorrect. '
                    . "Il vous reste {$result->attemptsLeft} essai(s).";
            case OtpResult::MOBILE_MONEY_NOT_SENT:
                return "Aucun code n'a été envoyé au numéro Mobile Money. Envoyez-en un d'abord.";
            default:
                return "Le code saisi est incorrect. Il vous reste {$result->attemptsLeft} essai(s).";
        }
    }

    /** La forme UNIQUE de toutes nos erreurs — voir MobileMoneyRequest. */
    private function error(string $code, string $message, int $status, array $extra = []): JsonResponse
    {
        return response()->json(array_merge([
            'success' => false,
            'error_code' => $code,
            'message' => $message,
        ], $extra), $status);
    }
}
