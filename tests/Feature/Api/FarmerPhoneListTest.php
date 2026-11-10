<?php

namespace Tests\Feature\Api;

use App\Actions\BuildFarmerPhonesZip;
use App\Models\Farmer;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\Passport;
use Tests\TestCase;
use ZipArchive;

/**
 * ============================================================================
 *  GET /api/v1/farmers/phones/archive : LES NUMÉROS DE TOUS LES PRODUCTEURS, ZIPPÉS
 * ============================================================================
 *
 * Ce que ces tests verrouillent :
 *  - le contenu du zip fabriqué par « zip:farmer-phones » : un seul fichier
 *    farmer-phones.json, avec les numéros de TOUTE la plateforme (décision
 *    métier du 2026-11-10), sans doublon, sans fiche bloquée (« 99… ») ni fiche
 *    sans numéro ;
 *  - la lecture par paquets : aucun numéro perdu ni répété entre deux paquets ;
 *  - l'accès : jeton obligatoire, zip servi avec Last-Modified, 404 tant qu'il
 *    n'a pas été généré.
 *
 * Storage::fake('local') remplace storage/app par un dossier temporaire : les
 * tests n'écrasent jamais le vrai zip de la machine.
 *
 * Les numéros sont écrits à la main (et non tirés par la factory) pour que les
 * assertions de tri et d'exclusion soient lisibles.
 */
class FarmerPhoneListTest extends TestCase
{
    use DatabaseTransactions;

    private const URL = '/api/v1/farmers/phones/archive';

    /** Département fictif : aucun producteur réel de la base locale n'y figure. */
    private const DEPT = 'DEPT-TEST-PHONES';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function agentDuDepartement(): User
    {
        $user = User::factory()->create(['type' => 'DELEGUE', 'departement' => self::DEPT]);
        Passport::actingAs($user);

        return $user;
    }

    private function producteur(string $phone, string $departement = self::DEPT): Farmer
    {
        return Farmer::factory()->create(['phone' => $phone, 'departement' => $departement]);
    }

    /** Ouvre le zip généré et renvoie le tableau de numéros qu'il contient. */
    private function numerosDuZip(): array
    {
        $zip = new ZipArchive();
        $this->assertTrue($zip->open(Storage::disk('local')->path(BuildFarmerPhonesZip::ZIP_PATH)));
        $this->assertSame(1, $zip->numFiles, 'Le zip ne contient que le fichier JSON.');
        $json = $zip->getFromName(BuildFarmerPhonesZip::JSON_NAME);
        $zip->close();

        $this->assertNotFalse($json, 'Le TPE doit trouver « farmer-phones.json » une fois le zip décompressé.');

        return json_decode($json, true);
    }

    /** @test */
    public function la_commande_zippe_les_numeros_de_toute_la_plateforme(): void
    {
        $this->producteur('0707000002');
        $this->producteur('0101000001');
        $this->producteur('0505000009', 'AUTRE-DEPARTEMENT'); // autre département : inclus
        Farmer::factory()->create(['phone' => '0505000008', 'departement' => null, 'delegation' => 'AUTRE-DR']);
        $this->producteur('0101000001');   // doublon → une seule fois
        $this->producteur('990707000003'); // fiche bloquée → exclue
        $this->producteur('');             // fiche sans numéro → exclue

        $this->artisan('zip:farmer-phones')->assertExitCode(0);

        $this->assertSame(['0101000001', '0505000008', '0505000009', '0707000002'], $this->numerosDuZip());
    }

    /** @test */
    public function la_lecture_par_paquets_ne_perd_ni_ne_repete_aucun_numero(): void
    {
        // 5001 numéros = un paquet plein de 5000 + un paquet de 1 : on vérifie
        // la jonction entre deux paquets (« WHERE phone > dernier numéro lu »).
        $attendus = [];
        for ($i = 1; $i <= 5001; $i++) {
            $attendus[] = sprintf('07%08d', $i);
        }
        foreach (array_chunk($attendus, 1000) as $paquet) {
            Farmer::factory()->count(count($paquet))
                ->sequence(...array_map(fn ($phone) => ['phone' => $phone, 'departement' => self::DEPT], $paquet))
                ->create();
        }

        $this->assertSame(5001, (new BuildFarmerPhonesZip())->run());
        $this->assertSame($attendus, $this->numerosDuZip());
    }

    /** @test */
    public function sans_jeton_le_zip_est_refuse(): void
    {
        (new BuildFarmerPhonesZip())->run();

        $this->getJson(self::URL)->assertStatus(401);
    }

    /** @test */
    public function un_agent_telecharge_le_zip(): void
    {
        $this->producteur('0707000001');
        (new BuildFarmerPhonesZip())->run();
        $this->agentDuDepartement();

        $reponse = $this->get(self::URL)->assertOk();

        $this->assertSame('application/zip', $reponse->headers->get('Content-Type'));
        $this->assertStringContainsString('farmer-phones.zip', $reponse->headers->get('Content-Disposition'));
        $this->assertNotNull($reponse->headers->get('Last-Modified'), 'Le TPE sait de quand date la liste.');
    }

    /** @test */
    public function un_zip_pas_encore_genere_renvoie_404(): void
    {
        $this->agentDuDepartement();

        $this->getJson(self::URL)
            ->assertStatus(404)
            ->assertJson(['success' => false]);
    }

    /** @test */
    public function l_ancienne_liste_paginee_n_existe_plus(): void
    {
        // Retirée le 2026-11-10 au profit du zip : elle ne doit pas revenir par
        // erreur, car elle exposerait les mêmes numéros sans passer par le fichier.
        $this->agentDuDepartement();

        $this->getJson('/api/v1/farmers/phones')->assertNotFound();
    }
}
