<?php

namespace Tests\Feature\Auth;

use App\Models\AgribusinessSign;
use App\Models\Delegation;
use App\Services\Signup\CooperativeSignupService;
use App\Services\Signup\DemandeCooperative;
use App\Services\Signup\SignupDraftRepository;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Support\ArraySignupDraftRepository;
use Tests\TestCase;

/**
 * ============================================================================
 *  UN ENREGISTREMENT QUI ÉCHOUE DOIT LE DIRE
 * ============================================================================
 *
 * ----------------------------------------------------------------------------
 *  LE DÉFAUT CORRIGÉ
 * ----------------------------------------------------------------------------
 *
 * Quand l'écriture échouait, le contrôleur renvoyait un JSON contenant
 * « oops ! une erreur s'est produite » — mais SANS code d'erreur, donc un
 * HTTP 200.
 *
 * Or jQuery considère tout 2xx comme une réussite et appelle « success » : la
 * page affichait « La demande a bien été enregistrée » puis redirigeait vers le
 * site du Conseil. Le message « oops » n'était lu par personne.
 *
 * Une coopérative repartait donc convaincue d'être inscrite alors que rien
 * n'avait été écrit — et le Conseil n'avait aucun moyen de le savoir, puisque
 * l'exception était avalée sans être journalisée.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI CE N'EST PAS UN CAS RARE
 * ----------------------------------------------------------------------------
 *
 * ⚠️ QueryException hérite de PDOException, qui hérite de RuntimeException.
 * N'IMPORTE QUELLE erreur de base de données tombait donc dans ce piège. Le
 * premier test ci-dessous fixe cette chaîne d'héritage noir sur blanc : c'est
 * elle qui transforme un cas de bord apparent en cas courant.
 *
 * Et c'est d'autant moins théorique que la QA et la production tournent sur SQL
 * Server quand le développement se fait sur MySQL : les erreurs de base qui ne
 * se produisent QUE là-bas sont précisément celles que ce chemin faisait
 * disparaître en silence.
 */
class EchecEnregistrementSignaleTest extends TestCase
{
    use DatabaseTransactions;

    private const MATRICULE = 'SC900777';

    /** @var Delegation */
    private $delegation;

    protected function setUp(): void
    {
        parent::setUp();

        // Le formulaire d'inscription est fermé : ses quatre entrées (GET
        // /inscription, /inscription_ et POST signup-step-1/2) renvoient à la
        // page d'indisponibilité sans jamais atteindre le contrôleur (voir
        // InscriptionFermeeTest).
        //
        // Ces tests passent par HTTP : ils ne peuvent donc plus s'exécuter. La
        // logique qu'ils couvrent est INTACTE dans CooperativeSignupController ;
        // elle est seulement devenue inatteignable. Retirer ce skip le jour où
        // l'inscription rouvre : la couverture doit revenir avec elle.
        $this->markTestSkipped("Formulaire d'inscription fermé : ces routes ne servent plus le formulaire.");

        Storage::fake('public');

        // La validation du téléphone interroge Panelys : on répond « inconnu »
        // pour que le numéro passe et qu'on atteigne bien l'enregistrement.
        Http::fake([
            '*/api/users/signin' => Http::response(['access_token' => 'jeton-de-test']),
            '*/api/checkCustomer/*' => Http::response(['object' => false]),
        ]);

        $this->delegation = Delegation::factory()->create();

        $drafts = new ArraySignupDraftRepository();
        $drafts->save(self::MATRICULE, [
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
        ]);
        $this->app->instance(SignupDraftRepository::class, $drafts);
    }

    /**
     * La chaîne d'héritage qui donne au défaut toute sa portée.
     *
     * Ce test ne teste pas notre code : il fixe un fait de PHP dont dépend le
     * raisonnement ci-dessus. Si quelqu'un remplace un jour le catch par un
     * filet plus étroit en croyant ne couvrir qu'un cas rare, il verra ici
     * pourquoi ce catch attrape en réalité toutes les erreurs SQL.
     */
    public function test_une_erreur_sql_est_bien_une_runtime_exception(): void
    {
        $this->assertTrue(
            is_subclass_of(QueryException::class, RuntimeException::class),
            "QueryException n'hérite plus de RuntimeException : le raisonnement de ce fichier est à revoir."
        );
    }

    /** Le service échoue : c'est ce que fait une erreur d'écriture en base. */
    private function serviceQuiEchoue(): void
    {
        $this->app->instance(CooperativeSignupService::class, new class extends CooperativeSignupService {
            public function enregistrerDemande(
                DemandeCooperative $demande,
                bool $notifier = true,
                bool $pousserVersPush = true
            ): AgribusinessSign {
                throw new RuntimeException('echec simule');
            }
        });
    }

    /** Une saisie complète et valide de l'étape 2. */
    private function saisieValide(): array
    {
        return [
            'name_pca' => 'KOUASSI',
            'firstname_pca' => 'Jean Marc',
            'email_pca' => 'pca.test' . mt_rand(1000, 9999) . '@example.com',
            'phone_pca' => '0701020304',
            'type_piece_pca' => 'CNI',
            'picture_front_identity_document_pca' => UploadedFile::fake()->create('recto-pca.jpg', 10, 'image/jpeg'),
            'picture_back_identity_document_pca' => UploadedFile::fake()->create('verso-pca.jpg', 10, 'image/jpeg'),
            'managerlastname' => 'KONE',
            'managerfistname' => 'Awa',
            'email' => 'coop.test' . mt_rand(1000, 9999) . '@example.com',
            'phone' => '0501020304',
            'portrait_photo_manager' => UploadedFile::fake()->create('selfie.jpg', 10, 'image/jpeg'),
            'type_piece_gerant' => 'CNI',
            'picture_front_identity_document_manager' => UploadedFile::fake()->create('recto-g.jpg', 10, 'image/jpeg'),
            'picture_back_identity_document_manager' => UploadedFile::fake()->create('verso-g.jpg', 10, 'image/jpeg'),
        ];
    }

    private function posterEtapeDeux()
    {
        return $this->withSession(['signup_matricule' => self::MATRICULE])
            ->postJson('/signup-step-2', $this->saisieValide());
    }

    /**
     * LE test de ce fichier : l'échec doit porter un statut d'erreur.
     *
     * C'est le statut, et lui seul, qui décide de ce que voit l'utilisateur :
     * c'est sur lui que jQuery choisit « success » ou « error ».
     */
    public function test_un_echec_d_ecriture_renvoie_une_erreur_et_non_un_succes(): void
    {
        $this->serviceQuiEchoue();

        $reponse = $this->posterEtapeDeux();

        $this->assertSame(
            500,
            $reponse->getStatusCode(),
            "L'enregistrement a échoué mais le serveur répond « {$reponse->getStatusCode()} ». "
            . "Tout statut 2xx déclenche le gestionnaire « success » du formulaire, qui annonce "
            . "la réussite et redirige : la coopérative repart persuadée d'être inscrite."
        );
    }

    /** Le corps de la réponse doit dire la vérité, pas « oops ». */
    public function test_le_message_d_erreur_est_exploitable_par_l_utilisateur(): void
    {
        $this->serviceQuiEchoue();

        $corps = $this->posterEtapeDeux()->json();

        $this->assertSame('error', $corps['status'] ?? null);

        // Le message doit parler à quelqu'un qui remplit un formulaire, et lui
        // dire quoi faire. « oops ! une erreur s'est produite » ne fait ni l'un
        // ni l'autre.
        $this->assertStringContainsString(
            'réessayer',
            $corps['message'] ?? '',
            "Le message n'indique pas à l'utilisateur qu'il peut recommencer."
        );
    }

    /**
     * Le brouillon SURVIT à l'échec.
     *
     * C'est la contrepartie indispensable du message « vous pouvez réessayer » :
     * lui dire de recommencer alors que sa saisie de l'étape 1 a été effacée
     * serait une seconde tromperie. La suppression du brouillon n'intervient
     * qu'après un enregistrement réussi, et ce test le verrouille.
     */
    public function test_le_brouillon_de_l_etape_1_n_est_pas_efface_par_un_echec(): void
    {
        $this->serviceQuiEchoue();

        $this->posterEtapeDeux();

        $drafts = $this->app->make(SignupDraftRepository::class);

        $this->assertNotNull(
            $drafts->find(self::MATRICULE),
            "Le brouillon a été effacé alors que l'enregistrement a échoué : on invite "
            . "l'utilisateur à réessayer après lui avoir supprimé sa saisie de l'étape 1."
        );
    }
}
