<?php

    use Illuminate\Support\Facades\Route;
    use App\Http\Controllers\Admin\AdgController;
    use App\Http\Controllers\Admin\LotController;
    use App\Http\Controllers\Admin\PlotController;
    use App\Http\Controllers\Admin\RoleController;
    use App\Http\Controllers\Admin\UserController;
    use App\Http\Controllers\Admin\YearController;
    use App\Http\Controllers\Admin\AlertController;
    use App\Http\Controllers\Admin\BuyerController;
    use App\Http\Controllers\Admin\CooperativeSignupController;
    use App\Http\Controllers\Admin\DepartementController;
    use App\Http\Controllers\Admin\LoginController;
    use App\Http\Controllers\Admin\PasswordController;
    use App\Http\Controllers\Admin\StatsController;
    use App\Http\Controllers\API\AnalystController;
    use App\Http\Controllers\Admin\FarmerController;
    use App\Http\Controllers\Admin\LogoutController;
    use App\Http\Controllers\Admin\SimboxController;
    use App\Http\Controllers\Admin\DelegueController;
    use App\Http\Controllers\Admin\PisteurController;
    use App\Http\Controllers\Admin\ProfileController;
    use App\Http\Controllers\Admin\StorageController;
    use App\Http\Controllers\Admin\FarmerKoController;
    use App\Http\Controllers\Admin\PurchaseController;
    use App\Http\Controllers\Admin\UserRoleController;
    use App\Http\Controllers\Admin\DashboardController;
    use App\Http\Controllers\Admin\ChargementController;
    use App\Http\Controllers\Admin\DelegationController;
    use App\Http\Controllers\Admin\DepotventeController;
    use App\Http\Controllers\Admin\MagasinierController;
    use App\Http\Controllers\Admin\PermissionController;
    use App\Http\Controllers\Admin\DelegueSaveController;
    use App\Http\Controllers\Admin\SpeculationController;
    use App\Http\Controllers\Admin\AgribusinessController;
    use App\Http\Controllers\Admin\FarmerImportController;
    use App\Http\Controllers\Admin\RechargementController;
    use App\Http\Controllers\Admin\CertificationController;
    use App\Http\Controllers\Admin\ResetPasswordController;
    use App\Http\Controllers\Admin\ChargementItemController;
    use App\Http\Controllers\Admin\PaiementFailedController;
    use App\Http\Controllers\Admin\RechargeRequestController;
    use App\Http\Controllers\Admin\TpeController;
    use App\Http\Controllers\Admin\BackupController as AdminBackupController;
    use App\Http\Controllers\Admin\MonitoringDashboardController;
    use App\Http\Controllers\Admin\KpiStatisticsController;
    use App\Http\Controllers\Admin\PosAlertActivityController;
    use App\Http\Controllers\Admin\SealedActivityController;
    use App\Http\Controllers\OpenAIController;

    use App\Http\Controllers\Tools\AuthentificationLogController;
    use App\Http\Controllers\ReclamationController;
    use App\Http\Controllers\ScoringDashboardController;
    use App\Http\Controllers\FarmerScoringDashboardController;
    use App\Http\Controllers\ExportActivitiesController;
    use App\Http\Controllers\CooperativeMonitoringController;
    use App\Http\Controllers\AgribusinessStatsController;
    use App\Http\Controllers\SupportTicketVisualizationController;

    /*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

    // routes/web.php
    // Contact sécurité (RFC 9116, pentest point informatif) : 404 tant que
    // SECURITY_TXT_CONTACT n'est pas renseigné. Voir config/security_txt.php.
    Route::get('/.well-known/security.txt', \App\Http\Controllers\SecurityTxtController::class)
        ->middleware('throttle:60,1')->name('security-txt');

    // Hors rapport de pentest, relevé pendant la revue V10 : /askai rendait à un
    // anonyme les soldes et achats d'une coopérative (resourceId). Seuls l'outil
    // Nova « Ai » et la page de dépannage les appellent, toujours connectés.
    Route::middleware('auth')->group(function () {
        Route::post('/api/openai', [OpenAIController::class, 'getResponse']);
        // Revue appsec : « auth » seul laissait un compte coopérative lire les
        // soldes d'une AUTRE coopérative (resourceId libre). Réservé aux comptes
        // Nova, seuls utilisateurs de l'outil « Ai ».
        // two-factor : la porte viewNova seule laissait passer un mot de passe volé.
        Route::post('/askai', [OpenAIController::class, 'getResult'])->middleware(['can:viewNova', 'two-factor']);

        // Base de connaissances de la page de dépannage /support. Était publique dans
        // routes/api.php : lecture et écriture sans connexion (pentest, lot 3).
        Route::get('/api/knowledge-base', [\App\Http\Controllers\KnowledgeBaseController::class, 'index']);
        // Écriture réservée aux comptes Nova (comme askai) : le contenu est affiché
        // à chaque visiteur de /support et injecté dans la question posée à OpenAI.
        Route::post('/api/knowledge-base', [\App\Http\Controllers\KnowledgeBaseController::class, 'store'])->middleware(['can:viewNova', 'two-factor']);
    });

    // Générateur de QR codes (scellés, producteurs). Était public : n'importe qui
    // pouvait produire le QR d'un scellé au bon format (pentest, lot 3).
    Route::match(['get', 'post'], '/qr-code-generator', [\App\Http\Controllers\Tools\QrCodeGeneratorController::class, 'index'])->middleware('auth')->name('tools.qr-code-generator');


    // Route::post('sign-up', [LoginController::class, 'sign_up'])->name('backend.auth.sign-up');
    // Formulaire d'inscription des coopératives OUVERT. Pour le fermer à nouveau
    // (coopératives intégrées depuis le SIDORE), remplacer ces deux routes par
    // les deux lignes commentées : elles renvoient vers la page d'indisponibilité.
    // Les GET /inscription et /inscription_ plus bas doivent être fermés en même
    // temps, sinon le formulaire s'affiche mais son envoi est refusé.
    Route::post('signup-step-1', [CooperativeSignupController::class, 'signUpFormCoopStepOne'])->name('backend.auth.signup-step-1');
    Route::post('signup-step-2', [CooperativeSignupController::class, 'signUpFormCoopStepTwo'])->name('backend.auth.signup-step-2');
    // Route::post('signup-step-1', [CooperativeSignupController::class, 'inscriptionIndisponiblePost'])->name('backend.auth.signup-step-1');
    // Route::post('signup-step-2', [CooperativeSignupController::class, 'inscriptionIndisponiblePost'])->name('backend.auth.signup-step-2');

    // Pentest Panelys 09/12/2026, V10 : ces quatre statistiques étaient servies à
    // un visiteur anonyme (tonnages par délégation). Elles ne sont appelées que
    // par les tableaux de bord, donc par un compte connecté.
    Route::middleware('auth')->group(function () {
        Route::get('/calculate-purchase-weight/{month}/{year}', [PurchaseController::class, 'calculatePurchaseWeight']);
        Route::get('/calculate-impacted-farmers', [StatsController::class, 'countImpactedFarmers'])->middleware('dashboard.kpi.cache');
        Route::get('/calculate-purchase-amount/{month}/{year}', [PurchaseController::class, 'calculatePurchaseAmount']);
        Route::get('/calculate-purchase-weight-by-delegation',  [PurchaseController::class, 'calculatePurchaseWeightByDelegation'])->middleware('dashboard.kpi.cache');
    });

    Route::name('backend.')->group(function () {

        Route::group(['middleware' => 'guest'], function () {
            Route::get('/', [LoginController::class, 'showLoginForm'])->name('auth.showLoginForm');

            Route::get('/login', [LoginController::class, 'showLoginForm']);
            Route::get('/forget', [PasswordController::class, 'showForgetForm'])->name('auth.showForgetForm');

            // Route::get('/sign-up', [LoginController::class, 'showSignUpForm'])->name('auth.showSignUpForm');
            // Entrées du formulaire d'inscription, ouvertes comme les POST plus haut.
            // Pour fermer : utiliser les deux redirections commentées, en même temps
            // que les POST.
            Route::get('/inscription', [CooperativeSignupController::class, 'showSignUpFormCoopStepOne'])->name('auth.showSignUpFormCoop-1');
            Route::get('/inscription_', [CooperativeSignupController::class, 'showSignUpFormCoopStepTwo'])->name('auth.showSignUpFormCoop-2');
            // Retour de l'étape 2 vers l'étape 1 pour corriger la saisie. POST et
            // non GET : il efface le brouillon, et une action qui modifie quelque
            // chose ne doit pas pouvoir se déclencher par une simple visite d'URL.
            // Formulaire fermé, elle reste sans danger : elle renvoie vers
            // /inscription, qui renvoie alors vers la page d'indisponibilité.
            Route::post('/inscription/modifier', [CooperativeSignupController::class, 'modifierEtapeUn'])->name('auth.signup-edit-step-1');
            // Route::redirect('/inscription', '/inscription-indisponible')->name('auth.showSignUpFormCoop-1');
            // Route::redirect('/inscription_', '/inscription-indisponible')->name('auth.showSignUpFormCoop-2');
            Route::get('/inscription-indisponible', [CooperativeSignupController::class, 'inscriptionIndisponible'])->name('auth.signup-unavailable');
            Route::post('/check-matricule', [CooperativeSignupController::class, 'checkMatricule'])->name('auth.checkMatricule');
            // login.ip : 30 échecs par IP en 15 min, tous comptes confondus (pentest V3).
            Route::post('login', [LoginController::class, 'login'])->middleware('login.ip:30,15,flag,web')->name('auth.login');
            Route::post('forget', [PasswordController::class, 'forget'])->middleware('throttle:password-forgot')->name('auth.forget');
            Route::post('restore', [PasswordController::class, 'restore'])->name('auth.restore');
            Route::post('ajax_departement', [DepartementController::class, 'byDelegation'])->name('auth.ajax_departement');
            Route::get('password-reset', [ResetPasswordController::class, 'passwordReset'])->name('users.password-reset.form');
            Route::post('password-reset', [ResetPasswordController::class, 'changePassword'])->name('users.password-reset');
        });

        Route::group(['middleware' => 'auth'], function () {

            Route::get('/support', function () {
                return view('troubleshooting');
            });

            Route::get('/changePassword', [PasswordController::class, 'showChangePassword'])->name('auth.changePassword');
            Route::Post('/changePassword', [PasswordController::class, 'changePassword'])->name('changePassword');

            Route::get('/logout', LogoutController::class)->name('auth.logout');

            // Second facteur des comptes Nova (pentest V3 / V8). Routes nommées
            // backend.two-factor.* (préfixe du groupe). Hors de /admin, capturé par Nova.
            // can:enrollTwoFactor : comptes Nova ET développeurs (Horizon, Telescope).
            Route::prefix('securite/deux-facteurs')->middleware('can:enrollTwoFactor')->group(function () {
                Route::get('/activation', [\App\Http\Controllers\Auth\TwoFactorController::class, 'showSetup'])->name('two-factor.setup');
                Route::post('/activation', [\App\Http\Controllers\Auth\TwoFactorController::class, 'confirmSetup'])->name('two-factor.setup.confirm');
                Route::get('/codes-de-secours', [\App\Http\Controllers\Auth\TwoFactorController::class, 'showRecoveryCodes'])->name('two-factor.recovery-codes');
                Route::get('/verification', [\App\Http\Controllers\Auth\TwoFactorController::class, 'showChallenge'])->name('two-factor.challenge');
                Route::post('/verification', [\App\Http\Controllers\Auth\TwoFactorController::class, 'verifyChallenge'])->name('two-factor.challenge.verify');
            });

            Route::get('/tableau-bord', DashboardController::class)->name('dashboard');
            Route::get('/{year}/campagne', [DashboardController::class, 'year_stat'])->name('dashboard.year');
            Route::get('/dashboard-speculation', [DashboardController::class, 'dashboard_speculation']);

            // Scoring Dashboard Routes
            Route::get('/scoring-dashboard', [ScoringDashboardController::class, 'index'])->name('scoring.dashboard');
            Route::get('/scoring-dashboard/data', [ScoringDashboardController::class, 'getData'])->name('scoring.data');
            Route::post('/scoring-dashboard/calculate', [ScoringDashboardController::class, 'calculateScoring'])->name('scoring.calculate');

            // Farmer Scoring Dashboard Routes
            Route::get('/farmer-scoring-dashboard', [FarmerScoringDashboardController::class, 'index'])->name('farmer.scoring.dashboard');
            Route::get('/farmer-scoring-dashboard/data', [FarmerScoringDashboardController::class, 'getData'])->name('farmer.scoring.data');
            Route::get('/farmer-scoring-dashboard/farmer/{farmerId}', [FarmerScoringDashboardController::class, 'getFarmerDetail'])->name('farmer.scoring.detail');

            // Monitoring Dashboard Routes
            Route::get('/monitoring-dashboard', [MonitoringDashboardController::class, 'index'])->name('monitoring.dashboard');

            // KPI Statistics Routes
            Route::get('/kpi-statistics', [KpiStatisticsController::class, 'index'])->name('kpi.statistics');
            Route::get('/kpi-statistics/cooperative/{id}', [KpiStatisticsController::class, 'cooperativeDetails'])->name('kpi.cooperative.details');
            Route::get('/kpi-statistics/cooperative-balances/{cooperativeId}', [\App\Http\Controllers\API\MobileStatisticsController::class, 'cooperativeBalances'])->name('kpi.cooperative.balances');
            // Données de l'écran KPI. Étaient publiques dans routes/api.php ; l'URL
            // est gardée pour ne pas toucher au JavaScript des vues. Même permission
            // que la page : sinon un compte coopérative lirait les soldes et les
            // producteurs d'une autre coopérative (pentest, lot 3 ; revue appsec).
            Route::middleware('can:STATISTIQUES KPI')->group(function () {
                Route::get('/api/v1/mobile-statistics', [\App\Http\Controllers\API\MobileStatisticsController::class, 'index']);
                Route::get('/api/v1/mobile-statistics/time-series', [\App\Http\Controllers\API\MobileStatisticsController::class, 'timeSeries']);
                Route::get('/api/v1/mobile-statistics/cooperative-details', [\App\Http\Controllers\API\MobileStatisticsController::class, 'cooperativeDetails']);
            });

            // POS Alert Activity Routes
            Route::get('/pos-alert-activity', [PosAlertActivityController::class, 'index'])->name('pos.alert.activity');
            Route::get('/pos-map', [PosAlertActivityController::class, 'map'])->name('pos.alert.map');
            Route::get('/api/pos-alert/rechargements', [PosAlertActivityController::class, 'getRechargements'])->name('pos.alert.rechargements');
            Route::get('/api/pos-alert/purchases', [PosAlertActivityController::class, 'getPurchases'])->name('pos.alert.purchases');

            // Sealed Activity Routes
            Route::get('/sealed/{sealedId}/activities', [SealedActivityController::class, 'activities'])->name('sealed.activities.data');
            Route::get('/sealed/{sealedId}', [SealedActivityController::class, 'index'])->name('sealed.activities');


            // ================================================================
            //  LES CARTES DU TABLEAU DE BORD (appelées par public/js/stats.js)
            // ================================================================
            //
            // ⚠️ PAS DE CACHE SUR CES ROUTES — DÉCISION PRISE LE 16/10/2026.
            // Un cache de 60 s par utilisateur a été écrit, testé, puis retiré
            // (commit 439e6203). Raison : il pouvait afficher un chiffre vieux
            // d'une minute SANS QUE RIEN À L'ÉCRAN NE LE SIGNALE — un achat tout
            // juste saisi absent de « Poids du jour », un paiement pas encore
            // compté. Et il n'accélérait que les ouvertures répétées, pas la
            // première. Les gains de performance viennent des requêtes elles-mêmes
            // (StatsService : un seul SUM, bornes de dates indexables).
            //
            // Avant de remettre un cache ici, il faut au minimum : une mention
            // « mis à jour il y a X s » sur les cartes, un bouton « Actualiser »
            // qui force le recalcul, et une mesure en QA qui prouve le besoin.
            // Le code retiré se récupère en annulant le commit 439e6203.
            //
            // MISE À JOUR DU 09/11/2026 : cache remis (middleware
            // « dashboard.kpi.cache »), avec ces conditions remplies. Mesure en
            // production d'un profil national : 18,3 s avant la dernière carte.
            // Les cartes sont calculées d'avance toutes les 10 min par
            // dashboard:warm-kpis, pour les seuls profils nationaux et DELEGATION ;
            // l'écran affiche « Chiffres de HH:MM » et un bouton « Actualiser »
            // (?fresh=1). Les coopératives restent calculées à la demande. Voir
            // App\Services\Dashboard\DashboardKpiCache. Coupe-circuit :
            // DASHBOARD_KPI_CACHE=false.
            //
            // (La route /calculate-number-depot-vente a été supprimée le même
            // jour : elle visait une méthode qui n'existe pas dans StatsController
            // et répondait donc une erreur 500. Aucun écran ne l'appelait.)
            Route::get('/calculate-total-purchase-weight', [StatsController::class, 'calculateTotalPurchaseWeight'])->middleware('dashboard.kpi.cache');
            Route::get('/calculate-amount-depot-vente', [StatsController::class, 'calculateTotalDepositSaleAmount'])->middleware('dashboard.kpi.cache');
            Route::get('/calculate-stock-depot-vente', [StatsController::class, 'calculateTotalPurchaseWeightSaleDeposit'])->middleware('dashboard.kpi.cache');
            Route::get('/calculate-actual-stock', [StatsController::class, 'calculateActualStock'])->middleware('dashboard.kpi.cache');
            Route::get('/calculate-amount-paiement-failed', [StatsController::class, 'paiementFailedTotalAmount'])->middleware('dashboard.kpi.cache');
            Route::get('/calculate-stock-paiement-failed', [StatsController::class, 'calculateTotalPaiementFailedWeight'])->middleware('dashboard.kpi.cache');
            Route::get('/calculate-number-bags', [StatsController::class, 'calculateTotalnumberBags'])->middleware('dashboard.kpi.cache');
            Route::get('/diagnostic/shared-bag-codes', [StatsController::class, 'sharedBagCodes']);
            Route::get('/calculate-number-bags-purchase-year-active', [StatsController::class, 'calculateTotalnumberBagsYearActive'])->middleware('dashboard.kpi.cache');
            Route::get('/calculate-number-bags-purchase-year-old/{yearId}', [StatsController::class, 'calculateTotalnumberBagsYearOld']);
            Route::get('/calculate-total-purchases', [StatsController::class, 'calculateTotalPurchase'])->middleware('dashboard.kpi.cache');
            Route::get('/calculate-total-purchases-year-old/{yearId}', [StatsController::class, 'calculateTotalPurchaseYearOld']);
            Route::get('/calculate-total-stock-loaded', [StatsController::class, 'calculateTotalStockLoaded'])->middleware('dashboard.kpi.cache');
            Route::get('/calculate-number-of-chargements', [StatsController::class, 'calculateNumberOfChargements'])->middleware('dashboard.kpi.cache');
            Route::get('/calculate-total-chargement-weight', [StatsController::class, 'calculateTotalChargementWeight'])->middleware('dashboard.kpi.cache');
            Route::get('/calculate-total-purchases-day', [StatsController::class, 'calculateTotalPurchaseWeightDay'])->middleware('dashboard.kpi.cache');
            Route::get('/calculate-total-purchases-month', [StatsController::class, 'calculateTotalPurchaseWeightMonth'])->middleware('dashboard.kpi.cache');
            Route::get('/calculate-achat-attendue', [StatsController::class, 'calculateAchatAttendue']);
            Route::get('/calculate-cooperatives', [StatsController::class, 'countCooperatives'])->middleware('dashboard.kpi.cache');
            Route::get('/calculate-amount-paid-card', [StatsController::class, 'calculateTotalPurchaseDelegateCard'])->middleware('dashboard.kpi.cache');
            Route::get('/calculate-amount-paid-cash', [StatsController::class, 'calculateAmountPaidInCash'])->middleware('dashboard.kpi.cache');
            Route::get('/calculate-weight-offline', [StatsController::class, 'calculateWeightOfflinePurchases'])->middleware('dashboard.kpi.cache');
            Route::get('/calculate-total-pending-payment-amount', [StatsController::class, 'calculateTotalPendingPaymentAmount'])->middleware('dashboard.kpi.cache');
            Route::get('/calculate-total-unpaid-depot-vente-amount', [StatsController::class, 'calculateTotalUnpaidDepotVenteAmount'])->middleware('dashboard.kpi.cache');

            // Les indicateurs ajoutes au tableau de bord du Conseil.
            Route::get('/calculate-total-chargement-day', [StatsController::class, 'calculateTotalChargementDay'])->middleware('dashboard.kpi.cache');
            Route::get('/calculate-total-chargement-month', [StatsController::class, 'calculateTotalChargementMonth'])->middleware('dashboard.kpi.cache');
            Route::get('/calculate-total-purchase-amount', [StatsController::class, 'calculateTotalPurchaseAmount'])->middleware('dashboard.kpi.cache');

            Route::get('/purchase-stats/{year}', [StatsController::class, 'getPurchaseStats'])->middleware('dashboard.kpi.cache');

            Route::get('/calculate-total-purchase-weight-year/{year}', [YearController::class, 'calculateTotalPurchaseWeight']);
            Route::get('/calculate-amount-depot-vente-year/{year}', [YearController::class, 'calculateTotalDepositSaleAmount']);
            Route::get('/calculate-stock-depot-vente-year/{year}', [YearController::class, 'calculateTotalPurchaseWeightSaleDeposit']);
            Route::get('/calculate-actual-stock-year/{year}', [YearController::class, 'calculateActualStock']);
            Route::get('/calculate-amount-paiement-failed-year/{year}', [YearController::class, 'paiementFailedTotalAmount']);
            Route::get('/calculate-stock-paiement-failed-year/{year}', [YearController::class, 'calculateTotalPaiementFailedWeight']);
            Route::get('/calculate-number-bags-year/{year}', [YearController::class, 'calculateTotalnumberBags']);
            Route::get('/calculate-total-purchases-year/{year}', [YearController::class, 'calculateTotalPurchase']);
            Route::get('/calculate-total-purchases-day-year/{year}', [YearController::class, 'calculateTotalPurchaseWeightDay']);
            Route::get('/calculate-total-purchases-month-year/{year}', [YearController::class, 'calculateTotalPurchaseWeightMonth']);
            Route::get('/calculate-achat-attendue-year/{year}', [YearController::class, 'calculateTotalPurchaseWeightMonth']);
            Route::get('/calculate-achat-attendue-year/{year}', [YearController::class, 'calculateTotalPurchaseWeightMonth']);
            Route::get('/calculate-amount-paid-card-year/{year}', [YearController::class, 'calculateTotalPurchaseDelegateCard']);
            Route::get('/calculate-amount-paid-cash-year/{year}', [YearController::class, 'calculateAmountPaidInCash']);
            Route::get('/total_stock_loading/{year}', [YearController::class, 'total_stock_loading']);
            Route::get('/calculate-weight-offline/{year}', [YearController::class, 'calculateWeightOfflinePurchases']);

            Route::get('analyst', [AnalystController::class, 'index']);
            // POST (et non GET) : l'action supprime une demande d'inscription et envoie
            // un mail. En GET elle était déclenchable sans CSRF, par un simple <img src>.
            Route::post('/cooperative/rejet', [CooperativeSignupController::class, 'reject'])->name('cooperative.reject');
            Route::get('fix-chargement', [ChargementController::class, 'fix']);
            Route::get('zip-farmer', [FarmerController::class, 'zip']);
            Route::get('/delegue/retry/{id}', [DelegueSaveController::class, 'retry']);


            Route::prefix('profile')->group(function () {
                Route::get('/{user}/edit', [ProfileController::class, 'edit'])->name('profile.edit');
                // Limité : cette route vérifie le mot de passe actuel (changement
                // d'email ou de mot de passe). Sans limite, une session restée
                // ouverte permettait d'essayer des mots de passe à l'infini.
                Route::post('/{user}/update', [ProfileController::class, 'update'])
                    ->middleware('throttle:6,1')
                    ->name('profile.update');
            });

            Route::prefix('certifications')->group(function () {
                Route::get('/', [CertificationController::class, 'index'])->name('certifications.index');
            });

            Route::prefix('depot-vente')->group(function () {
                Route::get('/', [DepotventeController::class, 'index'])->name('depot-vente.index');
                // Route::get('/{depotvente}/paiement', [DepotventeController::class, 'paiementDepotVente'])->name('paiement');
            });

            Route::prefix('paiement-attente')->group(function () {
                Route::get('/', [PaiementFailedController::class, 'index'])->name('paiement-failed.index');
            });

            Route::prefix('speculations')->group(function () {
                Route::get('/', [SpeculationController::class, 'index'])->name('speculations.index');
            });

            Route::prefix('magasins')->group(function () {
                Route::get('/', [StorageController::class, 'index'])->name('storages.index');
                Route::get('/{storage}/show', [StorageController::class, 'show'])->name('storage.show');
            });

            Route::prefix('magasiniers')->group(function () {
                Route::get('/', [MagasinierController::class, 'index'])->name('magasiniers.index');
                Route::get('/{user}/storages', [MagasinierController::class, 'createAssignStorage'])->name('magasiniers.storage.create');
                Route::post('/{user}/storages', [MagasinierController::class, 'storeAssignStorage'])->name('magasiniers.storage.store');
            });

            Route::prefix('adgs')->group(function () {
                Route::get('/', [AdgController::class, 'index'])->name('adgs.index');
            });

            Route::prefix('parcelles')->group(function () {
                Route::get('/', [PlotController::class, 'index'])->name('plots.index');
                Route::get('/{plot}/show', [PlotController::class, 'show'])->name('plots.show');
            });

            Route::prefix('pisteurs')->group(function () {
                Route::get('/', [PisteurController::class, 'index'])->name('pisteurs.index');
            });

            Route::prefix('delegues')->group(function () {
                Route::get('/', [DelegueController::class, 'index'])->name('delegues.index');
                Route::get('/operation_delegue', [DelegueController::class, 'operations'])->name('delegues.operations');
            });

            Route::prefix('demandes-creations-delegues')->group(function () {
                Route::get('/', [DelegueSaveController::class, 'index'])->name('delegue-saves.index');;
                Route::get('/{delegue_save}/status', [DelegueSaveController::class, 'status'])->name('delegue-saves.status');
            });

            Route::prefix('acheteurs')->group(function () {
                Route::get('/', [BuyerController::class, 'index'])->name('buyers.index');
                Route::get('/{buyer}/status', [BuyerController::class, 'status'])->name('buyers.status');
            });

            Route::prefix('historique-achats')->group(function () {
                Route::get('/', [PurchaseController::class, 'index'])->name('purchases.index');
                Route::get('/{year}/campagne', [PurchaseController::class, 'campaign'])->name('purchases.year');
                Route::get('/cooperative', [PurchaseController::class, 'index'])->name('purchases.agribusiness');
                Route::get('/{purchase}/show/{code?}', [PurchaseController::class, 'show'])->name('purchases.show');
                Route::get('/{user}/user', [PurchaseController::class, 'purchaseUser'])->name('purchases.user');
            });

            // Route::prefix('conflits')->group(function() {
            //     Route::get('/', [PurchaseContentiouseController::class, 'index'])->name('purchase-contentiouses.index');
            // });

            Route::prefix('generer-scelles')->group(function () {
                Route::get('/', [LotController::class, 'index'])->name('lots.index');
                Route::get('/{lot}/print', [LotController::class, 'print'])->name('lots.print');
                Route::get('/{lot}/sealeds', [LotController::class, 'sealeds'])->name('lots.sealeds');
                Route::get('/{lot}/received', [LotController::class, 'received'])->name('lots.received');
                Route::get('/{lot}/distributed', [LotController::class, 'distributed'])->name('lots.distributed');
            });

            Route::prefix('chargements')->group(function () {
                Route::get('/', [ChargementController::class, 'index'])->name('chargements.index');
                Route::post('/destroy/{id}', [ChargementController::class, 'destroy'])->name('chargements.destroy');
                Route::get('/depuis-achats/{chargement?}', [ChargementController::class, 'depuisAchats'])->name('chargements.depuis-achats');
            });

            Route::prefix('historique-chargements')->group(function () {
                Route::get('/', [ChargementItemController::class, 'index'])->name('chargement_items.index');
            });

            // Les exports que le mail n'a pas pu livrer (voir ExportFileController).
            Route::get('/fichiers-exportes/{exportFile}', [\App\Http\Controllers\ExportFileController::class, 'download'])
                ->name('export-files.download');

            Route::prefix('alertes')->group(function () {
                Route::get('/', [AlertController::class, 'index'])->name('alerts.index');
                Route::get('/activation', [AlertController::class, 'activation'])->name('alerts.activation');
                Route::get('/{alert}/treaty', [AlertController::class, 'treaty'])->name('alerts.treaty');
            });

            Route::prefix('alerte-recharges')->group(function () {
                Route::get('/', [RechargeRequestController::class, 'index'])->name('recharge-requests.index');
                Route::get('/{recharge_request}/treaty', [RechargeRequestController::class, 'treaty'])->name('recharge-requests.treaty');
                Route::get('/{recharge_request}/show', [RechargeRequestController::class, 'show'])->name('recharge-requests.show');
            });

            Route::prefix('rechargements')->group(function () {
                Route::get('/', [RechargementController::class, 'index'])->name('rechargements.index');
                Route::get('/pos', [RechargementController::class, 'rechargement_pos'])->name('rechargements.rechargement_pos');
                Route::get('/historique', [RechargementController::class, 'show'])->name('rechargements.show');
            });

            Route::prefix('reclamations')->group(function () {
                Route::get('/', [ReclamationController::class, 'index'])->name('reclamations.index');
            });

            // Guide interactif — gestion du contenu (réservée au rôle DEVELOPER,
            // vérifié dans le contrôleur et le composant).
            Route::prefix('guide')->group(function () {
                Route::get('/', [\App\Http\Controllers\Admin\GuideQuestionController::class, 'index'])->name('guide.index');
            });

            // Frais — le barème affiché dans l'application mobile (Mobile Money et
            // carte push). Accès piloté par la permission FRAIS GESTION, vérifiée
            // dans le contrôleur ET dans les composants Livewire.
            Route::prefix('frais')->group(function () {
                Route::get('/', [\App\Http\Controllers\Admin\FeeController::class, 'index'])->name('fees.index');
            });

            // Serveur MCP (Claude) — connexions ouvertes et journal des appels.
            // Permissions MCP ACCES / MCP JOURNAL, vérifiées dans le contrôleur
            // ET dans les composants Livewire.
            Route::prefix('mcp')->group(function () {
                Route::get('/connexions', [\App\Http\Controllers\Admin\McpController::class, 'connections'])->name('mcp.connections');
                Route::get('/journal', [\App\Http\Controllers\Admin\McpController::class, 'journal'])->name('mcp.journal');
                Route::get('/propositions/{id}', [\App\Http\Controllers\Admin\McpController::class, 'proposal'])->name('mcp.proposal');
            });

            // Guide utilisateur — les manuels au format PDF déposés sur le serveur
            // (public/guides). Accès piloté par la permission MANUEL UTILISATEUR
            // CONSULTATION, vérifiée dans le contrôleur ET dans le composant
            // Livewire de la liste.
            //
            // ⚠️ Pas de route de téléchargement : les fichiers sont dans la racine
            // web, le navigateur y accède par leur URL. Une route gardée
            // n'apporterait rien, le fichier resterait joignable à côté.
            Route::prefix('guide-utilisateur')->group(function () {
                Route::get('/', [\App\Http\Controllers\Admin\UserManualController::class, 'index'])->name('user-manuals.index');
            });

            /**
             * ⚠️ LA ROUTE EST GARDEE ICI, PAS SEULEMENT DANS LE MENU.
             *
             * Le lien du gabarit est bien entoure d'un @canany, mais un @canany
             * cache un lien — il ne ferme pas une URL. La page etait donc
             * atteignable par tout compte connecte qui en connaissait l'adresse.
             * Tant qu'elle ne montrait qu'un historique de commits, c'etait
             * benin ; elle porte desormais un bouton qui arrete les workers.
             */
            Route::get('/deployment-logs', function () {
                abort_unless(\Illuminate\Support\Facades\Gate::allows('DEPLOYMENT LOGS'), 403);

                return view('backend.deployment.index');
            })->name('deployment.logs');

            Route::get('/cooperatives-actives', function () {
                abort_unless(
                    auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isDelegation(),
                    403
                );
                return view('backend.cooperative.active-index');
            })->name('cooperatives-active.index');

            Route::prefix('delegations')->group(function () {
                Route::get('/', [DelegationController::class, 'index'])->name('delegations.index');
            });

            Route::prefix('simbox')->group(function () {
                Route::get('/{delegation}', [SimboxController::class, 'index'])->name('simbox.index');
                Route::get('/create/{delegation}', [SimboxController::class, 'create'])->name('simbox.create');
            });

            Route::prefix('producteurs-ko')->group(function () {
                Route::get('/', [FarmerKoController::class, 'index'])->name('farmers-ko.index');
            });

            Route::prefix('producteurs-pre-enregistrer')->group(function () {
                Route::get('/', [FarmerController::class, 'farmerPreRegister'])->name('farmers-pre-register.index');
            });

            Route::prefix('producteurs-impactes')->group(function () {
                Route::get('/', [FarmerController::class, 'farmerImpacted'])->name('farmers-impacted.index');
            });

            Route::prefix('producteurs-importation')->group(function () {
                Route::get('/', [FarmerImportController::class, 'index'])->name('farmers-import.index');
                Route::post('/create', [FarmerImportController::class, 'create'])->name('farmers-import.create');
            });

            Route::prefix('producteurs')->group(function () {
                Route::get('/', [FarmerController::class, 'index'])->name('farmers.index');
                Route::get('/{farmer}/show', [FarmerController::class, 'show'])->name('farmers.show');
                Route::get('/import', [FarmerController::class, 'import'])->name('farmers.import');
            });

            Route::prefix('campagnes')->group(function () {
                Route::get('/', [YearController::class, 'index'])->name('years.index');
                Route::get('/{year}/activer', [YearController::class, 'enable'])->name('years.activer');
                Route::get('/create', [YearController::class, 'create'])->name('years.create');
                Route::post('/store', [YearController::class, 'store'])->name('years.store');
                Route::get('/{campagne}/show', [YearController::class, 'show'])->name('years.show');
                Route::get('/{year}/edit', [YearController::class, 'edit'])->name('years.edit');
                Route::post('/{year}/update', [YearController::class, 'update'])->name('years.update');
                // Pentest V18 : route DELETE retirée, le contrôleur n'a pas de méthode destroy (erreur 500 au lieu de 404/405).
                Route::get('/chargement-year/{year}', [YearController::class, 'chargement']);
                Route::get('/{campagne}/purchase/index', [YearController::class, 'purchaseIndex'])->name('years.purchases.index');
                Route::get('/{campagne}/paiementFailed', [YearController::class, 'paiement_failed'])->name('years.paiement_failed');
                Route::get('/{campagne}/operation', [YearController::class, 'operation'])->name('years.delegue.operation');
                Route::get('/{campagne}/chargement', [YearController::class, 'chargement'])->name('years.chargement');
                Route::get('/{campagne}/rechargement', [YearController::class, 'rechargement'])->name('years.rechargement');
                Route::get('/{campagne}/rechargementPos', [YearController::class, 'rechargement_pos'])->name('years.rechargement_pos');

                Route::get('/{campagne}/depotventes', [YearController::class, 'depotventes'])->name('years.depotventes');
            });

            Route::prefix('cooperatives')->group(function () {
                Route::get('/', [AgribusinessController::class, 'index'])->name('agribusinesses.index');
                Route::get('/agribusinesses_sign', [AgribusinessController::class, 'agribusinesses_sign'])->name('agribusinesses.agribusinesses_sign');
                Route::get('/{delegation}/delegation', [AgribusinessController::class, 'index'])->name('agribusinesses.delegation');
                Route::get('/create', [AgribusinessController::class, 'create'])->name('agribusinesses.create');
                Route::post('/store', [AgribusinessController::class, 'store'])->name('agribusinesses.store');
                Route::get('/{agribusiness}/show', [AgribusinessController::class, 'show'])->name('agribusinesses.show');
                Route::get('/{agribusiness}/edit', [AgribusinessController::class, 'edit'])->name('agribusinesses.edit');
                Route::post('/{agribusiness}/update', [AgribusinessController::class, 'update'])->name('agribusinesses.update');
                Route::get('/{agribusiness}/status', [AgribusinessController::class, 'status'])->name('agribusinesses.status');
                // Pentest V18 : route DELETE retirée, le contrôleur n'a pas de méthode destroy (erreur 500 au lieu de 404/405).
            });

            Route::prefix('gestion-scelles')->group(function () {
                Route::view('/formats', 'admin.sealeds.formats')
                    ->middleware('can:manageSealedFormats')->name('sealeds.formats');
                Route::get('/', function () {
                    $user = auth()->user();
                    if (!$user->isDeveloper() && !$user->isDelegation() && !$user->isAdmin()) {
                        abort(403, 'Accès non autorisé');
                    }
                    return view('admin.sealeds.index');
                })->name('sealeds.index');
                Route::get('/{agribusiness}/gerer', function ($agribusiness) {
                    $user = auth()->user();
                    if (!$user->isDeveloper() && !$user->isDelegation() && !$user->isAdmin()) {
                        abort(403, 'Accès non autorisé');
                    }
                    return view('admin.sealeds.manage', ['agribusinessId' => $agribusiness]);
                })->name('sealeds.manage');
            });

            Route::prefix('users')->name('users.')->group(function () {
                Route::get('/', [UserController::class, 'index'])->name('index');
                Route::get('/create', [UserController::class, 'create'])->name('create');
                Route::post('/store', [UserController::class, 'store'])->name('store');
                Route::get('/{user}/show', [UserController::class, 'show'])->name('show');
                Route::get('/parametres', [UserController::class, 'settings'])->name('settings');
                Route::post('/parametres', [UserController::class, 'update_settings'])->name('update_settings');
                Route::get('/acces', [UserController::class, 'password'])->name('password');
                Route::post('/acces', [UserController::class, 'update_password'])->name('update_password');
                Route::get('/{user}/edit', [UserController::class, 'edit'])->name('edit');
                Route::post('/{user}/update', [UserController::class, 'update'])->name('update');
                Route::get('/{user}/status', [UserController::class, 'status'])->name('status');
                Route::get('/{user}/check-balance', [UserController::class, 'checkBalance'])->name('check-balance');
                // Pentest V18 : route DELETE retirée, le contrôleur n'a pas de méthode destroy (erreur 500 au lieu de 404/405).

                Route::get('/{user}/roles', [UserRoleController::class, 'create'])->name('role.create');
                Route::post('/{user}/roles', [UserRoleController::class, 'store'])->name('role.store');
            });

            Route::prefix('roles')->group(function () {
                Route::get('/', [RoleController::class, 'index'])->name('roles.index');
                Route::get('/create', [RoleController::class, 'create'])->name('roles.create');
                Route::post('/store', [RoleController::class, 'store'])->name('roles.store');
                Route::get('/{role}/show', [RoleController::class, 'show'])->name('roles.show');
                Route::get('/{role}/edit', [RoleController::class, 'edit'])->name('roles.edit');
                Route::post('/{role}/update', [RoleController::class, 'update'])->name('roles.update');
                // Pentest V18 : route DELETE retirée, le contrôleur n'a pas de méthode destroy (erreur 500 au lieu de 404/405).

                Route::get('/{role}/permissions', [RoleController::class, 'showAssignPermissionForm'])->name('roles.permission');
                Route::post('/{role}/permissions', [RoleController::class, 'assignPermission'])->name('roles.permission.assign');
            });

            Route::prefix('permissions')->group(function () {
                Route::get('/', [PermissionController::class, 'index'])->name('permissions.index');
                Route::get('/create', [PermissionController::class, 'create'])->name('permissions.create');
                Route::post('/store', [PermissionController::class, 'store'])->name('permissions.store');
                Route::get('/{permission}/show', [PermissionController::class, 'show'])->name('permissions.show');
                Route::get('/{permission}/edit', [PermissionController::class, 'edit'])->name('permissions.edit');
                Route::post('/{permission}/update', [PermissionController::class, 'update'])->name('permissions.update');
                // Pentest V18 : route DELETE retirée, le contrôleur n'a pas de méthode destroy (erreur 500 au lieu de 404/405).
            });

            Route::prefix('tpe')->name('tpe.')->group(function () {
                Route::get('/', [TpeController::class, 'index'])->name('index');
                Route::get('/{serialNumber}/historique', [TpeController::class, 'history'])->name('history');
            });

            Route::prefix('backup')->name('backup.')->group(function () {
                Route::get('/', [AdminBackupController::class, 'index'])->name('index');
                Route::get('/{backup}/download', [AdminBackupController::class, 'download'])->name('download');
                Route::get('/{backup}/json', [AdminBackupController::class, 'viewJson'])->name('json');
            });

            Route::get('/authentification-logs', [AuthentificationLogController::class, 'index'])->name('logs.authentification');

            // Export activities route - outside Nova's transaction context
            // Using unique path to avoid conflicts with Nova routes
            Route::get('/monitoring-activities-export', [ExportActivitiesController::class, 'process'])->name('export.activities.process');

            // Cooperative monitoring activities
            Route::prefix('cooperative/{agribusiness}')->name('cooperative.')->group(function () {
                Route::get('/monitoring-activities', [CooperativeMonitoringController::class, 'index'])->name('monitoring.index');
                Route::get('/monitoring-activities/data', [CooperativeMonitoringController::class, 'getActivities'])->name('monitoring.data');
                Route::post('/monitoring-activities/export', [CooperativeMonitoringController::class, 'export'])->name('monitoring.export');

                // Cooperative farmers with purchases
                Route::get('/farmers', [\App\Http\Controllers\CooperativeFarmersController::class, 'index'])->name('farmers.index');
                Route::get('/farmers/data', [\App\Http\Controllers\CooperativeFarmersController::class, 'getFarmers'])->name('farmers.data');
                Route::get('/farmers/export', [\App\Http\Controllers\CooperativeFarmersController::class, 'export'])->name('farmers.export');
            });
        });
    });

    // Developer tools (outside /admin to avoid Nova conflicts)
    Route::prefix('dev')->middleware(['auth', 'web'])->group(function () {
        // Agribusiness statistics for developers
        Route::get('/agribusiness-stats', [AgribusinessStatsController::class, 'index'])->name('agribusiness.stats');

        // Developer password reset tool
        Route::get('/password-reset', [\App\Http\Controllers\Admin\DeveloperPasswordResetController::class, 'index'])->name('dev.password.reset');
        Route::post('/password-reset/execute', [\App\Http\Controllers\Admin\DeveloperPasswordResetController::class, 'reset'])->name('dev.password.reset.execute');
    });

    // Support Ticket Visualization (Developer only)
    Route::middleware(['auth', 'web'])->group(function () {
        Route::get('/support-tickets/visualization', [SupportTicketVisualizationController::class, 'index'])->name('support.tickets.visualization');
        Route::get('/support-tickets/data', [SupportTicketVisualizationController::class, 'getData'])->name('support.tickets.data');
        Route::get('/support-tickets/export', [SupportTicketVisualizationController::class, 'export'])->name('support.tickets.export');
        Route::post('/support-tickets', [SupportTicketVisualizationController::class, 'store'])->name('support.tickets.store');
        Route::get('/support-tickets/{id}', [SupportTicketVisualizationController::class, 'show'])->name('support.tickets.show');
    });

    // Developer Dashboard
    Route::middleware(['auth', 'web'])->group(function () {
        Route::get('/developer', [\App\Http\Controllers\DeveloperController::class, 'index'])->name('developer.dashboard');
        Route::post('/developer/zip/execute', [\App\Http\Controllers\DeveloperController::class, 'executeZip'])->name('developer.zip.execute');
        Route::get('/developer/zip/output', [\App\Http\Controllers\DeveloperController::class, 'getZipOutput'])->name('developer.zip.output');
        Route::get('/developer/system-info', [\App\Http\Controllers\DeveloperController::class, 'getSystemInfo'])->name('developer.system.info');

        // Interrupteur des paiements Push (rôle « developer », vérifié dans le
        // contrôleur) : coupé, tout paiement Push échoue et le dépôt-vente est bloqué.
        Route::post('/developer/push-payments', [\App\Http\Controllers\PushPaymentSwitchController::class, 'update'])->name('developer.push-payments.update');

        // Lanceur de tests (rôle « developer » + interdit en production, cf. TestRunnerController)
        Route::get('/developer/tests', [\App\Http\Controllers\TestRunnerController::class, 'index'])->name('developer.tests');
        Route::post('/developer/tests/run', [\App\Http\Controllers\TestRunnerController::class, 'run'])->name('developer.tests.run');

        // Régularisation des identifiants Panelys partagés (lance la commande
        // users:regulariser-username-panelys et affiche sa sortie)
        Route::get('/developer/username-panelys', [\App\Http\Controllers\UsernamePanelysRegularisationController::class, 'index'])->name('developer.username-panelys');
        Route::post('/developer/username-panelys/run', [\App\Http\Controllers\UsernamePanelysRegularisationController::class, 'run'])->name('developer.username-panelys.run');
        Route::get('/developer/username-panelys/instantane/{nom}', [\App\Http\Controllers\UsernamePanelysRegularisationController::class, 'instantane'])->name('developer.username-panelys.instantane');

        // Délégation régionale des producteurs qui n'en ont pas : lance
        // farmers:completer-delegations, affiche le journal des producteurs
        // régularisés et l'exporte en Excel
        Route::get('/developer/delegations-producteurs', [\App\Http\Controllers\FarmerDelegationRegularisationController::class, 'index'])->name('developer.delegations-producteurs');
        Route::post('/developer/delegations-producteurs/run', [\App\Http\Controllers\FarmerDelegationRegularisationController::class, 'run'])->name('developer.delegations-producteurs.run');
        Route::get('/developer/delegations-producteurs/export', [\App\Http\Controllers\FarmerDelegationRegularisationController::class, 'export'])->name('developer.delegations-producteurs.export');

        // Duplicate Purchase Checker
        Route::get('/developer/duplicate-checker', [\App\Http\Controllers\DuplicatePurchaseController::class, 'index'])->name('developer.duplicate.checker');
        Route::post('/developer/duplicate-checker/check', [\App\Http\Controllers\DuplicatePurchaseController::class, 'check'])->name('developer.duplicate.check');

        // Duplicate Purchase Items Checker
        Route::get('/developer/duplicate-items', [\App\Http\Controllers\DuplicatePurchaseItemsController::class, 'index'])->name('developer.duplicate.items');
        Route::post('/developer/duplicate-items/check', [\App\Http\Controllers\DuplicatePurchaseItemsController::class, 'check'])->name('developer.duplicate.items.check');

        // Real Stock Validator
        Route::get('/developer/real-stock-validator', [\App\Http\Controllers\RealStockValidatorController::class, 'index'])->name('developer.real-stock.validator');
        Route::post('/developer/real-stock-validator/validate', [\App\Http\Controllers\RealStockValidatorController::class, 'validateStock'])->name('developer.real-stock.validate');
        Route::post('/developer/real-stock-validator/filter-uncharged-items', [\App\Http\Controllers\RealStockValidatorController::class, 'filterUnchargedItems'])->name('developer.real-stock.filter-uncharged-items');
        Route::post('/developer/real-stock-validator/filter-uncharged-purchases', [\App\Http\Controllers\RealStockValidatorController::class, 'filterUnchargedPurchases'])->name('developer.real-stock.filter-uncharged-purchases');

        // Agribusiness List Manager
        // Confrontation des trois sources sur l'agrement d'une cooperative :
        // SYDORE (la decision du Conseil), le miroir (ce que l'import en a
        // retenu) et SETBC (l'acces effectif). Un desaccord signale un import
        // en panne ou un alignement non joue.
        Route::get('/developer/agrements-ccc', [\App\Http\Controllers\CccAgrementStatusController::class, 'index'])->name('developer.ccc.agrements');

        Route::get('/developer/agribusiness-manager', [\App\Http\Controllers\AgribusinessListManagerController::class, 'index'])->name('developer.agribusiness.manager');
        Route::get('/developer/agribusiness/all', [\App\Http\Controllers\AgribusinessListManagerController::class, 'getAllAgribusinesses'])->name('developer.agribusiness.all');
        Route::get('/developer/agribusiness/lists', [\App\Http\Controllers\AgribusinessListManagerController::class, 'getLists'])->name('developer.agribusiness.lists');
        Route::post('/developer/agribusiness/save', [\App\Http\Controllers\AgribusinessListManagerController::class, 'saveLists'])->name('developer.agribusiness.save');
        Route::post('/developer/agribusiness/sealed-range/add', [\App\Http\Controllers\AgribusinessListManagerController::class, 'addSealedRange'])->name('developer.agribusiness.sealed-range.add');
        Route::delete('/developer/agribusiness/sealed-range/{id}', [\App\Http\Controllers\AgribusinessListManagerController::class, 'deleteSealedRange'])->name('developer.agribusiness.sealed-range.delete');
        // Chargement Duplicate Remover
        Route::get('/developer/chargement-duplicate-remover', [\App\Http\Controllers\ChargementDuplicateRemoverController::class, 'index'])->name('developer.chargement.duplicates');
        Route::post('/developer/chargement-duplicate-remover/check', [\App\Http\Controllers\ChargementDuplicateRemoverController::class, 'checkDuplicates'])->name('developer.chargement.duplicates.check');
        Route::post('/developer/chargement-duplicate-remover/remove', [\App\Http\Controllers\ChargementDuplicateRemoverController::class, 'removeDuplicates'])->name('developer.chargement.duplicates.remove');

        // Retrait de scellés : retirer des sacs d'un chargement, ou les supprimer
        // de leur achat (demandes récurrentes du support). Chaque action vérifie
        // le Gate « viewDeveloper » dans le contrôleur.
        Route::get('/developer/retrait-scelles', [\App\Http\Controllers\RetraitScellesController::class, 'index'])->name('developer.retrait-scelles');
        Route::get('/developer/retrait-scelles/chargements', [\App\Http\Controllers\RetraitScellesController::class, 'chargements'])->name('developer.retrait-scelles.chargements');
        Route::get('/developer/retrait-scelles/chargements/{chargement}/scelles', [\App\Http\Controllers\RetraitScellesController::class, 'scelles'])->name('developer.retrait-scelles.scelles');
        Route::get('/developer/retrait-scelles/modele', [\App\Http\Controllers\RetraitScellesController::class, 'modele'])->name('developer.retrait-scelles.modele');
        Route::post('/developer/retrait-scelles/fichier', [\App\Http\Controllers\RetraitScellesController::class, 'fichier'])->name('developer.retrait-scelles.fichier');
        Route::post('/developer/retrait-scelles/analyser', [\App\Http\Controllers\RetraitScellesController::class, 'analyser'])->name('developer.retrait-scelles.analyser');
        Route::post('/developer/retrait-scelles/executer', [\App\Http\Controllers\RetraitScellesController::class, 'executer'])->name('developer.retrait-scelles.executer');

        // Duplicate Sealed Chargement Items Analyzer
        Route::get('/developer/sealed-duplicates', [\App\Http\Controllers\DuplicateSealedChargementController::class, 'index'])->name('developer.sealed-duplicates');
        Route::get('/developer/sealed-duplicates/data', [\App\Http\Controllers\DuplicateSealedChargementController::class, 'getDuplicates'])->name('developer.sealed-duplicates.data');
        Route::get('/developer/sealed-duplicates/statistics', [\App\Http\Controllers\DuplicateSealedChargementController::class, 'getStatistics'])->name('developer.sealed-duplicates.stats');
        Route::get('/developer/sealed-duplicates/statuses', [\App\Http\Controllers\DuplicateSealedChargementController::class, 'getChargementStatuses'])->name('developer.sealed-duplicates.statuses');
        Route::get('/developer/sealed-duplicates/items-to-delete', [\App\Http\Controllers\DuplicateSealedChargementController::class, 'getItemsToDelete'])->name('developer.sealed-duplicates.items-to-delete');
        Route::post('/developer/sealed-duplicates/bulk-delete', [\App\Http\Controllers\DuplicateSealedChargementController::class, 'bulkDeleteDuplicates'])->name('developer.sealed-duplicates.bulk-delete');
        Route::post('/developer/sealed-duplicates/delete', [\App\Http\Controllers\DuplicateSealedChargementController::class, 'deleteDuplicate'])->name('developer.sealed-duplicates.delete');
        Route::get('/developer/sealed-duplicates/export', [\App\Http\Controllers\DuplicateSealedChargementController::class, 'exportDuplicates'])->name('developer.sealed-duplicates.export');

        // Depot-Vente Checker
        Route::get('/developer/depot-vente-checker', [\App\Http\Controllers\DepotVenteCheckerController::class, 'index'])->name('developer.depot-vente.checker');
        Route::post('/developer/depot-vente-checker/check', [\App\Http\Controllers\DepotVenteCheckerController::class, 'check'])->name('developer.depot-vente.check');

        // Paiement Failed Checker
        Route::get('/developer/paiement-failed-checker', [\App\Http\Controllers\PaiementFailedCheckerController::class, 'index'])->name('developer.paiement-failed.checker');
        Route::post('/developer/paiement-failed-checker/check', [\App\Http\Controllers\PaiementFailedCheckerController::class, 'check'])->name('developer.paiement-failed.check');

        // Sealed Range Import (Mass Assignment)
        Route::get('/developer/sealed-range-import', [\App\Http\Controllers\SealedRangeImportController::class, 'index'])->name('developer.sealed-range.import.index');
        Route::post('/developer/sealed-range-import/process', [\App\Http\Controllers\SealedRangeImportController::class, 'processExcel'])->name('developer.sealed-range.process');
        Route::post('/developer/sealed-range-import/import', [\App\Http\Controllers\SealedRangeImportController::class, 'importData'])->name('developer.sealed-range.import');
        Route::post('/developer/sealed-range-import/preview', [\App\Http\Controllers\SealedRangeImportController::class, 'preview'])->name('developer.sealed-range.preview');

        // Sealed Range Visualization
        Route::get('/developer/sealed-range-visualization', [\App\Http\Controllers\SealedRangeVisualizationController::class, 'index'])->name('developer.sealed-range.visualization');
        Route::get('/developer/sealed-range-visualization/years', [\App\Http\Controllers\SealedRangeVisualizationController::class, 'getAvailableYears'])->name('developer.sealed-range.years');
        Route::post('/developer/sealed-range-visualization/data', [\App\Http\Controllers\SealedRangeVisualizationController::class, 'getSealedRanges'])->name('developer.sealed-range.data');
        Route::get('/developer/sealed-range-visualization/delegations', [\App\Http\Controllers\SealedRangeVisualizationController::class, 'getDelegations'])->name('developer.sealed-range.delegations');
        Route::post('/developer/sealed-range-visualization/validate', [\App\Http\Controllers\SealedRangeVisualizationController::class, 'validateSealedCreation'])->name('developer.sealed-range.validate');
        Route::post('/developer/sealed-range-visualization/create', [\App\Http\Controllers\SealedRangeVisualizationController::class, 'createSealeds'])->name('developer.sealed-range.create');
        Route::get('/developer/sealed-range-visualization/progress', [\App\Http\Controllers\SealedRangeVisualizationController::class, 'getCreationProgress'])->name('developer.sealed-range.progress');
        Route::post('/developer/sealed-range-visualization/next-sequence', [\App\Http\Controllers\SealedRangeVisualizationController::class, 'getNextSequence'])->name('developer.sealed-range.next-sequence');

        // Agribusiness Dashboard Snapshot (view coop stats at a given date)
        Route::get('/developer/agribusiness-snapshot', [\App\Http\Controllers\AgribusinessDashboardSnapshotController::class, 'index'])->name('developer.agribusiness-snapshot.index');
        Route::post('/developer/agribusiness-snapshot/data', [\App\Http\Controllers\AgribusinessDashboardSnapshotController::class, 'getData'])->name('developer.agribusiness-snapshot.data');

        // Data Extraction - Depot-Vente
        Route::get('/developer/data-extraction', [\App\Http\Controllers\DeveloperDataExtractionController::class, 'index'])->name('developer.data-extraction.index');
        Route::post('/developer/data-extraction/export', [\App\Http\Controllers\DeveloperDataExtractionController::class, 'export'])->name('developer.data-extraction.export');
        Route::get('/developer/data-extraction/download/{filename}', [\App\Http\Controllers\DeveloperDataExtractionController::class, 'download'])->name('developer.data-extraction.download');

        // Data Extraction - Cooperatives
        Route::get('/developer/cooperative-extraction', [\App\Http\Controllers\DeveloperCooperativeExtractionController::class, 'index'])->name('developer.cooperative-extraction.index');
        Route::post('/developer/cooperative-extraction/export', [\App\Http\Controllers\DeveloperCooperativeExtractionController::class, 'export'])->name('developer.cooperative-extraction.export');
        Route::get('/developer/cooperative-extraction/download/{filename}', [\App\Http\Controllers\DeveloperCooperativeExtractionController::class, 'download'])->name('developer.cooperative-extraction.download');

        // Data Extraction - Farmers
        Route::get('/developer/farmer-extraction', [\App\Http\Controllers\DeveloperFarmerExtractionController::class, 'index'])->name('developer.farmer-extraction.index');
        Route::post('/developer/farmer-extraction/export', [\App\Http\Controllers\DeveloperFarmerExtractionController::class, 'export'])->name('developer.farmer-extraction.export');
        Route::get('/developer/farmer-extraction/download/{filename}', [\App\Http\Controllers\DeveloperFarmerExtractionController::class, 'download'])->name('developer.farmer-extraction.download');

        // Data Extraction - Pending Payments
        Route::get('/developer/payment-extraction', [\App\Http\Controllers\DeveloperPaymentExtractionController::class, 'index'])->name('developer.payment-extraction.index');
        Route::post('/developer/payment-extraction/export', [\App\Http\Controllers\DeveloperPaymentExtractionController::class, 'export'])->name('developer.payment-extraction.export');
        Route::get('/developer/payment-extraction/download/{filename}', [\App\Http\Controllers\DeveloperPaymentExtractionController::class, 'download'])->name('developer.payment-extraction.download');

        // Chargement Item Migration
        Route::get('/developer/chargement-item-migration', [\App\Http\Controllers\ChargementItemMigrationController::class, 'index'])->name('developer.chargement-item-migration.index');
        Route::post('/developer/chargement-item-migration/preview', [\App\Http\Controllers\ChargementItemMigrationController::class, 'preview'])->name('developer.chargement-item-migration.preview');
        Route::post('/developer/chargement-item-migration/migrate', [\App\Http\Controllers\ChargementItemMigrationController::class, 'migrate'])->name('developer.chargement-item-migration.migrate');
    });

    // Purchase Evolution Chart Routes
    // Étaient publiques (pentest, lot 3).
    Route::prefix('purchase-evolution')->middleware('auth')->name('admin.purchase.evolution.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\PurchaseEvolutionController::class, 'showEvolutionChart'])->name('chart');
        Route::get('/data', [\App\Http\Controllers\Admin\PurchaseEvolutionController::class, 'getPurchaseEvolution'])->name('data');
    });
