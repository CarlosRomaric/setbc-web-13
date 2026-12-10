<?php

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Laravel\Telescope\EntryType;
use Laravel\Telescope\IncomingEntry;
use Laravel\Telescope\Telescope;
use Laravel\Telescope\TelescopeApplicationServiceProvider;

class TelescopeServiceProvider extends TelescopeApplicationServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        // Telescope::night();

        $this->hideSensitiveRequestDetails();

        Telescope::filter(function (IncomingEntry $entry) {
            // Pentest V7 / revue appsec : les messages Livewire portent les
            // saisies (mots de passe des comptes créés depuis le back-office)
            // dans updates[] et serverMemo, hors d'atteinte des masques par clé.
            static::scrubLivewireMessage($entry);
            static::scrubTwoFactorPages($entry);

            //if ($this->app->environment('local')) {
                return true;
            //}

            // return $entry->isReportableException() ||
            //        $entry->isFailedRequest() ||
            //        $entry->isFailedJob() ||
            //        $entry->isScheduledTask() ||
            //        $entry->hasMonitoredTag();
        });
    }

    /**
     * Prevent sensitive request details from being logged by Telescope.
     *
     * @return void
     */
    protected function hideSensitiveRequestDetails()
    {
        // Pentest Panelys 09/12/2026, V7 : Telescope gardait les cookies de
        // session des autres comptes (rejouables) et les corps de requête en
        // clair. Masqué dans TOUS les environnements, local compris.
        Telescope::hideRequestParameters([
            '_token',
            'password',
            'password_confirmation',
            'current_password',
            'new_password',
            'new_password_confirmation',
            'pin',
            'otp',
            'code',
            'client_secret',
            'refresh_token',
            // Session enregistrée avec la requête : condensat bcrypt du mot de
            // passe posé par AuthenticateSession (pentest V2).
            'password_hash_web',
            'password_hash_api',
            // Second facteur Nova (revue appsec) : secret TOTP en cours
            // d'inscription et codes de secours, en session et en saisie.
            'recovery_code',
            'two_factor.pending_secret',
            'two_factor.new_recovery_codes',
        ]);

        Telescope::hideRequestHeaders([
            'cookie',
            'authorization',
            'x-csrf-token',
            'x-xsrf-token',
            'php-auth-pw',
        ]);

        Telescope::hideResponseParameters([
            'access_token',
            'refresh_token',
            'token',
            // Login mobile : le jeton est rendu dans success.token.
            'success.token',
            'data.token',
        ]);
    }

    /**
     * Vide le contenu d'une requête Livewire enregistrée par Telescope : on garde
     * l'URL, le statut et la durée, pas les données échangées.
     */
    public static function scrubLivewireMessage(IncomingEntry $entry): void
    {
        if ($entry->type !== EntryType::REQUEST
            || strpos((string) ($entry->content['uri'] ?? ''), '/livewire/message/') !== 0) {
            return;
        }

        $entry->content['payload'] = '[masqué : message Livewire]';
        $entry->content['response'] = '[masqué : message Livewire]';
    }

    /**
     * Écrans du second facteur : la réponse porte, dans les données de la vue,
     * le secret TOTP (inscription) et les codes de secours. Les masques par clé
     * de Telescope ne s'appliquent pas aux données de vue : on vide la réponse.
     */
    public static function scrubTwoFactorPages(IncomingEntry $entry): void
    {
        if ($entry->type !== EntryType::REQUEST
            || strpos((string) ($entry->content['uri'] ?? ''), '/securite/deux-facteurs') !== 0) {
            return;
        }

        $entry->content['payload'] = '[masqué : second facteur]';
        $entry->content['response'] = '[masqué : second facteur]';
    }

    /**
     * Register the Telescope gate.
     *
     * This gate determines who can access Telescope in non-local environments.
     *
     * @return void
     */
    protected function gate()
    {
        Gate::define('viewTelescope', function ($user) {
			if (config('app.env') == 'local') {
                return true;
            }
            return $user->isDeveloper();
        });
    }

}
