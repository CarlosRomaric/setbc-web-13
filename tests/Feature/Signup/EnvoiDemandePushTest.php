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
}
