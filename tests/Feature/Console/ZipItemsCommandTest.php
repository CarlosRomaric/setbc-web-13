<?php

namespace Tests\Feature\Console;

use App\Models\Agribusiness;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

/**
 * ============================================================================
 *  zip:items — LE POIDS TOTAL PAR CODE SANS BALAYER TOUTE LA TABLE
 * ============================================================================
 *
 * La commande joignait un GROUP BY de TOUS les sacs de la base pour obtenir le
 * poids total par code de scellé, pour chaque coopérative, toutes les dix
 * minutes. Ce balayage bloquait l'enregistrement des achats en production.
 *
 * Il est remplacé par un agrégat limité aux codes de la coopérative. Ces tests
 * fixent ce qui ne doit PAS changer en même temps :
 *
 *   1. total_weight reste la somme de TOUS les sacs portant ce code, y compris
 *      ceux d'une autre coopérative ou d'un autre achat ;
 *   2. seuls les sacs de la coopérative demandée sortent dans le fichier ;
 *   3. « --since » ne restreint que les sacs exportés, pas le poids total.
 *
 * Et l'interrupteur d'exploitation du passage incrémental doit réellement
 * suspendre la tâche planifiée.
 */
class ZipItemsCommandTest extends TestCase
{
    use DatabaseTransactions;

    private Agribusiness $coop;
    private User $delegue;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake();

        $this->coop = Agribusiness::factory()->create(['reference' => 'SC' . Str::upper(Str::random(6))]);
        $this->delegue = User::factory()->create(['type' => 'delegue', 'agribusiness_id' => $this->coop->id]);
    }

    /** @test */
    public function le_poids_total_par_code_additionne_tous_les_sacs_de_ce_code_sans_exporter_ceux_des_autres()
    {
        $achat = Purchase::factory()->byUser($this->delegue)->create();
        $this->sac($achat, 'CODE-A', 50);
        $this->sac($achat, 'CODE-B', 20);

        // Le même code CODE-A pesé dans un autre achat de la même coopérative...
        $autreAchat = Purchase::factory()->byUser($this->delegue)->create();
        $this->sac($autreAchat, 'CODE-A', 30);

        // ... et dans une AUTRE coopérative : compte dans le total, absent du fichier.
        $autreCoop = Agribusiness::factory()->create(['reference' => 'SC' . Str::upper(Str::random(6))]);
        $autreDelegue = User::factory()->create(['type' => 'delegue', 'agribusiness_id' => $autreCoop->id]);
        $achatAilleurs = Purchase::factory()->byUser($autreDelegue)->create();
        $this->sac($achatAilleurs, 'CODE-A', 5);
        $this->sac($achatAilleurs, 'CODE-Z', 99);

        $this->artisan('zip:items', ['--coop' => $this->coop->reference])
            ->expectsOutput("{$this->coop->name} Purchases Zipped File was created Successfully (Full rewrite: 3 items)")
            ->assertExitCode(0);

        $lignes = $this->lignesDuZip();

        $this->assertCount(3, $lignes);
        $this->assertEqualsCanonicalizing(['CODE-A', 'CODE-A', 'CODE-B'], array_column($lignes, 'code'));

        $parCode = collect($lignes)->keyBy('code');
        $this->assertEquals(85, $parCode['CODE-A']['total_weight'], '50 + 30 (même coopérative) + 5 (autre coopérative)');
        $this->assertEquals(20, $parCode['CODE-B']['total_weight']);
        $this->assertSame('non chargé', $parCode['CODE-A']['chargement_status']);
    }

    /** @test */
    public function chaque_sac_porte_la_certification_de_son_achat()
    {
        $certifie = Purchase::factory()->byUser($this->delegue)->create(['certifications' => 'RAINFOREST']);
        $this->sac($certifie, 'CODE-R', 50);

        $sansCertification = Purchase::factory()->byUser($this->delegue)->create(['certifications' => null]);
        $this->sac($sansCertification, 'CODE-N', 40);

        $this->artisan('zip:items', ['--coop' => $this->coop->reference])->assertExitCode(0);

        $parCode = collect($this->lignesDuZip())->keyBy('code');
        $this->assertSame('RAINFOREST', $parCode['CODE-R']['certification']);
        $this->assertArrayHasKey('certification', $parCode['CODE-N'], 'le champ existe même vide');
        $this->assertNull($parCode['CODE-N']['certification']);
    }

    /** @test */
    public function since_restreint_les_sacs_exportes_mais_pas_le_poids_total()
    {
        $achat = Purchase::factory()->byUser($this->delegue)->create();
        $this->sac($achat, 'CODE-A', 40, now()->subDay());
        $this->sac($achat, 'CODE-A', 10, now());
        $this->sac($achat, 'CODE-OLD', 7, now()->subDay());

        $this->artisan('zip:items', [
            '--coop' => $this->coop->reference,
            '--since' => now()->subHour()->format('Y-m-d H:i:s'),
        ])->assertExitCode(0);

        $lignes = $this->lignesDuZip();

        $this->assertCount(1, $lignes);
        $this->assertSame('CODE-A', $lignes[0]['code']);
        $this->assertEquals(10, $lignes[0]['weight']);
        $this->assertEquals(50, $lignes[0]['total_weight'], 'le sac de la veille compte dans le total');
    }

    /** @test */
    public function une_cooperative_sans_sac_ne_produit_aucun_fichier()
    {
        $this->artisan('zip:items', ['--coop' => $this->coop->reference])
            ->expectsOutput("No purchase items found for {$this->coop->name}")
            ->assertExitCode(0);

        Storage::assertMissing("zip-files/purchases/{$this->coop->reference}.zip");
    }

    /** @test */
    public function l_interrupteur_suspend_le_passage_incremental_planifie()
    {
        $evenement = collect(app(Schedule::class)->events())
            ->first(fn ($e) => Str::contains($e->command, 'zip:purchasesAll --recent-only --minutes=10 --incremental'));

        $this->assertNotNull($evenement, 'le passage incrémental doit rester planifié');

        config(['zip_purchases.incremental_enabled' => true]);
        $this->assertTrue($evenement->filtersPass($this->app));

        config(['zip_purchases.incremental_enabled' => false]);
        $this->assertFalse($evenement->filtersPass($this->app));
    }

    private function sac(Purchase $achat, string $code, float $poids, $creeLe = null): void
    {
        DB::table('purchase_items')->insert([
            'id' => (string) Str::uuid(),
            'purchase_id' => $achat->id,
            'code' => $code,
            'weight' => $poids,
            'amount' => $poids * 1000,
            'created_at' => $creeLe ?? now(),
            'updated_at' => $creeLe ?? now(),
        ]);
    }

    /** Le contenu JSON du zip produit pour la coopérative du test. */
    private function lignesDuZip(): array
    {
        $chemin = "zip-files/purchases/{$this->coop->reference}.zip";
        Storage::assertExists($chemin);

        $tmp = tempnam(sys_get_temp_dir(), 'zip_test_');
        file_put_contents($tmp, Storage::get($chemin));

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($tmp));
        $json = $zip->getFromName("{$this->coop->reference}.json");
        $zip->close();
        unlink($tmp);

        return json_decode($json, true);
    }
}
