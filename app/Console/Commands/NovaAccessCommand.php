<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use App\Support\NovaAccess;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Donne ou retire l'accès à Nova (rôle NOVA, permission NOVA ACCES).
 *
 * ⚠️ Volontairement HORS du back-office web : un ADMINISTRATEUR qui peut
 * attribuer rôles et permissions se serait ouvert Nova lui-même (revue appsec
 * du second facteur). Attribuer l'accès demande donc l'accès au serveur.
 *
 *   php artisan nova:acces jdupont            # donner
 *   php artisan nova:acces jdupont --retirer  # retirer
 *   php artisan nova:acces --liste            # qui a l'accès
 */
class NovaAccessCommand extends Command
{
    protected $signature = 'nova:acces {username? : nom d\'utilisateur} {--retirer : retirer l\'accès} {--liste : lister les comptes qui ont l\'accès}';

    protected $description = 'Donne, retire ou liste l\'accès à Nova (rôle NOVA)';

    public function handle(): int
    {
        $role = Role::where('name', NovaAccess::ROLE)->first();
        if (! $role) {
            $this->error('Rôle NOVA introuvable : lancer les migrations (create_nova_access_permission).');

            return 1;
        }
        $roleId = (string) $role->id;

        if ($this->option('liste')) {
            $this->table(['Utilisateur', 'Email', 'Second facteur'], User::whereHas('roles', fn ($q) => $q->where('roles.id', $roleId))
                ->orderBy('username')->get()
                ->map(fn ($u) => [$u->username, $u->email, $u->two_factor_confirmed_at ? 'activé' : 'à enregistrer'])
                ->all());

            return 0;
        }

        $user = User::where('username', (string) $this->argument('username'))->first();
        if (! $user) {
            $this->error('Aucun compte avec ce nom d\'utilisateur.');

            return 1;
        }

        $query = DB::table('role_user')->where('role_id', $roleId)->where('user_id', $user->id);

        if ($this->option('retirer')) {
            $query->delete();
            Log::warning('Accès Nova retiré en ligne de commande.', ['user_id' => $user->id]);
            $this->info("Accès Nova retiré à {$user->username}.");

            return 0;
        }

        if (! $query->exists()) {
            DB::table('role_user')->insert([
                'role_id' => $roleId, 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Log::warning('Accès Nova donné en ligne de commande.', ['user_id' => $user->id]);
        $this->info("Accès Nova donné à {$user->username}. Le second facteur lui sera demandé à sa première connexion à /admin.");

        return 0;
    }
}
