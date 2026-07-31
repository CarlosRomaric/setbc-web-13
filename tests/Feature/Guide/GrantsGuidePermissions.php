<?php

namespace Tests\Feature\Guide;

use App\Models\Permission;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * ============================================================================
 *  ACCORDER UNE PERMISSION DU GUIDE DANS UN TEST
 * ============================================================================
 *
 * En production, chaque permission de la table `permissions` devient un Gate au
 * démarrage (AuthServiceProvider). Dans un test, on crée la permission APRÈS ce
 * démarrage : le Gate n'existe donc pas encore. Ce helper fait les trois gestes
 * nécessaires pour qu'un `can()` reconnaisse la permission :
 *   1. créer la permission (idempotent) ;
 *   2. la rattacher au(x) rôle(s) de l'utilisateur ;
 *   3. (re)définir le Gate, exactement comme le fait AuthServiceProvider.
 */
trait GrantsGuidePermissions
{
    protected function grantGuidePermission(User $user, string $permissionName): void
    {
        $permission = Permission::firstOrCreate(['name' => $permissionName]);

        $permission->roles()->syncWithoutDetaching($user->roles()->pluck('id')->all());
        $permission->load('roles');

        Gate::define($permissionName, function ($u) use ($permission) {
            return $u->hasPermissionTo($permission);
        });
    }
}
