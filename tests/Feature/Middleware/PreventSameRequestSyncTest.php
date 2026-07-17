<?php

namespace Tests\Feature\Middleware;

use App\Models\Agribusiness;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Tests\Support\FakePush;
use Tests\Support\NeedsPurchaseReferencesFile;
use Tests\Support\NeutralizesShutdownObservers;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE GARDE ANTI-DOUBLON D'ACHAT, SUR LES DEUX MOTEURS
 * ============================================================================
 *
 * PreventSameRequestSync empêche qu'un même achat soit payé deux fois : si le
 * réseau lâche et que le mobile renvoie la même pesée, le producteur ne doit pas
 * être payé une seconde fois. C'est un garde-fou qui protège de l'ARGENT.
 *
 * Sa vérification est un SQL brut, et ce SQL n'a pas la même syntaxe selon le
 * moteur : GROUP_CONCAT sur MySQL, STRING_AGG ... WITHIN GROUP sur SQL Server. Le
 * middleware contient donc les DEUX requêtes, et en choisit une.
 *
 * ----------------------------------------------------------------------------
 *  CE QUE CE FICHIER VERROUILLE
 * ----------------------------------------------------------------------------
 *
 * Que le bon SQL parte vers le bon moteur, tout seul.
 *
 * Le choix se faisait auparavant à la main : on commentait une ligne, on
 * décommentait l'autre (« $dbms = 'sqlserver'; », commit ff42f872). C'était juste
 * pour la production et la qualité, qui tournent sur SQL Server — mais cela rendait
 * la branche MySQL inatteignable, et donc TOUT achat impossible sur une machine de
 * développement : la syntaxe « WITHIN GROUP » n'existe pas sur MariaDB, la requête
 * levait une erreur SQL et l'endpoint renvoyait 500.
 *
 * Ces tests s'exécutent sur MySQL (voir phpunit.xml). Avant la correction, ils
 * échouaient tous les deux avec une erreur de syntaxe SQL. C'est ce qui prouve
 * qu'ils testent bien quelque chose.
 *
 * ⚠️ Ils ne peuvent PAS prouver que la branche SQL Server fonctionne : elle ne
 * s'exécute que sur SQL Server, et la suite ne tourne que sur MySQL. Ce qu'ils
 * garantissent, c'est que le middleware DEMANDE au moteur réellement connecté au
 * lieu de le supposer.
 */
class PreventSameRequestSyncTest extends TestCase
{
    use DatabaseTransactions;
    use NeedsPurchaseReferencesFile;
    use NeutralizesShutdownObservers;

    private User $delegue;
    private Farmer $farmer;
    private Year $year;

    protected function setUp(): void
    {
        parent::setUp();

        // Sans ce fichier, store() plante avant même d'exister : voir le trait.
        $this->createReferencesFileIfMissing();

        // Sans cela, un fatal masqué (exit 255) frappe après la fin de la suite —
        // ce test crée des achats, donc réveille les observateurs. Voir le trait.
        $this->neutralizeShutdownObservers();

        // Redis est simulé : on ne veut pas d'un serveur allumé comme condition
        // pour lancer les tests. « exists » à 0 pour que le middleware ne s'arrête
        // pas à son premier garde (celui du hash), et qu'on atteigne le SQL — qui
        // est précisément ce qu'on teste ici.
        Redis::shouldReceive('exists')->andReturn(0);
        Redis::shouldReceive('set')->andReturn(true);
        Redis::shouldReceive('get')->andReturn(null);

        // Aucun franc ne doit bouger si une requête passe le garde.
        $this->app->instance('push', new FakePush());

        $speculation = Speculation::factory()->create(['speculation_name' => 'Cacao']);
        $this->year = Year::factory()->create([
            'speculation_id' => $speculation->id,
            'state' => 1,
            'price' => 1000,
        ]);

        $agribusiness = Agribusiness::factory()->create(['pos_id' => 'POS-001']);
        $this->delegue = User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $agribusiness->id,
            'username_panelys' => '2250700000000',
        ]);
        $this->farmer = Farmer::factory()->create([
            'phone' => '0500000000',
            'agribusiness_id' => $agribusiness->id,
        ]);

        Passport::actingAs($this->delegue);
    }

    protected function tearDown(): void
    {
        $this->removeReferencesFileIfCreated();

        parent::tearDown();
    }

    /**
     * Fabrique un achat déjà en base, avec ses scellés.
     *
     * Les lignes sont insérées via DB::table plutôt que PurchaseItem::create : cela
     * contourne PurchaseItemObserver, dont le register_shutdown_function provoque un
     * fatal après la fin de la suite (voir PurchaseStoreCharacterizationTest). En
     * contrepartie, l'UUID n'est pas généré pour nous — on le fournit à la main.
     */
    private function achatExistantAvecCodes(array $codes): Purchase
    {
        $purchase = Purchase::factory()->create([
            'user_id' => $this->delegue->id,
            'farmer_id' => $this->farmer->id,
            'year_id' => $this->year->id,
        ]);

        foreach ($codes as $code) {
            DB::table('purchase_items')->insert([
                'id' => (string) Str::uuid(),
                'purchase_id' => $purchase->id,
                'code' => $code,
                'weight' => 10,
                'amount' => 10000,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $purchase;
    }

    private function payload(array $codes): array
    {
        return [
            'id' => 'SYNC-' . uniqid(),
            'phone' => $this->farmer->phone,
            'farmer_id' => $this->farmer->id,
            'speculation_name' => 'Cacao',
            'amount_push' => 10000,
            'latitude' => '5.3',
            'longitude' => '-4.0',
            'type' => 'ACHAT',
            'certifications' => null,
            'weights' => json_encode(array_map(
                fn ($code) => ['code' => $code, 'weight' => 10],
                $codes
            )),
        ];
    }

    // ------------------------------------------------------------------------

    /**
     * Le garde reconnaît un achat déjà enregistré et le refuse.
     *
     * C'est sa raison d'être : mêmes scellés, même délégué, même producteur = c'est
     * la même pesée qui revient. Le middleware exige aussi plus d'une pesée
     * (« sizeof($weight) > 1 ») — comportement d'origine, conservé tel quel.
     */
    public function test_une_pesee_deja_enregistree_est_refusee(): void
    {
        $codes = ['SC-AAA-1', 'SC-AAA-2'];
        $this->achatExistantAvecCodes($codes);

        $this->postJson('/api/v1/purchase/store', $this->payload($codes))
            ->assertStatus(429);
    }

    /**
     * Une pesée réellement nouvelle passe.
     *
     * La contre-épreuve est indispensable : un middleware qui refuserait TOUT
     * passerait le test précédent haut la main, tout en bloquant l'application
     * entière. Ce test-ci est ce qui distingue « ça marche » de « ça bloque ».
     */
    public function test_une_pesee_nouvelle_passe_le_garde(): void
    {
        $this->achatExistantAvecCodes(['SC-AAA-1', 'SC-AAA-2']);

        $response = $this->postJson('/api/v1/purchase/store', $this->payload(['SC-BBB-1', 'SC-BBB-2']));

        // On ne vérifie PAS un 200 : ce qui compte ici est que le middleware ait
        // laissé passer la requête jusqu'au contrôleur. Le reste du parcours est
        // couvert par PurchaseStoreCharacterizationTest.
        $response->assertStatus(200);
    }
}
