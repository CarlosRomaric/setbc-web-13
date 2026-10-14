<?php

namespace Tests\Feature\Auth;

use App\Models\Delegation;
use App\Services\Signup\SignupDraftRepository;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Tests\Support\ArraySignupDraftRepository;
use Tests\TestCase;

/**
 * ============================================================================
 *  ÉTAPE 1 DE L'INSCRIPTION : LES CHAMPS OBLIGATOIRES SONT-ILS VRAIMENT EXIGÉS ?
 * ============================================================================
 *
 * Le libellé « Sous-préfecture du siège » porte un astérisque rouge dans la vue
 * depuis toujours. Mais SignupStepOneRequest ne contenait AUCUNE règle pour ce
 * champ : on pouvait passer à l'étape 2 en le laissant vide.
 *
 * C'est le genre de bug qu'un test manuel rate facilement : à l'écran, tout dit
 * que le champ est obligatoire. Seul le serveur savait que non.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI PASSER PAR HTTP PLUTÔT QUE D'APPELER rules() DIRECTEMENT
 * ----------------------------------------------------------------------------
 *
 * Appeler rules() et comparer le tableau obtenu ne prouverait qu'une chose : que
 * la règle est ÉCRITE. Ici on veut prouver qu'elle est APPLIQUÉE — c'est-à-dire
 * qu'une requête forgée à la main, sans passer par le formulaire, se fait bien
 * refuser. C'est exactement ce que ferait quelqu'un qui contourne le front.
 *
 * ⚠️ Le brouillon est injecté en mémoire (ArraySignupDraftRepository) : ces
 * tests tournent sans serveur Redis.
 */
class SignupStepOneValidationTest extends TestCase
{
    use DatabaseTransactions;

    /** @var ArraySignupDraftRepository */
    private $drafts;

    /** @var Delegation */
    private $delegation;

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

        $this->drafts = new ArraySignupDraftRepository();
        $this->app->instance(SignupDraftRepository::class, $this->drafts);

        // delegation_id est validé par « exists:delegations,identifier » : il faut
        // donc une vraie ligne en base, et c'est son IDENTIFIANT (pas son id) que
        // le formulaire envoie.
        $this->delegation = Delegation::factory()->create();
    }

    /**
     * Une saisie complète et valide de l'étape 1.
     *
     * Chaque test part de ce jeu de données et n'en change qu'UNE chose. C'est ce
     * qui rend un échec lisible : si le test « sans sous-préfecture » est le seul
     * à être rouge, c'est bien la sous-préfecture qui est en cause, et rien d'autre.
     *
     * @param array<string, mixed> $surcharges
     * @return array<string, mixed>
     */
    private function saisieValide(array $surcharges = []): array
    {
        return $surcharges + [
            'matricule' => 'SC' . mt_rand(100000, 999999),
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

    /** Le cas nominal : tout est rempli, l'étape 1 est acceptée. */
    public function test_une_saisie_complete_est_acceptee(): void
    {
        $this->post('/signup-step-1', $this->saisieValide())
            ->assertOk()
            ->assertJsonMissingValidationErrors(['sous_prefecture']);
    }

    /**
     * Le cœur de l'US-01 : sans sous-préfecture, on ne passe pas.
     *
     * Le statut 422 est celui que Laravel renvoie à une requête AJAX dont la
     * validation échoue. C'est lui qui fait rester l'utilisateur sur la partie 1,
     * et c'est le corps de la réponse qui alimente le message sous le champ.
     */
    public function test_sans_sous_prefecture_l_etape_1_est_refusee(): void
    {
        $saisie = $this->saisieValide();
        unset($saisie['sous_prefecture']);

        $this->postJson('/signup-step-1', $saisie)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['sous_prefecture']);
    }

    /** Une chaîne vide n'est pas une sous-préfecture renseignée. */
    public function test_une_sous_prefecture_vide_est_refusee(): void
    {
        $this->postJson('/signup-step-1', $this->saisieValide(['sous_prefecture' => '']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['sous_prefecture']);
    }

    /** La borne haute : 100 caractères, comme l'adresse postale voisine. */
    public function test_une_sous_prefecture_trop_longue_est_refusee(): void
    {
        $this->postJson('/signup-step-1', $this->saisieValide([
            'sous_prefecture' => str_repeat('A', 101),
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['sous_prefecture']);
    }

    /**
     * Rien n'est mis de côté quand la validation échoue.
     *
     * Une demande incomplète ne doit pas laisser de brouillon derrière elle :
     * sinon l'utilisateur serait considéré comme ayant fait l'étape 1 et
     * accéderait à l'étape 2 avec un dossier troué.
     */
    public function test_une_saisie_refusee_ne_cree_aucun_brouillon(): void
    {
        $saisie = $this->saisieValide();
        unset($saisie['sous_prefecture']);

        $this->postJson('/signup-step-1', $saisie)->assertStatus(422);

        $this->assertFalse($this->drafts->exists($saisie['matricule']));
    }
}
