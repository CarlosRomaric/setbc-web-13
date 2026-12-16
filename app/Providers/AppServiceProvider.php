<?php

namespace App\Providers;

use App\Services\Auth\LoginGuard;
use App\Services\Auth\Rules\DeactivatedAccountRule;
use App\Services\Auth\Rules\DisabledAgribusinessRule;
use App\Services\Auth\Rules\ForbiddenRoleRule;
use App\Services\Signup\RedisSignupDraftRepository;
use App\Services\Signup\SignupDraftRepository;
use App\Services\Ccc\CccDocumentFetcher;
use App\Services\Ccc\CccDocumentIndisponibleFetcher;
use App\Services\Ccc\CccDocumentStore;
use App\Services\Ccc\CccIndisponibleReader;
use App\Services\Ccc\AgrementMiroir;
use App\Services\Ccc\CccReader;
use App\Services\Ccc\CopieLocaleCccReader;
use App\Services\Ccc\FilesystemCccDocumentFetcher;
use App\Services\Ccc\LinkedServerCccReader;
use App\Services\Ccc\SftpCccDocumentFetcher;
use App\Services\Cooperative\CooperativeNonAgreee;
use App\Services\Sms\PanelysSmsGateway;
use App\Services\Sms\SmsGateway;
use App\Support\CampagneVisible;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    /**
     * ========================================================================
     *  LA « NOTICE DE MONTAGE » DE L'APPLICATION
     * ========================================================================
     *
     * Ce fichier répond à une question précise : quand un contrôleur réclame un
     * objet, comment Laravel doit-il le fabriquer ?
     *
     * Souvenez-vous du contrôleur de connexion :
     *
     *      public function login(LoginRequest $request, LoginGuard $guard, ...)
     *
     * On n'écrit JAMAIS « new LoginGuard(...) » nous-mêmes. On se contente de
     * dire « j'ai besoin d'un LoginGuard », et Laravel nous le fournit tout prêt.
     * Ce mécanisme s'appelle le CONTENEUR DE SERVICES, et la méthode register()
     * ci-dessous est l'endroit où on lui apprend à fabriquer nos objets.
     *
     * « bind » veut dire « lier » : lier un nom à une façon de le construire.
     */
    public function register()
    {
        $this->app->scoped(\App\Services\Sealed\SealedFormatRegistry::class);

        // --------------------------------------------------------------------
        // 1) LE VIDEUR DE LA CONNEXION, ET SA LISTE DE CONTRÔLES
        // --------------------------------------------------------------------
        //
        // On explique ici à Laravel : « quand quelqu'un demande un LoginGuard,
        // construis-le avec ces trois règles, DANS CET ORDRE. »
        //
        // >>> C'EST ICI QU'ON AJOUTE UN NOUVEAU MOTIF DE REFUS DE CONNEXION. <<<
        //
        // Concrètement, pour interdire l'accès aux comptes non vérifiés par
        // exemple, il suffirait de :
        //      a) créer une classe App\Services\Auth\Rules\UnverifiedAccountRule
        //         qui implémente LoginRule (une vingtaine de lignes) ;
        //      b) ajouter UNE ligne dans la liste ci-dessous.
        //
        // Et c'est tout. Ni LoginGuard ni LoginController ne sont modifiés — ils
        // n'ont même pas besoin d'être relus. C'est exactement ce qu'on cherche :
        // du code qu'on ÉTEND sans le RÉÉCRIRE.
        //
        // L'ordre des règles compte, car LoginGuard s'arrête au premier refus :
        // c'est lui qui détermine quel message verra un utilisateur qui cumule
        // plusieurs motifs (coopérative fermée ET compte désactivé, par exemple).
        $this->app->bind(LoginGuard::class, function ($app) {
            return new LoginGuard([
                $app->make(DisabledAgribusinessRule::class),  // 1. sa coopérative est-elle ouverte ?
                $app->make(DeactivatedAccountRule::class),    // 2. son compte est-il actif ?
                $app->make(ForbiddenRoleRule::class),         // 3. son rôle a-t-il le droit d'entrer ?
            ]);
        });

        // --------------------------------------------------------------------
        // 2) LES BROUILLONS D'INSCRIPTION DES COOPÉRATIVES
        // --------------------------------------------------------------------
        //
        // Traduction de la ligne ci-dessous : « quand une classe réclame le
        // CONTRAT SignupDraftRepository, donne-lui la version Redis. »
        //
        // C'est la clé de voûte de tout le mécanisme. Le contrôleur, lui, ne
        // demande que le contrat — il ignore totalement l'existence de Redis.
        //
        // Du coup, un test peut dire « pour cette fois, donne-lui plutôt ma
        // version en mémoire » (via $this->app->instance(...)), et le contrôleur
        // fonctionne à l'identique, sans qu'aucun serveur Redis ne tourne.
        // C'est exactement ce que fait tests/Feature/Auth/SignupStepTwoAccessTest.
        $this->app->bind(SignupDraftRepository::class, RedisSignupDraftRepository::class);

        // --------------------------------------------------------------------
        // 3) LA PASSERELLE SMS
        // --------------------------------------------------------------------
        //
        // « Quand quelqu'un demande un SmsGateway, donne-lui la passerelle Panelys. »
        //
        // C'est l'unique ligne qui relie l'interface à son implémentation réelle.
        // Le jour où l'on change de fournisseur de SMS, on écrit une classe qui
        // implémente SmsGateway et on remplace PanelysSmsGateway ici : rien
        // d'autre ne bouge dans l'application.
        //
        // Les tests, eux, remplacent ce lien par un faux (voir
        // Tests\Support\FakeSmsGateway) : aucun SMS réel n'est jamais envoyé — ni
        // facturé — pendant la suite de tests.
        $this->app->bind(SmsGateway::class, PanelysSmsGateway::class);

        // --------------------------------------------------------------------
        // 4) « CETTE COOPÉRATIVE EST-ELLE FERMÉE FAUTE D'AGRÉMENT ? »
        // --------------------------------------------------------------------
        //
        // « singleton » et non « bind » : la différence est ici FONCTIONNELLE,
        // pas cosmétique. Ces deux objets mémorisent leur réponse pour la durée
        // de la requête, et cette mémoire n'a de valeur que si tout le monde
        // parle au MÊME objet.
        //
        // Avec « bind », chaque appelant recevrait un exemplaire neuf, à la
        // mémoire vide : le tableau de bord relirait le miroir des agréments
        // — près de 10 000 lignes — une fois par tuile.
        //
        // La règle de connexion (DisabledAgribusinessRule) et la portée
        // Year::enCours() consultent ainsi le même verdict, ce qui garantit en
        // prime qu'ils ne peuvent pas se contredire au sein d'une même requête.
        $this->app->singleton(AgrementMiroir::class);
        $this->app->singleton(CooperativeNonAgreee::class);
        $this->app->singleton(CampagneVisible::class);

        $this->enregistrerLeReferentielDuConseil();
    }

    /**
     * ------------------------------------------------------------------------
     * 4) LE RÉFÉRENTIEL DU CONSEIL (SICOPS / SYDORE)
     * ------------------------------------------------------------------------
     *
     * Deux liens, tous deux INERTES PAR DÉFAUT. Il faut une décision explicite
     * dans le .env pour que quoi que ce soit sorte vers le Conseil.
     *
     * ⚠️ On lit config('database.connections.X.driver') plutôt que
     * DB::connection(X)->getDriverName(). La différence est capitale : la
     * seconde forme OUVRIRAIT LA CONNEXION ici même, à l'enregistrement des
     * services — c'est-à-dire à chaque commande artisan, sur chaque poste, y
     * compris sans VPN. « php artisan » deviendrait inutilisable en
     * développement. Lire la configuration ne coûte rien et suffit.
     */
    private function enregistrerLeReferentielDuConseil(): void
    {
        $connexion = config('ccc.connexion');
        $pilote = config("database.connections.{$connexion}.driver");

        // En développement, une copie locale du référentiel remplace le serveur
        // lié : le traitement tourne alors sur des données RÉELLES, sans VPN.
        //
        // ⚠️ Surtout pas de « return » ici : les liens du récupérateur de
        // documents sont posés plus bas, et les sauter laisserait la commande
        // sans aucune implémentation à résoudre.
        if (config('ccc.copie_locale.active')) {
            $this->app->bind(CccReader::class, fn () => new CopieLocaleCccReader(
                (string) config('ccc.copie_locale.connexion'),
                (string) config('ccc.copie_locale.sicops'),
                (string) config('ccc.copie_locale.sydore')
            ));
        }
        // La lecture n'a de sens que sur SQL Server : c'est lui, et lui seul, qui
        // détient la passerelle vers le serveur lié.
        elseif (config('ccc.enabled') && in_array($pilote, ['sqlsrv', 'dblib'], true)) {
            $this->app->bind(CccReader::class, fn () => new LinkedServerCccReader(
                (string) $connexion,
                (string) config('ccc.serveur_lie')
            ));
        } else {
            $this->app->bind(CccReader::class, CccIndisponibleReader::class);
        }

        // Tant que l'équipe DATA-VM-2 n'a pas ouvert l'accès au partage, le
        // pilote reste vide : l'import tourne, rapporte, et ne crée rien.
        if (config('ccc.documents.driver') === 'sftp') {
            $this->app->bind(CccDocumentFetcher::class, fn () => new SftpCccDocumentFetcher([
                'hote' => (string) config('ccc.documents.sftp.hote'),
                'port' => (int) config('ccc.documents.sftp.port'),
                'utilisateur' => (string) config('ccc.documents.sftp.utilisateur'),
                'motdepasse' => (string) config('ccc.documents.sftp.motdepasse'),
                'racine' => (string) config('ccc.documents.sftp.racine'),
                'taille_max_ko' => (float) config('ccc.documents.taille_max_ko'),
            ]));
        } elseif (config('ccc.documents.driver') === 'filesystem') {
            $this->app->bind(CccDocumentFetcher::class, fn () => new FilesystemCccDocumentFetcher(
                config('ccc.documents.racine'),
                (string) config('ccc.documents.prefixe_distant')
            ));
        } else {
            $this->app->bind(CccDocumentFetcher::class, CccDocumentIndisponibleFetcher::class);
        }

        $this->app->bind(CccDocumentStore::class, fn ($app) => new CccDocumentStore(
            $app->make(CccDocumentFetcher::class),
            (float) config('ccc.documents.taille_max_ko')
        ));
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        // Enregistrer le composant Livewire pour les types d'achat
        Livewire::component('purchase.purchase-evolution-chart', \App\Http\Livewire\Purchase\PurchaseEvolutionChart::class);

        // Libellés des tables maison (App\Tables\BaseTable), repris de rappasoft.
        $this->loadJsonTranslationsFrom(resource_path('lang/datatable'));
    }
}
