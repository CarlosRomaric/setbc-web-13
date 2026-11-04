<?php

namespace Tests\Feature\Auth;

use App\Models\AgribusinessSign;
use App\Models\Delegation;
use App\Services\Signup\CooperativeSignupService;
use App\Services\Signup\DemandeCooperative;
use App\Services\Signup\SignupDraftRepository;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArraySignupDraftRepository;
use Tests\TestCase;

/**
 * ============================================================================
 *  RECETTE DU FORMULAIRE D'INSCRIPTION DES COOPÉRATIVES (réouverture)
 * ============================================================================
 *
 * Les autres fichiers de ce dossier vérifient que le formulaire FONCTIONNE.
 * Celui-ci cherche ce qui CASSE : des saisies qu'un utilisateur réel peut faire
 * et que le formulaire traite mal.
 *
 * Chaque test décrit le comportement ATTENDU. Un test rouge ici est donc une
 * anomalie, pas un test faux : il doit passer au vert quand le défaut est
 * corrigé, et rester vert ensuite (c'est ce qu'on appelle un test de
 * non-régression).
 *
 * Ce qui est neutralisé, comme dans SignupSameAsPcaTest :
 * - le brouillon Redis est remplacé par un tableau en mémoire ;
 * - Panelys (vérification des numéros) est simulé avec Http::fake() ;
 * - les fichiers vont sur un disque factice (Storage::fake).
 */
class InscriptionRecetteTest extends TestCase
{
    use DatabaseTransactions;

    private const MATRICULE = 'SC900101';

    /** @var ArraySignupDraftRepository */
    private $drafts;

    /** @var Delegation */
    private $delegation;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        Http::fake([
            '*/api/users/signin' => Http::response(['access_token' => 'jeton-de-test']),
            '*/api/checkCustomer/*' => Http::response(['object' => false]),
        ]);

        $this->delegation = Delegation::factory()->create();

        $this->drafts = new ArraySignupDraftRepository();
        $this->app->instance(SignupDraftRepository::class, $this->drafts);

        // Le VRAI enregistrement en base, mais sans les deux appels réseau
        // (Panelys en cURL direct, e-mail à l'équipe) : on veut voir ce que la
        // base accepte ou refuse, pas solliciter des services extérieurs.
        $this->app->instance(CooperativeSignupService::class, new class extends CooperativeSignupService {
            public function enregistrerDemande(
                DemandeCooperative $demande,
                bool $notifier = true,
                bool $pousserVersPush = true
            ): AgribusinessSign {
                return parent::enregistrerDemande($demande, false, false);
            }
        });
    }

    // ------------------------------------------------------------------
    //  Jeux de données
    // ------------------------------------------------------------------

    private function saisieEtapeUn(array $surcharges = []): array
    {
        return $surcharges + [
            'matricule' => self::MATRICULE,
            'name' => 'COOPERATIVE DE TEST',
            'sigle' => 'CDT',
            'delegation_id' => $this->delegation->identifier,
            'departement' => 'ABENGOUROU',
            'sous_prefecture' => 'NIABLE',
            'address' => 'BP 100 Abengourou',
            'area' => 'Quartier Commerce',
            'photo_commercial_register' => UploadedFile::fake()->create('rc.pdf', 10, 'application/pdf'),
            'photo_dfe' => UploadedFile::fake()->create('dfe.pdf', 10, 'application/pdf'),
            'certification_id' => ['1'],
            'choice_bank' => ['SGBCI'],
            'sections_number' => '3',
            'producers_number' => '150',
            'delegue_number' => '2',
        ];
    }

    private function brouillon(string $matricule = self::MATRICULE): array
    {
        return [
            'matricule' => $matricule,
            'name' => 'COOPERATIVE DE TEST',
            'sigle' => 'CDT',
            'delegation_id' => $this->delegation->identifier,
            'departement' => 'ABENGOUROU',
            'sous_prefecture' => 'NIABLE',
            'address' => 'BP 100',
            'area' => 'Quartier Commerce',
            'photo_commercial_register' => 'commercial-register/rc.pdf',
            'photo_dfe' => 'dfe/dfe.pdf',
            'certification_id' => '[""]',
            'choice_bank' => '[""]',
            'sections_number' => '3',
            'producers_number' => '150',
            'delegue_number' => '2',
            'step-1' => 'ok',
        ];
    }

    /** Une saisie valide de l'étape 2, gérant = PCA (le cas le plus court). */
    private function saisieEtapeDeux(array $surcharges = []): array
    {
        return $surcharges + [
            'name_pca' => 'KOUASSI',
            'firstname_pca' => 'Jean Marc',
            'email_pca' => 'pca.recette' . mt_rand(1000, 9999) . '@example.com',
            'phone_pca' => '0701020304',
            'type_piece_pca' => 'CNI',
            'picture_front_identity_document_pca' => UploadedFile::fake()->create('recto.jpg', 10, 'image/jpeg'),
            'picture_back_identity_document_pca' => UploadedFile::fake()->create('verso.jpg', 10, 'image/jpeg'),
            'sameAsPca' => 'on',
            'managerlastname' => 'KOUASSI',
            'managerfistname' => 'Jean Marc',
            'email' => 'coop.recette' . mt_rand(1000, 9999) . '@example.com',
            'phone' => '0701020304',
            'portrait_photo_manager' => UploadedFile::fake()->create('selfie.jpg', 10, 'image/jpeg'),
        ];
    }

    private function posterEtapeDeux(array $donnees)
    {
        $this->drafts->save(self::MATRICULE, $this->brouillon());

        return $this->withSession(['signup_matricule' => self::MATRICULE])
            ->postJson('/signup-step-2', $donnees);
    }

    // ------------------------------------------------------------------
    //  Le parcours nominal, de bout en bout
    // ------------------------------------------------------------------

    /**
     * Étape 1 puis étape 2, comme un utilisateur : la demande arrive en base.
     *
     * C'est le test qui dit « le formulaire rouvert marche vraiment », en
     * passant par la vraie écriture en base (et non par un double qui capture).
     */
    public function test_parcours_complet_la_demande_arrive_en_base(): void
    {
        $this->postJson('/signup-step-1', $this->saisieEtapeUn())->assertOk();

        $this->postJson('/signup-step-2', $this->saisieEtapeDeux())->assertOk();

        $this->assertDatabaseHas('agribusiness_signs', [
            'matricule' => self::MATRICULE,
            'sub_prefecture' => 'NIABLE',
            'phone_pca' => '0701020304',
        ]);
    }

    // ------------------------------------------------------------------
    //  Étape 1 : saisies que le formulaire traite mal
    // ------------------------------------------------------------------

    /**
     * Un matricule mal formé est refusé AVEC une explication.
     *
     * Dans SignupStepOneRequest::messages(), la clé 'matricule.regex' est écrite
     * deux fois ; en PHP, la seconde écrase la première, et elle vaut ''. Le
     * refus arrive donc avec un message vide : l'utilisateur ne sait pas quoi
     * corriger. (Le contrôle JavaScript le masque en temps normal ; il suffit
     * qu'il ne se déclenche pas — collage, JavaScript lent — pour le voir.)
     */
    public function test_un_matricule_mal_forme_est_refuse_avec_un_message(): void
    {
        $reponse = $this->postJson('/signup-step-1', $this->saisieEtapeUn(['matricule' => 'SC12']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['matricule']);

        $this->assertNotSame('', trim($reponse->json('errors.matricule.0')), 'Le message de refus est vide.');
    }

    /**
     * Les effectifs (sections, producteurs, délégués) sont des NOMBRES.
     *
     * La règle actuelle est seulement 'required|string' : « beaucoup » est
     * accepté et part tel quel dans la demande que le Conseil devra traiter.
     */
    public function test_un_effectif_non_numerique_est_refuse(): void
    {
        $this->postJson('/signup-step-1', $this->saisieEtapeUn(['producers_number' => 'beaucoup']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['producers_number']);
    }

    /** Un effectif saisi avec des espaces (« 1 500 ») reste accepté : c'est l'usage. */
    public function test_un_effectif_avec_espaces_reste_accepte(): void
    {
        $this->postJson('/signup-step-1', $this->saisieEtapeUn(['producers_number' => '1 500']))
            ->assertOk();
    }

    /**
     * Le sigle : le navigateur et le serveur doivent dire la même chose.
     *
     * Le champ HTML accepte lettres accentuées, chiffres, espaces et tirets sur
     * 15 caractères ; le serveur n'accepte que A-Z sur 10. « COOP-CA » passe le
     * navigateur puis est refusé par le serveur.
     */
    public function test_un_sigle_accepte_par_le_navigateur_est_accepte_par_le_serveur(): void
    {
        $this->postJson('/signup-step-1', $this->saisieEtapeUn(['sigle' => 'COOP-CA']))
            ->assertOk();
    }

    // ------------------------------------------------------------------
    //  Étape 2 : saisies que le formulaire traite mal
    // ------------------------------------------------------------------

    /**
     * Un numéro de téléphone ne contient que des chiffres.
     *
     * La règle vérifie la LONGUEUR (10) et le PRÉFIXE (01/05/07), jamais que
     * le reste soit numérique : « 07abcdefgh » est accepté.
     */
    public function test_un_telephone_avec_des_lettres_est_refuse(): void
    {
        $this->posterEtapeDeux($this->saisieEtapeDeux([
            'phone_pca' => '07abcdefgh',
            'phone' => '07abcdefgh',
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['phone_pca', 'phone']);
    }

    /**
     * Un nom trop long est refusé par la VALIDATION, avec un message.
     *
     * name_pca n'a aucune limite de longueur, alors que la colonne en base fait
     * 255 caractères. Le dépassement n'est vu qu'au moment de l'écriture : la
     * base refuse, et l'utilisateur reçoit « votre demande n'a pas pu être
     * enregistrée » sans savoir que c'est le nom qui pose problème.
     */
    public function test_un_nom_de_pca_trop_long_est_refuse_par_la_validation(): void
    {
        $this->posterEtapeDeux($this->saisieEtapeDeux(['name_pca' => str_repeat('A', 300)]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name_pca']);
    }

    /**
     * Noms et prénoms : pas de chiffres ni de caractères spéciaux, mais les
     * accents, apostrophes et tirets des noms ivoiriens passent.
     */
    public function test_un_nom_avec_chiffres_ou_caracteres_speciaux_est_refuse(): void
    {
        $this->posterEtapeDeux($this->saisieEtapeDeux([
            'name_pca' => 'Kouassi2',
            'firstname_pca' => 'Jean@Marc',
            'managerlastname' => 'K$oné',
            'managerfistname' => 'Awa%',
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name_pca', 'firstname_pca', 'managerlastname', 'managerfistname']);
    }

    public function test_un_nom_avec_accents_et_apostrophe_est_accepte(): void
    {
        $this->posterEtapeDeux($this->saisieEtapeDeux([
            'name_pca' => "N'GUESSAN",
            'firstname_pca' => 'Aya-Marie Zoé',
            'managerlastname' => 'N’Dri',
            'managerfistname' => 'Koné',
        ]))
            ->assertJsonMissingValidationErrors(['name_pca', 'firstname_pca', 'managerlastname', 'managerfistname']);
    }

    /**
     * Panelys injoignable : le formulaire répond proprement.
     *
     * La validation des numéros interroge Panelys, et lit le jeton de la
     * réponse sans vérifier qu'il y en a un. Si Panelys ne répond pas comme
     * prévu, on obtient une erreur PHP brute (HTTP 500) au lieu d'un refus
     * expliqué — et plus aucune coopérative ne peut s'inscrire.
     */
    public function test_panelys_en_panne_ne_provoque_pas_d_erreur_brute(): void
    {
        // Un second Http::fake() s'AJOUTE au premier, et c'est la première règle
        // qui correspond qui répond : sans repartir d'un client neuf, le faux
        // Panelys « en bonne santé » du setUp() répondrait encore.
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['*' => Http::response('', 503)]);

        $reponse = $this->posterEtapeDeux($this->saisieEtapeDeux());

        $this->assertNotSame(500, $reponse->status(), 'Erreur brute quand Panelys ne répond pas.');
    }

    // ------------------------------------------------------------------
    //  Retour de l'étape 2 vers l'étape 1
    // ------------------------------------------------------------------

    /**
     * « Modifier les informations » rouvre l'étape 1, pré-remplie.
     *
     * Avant, /inscription renvoyait vers l'étape 2 tant qu'une inscription était
     * en cours dans la session : une faute de frappe à l'étape 1 était
     * définitive. Le brouillon doit aussi disparaître, sinon retaper le même
     * matricule ramènerait aussitôt à l'étape 2.
     */
    public function test_modifier_rouvre_l_etape_1_pre_remplie(): void
    {
        $this->drafts->save(self::MATRICULE, $this->brouillon());

        $this->withSession(['signup_matricule' => self::MATRICULE])
            ->post('/inscription/modifier')
            ->assertRedirect('/inscription')
            ->assertSessionMissing('signup_matricule')
            // withInput() : ce que old('name') lira dans la vue.
            ->assertSessionHasInput('name', 'COOPERATIVE DE TEST')
            ->assertSessionHasInput('matricule', self::MATRICULE);

        $this->assertFalse($this->drafts->exists(self::MATRICULE), 'Le brouillon aurait dû être jeté.');

        // Et l'étape 1 s'affiche enfin, au lieu de renvoyer vers l'étape 2.
        $this->get('/inscription')->assertOk();
    }

    /** Seul le brouillon de SA session est jeté : celui d'un autre reste intact. */
    public function test_modifier_ne_touche_pas_au_brouillon_d_une_autre_session(): void
    {
        $this->drafts->save('SC900102', $this->brouillon('SC900102'));

        $this->withSession(['signup_matricule' => self::MATRICULE])
            ->post('/inscription/modifier', ['matricule' => 'SC900102'])
            ->assertRedirect('/inscription');

        $this->assertTrue($this->drafts->exists('SC900102'));
    }

    // ------------------------------------------------------------------
    //  Reprise d'un brouillon : qui a le droit ?
    // ------------------------------------------------------------------

    /**
     * Ce test DÉCRIT le comportement actuel, il ne le juge pas.
     *
     * Taper le matricule d'une coopérative qui a commencé son inscription suffit
     * pour reprendre SON brouillon, depuis n'importe quel navigateur : la page
     * d'étape 1 appelle /api/checkSession/{matricule} puis ouvre
     * /inscription_?matricule=... . Aucun secret n'est demandé, et un matricule
     * (SC + 6 chiffres) se devine. Celui qui termine l'étape 2 y met SES
     * contacts (PCA, gérant, e-mails) à la place de ceux de la coopérative.
     *
     * Si la reprise est un jour protégée (code envoyé, même session…), ce test
     * devra être réécrit : c'est voulu, il signale que la règle a changé.
     */
    public function test_un_inconnu_peut_reprendre_le_brouillon_d_une_autre_cooperative(): void
    {
        $this->drafts->save(self::MATRICULE, $this->brouillon());

        // Session vierge : ce navigateur n'a jamais fait l'étape 1.
        $this->get('/inscription_?matricule=' . self::MATRICULE)
            ->assertOk()
            ->assertSessionHas('signup_matricule', self::MATRICULE);

        $this->postJson('/signup-step-2', $this->saisieEtapeDeux())->assertOk();

        $this->assertDatabaseHas('agribusiness_signs', ['matricule' => self::MATRICULE]);
    }
}
