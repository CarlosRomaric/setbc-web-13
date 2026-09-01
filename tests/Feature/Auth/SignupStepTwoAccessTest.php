<?php

namespace Tests\Feature\Auth;

use App\Models\Agribusiness;
use App\Services\Signup\SignupDraftRepository;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ArraySignupDraftRepository;
use Tests\TestCase;

/**
 * Accès à l'étape 2 de l'inscription d'une coopérative.
 *
 * Le brouillon est injecté en mémoire (ArraySignupDraftRepository) : aucun Redis
 * n'est nécessaire. C'est tout l'intérêt d'être passé par une interface.
 *
 * Ces tests couvrent le garde anti-doublon, qui était INOPÉRANT : le matricule
 * arrivait préfixé (« formCoop:XXX ») depuis le formulaire, donc les recherches
 * en base ne pouvaient jamais correspondre et une coopérative déjà inscrite
 * accédait quand même au formulaire.
 */
class SignupStepTwoAccessTest extends TestCase
{
    use DatabaseTransactions;

    /** @var ArraySignupDraftRepository */
    private $drafts;

    protected function setUp(): void
    {
        parent::setUp();

        // Le formulaire d'inscription est fermé depuis le 31/08/2026 : les routes
        // /inscription et /inscription_ redirigent vers la page d'indisponibilité
        // sans jamais atteindre le contrôleur (voir InscriptionFermeeTest).
        //
        // Ces tests passent par HTTP : ils ne peuvent donc plus s'exécuter. La
        // logique qu'ils couvrent — le garde anti-doublon — est INTACTE dans
        // CooperativeSignupController ; elle est seulement devenue inatteignable.
        // Retirer ce skip le jour où l'inscription rouvre : la couverture doit
        // revenir avec elle, c'est précisément à ce moment-là qu'elle protège.
        $this->markTestSkipped("Formulaire d'inscription fermé : ces routes ne servent plus le formulaire.");

        $this->drafts = new ArraySignupDraftRepository();
        $this->app->instance(SignupDraftRepository::class, $this->drafts);
    }

    private function draftFor(string $matricule): array
    {
        return ['matricule' => $matricule, 'name' => 'COOP TEST', 'step-1' => 'ok'];
    }

    public function test_un_brouillon_existant_ouvre_le_formulaire_de_l_etape_2(): void
    {
        $this->drafts->save('CI-1234', $this->draftFor('CI-1234'));

        $this->get('/inscription_?matricule=CI-1234')
            ->assertOk()
            ->assertViewIs('backend.auth.signup-step-2');
    }

    public function test_sans_brouillon_on_repart_a_l_etape_1(): void
    {
        $this->get('/inscription_?matricule=CI-INCONNU')
            ->assertRedirect('/inscription');
    }

    public function test_sans_matricule_on_repart_a_l_etape_1(): void
    {
        $this->get('/inscription_')
            ->assertRedirect('/inscription');
    }

    /** Une demande d'inscription est déjà en cours pour ce matricule. */
    public function test_une_demande_existante_bloque_l_acces(): void
    {
        $this->drafts->save('CI-5678', $this->draftFor('CI-5678'));

        // id = UUID sans valeur par défaut en base : à fournir explicitement.
        DB::table('agribusiness_signs')->insert([
            'id' => (string) Str::uuid(),
            'matricule' => 'CI-5678',
            'name' => 'DEJA DEMANDEE',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get('/inscription_?matricule=CI-5678')
            ->assertRedirect('/inscription');
    }

    /** La coopérative est déjà enregistrée dans le système. */
    public function test_une_cooperative_deja_enregistree_bloque_l_acces(): void
    {
        $this->drafts->save('CI-9999', $this->draftFor('CI-9999'));

        Agribusiness::factory()->create(['reference' => 'CI-9999']);

        $this->get('/inscription_?matricule=CI-9999')
            ->assertRedirect('/inscription');
    }
}
