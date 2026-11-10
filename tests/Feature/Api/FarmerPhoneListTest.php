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
        $this->assertNotNull(BuildFarmerPhonesZip::latestPath(), 'Aucun zip généré.');
        $this->assertTrue($zip->open(Storage::disk('local')->path(BuildFarmerPhonesZip::latestPath())));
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
    public function sans_jeton_le_zip_est_refuse_avec_un_message_en_francais(): void
    {
        (new BuildFarmerPhonesZip())->run();

        $this->getJson(self::URL)
            ->assertStatus(401)
            ->assertExactJson([
                'success' => false,
                'message' => "Votre session a expiré ou votre jeton n'est pas valide. Reconnectez-vous.",
            ]);
    }

    /** @test */
    public function sans_en_tete_accept_le_tpe_recoit_quand_meme_un_401_json(): void
    {
        // Sans « Accept: application/json », Laravel répondait par une redirection
        // 302 vers une page HTML : le TPE aurait tenté de dézipper du HTML.
        $this->get(self::URL) // get() et non getJson() : aucun en-tête Accept
            ->assertStatus(401)
            ->assertJson(['success' => false]);
    }

    /** @test */
    public function trop_d_appels_donnent_un_429_en_francais_avec_retry_after(): void
    {
        // La limite générale de l'API est de 60 appels par minute et par utilisateur.
        (new BuildFarmerPhonesZip())->run();
        $this->agentDuDepartement();
        for ($i = 0; $i < 60; $i++) {
            $this->get(self::URL)->assertOk();
        }

        $reponse = $this->getJson(self::URL)->assertStatus(429)->assertJson(['success' => false]);

        $retryAfter = $reponse->headers->get('Retry-After');
        $this->assertNotNull($retryAfter, 'Le TPE doit savoir combien de temps attendre.');
        $this->assertSame("Trop de requêtes. Réessayez dans {$retryAfter} secondes.", $reponse->json('message'));
    }

    /** @test */
    public function une_erreur_serveur_renvoie_un_message_en_francais_sans_detail_technique(): void
    {
        config(['app.debug' => false]); // comme en QA/PROD
        $this->agentDuDepartement();
        Storage::shouldReceive('disk')->andThrow(new \RuntimeException('disque illisible C:\\secret'));

        $reponse = $this->getJson(self::URL)->assertStatus(500)->assertExactJson([
            'success' => false,
            'message' => 'Une erreur est survenue sur le serveur. Réessayez plus tard.',
        ]);
        $this->assertStringNotContainsString('secret', $reponse->getContent());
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
            ->assertExactJson([
                'success' => false,
                'message' => "La liste des numéros n'est pas encore disponible. Réessayez plus tard.",
            ]);
    }

    /** @test */
    public function un_tpe_deja_a_jour_recoit_304_sans_contenu(): void
    {
        // Le TPE renvoie la date Last-Modified reçue la dernière fois : si le
        // fichier n'a pas changé, il ne retélécharge pas les ~650 Ko.
        $this->producteur('0707000001');
        (new BuildFarmerPhonesZip())->run();
        $this->agentDuDepartement();

        $lastModified = $this->get(self::URL)->assertOk()->headers->get('Last-Modified');

        $reponse = $this->get(self::URL, ['If-Modified-Since' => $lastModified]);
        $reponse->assertStatus(304);
        // Une réponse « fichier » n'a pas de getContent() : on capture ce qui
        // partirait réellement sur le réseau.
        ob_start();
        $reponse->baseResponse->sendContent();
        $this->assertSame('', ob_get_clean(), 'Un 304 ne transporte pas le fichier.');

        // Une date plus ancienne que le fichier : le TPE est en retard, il le reçoit.
        $this->get(self::URL, ['If-Modified-Since' => 'Mon, 01 Jan 2024 00:00:00 GMT'])
            ->assertOk()
            ->assertHeader('Content-Type', 'application/zip');
    }

    /** @test */
    public function une_regeneration_publie_une_nouvelle_version_et_garde_la_precedente(): void
    {
        $this->producteur('0707000001');
        (new BuildFarmerPhonesZip())->run();
        $premiere = BuildFarmerPhonesZip::latestPath();

        $this->producteur('0707000002'); // un producteur arrive entre deux générations
        (new BuildFarmerPhonesZip())->run();
        (new BuildFarmerPhonesZip())->run();

        // Seules les 2 versions les plus récentes restent ; la première est effacée.
        // On compte avec glob() + is_file() et non Storage::files() : sous Windows,
        // un fichier tout juste effacé peut rester listé quelques instants (antivirus,
        // indexeur qui le tenait ouvert) sans être lisible, et Storage::files() plante.
        $dir = Storage::disk('local')->path(BuildFarmerPhonesZip::DIRECTORY);
        $fichiers = array_map(
            fn (string $f) => BuildFarmerPhonesZip::DIRECTORY . '/' . basename($f),
            array_values(array_filter(glob($dir . '/*') ?: [], 'is_file'))
        );
        $this->assertCount(2, $fichiers, 'Ni accumulation, ni fichier .tmp résiduel.');
        $this->assertNotContains($premiere, $fichiers);

        // L'API sert la plus récente, qui contient le nouveau producteur.
        $this->assertSame(['0707000001', '0707000002'], $this->numerosDuZip());
    }

    /** @test */
    public function la_regeneration_reussit_pendant_un_telechargement_en_cours(): void
    {
        // Recette du 2026-11-10 : sous Windows, remplacer un zip ouvert (TPE en
        // train de le télécharger) échouait par « Accès refusé ». Chaque génération
        // écrit désormais un nouveau fichier : le fichier ouvert n'est pas touché.
        $this->producteur('0707000001');
        (new BuildFarmerPhonesZip())->run();
        $enCours = fopen(Storage::disk('local')->path(BuildFarmerPhonesZip::latestPath()), 'rb');

        try {
            $this->producteur('0707000002');
            $this->artisan('zip:farmer-phones')->assertExitCode(0);
            $this->assertSame(['0707000001', '0707000002'], $this->numerosDuZip());
        } finally {
            fclose($enCours);
        }
    }

    /** @test */
    public function une_version_supprimee_pendant_son_telechargement_ne_casse_pas_l_api(): void
    {
        // Recette du 2026-11-10 : sous Windows, une version effacée pendant qu'un
        // TPE la télécharge reste listée dans le dossier sans être lisible. Le
        // listage levait une exception → 500 pour TOUS les TPE et régénération
        // en échec, tant que ce téléchargement durait.
        $this->producteur('0707000001');
        (new BuildFarmerPhonesZip())->run();
        $enCours = fopen(Storage::disk('local')->path(BuildFarmerPhonesZip::latestPath()), 'rb');

        try {
            $this->producteur('0707000002');
            (new BuildFarmerPhonesZip())->run();
            (new BuildFarmerPhonesZip())->run(); // celle-ci efface la version ouverte

            $this->agentDuDepartement();
            $this->get(self::URL)->assertOk()->assertHeader('Content-Type', 'application/zip');
            $this->artisan('zip:farmer-phones')->assertExitCode(0);
            $this->assertSame(['0707000001', '0707000002'], $this->numerosDuZip());
        } finally {
            fclose($enCours);
        }
    }

    /** @test */
    public function les_restes_d_une_generation_interrompue_sont_nettoyes(): void
    {
        $disk = Storage::disk('local');
        $disk->makeDirectory(BuildFarmerPhonesZip::DIRECTORY);
        $dir = $disk->path(BuildFarmerPhonesZip::DIRECTORY);

        // Un « .tmp » vieux de 2 heures : reste d'une génération tuée en route.
        $vieux = $dir . '/farmer-phones-20261110-080000-000-aaaaaa.zip.tmp';
        file_put_contents($vieux, 'interrompu');
        touch($vieux, time() - 7200);
        // Un « .tmp » tout récent : peut-être une génération EN COURS, à ne pas toucher.
        $recent = $dir . '/farmer-phones-20261110-095959-000-bbbbbb.zip.tmp';
        file_put_contents($recent, 'en cours');

        $this->producteur('0707000001');
        (new BuildFarmerPhonesZip())->run();

        $this->assertFileDoesNotExist($vieux);
        $this->assertFileExists($recent);
        $this->assertSame(['0707000001'], $this->numerosDuZip(), 'Les .tmp ne sont jamais servis.');
    }

    /** @test */
    public function l_ancienne_liste_paginee_n_existe_plus(): void
    {
        // Retirée le 2026-11-10 au profit du zip : elle ne doit pas revenir par
        // erreur, car elle exposerait les mêmes numéros sans passer par le fichier.
        $this->agentDuDepartement();

        $this->getJson('/api/v1/farmers/phones')
            ->assertNotFound()
            ->assertExactJson([
                'success' => false,
                'message' => "Cette adresse n'existe pas. Utilisez GET /api/v1/farmers/phones/archive.",
            ]);
    }

    /** @test */
    public function les_messages_en_francais_ne_touchent_pas_le_reste_de_l_api(): void
    {
        // Les autres routes gardent le message Laravel d'origine : l'application
        // mobile peut s'appuyer dessus ailleurs.
        $this->getJson('/api/v1/farmers')
            ->assertStatus(401)
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }
}
