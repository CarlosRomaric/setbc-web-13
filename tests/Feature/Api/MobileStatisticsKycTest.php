<?php

namespace Tests\Feature\Api;

use App\Http\Controllers\API\MobileStatisticsController;
use App\Models\Farmer;
use App\Models\Purchase;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Régression : le KYC se compare en CHAÎNE, jamais en entier.
 *
 * `farmers.kyc` est une colonne texte (varchar en local, nvarchar en prod) et la
 * prod contient des lignes valant littéralement '(NULL)'. Comparer à l'entier -2
 * force SQL Server à convertir TOUTE la colonne en int — l'int l'emporte sur le
 * nvarchar dans la précédence des types — et l'écran « Statistiques KPI » tombe
 * en 500 :
 *
 *   SQLSTATE[22018] Conversion failed when converting the nvarchar value
 *   '(NULL)' to data type int.
 *
 * ⚠️ MySQL, lui, convertit sans broncher ('(NULL)' → 0). Les comptages seuls ne
 * peuvent donc PAS attraper la régression en local : c'est l'assertion sur le
 * TYPE du paramètre lié qui tient le contrat.
 */
class MobileStatisticsKycTest extends TestCase
{
    use DatabaseTransactions;

    public function test_le_kyc_est_compare_en_chaine_et_non_en_entier(): void
    {
        Cache::flush();

        // Un producteur par cas de figure, chacun avec un achat du jour.
        foreach (['-2', '1', '(NULL)', null] as $kyc) {
            $farmer = Farmer::factory()->create(['kyc' => $kyc]);
            Purchase::factory()->forFarmer($farmer)->create();
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = (new MobileStatisticsController())
            ->index(Request::create('/api/v1/mobile-statistics', 'GET', ['period' => 'today']))
            ->getData(true);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $requetesKyc = collect($queries)->filter(fn ($q) => str_contains($q['query'], 'kyc'));

        $this->assertTrue(
            $requetesKyc->isNotEmpty(),
            'Aucune requête sur le kyc : le test ne prouverait rien.'
        );

        // Le cœur du contrat : jamais l'entier -2 en paramètre lié.
        $fautives = $requetesKyc->filter(
            fn ($q) => collect($q['bindings'])->contains(fn ($b) => $b === -2)
        );
        $this->assertCount(
            0,
            $fautives,
            "Le kyc doit être comparé à la chaîne '-2'. Lier l'entier -2 fait "
            . "convertir la colonne nvarchar en int et casse la prod (SQLSTATE 22018)."
        );

        // Et la répartition reste celle attendue : -2 pré-enregistré, le reste non.
        $this->assertSame(1, $response['data']['farmers']['pre_registered']);
        $this->assertSame(3, $response['data']['farmers']['registered']);
    }
}
