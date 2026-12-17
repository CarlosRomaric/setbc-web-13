<?php

namespace Tests\Feature\Tables;

use App\Http\Livewire\Adg\AdgTable;
use App\Http\Livewire\ChargementItem\ChargementItemTable;
use App\Http\Livewire\FarmerImpacted\FarmerImpactedTable;
use App\Http\Livewire\FarmerPreRegister\FarmerPreRegisterTable;
use App\Http\Livewire\Fee\FeeTable;
use App\Http\Livewire\RechargeRequest\RechargeRequestTable;
use App\Http\Livewire\Rechargement\RechargementPosTable;
use App\Http\Livewire\Year\ChargementTable as YearChargementTable;
use App\Http\Livewire\Year\RechargementPosTable as YearRechargementPosTable;
use App\Http\Livewire\Year\RechargementTable as YearRechargementTable;
use App\Models\Agribusiness;
use App\Models\Chargement;
use App\Models\Farmer;
use App\Models\Role;
use App\Models\User;
use App\Models\Year;
use App\Tables\BaseTable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Lot 3 de la migration des tables rappasoft vers App\Tables\BaseTable.
 *
 * Défauts corrigés en route, et vérifiés ici :
 *  - les recherches des rechargements, des demandes de rechargement, des
 *    chargements de la campagne et des pré-inscrits ne sortent plus de la
 *    coopérative ;
 *  - la recherche des chargements hors coopérative ne vise plus une colonne
 *    inexistante (erreur SQL) ;
 *  - la liste des ADG ne plante plus pour un profil non prévu ;
 *  - les suppressions de masse sans droit ont disparu.
 */
class TablesLot3Test extends TestCase
{
    use DatabaseTransactions;

    private string $jeton;

    protected function setUp(): void
    {
        parent::setUp();

        $this->jeton = 'LOT3'.strtoupper(Str::random(6));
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

    private function rechargement(User $auteur, string $titre, string $type = 'POS'): void
    {
        DB::table('rechargements')->insert([
            'id' => (string) Str::uuid(),
            'reference' => $titre,
            'user_id' => $auteur->id,
            'autor' => $auteur->lastname,
            'date' => now()->toDateString(),
            'title' => $titre,
            'amount' => 5000,
            'pj' => 'piece.pdf',
            'status' => 'PENDING',
            'type' => $type,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @test */
    public function chaque_table_du_lot_s_affiche_avec_le_gabarit_maison(): void
    {
        Gate::before(fn () => true);
        $this->actingAs($this->compteAvecRole('DEVELOPER'));
        $year = Year::factory()->create();

        $tables = [
            [FeeTable::class, []],
            [RechargeRequestTable::class, []],
            [RechargementPosTable::class, []],
            [ChargementItemTable::class, []],
            [AdgTable::class, []],
            [FarmerImpactedTable::class, ['year' => $year]],
            [FarmerPreRegisterTable::class, []],
            [YearRechargementTable::class, ['year' => $year]],
            [YearRechargementPosTable::class, ['year' => $year]],
            [YearChargementTable::class, ['year' => $year]],
        ];

        foreach ($tables as [$classe, $parametres]) {
            $this->assertTrue(is_subclass_of($classe, BaseTable::class), $classe);
            $this->assertFalse(method_exists($classe, 'destroySelected'), $classe.' garde une suppression de masse.');

            $composant = Livewire::test($classe, $parametres)->assertOk();

            if ($classe !== FeeTable::class) {
                $composant->assertSee('wire:model.debounce.500ms="search"', false);
            }
        }
    }

    /** @test */
    public function la_recherche_des_rechargements_pos_reste_dans_la_cooperative(): void
    {
        $maCoop = Agribusiness::factory()->create();
        $autreCoop = Agribusiness::factory()->create();

        $moi = $this->compteAvecRole('ADMIN. COOPERATIVE', ['type' => 'COOPERATIVE', 'agribusiness_id' => $maCoop->id]);
        $autre = User::factory()->create(['agribusiness_id' => $autreCoop->id]);

        $this->rechargement($moi, $this->jeton.'MIEN');
        $this->rechargement($autre, $this->jeton.'AUTRE');

        $this->actingAs($moi);

        Livewire::test(RechargementPosTable::class)
            ->set('search', $this->jeton)
            ->assertSee($this->jeton.'MIEN')
            ->assertDontSee($this->jeton.'AUTRE');

        Livewire::test(YearRechargementPosTable::class, ['year' => Year::factory()->create([
            'year_start_at' => now()->subMonth(),
            'year_end_at' => now()->addMonth(),
        ])])
            ->set('search', $this->jeton)
            ->assertSee($this->jeton.'MIEN')
            ->assertDontSee($this->jeton.'AUTRE');
    }

    /** @test */
    public function la_recherche_des_demandes_de_rechargement_reste_dans_la_cooperative(): void
    {
        $maCoop = Agribusiness::factory()->create();
        $autreCoop = Agribusiness::factory()->create();

        $moi = $this->compteAvecRole('ADMIN. COOPERATIVE', ['type' => 'COOPERATIVE', 'agribusiness_id' => $maCoop->id]);
        $monDelegue = User::factory()->create(['agribusiness_id' => $maCoop->id, 'lastname' => $this->jeton.'MIEN']);
        $autreDelegue = User::factory()->create(['agribusiness_id' => $autreCoop->id, 'lastname' => $this->jeton.'AUTRE']);

        foreach ([$monDelegue, $autreDelegue] as $delegue) {
            DB::table('recharge_requests')->insert([
                'id' => (string) Str::uuid(),
                'amount' => 1000,
                'recharge_amount' => 1000,
                'user_id' => $delegue->id,
                'status' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actingAs($moi);

        Livewire::test(RechargeRequestTable::class)
            ->set('search', $this->jeton)
            ->assertSee($this->jeton.'MIEN')
            ->assertDontSee($this->jeton.'AUTRE');
    }

    /** @test */
    public function la_recherche_des_chargements_reste_dans_la_campagne_et_la_cooperative(): void
    {
        $maCoop = Agribusiness::factory()->create();
        $autreCoop = Agribusiness::factory()->create();
        $campagne = Year::factory()->create();

        $moi = $this->compteAvecRole('ADMIN. COOPERATIVE', ['type' => 'COOPERATIVE', 'agribusiness_id' => $maCoop->id]);
        $autre = User::factory()->create(['agribusiness_id' => $autreCoop->id]);

        Chargement::factory()->create(['user_id' => $moi->id, 'year_id' => $campagne->id, 'reference' => $this->jeton.'MIEN']);
        Chargement::factory()->create(['user_id' => $autre->id, 'year_id' => $campagne->id, 'reference' => $this->jeton.'AUTRE']);
        Chargement::factory()->create(['user_id' => $moi->id, 'reference' => $this->jeton.'ANCIEN']);

        $this->actingAs($moi);

        Livewire::test(YearChargementTable::class, ['year' => $campagne])
            ->set('search', $this->jeton)
            ->assertSee($this->jeton.'MIEN')
            ->assertDontSee($this->jeton.'AUTRE')
            ->assertDontSee($this->jeton.'ANCIEN');
    }

    /** @test */
    public function la_recherche_des_chargements_hors_cooperative_ne_plante_plus(): void
    {
        Gate::before(fn () => true);
        $this->actingAs($this->compteAvecRole('DEVELOPER'));

        Livewire::test(YearChargementTable::class, ['year' => Year::factory()->create()])
            ->set('search', 'CHG')
            ->assertOk();
    }

    /** @test */
    public function la_recherche_des_pre_inscrits_reste_dans_la_cooperative(): void
    {
        $maCoop = Agribusiness::factory()->create();
        $autreCoop = Agribusiness::factory()->create();

        $moi = $this->compteAvecRole('ADMIN. COOPERATIVE', ['type' => 'COOPERATIVE', 'agribusiness_id' => $maCoop->id]);

        Farmer::factory()->create(['agribusiness_id' => $maCoop->id, 'kyc' => '-2', 'identifier' => $this->jeton.'MIEN']);
        Farmer::factory()->create(['agribusiness_id' => $autreCoop->id, 'kyc' => '-2', 'identifier' => $this->jeton.'AUTRE']);
        Farmer::factory()->create(['agribusiness_id' => $maCoop->id, 'kyc' => '1', 'identifier' => $this->jeton.'VALIDE']);

        $this->actingAs($moi);

        Livewire::test(FarmerPreRegisterTable::class)
            ->set('search', $this->jeton)
            ->assertSee($this->jeton.'MIEN')
            ->assertDontSee($this->jeton.'AUTRE')
            ->assertDontSee($this->jeton.'VALIDE');
    }

    /** @test */
    public function la_liste_des_adg_est_vide_pour_un_profil_non_prevu(): void
    {
        $this->actingAs($this->compteAvecRole('DEVELOPER', ['type' => 'DEVELOPER']));
        User::factory()->create(['type' => 'ADG', 'lastname' => $this->jeton]);

        Livewire::test(AdgTable::class)
            ->assertOk()
            ->assertDontSee($this->jeton);
    }

    /** @test */
    public function le_navigateur_ne_reecrit_ni_la_campagne_ni_le_bareme_a_supprimer(): void
    {
        Gate::before(fn () => true);
        $this->actingAs($this->compteAvecRole('DEVELOPER'));

        Livewire::test(FeeTable::class)
            ->set('pendingDeleteId', (string) Str::uuid())
            ->assertForbidden();

        Livewire::test(ChargementItemTable::class)
            ->set('chargementId', (string) Str::uuid())
            ->assertForbidden();
    }
}
