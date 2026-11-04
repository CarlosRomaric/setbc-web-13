<?php

namespace Tests\Feature\Mcp;

use App\Models\Permission;
use App\Models\Role;
use App\Support\McpAccess;
use Database\Seeders\McpPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Le seeder des permissions MCP, réellement exécuté. Il a échoué sur QA
 * (04/11/2026) : l'id de permission, objet Uuid, devenait NULL dans attach().
 */
class McpPermissionSeederTest extends TestCase
{
    use DatabaseTransactions;

    public function test_les_cinq_permissions_sont_donnees_a_developer_et_le_seeder_est_rejouable()
    {
        $developer = Role::firstOrCreate(['name' => 'DEVELOPER']);

        $this->seed(McpPermissionSeeder::class);
        $this->seed(McpPermissionSeeder::class);

        foreach (McpAccess::ALL as $name) {
            $permission = Permission::where('name', $name)->firstOrFail();
            $this->assertSame(1, DB::table('permission_role')
                ->where('permission_id', (string) $permission->id)
                ->where('role_id', (string) $developer->id)
                ->count(), "{$name} doit être rattachée une fois à DEVELOPER");
        }
    }
}
