<?php

namespace Tests\Feature\Api;

use App\Models\Farmer;
use App\Models\User;
use App\Services\Sms\SmsGateway;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Passport\Passport;
use Tests\Support\FakeSmsGateway;
use Tests\TestCase;

/**
 * ============================================================================
 *  ENVOI D'UN OTP POUR CONFIRMER UN NUMÉRO MOBILE MONEY
 * ============================================================================
 *
 * Le délégué saisit le numéro Mobile Money d'un producteur sur son téléphone.
 * Avant qu'un paiement ne parte vers ce numéro, on veut la preuve que le
 * producteur le contrôle : on lui envoie un code par SMS, qu'il devra dicter.
 *
 * Ce fichier couvre la PREMIÈRE moitié du parcours — l'envoi. La vérification du
 * code a son propre fichier.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI CES TESTS-LÀ, ET PAS D'AUTRES
 * ----------------------------------------------------------------------------
 *
 * L'application possède DÉJÀ un système de code par SMS : PhoneCodeController et
 * la table phone_codes, pour la réinitialisation de mot de passe. En le lisant
 * avant d'écrire celui-ci, on y a trouvé quatre défauts réels. Les tests de ce
 * fichier, et du fichier de vérification, existent d'abord pour garantir qu'on ne
 * les reproduit pas ici :
 *
 *   1. le code n'y expire jamais (le SMS promet « 24h », rien ne le vérifie) ;
 *   2. le code n'y est jamais consommé — il reste rejouable indéfiniment ;
 *   3. la colonne « code » y est unique globalement, sur 90 000 valeurs, ce qui
 *      finit mathématiquement par entrer en collision ;
 *   4. chaque code y est AUSSI envoyé à un numéro de supervision écrit en dur
 *      ($addresses = [$phone, '0710245525']) — acceptable pour un reçu d'achat,
 *      intenable pour un code qui autorise un paiement.
 *
 * Les points 1 et 2 sont vérifiés dans MobileMoneyOtpVerifyTest. Le point 4 est
 * vérifié ici, par test_le_sms_part_a_un_seul_destinataire().
 *
 * ----------------------------------------------------------------------------
 *  AUCUN SMS RÉEL N'EST ENVOYÉ
 * ----------------------------------------------------------------------------
 *
 * La vraie passerelle appelle un service externe qui expédie — et facture — de
 * vrais SMS. On la remplace par Tests\Support\FakeSmsGateway, qui se contente de
 * noter ce qu'on lui demande. Voir setUp() ci-dessous.
 *
 * La vraie passerelle (PanelysSmsGateway) a ses propres tests, dans
 * tests/Unit/Sms/PanelysSmsGatewayTest.php : ici on teste le PARCOURS, là-bas on
 * teste le TUYAU.
 */
class MobileMoneyOtpSendTest extends TestCase
{
    use DatabaseTransactions;

    private FakeSmsGateway $sms;

    protected function setUp(): void
    {
        parent::setUp();

        // On substitue le faux à la vraie passerelle DANS LE CONTENEUR. Tout code
        // qui demande un SmsGateway recevra celui-ci, sans le savoir et sans qu'on
        // ait touché au code de production : c'est exactement ce que l'interface
        // nous achète.
        $this->sms = new FakeSmsGateway();
        $this->app->instance(SmsGateway::class, $this->sms);
    }

    /** Le délégué qui saisit le numéro : c'est lui qui est authentifié. */
    private function delegue(): User
    {
        return User::factory()->create(['type' => 'DELEGUE']);
    }

    // ------------------------------------------------------------------------
    // LE CŒUR DU PARCOURS
    // ------------------------------------------------------------------------

    public function test_l_envoi_transmet_un_code_a_5_chiffres_par_sms(): void
    {
        $farmer = Farmer::factory()->create();
        Passport::actingAs($this->delegue());

        $response = $this->postJson('/api/v1/mobile-money/otp/send', [
            'phone' => $farmer->phone,
            'mobile_money_phone' => '0700000001',
        ]);

        $response->assertOk()->assertJson(['success' => true]);

        // Un message, et un seul, est parti.
        $this->assertCount(1, $this->sms->sent);

        // Il contient bien un code à 5 chiffres (règle retenue avec l'équipe).
        $this->assertMatchesRegularExpression(
            '/\b\d{5}\b/',
            $this->sms->lastMessage(),
            "Le SMS ne contient pas de code à 5 chiffres."
        );
    }

    /**
     * ⚠️ LE TEST QUI PORTE TOUTE LA SÉCURITÉ DU PARCOURS.
     *
     * Le code part sur le TÉLÉPHONE DU PRODUCTEUR (farmers.phone), jamais sur le
     * numéro Mobile Money saisi.
     *
     * Envoyer au numéro saisi ne prouverait qu'une chose : que quelqu'un détient
     * cette SIM. Un délégué pourrait saisir SON propre numéro, recevoir le code
     * lui-même et détourner les paiements — le producteur n'aurait rien vu passer.
     * En visant sa fiche, on prouve ce qui compte : que le PRODUCTEUR consent.
     *
     * Si ce test tombe parce que quelqu'un a « corrigé » la cible du SMS, ce n'est
     * pas le test qu'il faut ajuster.
     */
    public function test_le_code_part_au_telephone_du_producteur_et_non_au_numero_saisi(): void
    {
        $farmer = Farmer::factory()->create(['phone' => '0500000000']);
        Passport::actingAs($this->delegue());

        $this->postJson('/api/v1/mobile-money/otp/send', [
            'phone' => $farmer->phone,
            'mobile_money_phone' => '0700000001',
        ])->assertOk();

        $this->assertSame(['0500000000'], $this->sms->recipients());
    }

    /**
     * Le SMS rappelle QUEL numéro Mobile Money est en train d'être confirmé.
     *
     * Sans ce rappel, le producteur approuverait à l'aveugle : il recevrait un
     * code sans savoir vers quel compte son argent partira, et sa confirmation ne
     * prouverait plus rien. Le numéro doit donc figurer en toutes lettres.
     */
    public function test_le_sms_rappelle_le_numero_mobile_money_confirme(): void
    {
        $farmer = Farmer::factory()->create(['phone' => '0500000000']);
        Passport::actingAs($this->delegue());

        $this->postJson('/api/v1/mobile-money/otp/send', [
            'phone' => $farmer->phone,
            'mobile_money_phone' => '0700000001',
        ])->assertOk();

        $this->assertStringContainsString('0700000001', $this->sms->lastMessage());
    }

    /**
     * ⚠️ LA PRATIQUE QU'ON NE REPRODUIT PAS ICI.
     *
     * Partout ailleurs dans l'application, les SMS partent à DEUX destinataires :
     * le vrai, et « 0710245525 » écrit en dur (PurchaseController,
     * DepotventeController, PhoneCodeController…). Ce n'est pas un oubli : c'est
     * un numéro de supervision, et en environnement de qualité il reçoit même TOUS
     * les SMS à la place des producteurs. L'intention est légitime.
     *
     * Mais elle ne peut pas s'appliquer à un OTP, et la raison est simple : qui
     * reçoit le code peut autoriser le paiement. Copier un OTP vers un numéro de
     * supervision, c'est donner à son porteur le pouvoir de confirmer n'importe
     * quel numéro Mobile Money, pour n'importe quel producteur. Un reçu d'achat en
     * copie ne coûte rien ; un code en copie coûte le contrôle du dispositif.
     *
     * La supervision reste possible, mais par la configuration et non par une
     * copie : config/sms.php redirige TOUS les SMS vers un numéro unique en
     * qualité, sans jamais en dupliquer un seul en production.
     *
     * Ici, la liste des destinataires doit donc contenir UN SEUL numéro. Ce test
     * tombe si quelqu'un ajoute un destinataire « pour déboguer » et oublie de
     * l'enlever.
     */
    /**
     * Un compte Mobile Money déjà rattaché à un autre producteur est refusé.
     *
     * 409 « conflit » et non 422 : la demande est parfaitement bien formée, c'est
     * l'état des données qui s'y oppose. Le mobile peut ainsi distinguer « tu as
     * mal saisi » de « ce numéro appartient à quelqu'un d'autre ».
     */
    public function test_un_numero_deja_pris_est_refuse_sans_sms(): void
    {
        $autre = Farmer::factory()->create(['phone' => '0500000009']);
        \App\Models\FarmerMobileMoneyNumber::create([
            'farmer_id' => $autre->id,
            'phone' => '0700000001',
            'status' => \App\Models\FarmerMobileMoneyNumber::STATUS_ACTIVE,
        ]);

        $farmer = Farmer::factory()->create(['phone' => '0500000000']);
        Passport::actingAs($this->delegue());

        $this->postJson('/api/v1/mobile-money/otp/send', [
            'phone' => $farmer->phone,
            'mobile_money_phone' => '0700000001',
        ])
            ->assertStatus(409)
            ->assertJson(['success' => false, 'error_code' => 'MOBILE_MONEY_PHONE_TAKEN']);

        $this->assertCount(0, $this->sms->sent, "Aucun SMS ne doit partir pour un numéro déjà pris.");
    }

    public function test_le_sms_part_a_un_seul_destinataire(): void
    {
        $farmer = Farmer::factory()->create();
        Passport::actingAs($this->delegue());

        $this->postJson('/api/v1/mobile-money/otp/send', [
            'phone' => $farmer->phone,
            'mobile_money_phone' => '0700000001',
        ])->assertOk();

        $this->assertCount(
            1,
            $this->sms->recipients(),
            "Le code est parti à plus d'un numéro : un destinataire en dur s'est glissé dans l'envoi."
        );
    }

    /**
     * La réponse HTTP ne doit JAMAIS contenir le code.
     *
     * Le principe d'un OTP est qu'il voyage par un canal SÉPARÉ (le SMS), que seul
     * le porteur du téléphone reçoit. S'il figure aussi dans la réponse JSON, le
     * délégué peut le lire sans que le producteur ait rien reçu — et valider le
     * numéro tout seul. La sécurité entière du dispositif repose sur ce point.
     *
     * PhoneCodeController::verify() renvoie d'ailleurs le code dans sa réponse.
     */
    public function test_la_reponse_ne_contient_jamais_le_code(): void
    {
        $farmer = Farmer::factory()->create();
        Passport::actingAs($this->delegue());

        $response = $this->postJson('/api/v1/mobile-money/otp/send', [
            'phone' => $farmer->phone,
            'mobile_money_phone' => '0700000001',
        ]);

        // On extrait le code réellement envoyé par SMS, puis on exige qu'il soit
        // absent de la réponse. Chercher « un code quelconque » ne prouverait rien.
        $code = $this->sms->lastCode();

        $this->assertNotNull($code, "Aucun code n'a été envoyé : le test ne peut rien vérifier.");

        $this->assertStringNotContainsString(
            $code,
            $response->getContent(),
            "Le code est renvoyé dans la réponse HTTP : le SMS ne sert plus à rien."
        );
    }

    // ------------------------------------------------------------------------
    // LES GARDES D'ACCÈS
    // ------------------------------------------------------------------------

    /**
     * Sans authentification, rien ne part.
     *
     * Ce test n'est pas une formalité. Dans routes/api.php, le groupe « v1/ » ne
     * porte AUCUN middleware d'authentification : chaque contrôleur doit le
     * déclarer lui-même dans son constructeur. Un oubli, et l'endpoint devient
     * public — n'importe qui pourrait faire envoyer des SMS à n'importe qui, aux
     * frais de la plateforme.
     */
    public function test_un_appel_non_authentifie_est_refuse(): void
    {
        $farmer = Farmer::factory()->create();

        $this->postJson('/api/v1/mobile-money/otp/send', [
            'phone' => $farmer->phone,
            'mobile_money_phone' => '0700000001',
        ])->assertUnauthorized();

        $this->assertCount(0, $this->sms->sent, "Un SMS est parti sans authentification.");
    }

    /**
     * Un numéro de producteur inconnu ne déclenche aucun SMS.
     *
     * ⚠️ ATTENTION AU FAUX VERT — la raison de la forme de ce test.
     *
     * La version naïve de ce test se contentait de « assertStatus(404) ». Elle
     * passait AVANT même que la route existe : une route absente renvoie elle
     * aussi 404. Le test ne vérifiait donc rien du tout, tout en affichant du vert.
     *
     * On exige donc en plus la forme de réponse PROPRE au contrôleur (la clé
     * « success »), qu'un 404 de routage ne produit jamais. Le test ne peut plus
     * passer que si le contrôleur existe ET rejette effectivement ce producteur.
     */
    public function test_un_producteur_inconnu_ne_declenche_aucun_sms(): void
    {
        Passport::actingAs($this->delegue());

        // ⚠️ Le numéro doit être BIEN FORMÉ (10 chiffres) tout en n'appartenant à
        // personne. S'il était mal formé, la validation le rejetterait en 422 avant
        // même d'atteindre la recherche du producteur : le test passerait au vert
        // sans jamais avoir exercé le cas « producteur introuvable ».
        $inconnu = '0999999999';
        $this->assertNull(
            Farmer::query()->where('phone', $inconnu)->first(),
            "Ce numéro est censé n'appartenir à aucun producteur."
        );

        $this->postJson('/api/v1/mobile-money/otp/send', [
            'phone' => $inconnu,
            'mobile_money_phone' => '0700000001',
        ])
            ->assertStatus(404)
            ->assertJson(['success' => false]);

        $this->assertCount(0, $this->sms->sent);
    }

    // ------------------------------------------------------------------------
    // QUAND ÇA TOURNE MAL
    // ------------------------------------------------------------------------

    /**
     * Deux demandes coup sur coup : la seconde est refusée.
     *
     * Trois raisons, et aucune n'est théorique. Le délégué appuie souvent deux fois
     * quand le réseau rame. Chaque SMS est facturé à la plateforme. Et sans ce
     * garde-fou, ce formulaire devient un outil gratuit pour inonder de messages le
     * numéro de n'importe qui.
     *
     * « retry_after » permet au mobile de griser son bouton et d'afficher un
     * décompte, plutôt que de laisser marteler un bouton qui refuse.
     */
    public function test_deux_demandes_coup_sur_coup_sont_refusees(): void
    {
        $farmer = Farmer::factory()->create();
        Passport::actingAs($this->delegue());

        $payload = [
            'phone' => $farmer->phone,
            'mobile_money_phone' => '0700000001',
        ];

        $this->postJson('/api/v1/mobile-money/otp/send', $payload)->assertOk();

        $this->postJson('/api/v1/mobile-money/otp/send', $payload)
            ->assertStatus(429)
            ->assertJson(['success' => false, 'error_code' => 'RESEND_THROTTLED'])
            ->assertJsonStructure(['retry_after']);

        // Et surtout : le second SMS n'est pas parti.
        $this->assertCount(1, $this->sms->sent);
    }

    /**
     * ⚠️ Quand la passerelle est en panne, l'API NE MENT PAS.
     *
     * C'est la raison d'être de tout l'échafaudage SmsGateway. Le mécanisme
     * historique (SendSmsJob) fait « catch (Exception) { Log::error } » : l'API
     * répondrait « code envoyé » pendant que le délégué et le producteur attendent,
     * côte à côte, un SMS qui n'arrivera jamais. Ni l'un ni l'autre ne comprendrait
     * pourquoi, et le support recevrait un appel.
     *
     * Ici, l'API dit la vérité : 502 (la panne est en amont, pas chez nous) et
     * SMS_SEND_FAILED. Le délégué sait qu'il doit réessayer.
     */
    public function test_une_panne_de_la_passerelle_est_annoncee_franchement(): void
    {
        $this->sms->shouldFail = true;

        $farmer = Farmer::factory()->create();
        Passport::actingAs($this->delegue());

        $this->postJson('/api/v1/mobile-money/otp/send', [
            'phone' => $farmer->phone,
            'mobile_money_phone' => '0700000001',
        ])
            ->assertStatus(502)
            ->assertJson(['success' => false, 'error_code' => 'SMS_SEND_FAILED']);
    }

    /** Un numéro mal formé est refusé avant toute recherche, et sans aucun SMS. */
    public function test_un_numero_mal_forme_est_refuse(): void
    {
        $farmer = Farmer::factory()->create();
        Passport::actingAs($this->delegue());

        $this->postJson('/api/v1/mobile-money/otp/send', [
            'phone' => $farmer->phone,
            'mobile_money_phone' => '070',
        ])
            ->assertStatus(422)
            ->assertJson(['success' => false, 'error_code' => 'INVALID_PHONE']);

        $this->assertCount(0, $this->sms->sent);
    }
}
