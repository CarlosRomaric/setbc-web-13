<?php

namespace Tests\Feature\Tables;

use App\Http\Livewire\AgribusinessSign\Table as AgribusinessSignTable;
use App\Http\Livewire\Alert\AlertActivation;
use App\Http\Livewire\Alert\AlertTable;
use App\Http\Livewire\Backup\BackupTable;
use App\Http\Livewire\Guide\GuideQuestionTable;
use App\Http\Livewire\OperationDelegate\OperationDelegateTable;
use App\Http\Livewire\PurchaseContentiouse\PurchaseContentiouseTable;
use App\Http\Livewire\Storage\verifiedPurchaseItemTable;
use App\Models\Agribusiness;
use App\Models\Role;
use App\Models\User;
use App\Tables\BaseTable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Lot 2 de la migration des tables rappasoft vers App\Tables\BaseTable.
 *
 * Défauts corrigés en route, et vérifiés ici :
 *  - les recherches des opérations de délégués et des comptes à activer ne
 *    sortent plus de la coopérative ;
 *  - la liste des comptes à activer ne change plus le type du compte connecté
 *    (« type = "CONSEIL" » était une affectation) ;
 *  - la suppression en attente du guide ne peut pas être réécrite par le
 *    navigateur entre la question et la confirmation.
 */
class TablesLot2Test extends TestCase
{
    use DatabaseTransactions;

    private string $jeton;

    protected function setUp(): void
    {
        parent::setUp();

        $this->jeton = 'LOT2'.strtoupper(Str::random(6));
    }

    private function compteAvecRole(string $role, array $attributs = []): User
    {
        $user = User::factory()->create(array_merge(['type' => 'AUTRES'], $attributs));

        DB::table('role_user')->insert([
            'role_id' => Role::firstOrCreate(['name' => $role])->id,
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user->fresh();
    }

    private function operation(User $initiateur, User $delegue, string $libelle): void
    {
        DB::table('operations_delegates')->insert([
            'id' => (string) Str::uuid(),
            'libelle' => $libelle,
            'initiator_id' => $initiateur->id,
            'delegue_id' => $delegue->id,
            'amount' => 5000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @test */
    public function chaque_table_du_lot_s_affiche_avec_le_gabarit_maison(): void
    {
        Gate::before(fn () => true);
        $this->actingAs($this->compteAvecRole('DEVELOPER'));
        session()->put('storage_id', (string) Str::uuid());

        foreach ([
            verifiedPurchaseItemTable::class,
            OperationDelegateTable::class,
            BackupTable::class,
            PurchaseContentiouseTable::class,
            GuideQuestionTable::class,
            AgribusinessSignTable::class,
            AlertTable::class,
            AlertActivation::class,
        ] as $classe) {
            $this->assertTrue(is_subclass_of($classe, BaseTable::class), $classe);

            Livewire::test($classe)
                ->assertOk()
                ->assertSee('wire:model.debounce.500ms="search"', false);
        }

        Livewire::test(\App\Http\Livewire\Year\DepotVenteTable::class, ['year' => \App\Models\Year::factory()->create()])
            ->assertOk()
            ->assertSee('wire:model.debounce.500ms="search"', false);
    }

    /** @test */
    public function la_recherche_des_operations_reste_dans_la_cooperative(): void
    {
        $maCoop = Agribusiness::factory()->create();
        $autreCoop = Agribusiness::factory()->create();

        $moi = $this->compteAvecRole('ADMIN. COOPERATIVE', ['agribusiness_id' => $maCoop->id]);
        $monDelegue = User::factory()->create(['agribusiness_id' => $maCoop->id]);
        $autre = User::factory()->create(['agribusiness_id' => $autreCoop->id]);
        $autreDelegue = User::factory()->create(['agribusiness_id' => $autreCoop->id]);

        $this->operation($moi, $monDelegue, $this->jeton.'MIENNE');
        $this->operation($autre, $autreDelegue, $this->jeton.'AUTRE');

        $this->actingAs($moi);

        Livewire::test(OperationDelegateTable::class)
            ->set('search', $this->jeton)
            ->assertSee($this->jeton.'MIENNE')
            ->assertDontSee($this->jeton.'AUTRE');
    }

    /** @test */
    public function la_recherche_des_comptes_a_activer_reste_dans_la_cooperative(): void
    {
        $maCoop = Agribusiness::factory()->create();
        $autreCoop = Agribusiness::factory()->create();

        User::factory()->create(['agribusiness_id' => $maCoop->id, 'first_activation' => 0, 'lastname' => $this->jeton.'MIEN']);
        User::factory()->create(['agribusiness_id' => $autreCoop->id, 'first_activation' => 0, 'lastname' => $this->jeton.'AUTRE']);

        $this->actingAs($this->compteAvecRole('ADMIN. COOPERATIVE', ['agribusiness_id' => $maCoop->id]));

        Livewire::test(AlertActivation::class)
            ->set('search', $this->jeton)
            ->assertSee($this->jeton.'MIEN')
            ->assertDontSee($this->jeton.'AUTRE');
    }

    /** @test */
    public function la_liste_des_comptes_a_activer_ne_change_pas_le_type_du_compte_connecte(): void
    {
        $maCoop = Agribusiness::factory()->create();
        User::factory()->create(['agribusiness_id' => $maCoop->id, 'first_activation' => 0]);

        $moi = $this->compteAvecRole('ADMIN. COOPERATIVE', ['agribusiness_id' => $maCoop->id, 'type' => 'COOPERATIVE']);
        $this->actingAs($moi);

        Livewire::test(AlertActivation::class)->assertOk();

        $this->assertSame('COOPERATIVE', auth()->user()->type);
    }

    /** @test */
    public function la_suppression_en_attente_du_guide_est_verrouillee(): void
    {
        Gate::before(fn () => true);
        $this->actingAs($this->compteAvecRole('DEVELOPER'));

        // LockedPropertyException est une erreur HTTP 403, rendue en réponse par Livewire.
        Livewire::test(GuideQuestionTable::class)
            ->set('pendingDeleteId', (string) Str::uuid())
            ->assertForbidden();
    }
}
