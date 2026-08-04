<?php

namespace Tests\Support;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * ============================================================================
 *  DONNER UN RÔLE ET UNE PERMISSION À UN UTILISATEUR, DANS UN TEST
 * ============================================================================
 *
 * ⚠️ LE PIÈGE QUE CE TRAIT DÉSAMORCE.
 *
 * En production, chaque ligne de la table `permissions` devient un Gate au
 * démarrage de l'application (AuthServiceProvider). Dans un test, on crée la
 * permission APRÈS ce démarrage : le Gate n'existe donc pas encore, et un
 * `can('MA PERMISSION')` répond faux — même après avoir tout branché
 * correctement en base. On perd une heure à chercher l'erreur dans son code.
 *
 * D'où les trois gestes ci-dessous : créer la permission, la rattacher aux rôles
 * de l'utilisateur, et (re)définir le Gate à la main.
 *
 * NB : Tests\Feature\Guide\GrantsGuidePermissions fait la même chose, en plus
 * ancien et sous un nom lié au guide. Ce trait-ci est sa version générique ;
 * l'autre pourra le remplacer le jour où l'on touchera aux tests du guide (on ne
 * refactorise pas des tests verts sans raison).
 */
trait GrantsPermissions
{
    /** Crée un utilisateur porteur de ce rôle (le rôle est créé s'il manque). */
    protected function userWithRole(string $roleName): User
    {
        $user = User::factory()->create();
        $role = Role::firstOrCreate(['name' => $roleName]);

        DB::table('role_user')->insert([
            'role_id' => $role->id,
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    /** Accorde cette permission aux rôles de cet utilisateur, Gate compris. */
    protected function grantPermission(User $user, string $permissionName): void
    {
        $permission = Permission::firstOrCreate(['name' => $permissionName]);

        $permission->roles()->syncWithoutDetaching($user->roles()->pluck('id')->all());
        $permission->load('roles');

        Gate::define($permissionName, function ($u) use ($permission) {
            return $u->hasPermissionTo($permission);
        });
    }
}
