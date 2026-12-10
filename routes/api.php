<?php

use App\Http\Controllers\API\Auth\LoginController;
use App\Http\Controllers\API\Auth\LogoutController;
use App\Http\Controllers\API\Auth\ForgotPasswordController;
use App\Http\Controllers\API\CertificationController;
use App\Http\Controllers\API\ChargementController;
use App\Http\Controllers\API\FarmerArchiveController;
use App\Http\Controllers\API\FarmerController;
use App\Http\Controllers\API\FarmerPayoutController;
use App\Http\Controllers\API\FarmerPhoneController;
use App\Http\Controllers\API\FarmerHashController;
use App\Http\Controllers\API\FeeController;
use App\Http\Controllers\API\MobileMoneyOtpController;
use App\Http\Controllers\API\PhoneCodeController;
use App\Http\Controllers\API\ProducerPayoutStatusController;
use App\Http\Controllers\API\PurchaseController;
use App\Http\Controllers\API\PurchaseItemController;
use App\Http\Controllers\API\RechargementController;
use App\Http\Controllers\API\RechargeRequestController;
use App\Http\Controllers\API\SealedArchiveController;
use App\Http\Controllers\API\SealedController;
use App\Http\Controllers\API\SealedHashController;
use App\Http\Controllers\API\StorageController;
use App\Http\Controllers\API\PaiementController;
use App\Http\Controllers\API\PurchaseSmsController;
use App\Http\Controllers\API\PushController;
use App\Http\Controllers\API\TransactionHistoryController;
use App\Http\Controllers\API\UserController;
use App\Http\Controllers\API\PanelysController;
use App\Http\Controllers\API\YearController;
use App\Http\Controllers\API\PendingPaymentLimitController;
use App\Http\Controllers\API\AgribusinessController;
use App\Http\Controllers\API\BackupController;
use App\Http\Controllers\API\DepotventeController;
use App\Http\Controllers\API\DeviceInfoController;
use App\Http\Controllers\API\RegisterController;
use App\Http\Controllers\API\SimboxController;
use App\Http\Controllers\API\StatsController;
use App\Http\Controllers\API\WebhookController;
use App\Http\Controllers\API\MobileStatisticsController;
use App\Http\Controllers\API\ReclamationController;
use App\Http\Controllers\API\SupportTicketController;
use App\Http\Controllers\API\FarmerSyncController;
use Illuminate\Http\Request;
//use Mail;

use App\Models\AgribusinessSign;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/
use Illuminate\Support\Facades\Redis;

// /api/knowledge-base est déclarée dans routes/web.php (session obligatoire) :
// seule la page de dépannage /support l'appelle (pentest, lot 3).

// Public : appelée par le formulaire d'inscription des coopératives, avant toute
// connexion. Ne révèle qu'un booléen ; débit limité contre l'énumération.
Route::middleware('throttle:20,1')->get("checkSession/{matricule}", function ($matricule) {

    // $agribusinessSign = AgribusinessSign::whereNotIn('matricule', function ($query) {
    //     $query->select('reference')
    //         ->from('agribusinesses');
    // })->get();
    // $matriculeCoop = [];

    // foreach ($agribusinessSign as $key => $item) {
    //     $matriculeCoop[]= $item->matricule;
    // }
    // //dd($matriculeCoop);
    // if(in_array($matricule, $matriculeCoop)){
    //     //dd('yes');
    //     return response()->json(['message'=>'la demande a déjà été soumis', 'checkRequest'=>"ok"]);
    // }



    if (Redis::exists("formCoop:" . $matricule) == 1) {
        return response()->json(true);
    } else {
        return response()->json(false);
    }
});



Route::prefix('v1/')->group(function () {

    // Appelée par Push avec le compte partenaire « panelys », comme update-farmer-phone.
    // Était publique : n'importe qui pouvait changer le KYC d'un producteur (pentest, lot 3).
    Route::post('update-farmer-kyc', [PanelysController::class, 'updateFarmerKyc']);

    // Demande d'adhésion d'une coopérative : publique par nature, mais chaque appel
    // stocke des pièces et envoie des e-mails (pentest, lot 3 ; revue appsec).
    Route::post('register', [RegisterController::class, 'register'])->middleware('throttle:5,10');
    // login.ip : 200 échecs par IP et par heure (pentest V3). Large exprès : les
    // opérateurs mobiles placent beaucoup de TPE derrière une même IP (CGNAT).
    Route::post('login', LoginController::class)->middleware('login.ip:200,60,flag,mobile')->name('login');
    Route::post('logout', LogoutController::class)->name('logout');

    Route::get('me', [UserController::class, 'me']);
    Route::get('simbox', [SimboxController::class, 'me']);

    Route::get('farmers', [FarmerController::class, 'index']);
    // Numéros de TOUS les producteurs de la plateforme, en un fichier zip
    // téléchargé par les TPE (régénéré toutes les heures par « zip:farmer-phones »).
    Route::get('farmers/phones/archive', [FarmerPhoneController::class, 'archive']);
    Route::post('farmers/cards', [FarmerController::class, 'cards']);
    Route::get('farmers-archive', [FarmerArchiveController::class, 'index']);
    Route::get('farmers-hash', [FarmerHashController::class, 'index']);
    Route::get('farmer/{identifier}', [FarmerController::class, 'findByIdentifier']);
    Route::post('farmers-synchronisation', [FarmerController::class, 'syncFarmer']);
    // Pré-enregistrés de la coopérative du délégué : total et places restantes
    // (limite config('cooperatives.prefarmer_limit') − pré-enregistrés en base).
    Route::get('farmers/pre-registrations', [FarmerController::class, 'preRegistrationQuota']);
    //Route::post('update-phone-farmer', [FarmerController::class, 'updatePhoneFarmer']);
    // La signature HMAC posée par Push est vérifiée ici. Le middleware se contente de
    // journaliser les écarts tant que producer-payout.webhook_verify est faux : on ne
    // rejette qu'une fois les journaux propres (voir config/producer-payout.php).
    Route::post('/webhook', [WebhookController::class, 'index'])->middleware('push.webhook.signature');

    Route::get('purchases', [PurchaseController::class, 'index']);
    Route::middleware('custom_rate_limiter_sync')->post('purchase/store', [PurchaseController::class, 'store']); //TOMIGRATE
    Route::post('/purchase', [PurchaseController::class, 'update']);
    Route::middleware(['push.payments.dv', 'custom_rate_limiter_dv'])->post('depotvente/store', [DepotventeController::class, 'store']);
    Route::post('depotvente/sms', [DepotventeController::class, 'storeFromSms']);
    Route::get('depotvente/limite', [DepotventeController::class, 'limite']);
    Route::get('depotvente', [DepotventeController::class, 'index']);

    Route::middleware('custom_rate_limiter_sync')->post('purchase/sms/store', [PurchaseController::class, 'storeFromSms']); //TOMIGRATE
    Route::post('purchase/store-verified', [PurchaseController::class, 'storeVerified']);
    Route::get('purchase/{code}', [PurchaseController::class, 'findByCode']);
    Route::get('purchase/{code}/remove', [PurchaseController::class, 'removeByCode']);
    Route::get('purchase/{id}/user', [PurchaseController::class, 'findUserLastPurchase']);
    Route::get('purchase-item/{code}/{storage}/status', [PurchaseItemController::class, 'status']);
    Route::get('purchase-items', [PurchaseItemController::class, 'archive']);

    // Neutralisée (store() renvoie 400 d'emblée), mais le code derrière déclenche un
    // virement Push : jeton obligatoire au cas où elle serait réactivée (pentest, lot 3).
    Route::middleware(['auth:api', 'custom_rate_limiter'])->post('payment-offline-purchase', [PurchaseSmsController::class, 'store']); //TOMIGRATE

    Route::get('demandes-chargements', [ChargementController::class, 'index']);
    Route::post('demandes-chargements/store', [ChargementController::class, 'store']); //TOMIGRATE

    Route::get('payment-failed', [PaiementController::class, 'failed']);
    Route::middleware('throttle:payment-retry')->post('payment-retry', [PaiementController::class, 'retry']); //TOMIGRATE

    // Dépôt producteur + transfert mobile money automatique (Panelys)
    Route::get('farmer-payouts', [FarmerPayoutController::class, 'index']);
    Route::post('farmer-payouts', [FarmerPayoutController::class, 'store']);
    Route::get('farmer-payouts/{id}', [FarmerPayoutController::class, 'show']);
    Route::post('farmer-payouts/{id}/retry', [FarmerPayoutController::class, 'retry']);

    Route::get('storages', [StorageController::class, 'index']);
    Route::post('recharge/request', [RechargeRequestController::class, 'create']); //TOMIGRATE

    Route::get('scelles', [SealedController::class, 'index']);
    Route::get('scelles-archive', [SealedArchiveController::class, 'index']);
    Route::get('scelles-series', [SealedArchiveController::class, 'series']);
    Route::get('scelles-series/infos', [SealedArchiveController::class, 'infos']);
    Route::get('scelles-hash', [SealedHashController::class, 'index']);
    Route::get('scelles/used', [SealedController::class, 'used']);

    Route::get('phone-code/{phone}', [PhoneCodeController::class, 'create']);
    Route::post('phone-code/verify', [PhoneCodeController::class, 'verify']); //TOMIGRATE

    /**
     * Confirmation d'un numéro Mobile Money par code SMS.
     *
     * Appelées par le mobile quand le numéro saisi par le délégué DIFFÈRE de celui
     * du producteur : on envoie un code au numéro saisi, le producteur le dicte, et
     * l'achat ne peut partir vers ce numéro qu'une fois le code confirmé.
     *
     * ⚠️ Ce groupe « v1/ » ne porte AUCUN middleware d'authentification : c'est
     * MobileMoneyOtpController qui déclare auth:api dans son constructeur. Ne
     * partez pas du principe qu'une route d'ici est protégée — vérifiez toujours
     * le contrôleur.
     */
    Route::post('mobile-money/otp/send', [MobileMoneyOtpController::class, 'send']);
    Route::post('mobile-money/otp/send-mobile-money', [MobileMoneyOtpController::class, 'sendToMobileMoney']);
    Route::post('mobile-money/otp/verify', [MobileMoneyOtpController::class, 'verify']);
    Route::post('mobile-money/otp/verify-mobile-money', [MobileMoneyOtpController::class, 'verifyMobileMoney']);

    /**
     * Le barème des frais — l'information affichée au délégué et au producteur
     * avant de valider un achat : frais Mobile Money et frais carte push.
     * Purement indicatif : rien n'est prélevé.
     *
     * Le mobile le garde en local (avec la « version » renvoyée) pour pouvoir
     * l'afficher HORS LIGNE — le cas normal en brousse.
     *
     * ⚠️ Même remarque que pour l'OTP juste au-dessus : c'est le contrôleur qui
     * porte auth:api, pas ce groupe de routes.
     */
    Route::get('fees', [FeeController::class, 'index']);

    /**
     * Le paiement producteur est-il ouvert, et par quel opérateur Mobile Money ?
     *
     * ⚠️ Même remarque : c'est le contrôleur qui porte auth:api, pas ce groupe.
     *
     * L'état est poussé par Push via le webhook producer_payout.availability_changed
     * (voir WebhookController) ; cet endpoint le sert à l'application mobile et va le
     * relire à la source quand la copie locale est trop vieille.
     */
    Route::get('producer-payout-status', [ProducerPayoutStatusController::class, 'index']);

    Route::get('balance', [PushController::class, 'balance']);
    Route::post('transfer', [PushController::class, 'transfer']); //TOMIGRATE

    Route::get('certifications', [CertificationController::class, 'index']);

    Route::get('years', [YearController::class, 'index']);

    // Limite de paiements en attente par campagne en cours (years.pending_payments_limit),
    // que l'application mobile ne doit pas dépasser. null = pas de limite.
    // ⚠️ auth:api est porté par le contrôleur, pas par ce groupe.
    Route::get('pending-payment-limits', [PendingPaymentLimitController::class, 'index']);

    /**
     * Forgot password
     */
    Route::post('password/forgot', [ForgotPasswordController::class, 'forgot']);

    /**
     * Change password
     */
    Route::post('password/change', [ForgotPasswordController::class, 'change']);

    /**
     * New password
     */
    Route::post('password/reset', [ForgotPasswordController::class, 'reset']);

    Route::post('update-farmer-phone', [PanelysController::class, 'updatePhoneNumber']);

    Route::get('purchases-sidore', [TransactionHistoryController::class, 'sidore']);

    Route::get('transactions-sidore', [TransactionHistoryController::class, 'transactions']);
    Route::get('transactions-sans-sacs-sidore', [TransactionHistoryController::class, 'sansSacs']);
    Route::get('transactions-sidore/sacs', [TransactionHistoryController::class, 'sacs']);


    Route::get('agribusinesses', [AgribusinessController::class, 'index']);
    Route::post('update-pos-id', [AgribusinessController::class, 'updatePosId']);
    Route::post('create-coop', [AgribusinessController::class, 'createAgribusiness']);
    Route::post('agribusinesses/{agribusiness_id}/sealeds', [AgribusinessController::class, 'bulkCreateSealeds']);
    Route::get('agribusiness/sealeds', [AgribusinessController::class, 'getAgribusinessSealeds']);

    Route::post('create-delegue', [UserController::class, 'createDelegue']);
    Route::post('update-status-rechargement', [RechargementController::class, 'updateStatus']);
    Route::post('update-delegue', [UserController::class, 'updateDelegue']);
    Route::post('toggle-delegate-status', [UserController::class, 'toggleDelegateStatus']);
    Route::post('status-coop', [AgribusinessController::class, 'disabledAgribusiness']);

    Route::get('chargements-sidore', [ChargementController::class, 'sidore']);
    Route::get('chargements-items-sidore', [ChargementController::class, 'items']);
    Route::get('chargements/{reference}/refresh', [ChargementController::class, 'refresh']);
    Route::post('/chargements/{reference}/change-status', [ChargementController::class, 'changeStatus']);

    Route::get('/ping', function (Request $request) {

        return response()->json([
            'code' => 200,
            'message' => 'pong',
            'date-time-app' => $request->header('date-time-app')
        ]);
    });

    // mobile-statistics* : déclarées dans routes/web.php (session obligatoire), à
    // côté de l'écran KPI du back-office, leur seul appelant (pentest, lot 3).

    // Reclamation routes
    Route::get('reclamations', [ReclamationController::class, 'index']);
    Route::post('reclamations', [ReclamationController::class, 'store']);
    Route::get('reclamations/types', [ReclamationController::class, 'types']);
    Route::get('reclamations/{id}', [ReclamationController::class, 'show']);

    // Device info routes
    Route::post('device-info', [DeviceInfoController::class, 'store']);
    Route::get('device-info', [DeviceInfoController::class, 'index']);
    Route::get('device-info/{id}', [DeviceInfoController::class, 'show']);

    // Support Ticket routes : application Support Call center. Étaient publiques
    // (lecture, modification, suppression sans connexion) : jeton obligatoire et
    // réservées aux agents désignés et aux développeurs (pentest, lot 3).
    Route::prefix('support-tickets')->middleware(['auth:api', 'support.agent'])->group(function () {
        Route::get('/', [SupportTicketController::class, 'index']);
        Route::post('/', [SupportTicketController::class, 'store']);
        Route::get('/statistics', [SupportTicketController::class, 'statistics']);
        Route::get('/{id}', [SupportTicketController::class, 'show']);
        Route::put('/{id}', [SupportTicketController::class, 'update']);
        Route::delete('/{id}', [SupportTicketController::class, 'destroy']);
        Route::patch('/{id}/status', [SupportTicketController::class, 'updateStatus']);
        Route::delete('/{ticketId}/attachments/{attachmentId}', [SupportTicketController::class, 'deleteAttachment']);
    });

    // Backup routes
    Route::middleware('auth:api')->prefix('backups')->group(function () {
        Route::post('/', [BackupController::class, 'store']);
        Route::get('/', [BackupController::class, 'index']);
        Route::get('/user/{userId}', [BackupController::class, 'listByUser']);
        Route::get('/{id}', [BackupController::class, 'show']);
    });

    // Farmer Sync routes
    Route::prefix('farmer-sync')->middleware('auth:api')->group(function () {
        Route::post('/upload', [FarmerSyncController::class, 'upload']);
        Route::get('/status/{id}', [FarmerSyncController::class, 'status']);
        Route::get('/list', [FarmerSyncController::class, 'list']);
        Route::post('/cancel/{id}', [FarmerSyncController::class, 'cancel']);
        Route::delete('/{id}', [FarmerSyncController::class, 'delete']);
    });
});
