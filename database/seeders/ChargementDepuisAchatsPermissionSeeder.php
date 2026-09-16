<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Support\ChargementDepuisAchatsAccess;
use Illuminate\Database\Seeder;

/**
 * ============================================================================
 *  LA PERMISSION « CONSTITUER UN CHARGEMENT DEPUIS LES ACHATS »
 * ============================================================================
 *
 *   CHARGEMENT DEPUIS ACHATS -> le bouton, l'écran de sélection, la validation
 *       rôle au départ : ADG (le « Gestionnaire de chargement »)
 *
 * Ouvrir ce mode à d'autres rôles est une décision d'administration : elle se
 * prend dans l'écran de gestion des rôles, sans redéploiement.
 *
 * ⚠️ CE SEEDER DOIT ÊTRE PASSÉ SUR CHAQUE ENVIRONNEMENT (local, QA, production).
 * Les permissions vivent en BASE. Tant qu'elle n'existe pas dans la table
 * `permissions`, son Gate n'existe pas : le bouton reste invisible pour tout le
 * monde, sans aucune erreur — le piège déjà vécu avec COOPERATIVES ACTIVES,
 * FRAIS GESTION et GUIDE CONSULTATION.
 *
 * Idempotent (firstOrCreate + syncWithoutDetaching) :
 *
 *     php artisan db:seed --class=ChargementDepuisAchatsPermissionSeeder
 */
class ChargementDepuisAchatsPermissionSeeder extends Seeder
{
    public function run()
    {
        // whereIn : si le rôle manque sur un environnement, rien n'échoue.
        $roleIds = Role::whereIn('name', ['ADG'])->pluck('id')->all();

        foreach (ChargementDepuisAchatsAccess::ALL as $name) {
            $permission = Permission::firstOrCreate(['name' => $name], ['name' => $name]);

            if (! empty($roleIds)) {
                $permission->roles()->syncWithoutDetaching($roleIds);
            }
        }

        if ($this->command) {
            $this->command->info('Chargement depuis achats permission seeded successfully.');
        }
    }
}
