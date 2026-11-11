<?php

namespace Tests\Feature\Api;

use App\Http\Controllers\API\FarmerController;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Farmer;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ============================================================================
 *  farmers-synchronisation : LA DR DU PRODUCTEUR EST CELLE DE LA COOPÉRATIVE
 * ============================================================================
 *
 * L'API prend la DR sur agribusinesses.delegation_id. Quand cet id ne
 * correspondait à aucune DR, elle écrivait '' sur chaque producteur créé ou mis
 * à jour, en silence. Elle doit refuser la synchro, comme elle le fait déjà
 * pour une coopérative sans delegation_id.
 */
class FarmerSyncDelegationTest extends TestCase
{
    use DatabaseTransactions;

    private function requete(User $user): Request
    {
        $requete = Request::create('/api/v1/farmers-synchronisation', 'POST', [
            'user_id' => (string) $user->id,
            'farmers' => [[
                'identifier' => '10U29Z99133',
                'lastname' => 'AMANI',
                'firstname' => 'KOUASSI PIERRE CLAVER',
                'phone' => '0172968355',
                'residence' => 'Dokpodon',
                'birthday' => '1970-01-01',
                'birth_place' => 'Dokpodon',
            ]],
        ]);

        // Le contrôleur lit le délégué dans le jeton ($request->user()), plus dans
        // user_id : on simule ici ce que ferait le middleware auth:api.
        $requete->setUserResolver(fn () => $user);

        return $requete;
    }

    public function test_le_producteur_synchronise_recoit_la_dr_de_la_cooperative(): void
    {
        Bus::fake();
        $abidjan = Delegation::factory()->create(['identifier' => '02', 'delegation_name' => 'ABIDJAN']);
        $coop = Agribusiness::factory()->forDelegation($abidjan)->create();
        $user = User::factory()->coop($coop)->create(['departement' => 'Grand-Lahou']);

        $reponse = (new FarmerController)->syncFarmer($this->requete($user));

        $this->assertSame(200, $reponse->getStatusCode(), $reponse->getContent());
        $farmer = Farmer::where('identifier', '10U29Z99133')->first();
        $this->assertSame('ABIDJAN', $farmer->delegation);
        $this->assertSame('Grand-Lahou', $farmer->departement);
    }

    public function test_une_cooperative_dont_la_dr_est_introuvable_est_refusee(): void
    {
        Bus::fake();
        $abidjan = Delegation::factory()->create(['identifier' => '02', 'delegation_name' => 'ABIDJAN']);
        $coop = Agribusiness::factory()->forDelegation($abidjan)->create();
        $user = User::factory()->coop($coop)->create(['departement' => 'Grand-Lahou']);
        // Un delegation_id qui ne pointe sur rien (la contrainte n'est pas posée partout en prod).
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        DB::table('agribusinesses')->where('id', (string) $coop->id)->update(['delegation_id' => (string) Str::uuid()]);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        $reponse = (new FarmerController)->syncFarmer($this->requete($user));

        $this->assertSame(400, $reponse->getStatusCode());
        $this->assertNull(Farmer::where('identifier', '10U29Z99133')->first());
    }
}
