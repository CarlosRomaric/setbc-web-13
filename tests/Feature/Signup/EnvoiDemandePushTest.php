<?php

namespace Tests\Feature\Signup;

use App\Models\AgribusinessSign;
use App\Models\Delegation;
use App\Nova\Actions\ReplayCreationCooperative;
use App\Services\Signup\CooperativeSignupService;
use App\Services\Signup\DemandeCooperative;
use App\Services\Signup\EnvoiDemandePush;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Laravel\Nova\Fields\ActionFields;
use Tests\TestCase;

/**
 * ============================================================================
 *  L'ENVOI D'UNE DEMANDE DE COOPÉRATIVE À PANELYS
 * ============================================================================
 *
 * Cas d'origine : SC061320, novembre 2026. Le nom était saisi avec des
 * guillemets (« "N'TECLEFE" »). Le formulaire construisait le JSON par
 * concaténation : JSON invalide, refus de Panelys, et personne ne le savait.
 * Les relances Nova affichaient « Replay réussi » quelle que soit la réponse.
 */
class EnvoiDemandePushTest extends TestCase
{
    use DatabaseTransactions;

    private const URL = 'https://push.test/api/initCoopCreation';

    protected function setUp(): void
    {
        parent::setUp();

        config(['panelys-push.host' => 'https://push.test']);

        // Pas de Redis ni de vrai login Panelys en test : jeton fixe.
        $this->app->bind(EnvoiDemandePush::class, function () {
            return new class extends EnvoiDemandePush {
                protected function jeton()
                {
                    return 'jeton-de-test';
                }
            };
        });
    }

    private function demande(array $surcharges = []): AgribusinessSign
    {
        $sign = new AgribusinessSign;

        foreach ($surcharges + [
            'id' => 'f7f4794c-0000-0000-0000-000000000000',
            'matricule' => 'SC061320',
            'name' => 'SOCIETE COOPERATIVE SIMPLIFIEE AGRICOLE "N\'TÊCLÊFÊ" DE DALOA',
            'sigle' => 'NTÊCLÊFÊ',
            'managerfistname' => 'Awa',
            'managerlastname' => 'TRAORE',
            'phone_pca' => '0700000001',
            'phone' => '0500000002    ',
            'address' => "Quartier \\ Labia\nDaloa",
            'area' => 'DALOA QUARTIER LABIA',
            'email' => 'gerant@example.com',
            'city' => null,
            'photo_commercial_register' => 'commercial-register/rc.pdf',
            'photo_dfe' => 'dfe/dfe.pdf',
            'picture_front_identity_document_pca' => 'pca/recto.jpg',
            'picture_back_identity_document_pca' => 'pca/verso.jpg',
            'picture_front_identity_document_manager' => 'gerant/recto.jpg',
            'picture_back_identity_document_manager' => 'gerant/verso.jpg',
            'portrait_photo_manager' => 'portrait/p.jpg',
        ] as $colonne => $valeur) {
            $sign->{$colonne} = $valeur;
        }

        return $sign;
    }

    private function envoi(): EnvoiDemandePush
    {
        return $this->app->make(EnvoiDemandePush::class);
    }

    public function test_un_nom_avec_guillemets_part_en_json_valide_et_intact(): void
    {
        Http::fake([self::URL => Http::response(['status' => true, 'code' => '00', 'response' => 'OK'])]);

        $reponse = $this->envoi()->envoyer($this->demande());

        $this->assertTrue($reponse->acceptee);

        Http::assertSent(function (Request $request) {
            $corps = json_decode($request->body(), true);

            return $request->url() === self::URL
                && $request->hasHeader('Authorization', 'Bearer jeton-de-test')
                && is_array($corps)
                && $corps['name'] === 'SOCIETE COOPERATIVE SIMPLIFIEE AGRICOLE "N\'TÊCLÊFÊ" DE DALOA'
                && $corps['address'] === "Quartier \\ Labia\nDaloa"
                && $corps['matriculeCooperative'] === 'SC061320'
                && $corps['contactDelegue'] === '0500000002'
                && $corps['cityDelegue'] === ''
                // CreateCoopDTO.photoPieceIdentite est un String côté PUSH.
                && is_string($corps['photoPieceIdentite'])
                && json_decode($corps['photoPieceIdentite'], true)['gerant']['verso'] === url('/storage').'/gerant/verso.jpg';
        });
    }

    public function test_un_refus_de_panelys_est_signale_et_journalise(): void
    {
        Http::fake([self::URL => Http::response(['status' => false, 'code' => '10001', 'response' => 'Matricule déjà utilisé'])]);
        Log::spy();

        $reponse = $this->envoi()->envoyer($this->demande());

        $this->assertFalse($reponse->acceptee);
        $this->assertSame(200, $reponse->statutHttp);
        $this->assertStringContainsString('Matricule déjà utilisé', $reponse->message);
        $this->assertStringContainsString('10001', $reponse->message);
        Log::shouldHaveReceived('error')->once();
    }

    public function test_une_erreur_http_est_un_echec(): void
    {
        Http::fake([self::URL => Http::response('Unauthorized', 401)]);

        $reponse = $this->envoi()->envoyer($this->demande());

        $this->assertFalse($reponse->acceptee);
        $this->assertSame(401, $reponse->statutHttp);
        $this->assertSame('Unauthorized', $reponse->corps);
    }

    public function test_un_champ_error_rempli_est_un_refus(): void
    {
        Http::fake([self::URL => Http::response(['error' => 'Token expiré'])]);

        $reponse = $this->envoi()->envoyer($this->demande());

        $this->assertFalse($reponse->acceptee);
        $this->assertStringContainsString('Token expiré', $reponse->message);
    }

    public function test_panelys_injoignable_ne_leve_pas_d_exception(): void
    {
        Http::fake(function () {
            throw new ConnectionException('Connection timed out');
        });

        $reponse = $this->envoi()->envoyer($this->demande());

        $this->assertFalse($reponse->acceptee);
        $this->assertNull($reponse->statutHttp);
        $this->assertStringContainsString('injoignable', $reponse->message);
    }

    public function test_le_formulaire_envoie_bien_a_panelys(): void
    {
        Http::fake([self::URL => Http::response(['status' => true])]);
        $delegation = Delegation::factory()->create();

        $this->app->make(CooperativeSignupService::class)->enregistrerDemande(new DemandeCooperative([
            'matricule' => 'SC999001',
            'name' => 'COOPERATIVE "AVEC GUILLEMETS"',
            'sigle' => 'CAG',
            'delegation_id' => $delegation->id,
            'departement' => '1',
            'address' => 'Adresse',
            'area' => 'Zone',
            'sub_prefecture' => 'NIABLE',
            'photo_commercial_register' => 'commercial-register/rc.png',
            'photo_dfe' => 'dfe/dfe.png',
            'certification_id' => '["une-certification"]',
            'choice_bank' => '["BNI"]',
            'sections_number' => '5',
            'producers_number' => '250',
            'delegue_number' => '12',
            'name_pca' => 'KOUASSI',
            'firstname_pca' => 'Jean',
            'phone_pca' => '0700000001',
            'email_pca' => 'pca@example.com',
            'picture_front_identity_document_pca' => 'pca/a.png',
            'managerlastname' => 'TRAORE',
            'managerfistname' => 'Awa',
            'phone' => '0500000002',
            'email' => 'gerant@example.com',
            'portrait_photo_manager' => 'portrait/p.png',
            'type_piece_gerant' => 'CNI',
            'picture_front_identity_document_manager' => 'gerant/b.png',
        ]), false, true);

        Http::assertSent(function (Request $request) {
            return $request->url() === self::URL
                && ($request->data()['name'] ?? null) === 'COOPERATIVE "AVEC GUILLEMETS"';
        });
    }

    public function test_l_action_nova_affiche_la_reponse_de_panelys(): void
    {
        Http::fake([self::URL => Http::response(['status' => false, 'response' => 'Numéro déjà client'], 200)]);

        $resultat = (new ReplayCreationCooperative)->handle(new ActionFields(collect(), collect()), new Collection([$this->demande()]));

        $this->assertArrayHasKey('danger', $resultat);
        $this->assertStringContainsString('SC061320', $resultat['danger']);
        $this->assertStringContainsString('Numéro déjà client', $resultat['danger']);
        $this->assertStringContainsString('HTTP 200', $resultat['danger']);
    }

    public function test_l_action_nova_confirme_une_acceptation(): void
    {
        Http::fake([self::URL => Http::response(['status' => true, 'code' => '00', 'response' => 'Opération effectuée'])]);

        $resultat = (new ReplayCreationCooperative)->handle(new ActionFields(collect(), collect()), new Collection([$this->demande()]));

        $this->assertArrayHasKey('message', $resultat);
        $this->assertStringContainsString('Panelys a accepté', $resultat['message']);
    }

    // ------------------------------------------------------------------
    //  Contrat CreateCoopDTO (recette feature/push-photo-piece-identite)
    // ------------------------------------------------------------------

    /** Les 23 champs du DTO Java CreateCoopDTO attendu par PUSH. */
    private const CHAMPS_DTO = [
        'name', 'contactLastname', 'contactFirstname', 'contact', 'address', 'area',
        'city', 'postalCode', 'email', 'photoCommercialRegister', 'photoDFE',
        'photoPieceIdentite', 'photoProfil', 'fullName', 'lastname', 'firstname',
        'contactDelegue', 'emailDelegue', 'cityDelegue', 'delegueBirthdate',
        'delegueBirthplace', 'matriculeCooperative', 'sigle',
    ];

    /** Envoie la demande et rend le corps tel qu'il est parti sur le fil (JSON décodé). */
    private function corpsEnvoye(AgribusinessSign $demande): array
    {
        Http::fake([self::URL => Http::response(['status' => true, 'code' => '00'])]);

        $this->envoi()->envoyer($demande);

        $envoye = null;
        Http::assertSent(function (Request $request) use (&$envoye) {
            if ($request->url() !== self::URL) {
                return false;
            }
            $envoye = $request;

            return true;
        });

        $this->assertTrue($envoye->hasHeader('Content-Type', 'application/json'));
        $corps = json_decode($envoye->body(), true);
        $this->assertSame(JSON_ERROR_NONE, json_last_error(), 'Le corps envoyé n\'est pas un JSON valide');

        return $corps;
    }

    private function assertContratDto(array $corps): void
    {
        $attendu = self::CHAMPS_DTO;
        $obtenu = array_keys($corps);
        sort($attendu);
        sort($obtenu);

        $this->assertCount(23, $corps);
        $this->assertSame($attendu, $obtenu, 'Les clés envoyées ne sont pas exactement celles du DTO');

        foreach ($corps as $cle => $valeur) {
            $this->assertIsString($valeur, "Le champ {$cle} doit partir en String (DTO PUSH)");
        }
    }

    public function test_le_corps_respecte_exactement_le_dto_create_coop(): void
    {
        $corps = $this->corpsEnvoye($this->demande());

        $this->assertContratDto($corps);

        // Correspondances historiques conservées volontairement.
        $this->assertSame('Awa', $corps['contactLastname']);
        $this->assertSame('TRAORE', $corps['contactFirstname']);
        $this->assertSame('DALOA QUARTIER LABIA', $corps['city']);
        $this->assertSame('', $corps['delegueBirthdate']);
        $this->assertSame('', $corps['delegueBirthplace']);
        $this->assertSame('00225', $corps['postalCode']);
    }

    public function test_corps_et_fil_sont_identiques(): void
    {
        $demande = $this->demande();
        $corps = $this->corpsEnvoye($demande);

        $this->assertSame($this->envoi()->corps($demande), $corps);
    }

    public function test_photo_piece_identite_est_une_chaine_json_relisible_avec_les_quatre_url(): void
    {
        $corps = $this->corpsEnvoye($this->demande());
        $stockage = url('/storage');

        $this->assertIsString($corps['photoPieceIdentite']);
        $piece = json_decode($corps['photoPieceIdentite'], true);
        $this->assertSame(JSON_ERROR_NONE, json_last_error());

        $this->assertSame([
            'pca' => ['recto' => $stockage.'/pca/recto.jpg', 'verso' => $stockage.'/pca/verso.jpg'],
            'gerant' => ['recto' => $stockage.'/gerant/recto.jpg', 'verso' => $stockage.'/gerant/verso.jpg'],
        ], $piece);

        // JSON_UNESCAPED_SLASHES : les URL restent lisibles dans la chaîne.
        $this->assertStringNotContainsString('\\/', $corps['photoPieceIdentite']);
        $this->assertStringContainsString($stockage.'/pca/recto.jpg', $corps['photoPieceIdentite']);
    }

    public function test_photo_piece_identite_echappe_guillemets_accents_et_antislash(): void
    {
        $corps = $this->corpsEnvoye($this->demande([
            'picture_front_identity_document_pca' => 'pièces/pca "recto".jpg',
            'picture_back_identity_document_pca' => 'pca\\dossier\\verso.jpg',
            'picture_front_identity_document_manager' => 'gérant/sous/dossier/Ç’é.png',
            'picture_back_identity_document_manager' => "gerant/verso\nligne.jpg",
        ]));
        $stockage = url('/storage');

        $this->assertContratDto($corps);
        $piece = json_decode($corps['photoPieceIdentite'], true);
        $this->assertSame(JSON_ERROR_NONE, json_last_error(), 'photoPieceIdentite doit rester un JSON valide');

        $this->assertSame($stockage.'/pièces/pca "recto".jpg', $piece['pca']['recto']);
        $this->assertSame($stockage.'/pca\\dossier\\verso.jpg', $piece['pca']['verso']);
        $this->assertSame($stockage.'/gérant/sous/dossier/Ç’é.png', $piece['gerant']['recto']);
        $this->assertSame($stockage."/gerant/verso\nligne.jpg", $piece['gerant']['verso']);

        // JSON_UNESCAPED_UNICODE : accents en clair, pas en è.
        $this->assertStringContainsString('pièces', $corps['photoPieceIdentite']);
    }

    public function test_les_valeurs_nulles_en_base_partent_en_chaines(): void
    {
        $nuls = [];
        foreach ([
            'name', 'sigle', 'managerfistname', 'managerlastname', 'phone_pca', 'phone',
            'address', 'area', 'email', 'city', 'photo_commercial_register', 'photo_dfe',
            'picture_front_identity_document_pca', 'picture_back_identity_document_pca',
            'picture_front_identity_document_manager', 'picture_back_identity_document_manager',
            'portrait_photo_manager',
        ] as $colonne) {
            $nuls[$colonne] = null;
        }

        $corps = $this->corpsEnvoye($this->demande($nuls));

        $this->assertContratDto($corps);

        $piece = json_decode($corps['photoPieceIdentite'], true);
        $this->assertSame(JSON_ERROR_NONE, json_last_error());
        $this->assertSame(url('/storage').'/', $piece['pca']['verso']);
        $this->assertSame('', $corps['name']);
        $this->assertSame('', $corps['cityDelegue']);
    }

    public function test_un_verso_absent_chaine_vide_reste_un_json_valide(): void
    {
        // /register enregistre '' quand le verso n'est pas fourni.
        $corps = $this->corpsEnvoye($this->demande([
            'picture_back_identity_document_pca' => '',
            'picture_back_identity_document_manager' => '',
        ]));

        $piece = json_decode($corps['photoPieceIdentite'], true);
        $this->assertSame(JSON_ERROR_NONE, json_last_error());
        $this->assertArrayHasKey('verso', $piece['pca']);
        $this->assertArrayHasKey('verso', $piece['gerant']);
    }

    public function test_le_formulaire_envoie_photo_piece_identite_en_chaine(): void
    {
        Http::fake([self::URL => Http::response(['status' => true])]);
        $delegation = Delegation::factory()->create();

        $this->app->make(CooperativeSignupService::class)->enregistrerDemande(new DemandeCooperative([
            'matricule' => 'SC999002',
            'name' => 'COOP FORMULAIRE',
            'sigle' => 'CF',
            'delegation_id' => $delegation->id,
            'departement' => '1',
            'address' => 'Adresse',
            'area' => 'Zone',
            'sub_prefecture' => 'NIABLE',
            'photo_commercial_register' => 'commercial-register/rc.png',
            'photo_dfe' => 'dfe/dfe.png',
            'certification_id' => '["une-certification"]',
            'choice_bank' => '["BNI"]',
            'sections_number' => '5',
            'producers_number' => '250',
            'delegue_number' => '12',
            'name_pca' => 'KOUASSI',
            'firstname_pca' => 'Jean',
            'phone_pca' => '0700000011',
            'email_pca' => 'pca2@example.com',
            'picture_front_identity_document_pca' => 'pca/a.png',
            'managerlastname' => 'TRAORE',
            'managerfistname' => 'Awa',
            'phone' => '0500000012',
            'email' => 'gerant2@example.com',
            'portrait_photo_manager' => 'portrait/p.png',
            'type_piece_gerant' => 'CNI',
            'picture_front_identity_document_manager' => 'gerant/b.png',
        ]), false, true);

        Http::assertSent(function (Request $request) {
            if ($request->url() !== self::URL) {
                return false;
            }
            $corps = json_decode($request->body(), true);
            $this->assertContratDto($corps);
            $piece = json_decode($corps['photoPieceIdentite'], true);

            return $piece['pca']['recto'] === url('/storage').'/pca/a.png'
                && $piece['gerant']['recto'] === url('/storage').'/gerant/b.png';
        });
    }

    public function test_l_api_register_envoie_photo_piece_identite_en_chaine(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        \Illuminate\Support\Facades\Mail::fake();
        // signin Panelys (contrôle des numéros) refusé => numéro « inconnu ».
        Http::fake([
            self::URL => Http::response(['status' => true]),
            '*' => Http::response('', 500),
        ]);
        $delegation = Delegation::factory()->create();
        $fichier = \Illuminate\Http\UploadedFile::class;

        // RegisterController écrit `type_piece_delegue`, colonne qu'aucune
        // migration ni le schéma de référence ne crée : sans ce contournement
        // (propre au test), l'insertion échoue avant l'envoi à PUSH. Anomalie
        // préexistante, hors périmètre de ce correctif, remontée à part.
        if (! \Illuminate\Support\Facades\Schema::hasColumn('agribusiness_signs', 'type_piece_delegue')) {
            AgribusinessSign::saving(function (AgribusinessSign $sign) {
                $attributs = $sign->getAttributes();
                unset($attributs['type_piece_delegue']);
                $sign->setRawAttributes($attributs);
            });
        }

        $reponse = $this->post('/api/v1/register', [
            'matricule' => 'SC999003',
            'name' => 'COOP "API" ÉTÉ',
            'sigle' => 'CAPI',
            'delegation_id' => $delegation->identifier,
            'departement' => '1',
            'managerfistname' => 'Awa',
            'managerlastname' => 'TRAORE',
            'phone' => '05 00 00 00 13',
            'phone_pca' => '0700000013',
            'address' => 'Adresse',
            'area' => 'Zone',
            'email' => 'gerant3@example.com',
            'sections_number' => '5',
            'producers_number' => '250',
            'delegue_number' => '12',
            'photo_commercial_register' => $fichier::fake()->image('rc.jpg'),
            'photo_dfe' => $fichier::fake()->image('dfe.jpg'),
            'portrait_photo_manager' => $fichier::fake()->image('p.jpg'),
            'picture_front_identity_document_manager' => $fichier::fake()->image('gr.jpg'),
            'picture_back_identity_document_manager' => $fichier::fake()->image('gv.jpg'),
            'picture_front_identity_document_pca' => $fichier::fake()->image('pr.jpg'),
            'producers_file' => $fichier::fake()->create('p.csv', 1, 'text/csv'),
            'managerAndFocalPoint' => 'on',
            'choice_bank' => ['BNI'],
            'certification_id' => ['x'],
        ], ['Accept' => 'application/json']);

        $reponse->assertOk();

        Http::assertSent(function (Request $request) {
            if ($request->url() !== self::URL) {
                return false;
            }
            $corps = json_decode($request->body(), true);
            $this->assertContratDto($corps);
            $piece = json_decode($corps['photoPieceIdentite'], true);

            return $corps['name'] === 'COOP "API" ÉTÉ'
                && strpos($piece['gerant']['verso'], url('/storage').'/piece-verso-identite-manager/') === 0
                && $piece['pca']['verso'] === url('/storage').'/';
        });
    }

    public function test_l_action_nova_envoie_photo_piece_identite_en_chaine(): void
    {
        Http::fake([self::URL => Http::response(['status' => true, 'code' => '00'])]);

        (new ReplayCreationCooperative)->handle(new ActionFields(collect(), collect()), new Collection([$this->demande()]));

        Http::assertSent(function (Request $request) {
            $corps = json_decode($request->body(), true);
            $this->assertContratDto($corps);

            return json_decode($corps['photoPieceIdentite'], true)['pca']['recto'] === url('/storage').'/pca/recto.jpg';
        });
    }
}
