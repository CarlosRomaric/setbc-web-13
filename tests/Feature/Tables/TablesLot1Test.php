<?php

namespace Tests\Feature\Tables;

use App\Http\Livewire\Agribusiness\AgribusinessActiveTable;
use App\Http\Livewire\Farmer\PlotTable as FarmerPlotTable;
use App\Http\Livewire\Permission\PermissionTable;
use App\Http\Livewire\Plot\PlotTable;
use App\Http\Livewire\Role\RoleTable;
use App\Http\Livewire\Sealeds\AssignedSealedsTable;
use App\Http\Livewire\Sealeds\CooperativesTable;
use App\Http\Livewire\Speculation\Table as SpeculationTable;
use App\Models\Agribusiness;
use App\Models\Farmer;
use App\Models\Plot;
use App\Models\Role;
use App\Models\Speculation;
use App\Models\User;
use App\Tables\BaseTable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Lot 1 de la migration des tables rappasoft vers App\Tables\BaseTable.
 *
 * Chaque table s'affiche avec le gabarit maison, et les défauts trouvés en
 * route restent corrigés :
 *  - la recherche des parcelles ne sort plus du périmètre de la coopérative ;
 *  - les suppressions groupées exigent le droit de suppression ;
 *  - la page fixe le producteur affiché : le navigateur ne peut pas le changer.
 */
class TablesLot1Test extends TestCase
{
    use DatabaseTransactions;

    private string $jeton;

    protected function setUp(): void
    {
        parent::setUp();

        $this->jeton = 'LOT1'.strtoupper(Str::random(6));
    }

    private function compteAvecRole(string $role, array $attributs = []): User
    {
        $user = User::factory()->create(array_merge(['type' => 'AUTRES'], $attributs));
        $roleModel = Role::firstOrCreate(['name' => $role]);

        DB::table('role_user')->insert([
            'role_id' => $roleModel->id,
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user->fresh();
    }

    private function parcelle(Farmer $farmer, string $annee = '2001'): Plot
    {
        $plot = new Plot();
        $plot->forceFill([
            'farmer_id' => $farmer->id,
            'area' => '3.5',
            'created_year' => $annee,
            'speculation_id' => Speculation::factory()->create()->id,
        ])->save();

        return $plot;
    }

    /** @test */
    public function chaque_table_du_lot_s_affiche_avec_le_gabarit_maison(): void
    {
        Gate::before(fn () => true);
        $this->actingAs($this->compteAvecRole('DEVELOPER'));
        session()->put('speculation_id', Speculation::factory()->create()->id);

        $farmer = Farmer::factory()->create();

        $tables = [
            [AgribusinessActiveTable::class, []],
            [CooperativesTable::class, []],
            [AssignedSealedsTable::class, ['agribusinessId' => null, 'agribusinessReference' => 'INCONNUE']],
            [PermissionTable::class, []],
            [RoleTable::class, []],
            [SpeculationTable::class, []],
            [PlotTable::class, []],
            [FarmerPlotTable::class, ['farmer' => $farmer]],
        ];

        foreach ($tables as [$classe, $parametres]) {
            $this->assertTrue(is_subclass_of($classe, BaseTable::class), $classe);

            Livewire::test($classe, $parametres)
                ->assertOk()
                ->assertSee('wire:model.debounce.500ms="search"', false);
        }
    }

    /** @test */
    public function la_recherche_des_parcelles_reste_dans_la_cooperative(): void
    {
        $maCoop = Agribusiness::factory()->create();
        $autreCoop = Agribusiness::factory()->create();

        $monProducteur = Farmer::factory()->create(['agribusiness_id' => $maCoop->id, 'lastname' => $this->jeton.'MIEN']);
        $sonProducteur = Farmer::factory()->create(['agribusiness_id' => $autreCoop->id, 'lastname' => $this->jeton.'AUTRE']);
        $this->parcelle($monProducteur);
        $this->parcelle($sonProducteur);

        $gerant = $this->compteAvecRole('ADMIN. COOPERATIVE', ['agribusiness_id' => $maCoop->id]);
        $this->actingAs($gerant);

        $table = Livewire::test(PlotTable::class)->set('search', $this->jeton);

        $table->assertSee($this->jeton.'MIEN')
            ->assertDontSee($this->jeton.'AUTRE');

        // Même avec un terme qui ne vise que l'autre coopérative.
        Livewire::test(PlotTable::class)
            ->set('search', $this->jeton.'AUTRE')
            ->assertDontSee($this->jeton.'AUTRE');
    }

    /** @test */
    public function les_suppressions_groupees_exigent_le_droit(): void
    {
        $this->actingAs($this->compteAvecRole('DEVELOPER'));
        Gate::before(fn ($user, $ability) => in_array($ability, ['SPECULATION SUPPRESSION', 'PARCELLE SUPPRESSION'], true) ? false : null);

        $speculation = Speculation::factory()->create();
        Livewire::test(SpeculationTable::class)
            ->set('selected', [(string) $speculation->id])
            ->call('destroySelected')
            ->assertForbidden();
        $this->assertDatabaseHas('speculations', ['id' => $speculation->id]);

        $plot = $this->parcelle(Farmer::factory()->create());
        Livewire::test(PlotTable::class)
            ->set('selected', [(string) $plot->id])
            ->call('destroySelected')
            ->assertForbidden();
        $this->assertDatabaseHas('plots', ['id' => $plot->id]);
    }

    /** @test */
    public function la_table_des_parcelles_d_un_producteur_ne_change_pas_de_producteur(): void
    {
        Gate::before(fn () => true);
        $this->actingAs($this->compteAvecRole('DEVELOPER'));

        $farmer = Farmer::factory()->create();

        // Un modèle Eloquent public est déjà refusé par Livewire 2 lui-même ;
        // $locked prendra le relais avec #[Locked] en Livewire 3.
        $this->expectException(\Livewire\Exceptions\CannotBindToModelDataWithoutValidationRuleException::class);

        Livewire::test(FarmerPlotTable::class, ['farmer' => $farmer])
            ->set('farmer', Farmer::factory()->create()->id);
    }
}
