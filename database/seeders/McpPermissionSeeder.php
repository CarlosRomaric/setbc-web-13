<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Support\McpAccess;
use Illuminate\Database\Seeder;

/**
 * Les cinq permissions du serveur MCP (voir App\Support\McpAccess), données au
 * rôle DEVELOPER. Les autres rôles les reçoivent dans l'écran de gestion des
 * rôles, au cas par cas : c'est un accès à la base de production.
 *
 *   php artisan db:seed --class=McpPermissionSeeder
 *
 * Rejouable sans effet de bord (firstOrCreate, rattachement seulement s'il manque).
 */
class McpPermissionSeeder extends Seeder
{
    public function run()
    {
        $developer = Role::where('name', 'DEVELOPER')->first();

        foreach (McpAccess::ALL as $name) {
            $permission = Permission::firstOrCreate(['name' => $name], ['name' => $name]);

            // ⚠️ (string) OBLIGATOIRE : l'id est un objet LazyUuidFromString.
            // attach() le convertit en tableau et en tire DEUX valeurs, dont une
            // nulle — « Cannot insert the value NULL into column permission_id »
            // (vu sur QA le 04/11/2026).
            $permissionId = (string) $permission->id;

            if ($developer && ! $developer->permissions()->where('permission_id', $permissionId)->exists()) {
                $developer->permissions()->attach($permissionId);
                $this->command->info("{$name} : donnée au rôle DEVELOPER.");
            }
        }

        $this->command->info('Permissions MCP en place.');
    }
}
