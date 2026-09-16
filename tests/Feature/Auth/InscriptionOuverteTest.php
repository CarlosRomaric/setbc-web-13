<?php

namespace Tests\Feature\Auth;

use App\Services\Signup\SignupDraftRepository;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\ArraySignupDraftRepository;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE FORMULAIRE D'INSCRIPTION EST OUVERT
 * ============================================================================
 *
 * Ce fichier remplace InscriptionFermeeTest, qui figeait la décision INVERSE :
 * à l'époque, les nouvelles coopératives étaient intégrées au SNT depuis le
 * SIDORE et les quatre points d'entrée du formulaire renvoyaient vers une page
 * d'indisponibilité.
 *
 * Cette décision a été reprise — le formulaire a été rouvert (voir les
 * commentaires de routes/web.php) — mais les tests, eux, sont restés. Ils
 * échouaient donc depuis, en annonçant une fermeture qui n'existait plus. Un
 * test rouge en permanence ne protège rien : il apprend seulement à l'équipe à
 * ignorer la couleur rouge.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI CONSERVER UN TEST, PLUTÔT QUE DE SUPPRIMER LE FICHIER
 * ----------------------------------------------------------------------------
 *
 * Parce que l'ouverture est, elle aussi, une décision. Le formulaire crée des
 * comptes sans aucune authentification préalable : savoir s'il est ouvert ou
 * fermé n'est pas un détail, et cela a déjà changé deux fois. Ces tests disent
 * dans quel état il se trouve aujourd'hui, et deviendront rouges le jour où
 * quelqu'un le referme — volontairement ou non.
 *
 * Le jour où il sera refermé pour de bon, c'est ce fichier qu'il faudra
 * remplacer par son miroir, et non le laisser échouer.
 */
class InscriptionOuverteTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * La page d'indisponibilité reste servie.
     *
     * Sa route n'a jamais été retirée, et elle reste le message à afficher si
     * l'on referme le formulaire. Elle mérite donc de continuer à être vérifiée.
     *
     * ⚠️ Les textes attendus ici sont ceux de la page AUJOURD'HUI. L'ancien test
     * cherchait « Inscription indisponible » et « SIDORE », deux formulations
     * disparues quand la page a été réécrite (commit 3a6b0783) sans que le test
     * suive. Une assertion sur du texte se périme vite : on s'en tient à ce qui
     * porte le sens, pas à la tournure exacte.
     */
    public function test_la_page_d_indisponibilite_s_affiche(): void
    {
        $this->get('/inscription-indisponible')
            ->assertOk()
            ->assertViewIs('backend.auth.signup-unavailable')
            ->assertSee('Système National de Traçabilité', false)
            ->assertSee('Conseil du Café-Cacao', false);
    }

    /** L'étape 1 sert bien le formulaire, et ne redirige plus. */
    public function test_l_etape_1_affiche_le_formulaire(): void
    {
        $this->get('/inscription')
            ->assertOk()
            ->assertViewIs('backend.auth.signup-step-1');
    }

    /**
     * L'étape 2 n'est atteignable qu'avec une étape 1 derrière soi.
     *
     * Ce n'est pas une fermeture : c'est le garde anti-doublon du contrôleur.
     * Sans brouillon, on repart au début du formulaire — et non vers la page
     * d'indisponibilité, comme c'était le cas quand tout était fermé.
     */
    public function test_l_etape_2_sans_brouillon_repart_a_l_etape_1(): void
    {
        $this->app->instance(SignupDraftRepository::class, new ArraySignupDraftRepository());

        $this->get('/inscription_?matricule=CI-1234')
            ->assertRedirect('/inscription');
    }

    /**
     * Les soumissions sont acceptées et VALIDÉES, au lieu d'être refusées.
     *
     * Le 422 est la réponse d'une validation qui échoue : la route existe, elle
     * a été atteinte, et c'est le contenu envoyé qui est jugé incomplet. C'est
     * exactement ce qu'on veut lire ici — un 403 signalerait que le formulaire
     * a été refermé, et un 404 que la route a disparu.
     */
    public function test_la_soumission_de_l_etape_1_est_validee_et_non_refusee(): void
    {
        $this->postJson('/signup-step-1', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['matricule']);
    }

    /** Même chose pour l'étape 2. */
    public function test_la_soumission_de_l_etape_2_est_validee_et_non_refusee(): void
    {
        $this->postJson('/signup-step-2', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name_pca']);
    }
}
