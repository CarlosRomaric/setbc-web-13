<?php

namespace Tests\Feature\Tables;

use App\Http\Livewire\Buyer\BuyerTable;
use App\Http\Livewire\DepotVente\DepotventeTable;
use App\Http\Livewire\Farmer\PurchaseTable as FarmerPurchaseTable;
use App\Http\Livewire\FarmerKo\Table as FarmerKoTable;
use App\Http\Livewire\Magasinier\MagasinierTable;
use App\Http\Livewire\Sealed\SealedTable;
use App\Http\Livewire\Storage\StorageTable;
use App\Http\Livewire\Year\PaiementFailedTable as YearPaiementFailedTable;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Farmer;
use App\Models\Role;
use App\Models\Sealed;
use App\Models\Storage;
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
 * Lot 4 de la migration des tables rappasoft vers App\Tables\BaseTable.
 *
 * Défauts corrigés en route, et vérifiés ici :
 *  - l'export des producteurs KO n'exécute plus de commande shell ;
 *  - la liste des scellés d'un lot ne tombe plus en erreur SQL ;
 *  - la recherche des magasins d'une délégation ne sort plus de la délégation ;
 *  - le sigle d'un acheteur et le matricule d'un magasinier sont échappés ;
 *  - les critères avancés des achats d'un producteur sont filtrés.
 */
class TablesLot4Test extends TestCase
{
    use DatabaseTransactions;

    private string $jeton;

    protected function setUp(): void
    {
        parent::setUp();

        $this->jeton = 'LOT4'.strtoupper(Str::random(6));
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

    /** @test */
    public function chaque_table_du_lot_s_affiche_avec_le_gabarit_maison(): void
    {
        Gate::before(fn () => true);
        $moi = $this->compteAvecRole('DEVELOPER', ['type' => 'DEVELOPER']);
        $this->actingAs($moi);
        session()->put('currentUser', $moi);

        $tables = [
            [SealedTable::class, []],
            [FarmerKoTable::class, []],
            [BuyerTable::class, []],
            [FarmerPurchaseTable::class, ['farmer' => Farmer::factory()->create()]],
            [StorageTable::class, []],
            [YearPaiementFailedTable::class, ['year' => Year::factory()->create()]],
            [DepotventeTable::class, []],
            [MagasinierTable::class, []],
        ];

        foreach ($tables as [$classe, $parametres]) {
            $this->assertTrue(is_subclass_of($classe, BaseTable::class), $classe);
            $this->assertFalse(method_exists($classe, 'destroySelected'), $classe.' garde une suppression de masse.');

            $composant = Livewire::test($classe, $parametres)->assertOk();

            if ($classe !== FarmerPurchaseTable::class) {
                $composant->assertSee('wire:model.debounce.500ms="search"', false);
            }
        }
    }

    /** @test */
    public function l_export_des_producteurs_ko_n_appelle_pas_le_shell(): void
    {
        $source = file_get_contents(app_path('Http/Livewire/FarmerKo/Table.php'));

        // Un accent grave hors commentaire serait un shell_exec().
        $code = preg_replace('#/\*.*?\*/#s', '', $source);
        $this->assertStringNotContainsString('`', $code);

        Gate::before(fn () => true);
        $this->actingAs($this->compteAvecRole('DEVELOPER'));

        DB::table('farmers_ko')->insert([
            'id' => (string) Str::uuid(),
            'identifier' => $this->jeton,
            'lastname' => 'KO',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $lignes = Livewire::test(FarmerKoTable::class)
            ->set('search', $this->jeton)
            ->instance()
            ->getDataForExcel();

        $this->assertCount(1, $lignes);
        $this->assertSame('-', $lignes[0]['Département/Délégation']);
    }

    /** @test */
    public function les_scelles_d_un_lot_s_affichent_et_se_cherchent(): void
    {
        Gate::before(fn () => true);
        $this->actingAs($this->compteAvecRole('DEVELOPER'));

        $lot = (string) Str::uuid();
        DB::table('lots')->insert(['id' => $lot, 'num' => 7, 'state' => 'PENDING', 'created_at' => now(), 'updated_at' => now()]);
        Sealed::factory()->create(['lot_id' => $lot, 'code' => $this->jeton.'1']);
        Sealed::factory()->create(['code' => $this->jeton.'2']);

        session()->put('lot_id', $lot);

        Livewire::test(SealedTable::class)
            ->assertOk()
            ->set('search', $this->jeton)
            ->assertSee($this->jeton.'1')
            ->assertDontSee($this->jeton.'2')
            ->set('lot_id', (string) Str::uuid())
            ->assertForbidden();
    }

    /** @test */
    public function la_recherche_des_magasins_reste_dans_la_delegation(): void
    {
        $maDelegation = Delegation::factory()->create();
        $autreDelegation = Delegation::factory()->create();
        $maCoop = Agribusiness::factory()->create(['delegation_id' => $maDelegation->id]);
        $autreCoop = Agribusiness::factory()->create(['delegation_id' => $autreDelegation->id]);

        Storage::factory()->create(['agribusiness_id' => $maCoop->id, 'name' => $this->jeton.'MIEN']);
        Storage::factory()->create(['agribusiness_id' => $autreCoop->id, 'name' => $this->jeton.'AUTRE']);

        $this->actingAs($this->compteAvecRole('DELEGATION', ['type' => 'DELEGATION', 'delegation_id' => $maDelegation->id]));

        Livewire::test(StorageTable::class)
            ->set('search', $this->jeton)
            ->assertSee($this->jeton.'MIEN')
            ->assertDontSee($this->jeton.'AUTRE');
    }

    /** @test */
    public function le_sigle_d_un_acheteur_et_le_matricule_d_un_magasinier_sont_echappes(): void
    {
        Gate::before(fn () => true);
        $this->actingAs($this->compteAvecRole('DEVELOPER', ['type' => 'DEVELOPER']));

        Agribusiness::factory()->create(['reference' => 'A'.$this->jeton, 'sigle' => '<img src=x onerror=alert(1)>']);
        User::factory()->create(['type' => 'MAGASINIER', 'reference' => '<script>m()</script>']);

        Livewire::test(BuyerTable::class)
            ->set('search', $this->jeton)
            ->assertDontSee('<img src=x onerror=alert(1)>', false)
            ->assertSee('&lt;img src=x onerror=alert(1)&gt;', false);

        Livewire::test(MagasinierTable::class)
            ->assertOk()
            ->assertDontSee('<script>m()</script>', false);
    }

    /** @test */
    public function les_criteres_avances_des_achats_d_un_producteur_sont_filtres(): void
    {
        Gate::before(fn () => true);
        $this->actingAs($this->compteAvecRole('DEVELOPER'));

        $composant = Livewire::test(FarmerPurchaseTable::class, ['farmer' => Farmer::factory()->create()])
            ->emit('applyAdvancedFilters', [
                'reference' => ['pas', 'un', 'texte'],
                'type_achat' => 'INCONNU',
                'periode' => ['start' => '2026-01-01', 'end' => "2026-01-31' OR 1=1"],
                'inconnu' => 'x',
                'delegue_nom' => 'KOUAME',
            ])
            ->assertOk();

        $this->assertSame(
            ['delegue_nom' => 'KOUAME', 'periode' => ['start' => '2026-01-01']],
            $composant->get('advancedFilters')
        );

        $composant->set('advancedFilters', ['reference' => 'x'])->assertForbidden();
    }
}
