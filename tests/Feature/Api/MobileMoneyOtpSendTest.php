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
     * ⚠️ POUR LES TESTEURS, ET SEULEMENT HORS PRODUCTION.
     *
     * Avec OTP_EXPOSE_CODE=true, la réponse porte le code en clair : la Qualité
     * déroule le parcours complet sans attendre un SMS ni disposer du téléphone
     * du producteur. C'est un confort de recette, pas une fonctionnalité du
     * mobile — l'application n'affiche pas ce champ.
     */
    public function test_le_code_est_renvoye_quand_le_reglage_est_actif_hors_production(): void
    {
        config(['otp.expose_code' => true]);

        $farmer = Farmer::factory()->create();
        Passport::actingAs($this->delegue());

        $response = $this->postJson('/api/v1/mobile-money/otp/send', [
            'phone' => $farmer->phone,
            'mobile_money_phone' => '0700000001',
        ]);

        // Le code annoncé doit être CELUI qui est parti par SMS, pas un code
        // quelconque : vérifier la seule présence du champ ne prouverait pas
        // qu'il est exploitable.
        $response->assertOk()->assertJsonPath('data.otp_code', $this->sms->lastCode());
    }

    /**
     * ⚠️ LE TEST QUI COMPTE VRAIMENT SUR CE SUJET.
     *
     * Le réglage ne suffit PAS : le contrôleur vérifie aussi l'environnement. Un
     * OTP_EXPOSE_CODE=true qui arriverait en production — par erreur, ou par
     * copie d'un .env de QA — ne doit rien exposer.
     *
     * Sans cette seconde condition, la panne serait invisible : la réponse
     * porterait un champ de plus, rien ne planterait, et le dispositif serait
     * vidé de son sens en silence. Le délégué pourrait confirmer seul un numéro
     * Mobile Money, y compris le sien, et détourner le paiement d'un producteur
     * qui n'aurait rien reçu ni rien su.
     */
    public function test_le_reglage_reste_sans_effet_en_production(): void
    {
        config(['otp.expose_code' => true]);

        // On fait croire à l'application qu'elle tourne en production, sur
        // l'adresse de la production.
        $this->app->detectEnvironment(fn () => 'production');
        config(['app.url' => 'https://setbc.ci']);

        $farmer = Farmer::factory()->create();
        Passport::actingAs($this->delegue());

        // En production, TrustHosts n'accepte que l'hôte d'APP_URL : la requête
        // doit le viser, comme le ferait le mobile.
        $response = $this->postJson('https://setbc.ci/api/v1/mobile-money/otp/send', [
            'phone' => $farmer->phone,
            'mobile_money_phone' => '0700000001',
        ]);

        $response->assertOk();

        // assertJsonMissingPath n'existe pas dans cette version de Laravel : on
        // regarde la clé directement, ce qui est de toute façon plus explicite.
        $this->assertArrayNotHasKey('otp_code', $response->json('data'));

        // Et pas davantage ailleurs dans le corps de la réponse.
        $this->assertStringNotContainsString(
            $this->sms->lastCode(),
            $response->getContent(),
            "Le code sort en production : la double garde ne tient pas."
        );
    }

    /**
     * Le serveur de QA (qaccc) tourne avec APP_ENV=production. Son APP_URL figure
     * dans la liste écrite en dur dans le contrôleur : le code y sort quand même.
     */
    public function test_le_code_est_renvoye_sur_le_serveur_de_qa_meme_en_production(): void
    {
        config(['otp.expose_code' => true]);
        $this->app->detectEnvironment(fn () => 'production');
        config(['app.url' => 'http://qaccc.setbc.ci']);

        $farmer = Farmer::factory()->create();
        Passport::actingAs($this->delegue());

        $response = $this->postJson('http://qaccc.setbc.ci/api/v1/mobile-money/otp/send', [
            'phone' => $farmer->phone,
            'mobile_money_phone' => '0700000001',
        ]);

        $response->assertOk()->assertJsonPath('data.otp_code', $this->sms->lastCode());
    }

    /**
     * L'exception QA se lit dans l'APP_URL du serveur, jamais dans l'en-tête Host
     * de la requête, que le client choisit : envoyer « Host: qaccc.setbc.ci » à
     * la production ne doit rien exposer.
     */
    public function test_un_en_tete_host_de_qa_ne_suffit_pas_en_production(): void
    {
        config(['otp.expose_code' => true]);
        $this->app->detectEnvironment(fn () => 'production');
        config(['app.url' => 'https://setbc.ci']);

        // Sans cela, TrustHosts refuserait déjà ce Host (404) et le test ne
        // prouverait rien sur le contrôleur. On le déclare de confiance pour
        // vérifier la seconde garde : le contrôleur lit APP_URL, pas le Host.
        config(['app.trusted_hosts' => 'qaccc.setbc.ci']);

        $farmer = Farmer::factory()->create();
        Passport::actingAs($this->delegue());

        $response = $this->withHeaders(['Host' => 'qaccc.setbc.ci'])
            ->postJson('http://qaccc.setbc.ci/api/v1/mobile-money/otp/send', [
                'phone' => $farmer->phone,
                'mobile_money_phone' => '0700000001',
            ]);

        $response->assertOk();
        $this->assertArrayNotHasKey('otp_code', $response->json('data'));
    }

    /**
     * PAR DÉFAUT, la réponse HTTP ne contient pas le code.
     *
     * Le principe d'un OTP est qu'il voyage par un canal SÉPARÉ (le SMS), que seul
     * le porteur du téléphone reçoit. S'il figure aussi dans la réponse JSON, le
     * délégué peut le lire sans que le producteur ait rien reçu — et valider le
     * numéro tout seul. La sécurité entière du dispositif repose sur ce point.
     *
     * ⚠️ « PAR DÉFAUT » ET NON « JAMAIS » : ce test s'appelait « jamais » avant
     * l'ajout du réglage otp.expose_code, destiné à la recette. Le nom est donc
     * précisé plutôt que laissé à mentir — un test dont le nom promet plus que ce
     * qu'il vérifie est pire qu'un test absent, on croit la porte gardée.
     *
     * Ce que garde ce test : personne n'a besoin de rien configurer pour être en
     * sécurité. Les deux tests ci-dessus couvrent le réglage lui-même et sa
     * neutralisation en production.
     *
     * PhoneCodeController::verify() renvoie d'ailleurs le code dans sa réponse.
     */
    public function test_la_reponse_ne_contient_pas_le_code_par_defaut(): void
    {
        /**
         * ⚠️ ON POSE LE RÉGLAGE À FAUX EXPRESSÉMENT, ET C'EST NÉCESSAIRE.
         *
         * Ce test lisait la valeur ambiante, donc le .env de la MACHINE. Il est
         * tombé au rouge dès qu'un développeur a mis OTP_EXPOSE_CODE=true chez
         * lui pour ses essais — un test de sécurité qui vire selon le poste
         * n'apprend rien, on finit par l'ignorer. On fixe donc le défaut ici,
         * au lieu de le supposer.
         */
        config(['otp.expose_code' => false]);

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
