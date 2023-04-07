<?php

namespace Database\Seeders\Assign;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class AssignPermissionsToAdministratorSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $permissions = [
            'PERMISSION LISTE', 'PERMISSION AJOUT', 'PERMISSION EDITION', 'PERMISSION SUPPRESSION',
            'ROLE LISTE', 'ROLE AJOUT', 'ROLE EDITION', 'ROLE SUPPRESSION', 'ROLE ASSIGN PERMISSION',
            'USER LISTE', 'USER AJOUT', 'USER EDITION', 'USER SUPPRESSION', 'USER ASSIGN ROLE',
            'CAMPAGNE LISTE', 'CAMPAGNE AJOUT', 'CAMPAGNE EDITION', 'CAMPAGNE SUPPRESSION',
            'COOPERATIVE LISTE', 'COOPERATIVE AJOUT', 'COOPERATIVE EDITION', 'COOPERATIVE SUPPRESSION',
            'DELEGUE LISTE', 'DELEGUE AJOUT', 'DELEGUE EDITION', 'DELEGUE SUPPRESSION',
            'PISTEUR LISTE', 'PISTEUR AJOUT', 'PISTEUR EDITION', 'PISTEUR SUPPRESSION',
            'MAGASINIER LISTE', 'MAGASINIER AJOUT', 'MAGASINIER EDITION', 'MAGASINIER SUPPRESSION',
            'PRODUCTEUR LISTE', 'PRODUCTEUR AJOUT', 'PRODUCTEUR DETAIL', 'PRODUCTEUR EDITION', 'PRODUCTEUR SUPPRESSION',
            'ACHETEUR LISTE', 'ACHETEUR AJOUT', 'ACHETEUR EDITION', 'ACHETEUR SUPPRESSION',
            'SPECULATION LISTE', 'SPECULATION AJOUT', 'SPECULATION EDITION', 'SPECULATION SUPPRESSION',
            'PARCELLE LISTE', 'PARCELLE AJOUT', 'PARCELLE DETAIL', 'PARCELLE EDITION', 'PARCELLE SUPPRESSION',
            'MAGASIN LISTE', 'MAGASIN AJOUT', 'MAGASIN EDITION', 'MAGASIN SUPPRESSION',
            'ACHAT HISTORIQUE', 'ACHAT DETAIL', 'UTILITAIRE',
            'TABLEAU DE BORD','SEALED LISTE','SEALED AJOUT','ACTIVE CAMPAGNE'
        ];

        foreach ($permissions as $permission) {
            Role::whereName('ADMINISTRATEUR')->first()->givePermissionTo(
              Permission::whereName($permission)->first()
            );
        }
    }
}
