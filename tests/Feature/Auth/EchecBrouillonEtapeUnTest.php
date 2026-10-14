<?php

namespace Tests\Feature\Auth;

use App\Services\Signup\SignupDraftRepository;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * ============================================================================
 *  L'ÉTAPE 1 NE DOIT PAS ENVOYER VERS L'ÉTAPE 2 SI RIEN N'A ÉTÉ RANGÉ
 * ============================================================================
 *
 * Même défaut qu'à l'étape 2, et même famille que tous ceux rencontrés sur ce
 * formulaire : le serveur signalait un échec dans le CORPS de la réponse, mais
 * avec un statut 200.
 *
 * ----------------------------------------------------------------------------
 *  CE QUE VOYAIT L'UTILISATEUR
 * ----------------------------------------------------------------------------
 *
 * Le gestionnaire « success » de l'étape 1 ne lit même pas le message : il
 * navigue vers l'étape 2 quoi qu'il arrive. Arrivé là, le contrôleur ne trouvait
 * aucun brouillon et le renvoyait aussitôt à l'étape 1.
 *
 * Résultat : un aller-retour instantané, une page revenue à blanc, toute la
 * saisie perdue, et pas un mot d'explication. Impossible à comprendre pour la
 * coopérative, et presque impossible à diagnostiquer à distance — le seul indice
 * étant un « oops » que personne n'affichait.
 *
 * ----------------------------------------------------------------------------
 *  QUAND CELA ARRIVE
 * ----------------------------------------------------------------------------
 *
 * Quand le brouillon n'a pas pu être rangé. En production il vit dans Redis :
 * une indisponibilité de Redis suffit. C'est rare, mais c'est exactement le
 * moment où un message clair compte le plus.
 */
class EchecBrouillonEtapeUnTest extends TestCase
{
    use DatabaseTransactions;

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
    }

    /**
     * Un dépôt de brouillons qui n'enregistre rien.
     *
     * Il n'est pas « cassé » au sens d'une exception : il accepte save() sans
     * broncher, et exists() répond false. C'est précisément le comportement d'un
     * Redis injoignable derrière une façade tolérante, et c'est le cas que le
     * contrôleur doit détecter puisqu'il interroge exists() juste après.
     */
    private function depotQuiNeRangeRien(): void
    {
        $this->app->instance(SignupDraftRepository::class, new class implements SignupDraftRepository {
            public function save(string $matricule, array $data): void
            {
                // On ne range rien : c'est tout l'objet de ce double.
            }

            public function find(string $matricule): ?array
            {
                return null;
            }

            public function exists(string $matricule): bool
            {
                return false;
            }

            public function delete(string $matricule): void
            {
            }
        });
    }

    /** Une saisie complète et valide de l'étape 1. */
    private function saisieValide(): array
    {
        return [
            'matricule' => 'SC800123',
            'name' => 'COOPERATIVE DE TEST',
            'sigle' => 'CDT',
            'delegation_id' => \App\Models\Delegation::factory()->create()->identifier,
            'departement' => 'ABENGOUROU',
            'sous_prefecture' => 'NIABLE',
            'address' => 'BP 100',
            'area' => 'Quartier Commerce',
            'photo_commercial_register' => UploadedFile::fake()->create('rc.pdf', 10, 'application/pdf'),
            'photo_dfe' => UploadedFile::fake()->create('dfe.pdf', 10, 'application/pdf'),
            'certification_id' => ['1'],
            'choice_bank' => ['BACI'],
            'sections_number' => '3',
            'producers_number' => '150',
            'delegue_number' => '2',
        ];
    }

    /**
     * LE test : un brouillon non rangé doit produire une erreur, pas un 200.
     *
     * C'est le statut, et lui seul, qui décide de la suite : sur un 2xx le
     * formulaire quitte la page pour l'étape 2, et la saisie est perdue.
     */
    public function test_un_brouillon_non_range_renvoie_une_erreur(): void
    {
        Storage::fake('public');
        $this->depotQuiNeRangeRien();

        $reponse = $this->postJson('/signup-step-1', $this->saisieValide());

        $this->assertSame(
            500,
            $reponse->getStatusCode(),
            "Le brouillon n'a pas été rangé, mais le serveur répond « {$reponse->getStatusCode()} ». "
            . "Sur un 2xx, la page part vers l'étape 2, qui ne trouvera aucun brouillon et "
            . "renverra l'utilisateur au début : toute sa saisie est perdue sans explication."
        );
    }

    /** Le message doit dire quoi faire, et non « oops ». */
    public function test_le_message_d_erreur_est_exploitable(): void
    {
        Storage::fake('public');
        $this->depotQuiNeRangeRien();

        $corps = $this->postJson('/signup-step-1', $this->saisieValide())->json();

        $this->assertSame('error', $corps['status'] ?? null);

        $this->assertStringContainsString(
            'réessayer',
            $corps['message'] ?? '',
            "Le message n'indique pas à l'utilisateur qu'il peut recommencer."
        );
    }

    /**
     * Le chemin normal reste intact.
     *
     * Sans ce test, on pourrait faire passer le précédent en répondant 500 à
     * tout le monde. Ici le dépôt réel est en place : une saisie valide doit
     * toujours être acceptée.
     */
    public function test_une_saisie_valide_est_toujours_acceptee(): void
    {
        Storage::fake('public');

        $this->app->instance(
            SignupDraftRepository::class,
            new \Tests\Support\ArraySignupDraftRepository()
        );

        $this->postJson('/signup-step-1', $this->saisieValide())->assertOk();
    }
}
