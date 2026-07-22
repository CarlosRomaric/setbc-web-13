<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Support\GuideAudience;
use Illuminate\Database\Seeder;

/**
 * ============================================================================
 *  LES PERMISSIONS DU GUIDE INTERACTIF
 * ============================================================================
 *
 * Crée les deux permissions qui pilotent l'accès au guide, puis les rattache
 * aux rôles qui voyaient DÉJÀ le guide avant qu'on passe aux permissions — pour
 * ne rien casser au déploiement. Un admin pourra ensuite ajuster ces rôles dans
 * l'écran de gestion des rôles.
 *
 *   - GUIDE CONSULTATION -> voir le volet « Besoin d'aide ? »
 *       rôles : ADMIN. COOPERATIVE, ADMIN. COOPERATIVE SUPERVISEUR, ADG
 *   - GUIDE GESTION -> le lien + la page /guide + les écritures + l'aperçu
 *       rôle : DEVELOPER
 *
 * Idempotent (firstOrCreate + syncWithoutDetaching) : on peut le relancer sans
 * créer de doublon ni détacher ce qu'un admin aurait ajouté à la main.
 */
class GuidePermissionSeeder extends Seeder
{
    public function run()
    {
        // La permission de CONSULTATION, pour les publics du guide.
        $this->assign(GuideAudience::PERMISSION_CONSULT, [
            'ADMIN. COOPERATIVE',
            'ADMIN. COOPERATIVE SUPERVISEUR',
            'ADG',
        ]);

        // La permission de GESTION, pour le rédacteur du contenu.
        $this->assign(GuideAudience::PERMISSION_MANAGE, [
            'DEVELOPER',
        ]);

        $this->command->info('Guide permissions seeded successfully.');
    }

    /**
     * Crée la permission si besoin et la rattache aux rôles donnés (ceux qui
     * existent). syncWithoutDetaching ne touche pas aux rôles déjà attachés.
     */
    private function assign(string $permissionName, array $roleNames): void
    {
        $permission = Permission::firstOrCreate(['name' => $permissionName], [
            'name' => $permissionName,
        ]);

        $roleIds = Role::whereIn('name', $roleNames)->pluck('id')->all();

        if (! empty($roleIds)) {
            $permission->roles()->syncWithoutDetaching($roleIds);
        }
    }
}
