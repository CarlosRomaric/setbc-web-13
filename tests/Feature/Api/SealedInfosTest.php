<?php

namespace Tests\Feature\Api;

use App\Http\Controllers\API\SealedArchiveController;
use App\Models\Agribusiness;
use App\Models\AgribusinessDelegationMapping;
use App\Models\Delegation;
use App\Models\Departement;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * Test de caractérisation de SealedArchiveController::infos()
 * (endpoint /api/v1/scelles-series/infos).
 *
 * Règles figées :
 *  - bases construites sur <identifier de la délégation> . <code campagne>,
 *    les codes provenant de config('campagnes.codes') (ex. "2324", "2425") ;
 *  - délégation résolue via la table de mapping si la coopérative y figure,
 *    sinon via le département de l'utilisateur ;
 *  - forme de réponse selon la version de l'app (header version-app) :
 *      < 1.27.0  => base = chaîne (campagne en cours) ;
 *      >= 1.27.0 => base = tableau de toutes les campagnes actives.
 */
class SealedInfosTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Les campagnes sont figées ici : le test vérifie la CONSTRUCTION des bases,
     * pas la liste des campagnes ouvertes, qui change à chaque campagne (2627
     * ajoutée par c1cdb570 avait mis ces tests au rouge).
     */
    protected function setUp(): void
    {
        parent::setUp();

        config(['campagnes.codes' => ['2324', '2425']]);
    }

    private function callInfos(User $user, string $version): array
    {
        $this->actingAs($user);
        $request = Request::create('/api/v1/scelles-series/infos', 'GET');
        $request->headers->set('version-app', $version);
        $request->setUserResolver(fn () => $user);

        return (new SealedArchiveController())->infos($request)->getData(true);
    }

    public function test_branche_mapping_nouvelle_app_renvoie_un_tableau(): void
    {
        $delegation = Delegation::factory()->create(['identifier' => 'DLGMAP']);
        $coop = Agribusiness::factory()->forDelegation($delegation)->create(['reference' => 'AGBMAP1']);
        AgribusinessDelegationMapping::create([
            'agribusiness_reference' => 'AGBMAP1',
            'delegation_group' => 'G1',
        ]);
        $user = User::factory()->coop($coop)->create();

        $data = $this->callInfos($user, 'V 1.30.0 PROD');

        $this->assertSame(200, $data['status']);
        $this->assertSame(['DLGMAP2324', 'DLGMAP2425'], $data['base']);
    }

    public function test_branche_mapping_ancienne_app_renvoie_une_chaine(): void
    {
        $delegation = Delegation::factory()->create(['identifier' => 'DLGMAP']);
        $coop = Agribusiness::factory()->forDelegation($delegation)->create(['reference' => 'AGBMAP2']);
        AgribusinessDelegationMapping::create([
            'agribusiness_reference' => 'AGBMAP2',
            'delegation_group' => 'G1',
        ]);
        $user = User::factory()->coop($coop)->create();

        $data = $this->callInfos($user, 'V 1.26.1 PROD');

        $this->assertSame('DLGMAP2425', $data['base']);
    }

    public function test_branche_departement_sans_mapping(): void
    {
        // Délégation résolue via le département de l'utilisateur (pas de mapping).
        Delegation::factory()->create(['identifier' => 'DLGDEP']);
        Departement::create(['name' => 'DEPTX', 'delegation_id' => 'DLGDEP']);

        $coop = Agribusiness::factory()->create(['reference' => 'AGBNOMAP']);
        $user = User::factory()->coop($coop)->create(['departement' => 'DEPTX']);

        $data = $this->callInfos($user, 'V 1.30.0 PROD');

        $this->assertSame(['DLGDEP2324', 'DLGDEP2425'], $data['base']);
    }
}
