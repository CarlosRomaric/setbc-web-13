<?php

namespace Tests\Feature\Monitoring;

use App\Http\Livewire\CooperativeActivitiesTable;
use App\Models\Agribusiness;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\Support\GrantsPermissions;
use Tests\TestCase;

/**
 * Le journal d'activités d'une coopérative (adresses IP, requêtes complètes,
 * réponses) n'est lisible que par le rôle DEVELOPER — au montage ET à chaque
 * requête Livewire suivante, qui ne repasse pas par le contrôleur.
 */
class CooperativeActivitiesTableAccesTest extends TestCase
{
    use DatabaseTransactions, GrantsPermissions;

    private Agribusiness $coop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->coop = Agribusiness::factory()->create();
    }

    private function monter()
    {
        return Livewire::test(CooperativeActivitiesTable::class, [
            'agribusinessId' => (string) $this->coop->id,
            'agribusinessReference' => $this->coop->reference,
        ]);
    }

    public function test_un_developpeur_voit_la_table(): void
    {
        $this->actingAs($this->userWithRole('DEVELOPER'));

        $this->monter()->assertOk()->set('status', 'failed')->assertOk();
    }

    public function test_un_autre_profil_est_refuse_au_montage(): void
    {
        $this->actingAs(User::factory()->coop($this->coop)->create());

        $this->monter()->assertForbidden();
    }

    public function test_un_compte_qui_perd_le_role_est_refuse_a_la_requete_suivante(): void
    {
        $developpeur = $this->userWithRole('DEVELOPER');
        $this->actingAs($developpeur);
        $table = $this->monter()->assertOk();

        $this->actingAs(User::factory()->create());

        $table->set('status', 'failed')->assertForbidden();
    }

    public function test_la_cooperative_ne_se_change_pas_depuis_le_navigateur(): void
    {
        $this->actingAs($this->userWithRole('DEVELOPER'));
        $autre = Agribusiness::factory()->create();

        $this->monter()->set('agribusinessId', (string) $autre->id)->assertForbidden();
    }
}
