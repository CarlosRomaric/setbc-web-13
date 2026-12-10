<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\TwoFactorChangedNotification;
use App\Services\Auth\TwoFactor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Remet à zéro le second facteur d'un compte (téléphone perdu, codes de secours
 * épuisés). Le titulaire devra le réenregistrer à sa prochaine entrée dans Nova ;
 * ses sessions ouvertes et ses appareils de confiance sont invalidés.
 *
 *   php artisan 2fa:reinitialiser kone
 */
class ResetTwoFactor extends Command
{
    protected $signature = '2fa:reinitialiser {username : nom d\'utilisateur du compte} {--force : sans confirmation}';

    protected $description = 'Réinitialise le second facteur (Nova) d\'un compte';

    public function handle(TwoFactor $twoFactor): int
    {
        $user = User::where('username', $this->argument('username'))->first();
        if (! $user) {
            $this->error('Aucun compte avec ce nom d\'utilisateur.');

            return 1;
        }

        if (! $twoFactor->isEnabled($user)) {
            $this->info('Le second facteur n\'est pas activé sur ce compte : rien à faire.');

            return 0;
        }

        if (! $this->option('force') && ! $this->confirm("Réinitialiser le second facteur de {$user->username} ?")) {
            return 1;
        }

        $twoFactor->reset($user);
        Log::warning('Second facteur réinitialisé en ligne de commande.', ['user_id' => $user->id]);

        if (! empty($user->email)) {
            try {
                $user->notify(new TwoFactorChangedNotification('reset'));
            } catch (\Throwable $e) {
                $this->warn('Mail de notification non envoyé : ' . $e->getMessage());
            }
        }

        $this->info("Second facteur réinitialisé pour {$user->username}.");

        return 0;
    }
}
