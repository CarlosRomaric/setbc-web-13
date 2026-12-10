<?php

use App\Models\Permission;
use App\Models\Role;
use App\Support\NovaAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Remplace la liste de noms d'utilisateur écrite en dur dans le Gate viewNova
 * par la permission NOVA ACCES, portée par le rôle NOVA (voir App\Support\NovaAccess).
 *
 * Les comptes de l'ancienne liste reçoivent le rôle NOVA : personne ne perd
 * l'accès, personne ne le gagne. Rejouable sans effet de bord.
 */
class CreateNovaAccessPermission extends Migration
{
    /** La liste en dur de NovaServiceProvider au 10/12/2026. */
    private const ANCIENNE_LISTE = ['kone', 'eric', 'selma', 'nadou', 'cto', 'conseilcc', 'lamine', 'rodrigue'];

    public function up()
    {
        $permission = Permission::firstOrCreate(['name' => NovaAccess::PERMISSION], ['name' => NovaAccess::PERMISSION]);
        $role = Role::firstOrCreate(['name' => NovaAccess::ROLE], ['name' => NovaAccess::ROLE]);

        // (string) : l'id est un objet LazyUuidFromString (voir McpPermissionSeeder).
        $permissionId = (string) $permission->id;
        $roleId = (string) $role->id;

        if (! DB::table('permission_role')->where('permission_id', $permissionId)->where('role_id', $roleId)->exists()) {
            DB::table('permission_role')->insert([
                'permission_id' => $permissionId,
                'role_id' => $roleId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $userIds = DB::table('users')->whereIn('username', self::ANCIENNE_LISTE)->pluck('id');
        foreach ($userIds as $userId) {
            $exists = DB::table('role_user')->where('role_id', $roleId)->where('user_id', $userId)->exists();
            if (! $exists) {
                DB::table('role_user')->insert([
                    'role_id' => $roleId,
                    'user_id' => $userId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down()
    {
        $roleId = DB::table('roles')->where('name', NovaAccess::ROLE)->value('id');
        $permissionId = DB::table('permissions')->where('name', NovaAccess::PERMISSION)->value('id');

        if ($roleId) {
            DB::table('role_user')->where('role_id', $roleId)->delete();
            DB::table('permission_role')->where('role_id', $roleId)->delete();
            DB::table('roles')->where('id', $roleId)->delete();
        }
        if ($permissionId) {
            DB::table('permission_role')->where('permission_id', $permissionId)->delete();
            DB::table('permissions')->where('id', $permissionId)->delete();
        }
    }
}
