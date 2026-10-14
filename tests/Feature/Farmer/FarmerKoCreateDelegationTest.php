<?php

namespace Tests\Feature\Farmer;

use App\Actions\FarmerKoCreate;
use App\Models\Delegation;
use App\Models\Departement;
use App\Models\Farmer;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * ============================================================================
 *  UN PRODUCTEUR CRÉÉ PAR L'API PARTENAIRE (update-farmer-phone) PORTE SA DR
 * ============================================================================
 *
 * Quand Panelys signale un matricule inconnu, FarmerKoCreate crée le producteur
 * à partir du matricule. L'action lisait $delegation->name, colonne qui n'existe
 * pas (c'est delegation_name) : chaque producteur créé par ce chemin arrivait
 * sans délégation régionale.
 */
class FarmerKoCreateDelegationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_la_dr_et_le_departement_se_lisent_dans_le_matricule(): void
    {
        Delegation::factory()->create(['identifier' => '02', 'delegation_name' => 'ABIDJAN']);
        Departement::create(['name' => 'Grand-Lahou', 'delegation_id' => '02', 'code_ccc' => '38']);

        (new FarmerKoCreate)->run(Request::create('/api/v1/update-farmer-phone', 'POST', [
            'matricule' => '02380103176',
            'phone' => '+2250788783906',
            'firstName' => 'BIDAN',
            'lastName' => 'TIAMOUNIA',
            'gender' => 'F',
            'birthDate' => '1970-01-01',
            'birthPlace' => 'Dokpodon',
            'residence' => 'Dokpodon',
        ]));

        $farmer = Farmer::where('identifier', '02380103176')->first();
        $this->assertNotNull($farmer);
        $this->assertSame('ABIDJAN', $farmer->delegation);
        $this->assertSame('Grand-Lahou', $farmer->departement);
        $this->assertSame('0788783906', $farmer->phone);
    }
}
