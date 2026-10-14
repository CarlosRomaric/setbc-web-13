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
 *  « JE SUIS À LA FOIS PCA ET GÉRANT »
 * ============================================================================
 *
 * Le président (PCA) et le gérant sont souvent la même personne. Une case à
 * cocher le déclare, et le formulaire doit alors reprendre ce qui a déjà été
 * saisi plus haut au lieu de le redemander.
 *
 * Avant ce correctif, la case ne recopiait QUE le nom et les prénoms — et
 * uniquement à l'écran. Tout le reste était à ressaisir, pièce d'identité
 * comprise : la même personne devait téléverser deux fois la même carte.
 *
 * ----------------------------------------------------------------------------
 *  LE POINT QUI SURPREND : POURQUOI LE SERVEUR S'EN MÊLE
 * ----------------------------------------------------------------------------
 *
 * On pourrait croire qu'une case « recopier les informations » est une affaire
 * purement JavaScript. C'est vrai pour du texte, faux pour un fichier : aucun
 * navigateur n'autorise un script à placer un fichier dans un <input file>
 * (sinon une page malveillante téléverserait vos documents à votre insu).
 *
 * Le formulaire masque donc les champs « pièce » du gérant, et c'est le
 * CONTRÔLEUR qui réutilise les fichiers du PCA. Ces tests vérifient précisément
 * cette reprise côté serveur — la partie qu'un test manuel à l'écran ne voit pas.
 *
 * ----------------------------------------------------------------------------
 *  CE QUI EST NEUTRALISÉ, ET POURQUOI
 * ----------------------------------------------------------------------------
 *
 * - Le VRAI service d'enregistrement est remplacé par un double : il appellerait
 *   Panelys en cURL direct (donc non interceptable) et enverrait un e-mail.
 *   Ce qui nous intéresse ici, c'est ce que le contrôleur lui TRANSMET.
 * - Http::fake() couvre la vérification de numéro faite pendant la validation.
 * - Storage::fake('public') : les fichiers téléversés ne touchent pas le disque.
 */
class SignupSameAsPcaTest extends TestCase
{
    use DatabaseTransactions;

    /** Le matricule de l'inscription en cours dans ces tests. */
    private const MATRICULE = 'SC900001';

    /** @var Delegation */
    private $delegation;

    /** La demande que le contrôleur a transmise au service, capturée au vol. */
    private static $demandeCapturee;

    protected function setUp(): void
    {
        parent::setUp();

        // Le formulaire d'inscription est fermé : les POST signup-step-* renvoient
        // le refus d'indisponibilité sans jamais atteindre le contrôleur (voir
        // InscriptionFermeeTest).
        //
        // Ces tests passent par HTTP : ils ne peuvent donc plus s'exécuter. La
        // logique qu'ils couvrent est INTACTE dans CooperativeSignupController ;
        // elle est seulement devenue inatteignable. Retirer ce skip le jour où
        // l'inscription rouvre : la couverture doit revenir avec elle.
        $this->markTestSkipped("Formulaire d'inscription fermé : ces routes ne servent plus le formulaire.");

        Storage::fake('public');

        // La validation du téléphone interroge Panelys quand le numéro n'est
        // connu d'aucune table. On répond « inconnu » pour que le numéro passe.
        Http::fake([
            '*/api/users/signin' => Http::response(['access_token' => 'jeton-de-test']),
            '*/api/checkCustomer/*' => Http::response(['object' => false]),
        ]);

        $this->delegation = Delegation::factory()->create();

        // Le brouillon de l'étape 1, en mémoire : pas de Redis nécessaire.
        $drafts = new ArraySignupDraftRepository();
        $drafts->save(self::MATRICULE, $this->brouillonEtapeUn());
        $this->app->instance(SignupDraftRepository::class, $drafts);

        self::$demandeCapturee = null;
        $this->app->instance(CooperativeSignupService::class, new class extends CooperativeSignupService {
            public function enregistrerDemande(
                DemandeCooperative $demande,
                bool $notifier = true,
                bool $pousserVersPush = true
            ): AgribusinessSign {
                SignupSameAsPcaTest::capturer($demande);

                return new AgribusinessSign();
            }
        });
    }

    /** Point d'entrée du double : il n'a pas accès aux propriétés de l'instance de test. */
    public static function capturer(DemandeCooperative $demande): void
    {
        self::$demandeCapturee = $demande->toArray();
    }

    /** Ce que l'étape 1 a laissé dans le brouillon. */
    private function brouillonEtapeUn(): array
    {
        return [
            'matricule' => self::MATRICULE,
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

    /**
     * Une saisie valide de l'étape 2.
     *
     * @param array<string, mixed> $surcharges
     * @return array<string, mixed>
     */
    private function saisieEtapeDeux(array $surcharges = []): array
    {
        return $surcharges + [
            'name_pca' => 'KOUASSI',
            'firstname_pca' => 'Jean Marc',
            'email_pca' => 'pca.test' . mt_rand(1000, 9999) . '@example.com',
            'phone_pca' => '0701020304',
            'type_piece_pca' => 'CNI',
            'picture_front_identity_document_pca' => UploadedFile::fake()->create('recto-pca.jpg', 10, 'image/jpeg'),
            'picture_back_identity_document_pca' => UploadedFile::fake()->create('verso-pca.jpg', 10, 'image/jpeg'),

            'managerlastname' => 'KOUASSI',
            'managerfistname' => 'Jean Marc',
            'email' => 'coop.test' . mt_rand(1000, 9999) . '@example.com',
            'phone' => '0701020304',
            'portrait_photo_manager' => UploadedFile::fake()->create('selfie.jpg', 10, 'image/jpeg'),
        ];
    }

    /** Les pièces du gérant, quand il n'est PAS le PCA. */
    private function piecesDuGerant(): array
    {
        return [
            'type_piece_gerant' => 'CNI',
            'picture_front_identity_document_manager' => UploadedFile::fake()->create('recto-gerant.jpg', 10, 'image/jpeg'),
            'picture_back_identity_document_manager' => UploadedFile::fake()->create('verso-gerant.jpg', 10, 'image/jpeg'),
        ];
    }

    private function posterEtapeDeux(array $donnees)
    {
        return $this->withSession(['signup_matricule' => self::MATRICULE])
            ->postJson('/signup-step-2', $donnees);
    }

    /**
     * Le cœur de l'US-03 : case cochée, aucune pièce du gérant envoyée, et la
     * demande est pourtant acceptée.
     *
     * Avant le correctif, la validation exigeait
     * picture_front_identity_document_manager : le formulaire masquait le champ
     * mais le serveur le réclamait toujours. L'utilisateur se retrouvait bloqué
     * sur une erreur portant sur un champ qu'il ne voyait plus.
     */
    public function test_case_cochee_la_demande_passe_sans_piece_du_gerant(): void
    {
        $this->posterEtapeDeux($this->saisieEtapeDeux(['sameAsPca' => 'on']))
            ->assertOk();

        $this->assertNotNull(self::$demandeCapturee, "La demande n'a pas atteint le service.");
    }

    /**
     * La reprise elle-même : le gérant hérite EXACTEMENT de la pièce du PCA.
     *
     * On compare les chemins : le même fichier sert aux deux rôles, il n'est pas
     * stocké deux fois. Même personne, même pièce.
     */
    public function test_case_cochee_la_piece_du_pca_devient_celle_du_gerant(): void
    {
        $this->posterEtapeDeux($this->saisieEtapeDeux(['sameAsPca' => 'on']))
            ->assertOk();

        $demande = self::$demandeCapturee;

        $this->assertNotSame('', $demande['picture_front_identity_document_pca']);
        $this->assertSame(
            $demande['picture_front_identity_document_pca'],
            $demande['picture_front_identity_document_manager'],
            'Le recto du gérant doit être celui du PCA.'
        );
        $this->assertSame(
            $demande['picture_back_identity_document_pca'],
            $demande['picture_back_identity_document_manager'],
            'Le verso du gérant doit être celui du PCA.'
        );
        $this->assertSame('CNI', $demande['type_piece_gerant']);
    }

    /**
     * Les informations reportées arrivent bien EN BASE, et pas seulement à
     * l'écran (critère AC5 de l'US-03).
     */
    public function test_case_cochee_les_informations_reportees_sont_transmises(): void
    {
        $this->posterEtapeDeux($this->saisieEtapeDeux([
            'sameAsPca' => 'on',
            'managerlastname' => 'KOUASSI',
            'managerfistname' => 'Jean Marc',
            'phone' => '0701020304',
        ]))->assertOk();

        $demande = self::$demandeCapturee;

        $this->assertSame($demande['name_pca'], $demande['managerlastname']);
        $this->assertSame($demande['firstname_pca'], $demande['managerfistname']);
        $this->assertSame($demande['phone_pca'], $demande['phone']);
    }

    /**
     * Le garde-fou : hors de ce cas, la pièce du gérant reste obligatoire.
     *
     * C'est le test qui empêche la correction de se transformer en trou. Il doit
     * rester rouge si quelqu'un rend ces champs facultatifs pour tout le monde.
     */
    public function test_case_non_cochee_la_piece_du_gerant_reste_obligatoire(): void
    {
        $this->posterEtapeDeux($this->saisieEtapeDeux())
            ->assertStatus(422)
            ->assertJsonValidationErrors(['picture_front_identity_document_manager']);
    }

    /** Sans la case, une saisie complète passe : la règle n'a pas été durcie. */
    public function test_case_non_cochee_une_saisie_complete_passe(): void
    {
        $this->posterEtapeDeux($this->saisieEtapeDeux($this->piecesDuGerant() + [
            'phone' => '0501020304',
        ]))->assertOk();

        $demande = self::$demandeCapturee;

        $this->assertNotSame(
            $demande['picture_front_identity_document_pca'],
            $demande['picture_front_identity_document_manager'],
            'Deux personnes distinctes : deux fichiers distincts.'
        );
    }

    /**
     * La sous-préfecture saisie à l'étape 1 arrive jusqu'à la demande.
     *
     * Ce test n'a rien à voir avec la case « PCA et Gérant » : il est ici parce
     * que c'est le seul harnais qui joue un envoi complet de l'étape 2, et que
     * c'est au moment de cet envoi que le contenu du brouillon est recopié dans
     * la demande.
     *
     * Le champ était rempli par l'utilisateur, transitait par le brouillon, puis
     * disparaissait : la table attendait un `sub_prefecture_id` (un entier vers
     * `sub_prefectures`) là où le formulaire demande du texte libre, donc
     * personne ne branchait l'un sur l'autre.
     */
    public function test_la_sous_prefecture_de_l_etape_1_arrive_dans_la_demande(): void
    {
        $this->posterEtapeDeux($this->saisieEtapeDeux(['sameAsPca' => 'on']))
            ->assertOk();

        $this->assertSame('NIABLE', self::$demandeCapturee['sub_prefecture']);
    }

    /**
     * La photo d'identité du gérant (le selfie) reste exigée même quand la case
     * est cochée : le PCA n'en fournit aucune, il n'y a rien à reprendre.
     */
    public function test_case_cochee_le_selfie_du_gerant_reste_obligatoire(): void
    {
        $saisie = $this->saisieEtapeDeux(['sameAsPca' => 'on']);
        unset($saisie['portrait_photo_manager']);

        $this->posterEtapeDeux($saisie)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['portrait_photo_manager']);
    }
}
