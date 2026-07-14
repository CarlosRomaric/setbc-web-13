<?php

namespace Tests\Feature\Auth;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Rejet d'une demande d'inscription de coopérative.
 *
 * L'action supprime une AgribusinessSign et envoie un mail : elle était exposée
 * en GET (donc sans CSRF, déclenchable par un <img src>) et ouverte à n'importe
 * quel utilisateur connecté. Ces tests verrouillent les deux garanties.
 */
class RejectCooperativeTest extends TestCase
{
    use DatabaseTransactions;

    private function userWithRole(?string $roleName = null): User
    {
        $user = User::factory()->create(['is_active' => 1, 'first_activation' => 0]);

        if ($roleName !== null) {
            $role = Role::firstOrCreate(['name' => $roleName]);

            DB::table('role_user')->insert([
                'role_id' => $role->id,
                'user_id' => $user->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $user;
    }

    public function test_le_rejet_n_est_plus_accessible_en_get(): void
    {
        $this->actingAs($this->userWithRole('ADMINISTRATEUR'))
            ->get('/cooperative/rejet?phone=0700000000&raison=test')
            ->assertStatus(405);
    }

    public function test_un_utilisateur_sans_role_d_administration_ne_peut_pas_rejeter(): void
    {
        $this->actingAs($this->userWithRole())
            ->post(route('backend.cooperative.reject'), [
                'phone' => '0700000000',
                'raison' => 'documents non conformes',
            ])
            ->assertStatus(403);
    }

    public function test_un_administrateur_peut_rejeter(): void
    {
        // Aucune demande ne porte ce numéro : on vérifie que l'admin franchit
        // l'autorisation et atteint bien la logique métier (400 « introuvable »).
        $this->actingAs($this->userWithRole('ADMINISTRATEUR'))
            ->post(route('backend.cooperative.reject'), [
                'phone' => '0799999999',
                'raison' => 'documents non conformes',
            ])
            ->assertStatus(400);
    }
}
