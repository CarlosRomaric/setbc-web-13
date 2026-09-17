<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Réouverture du formulaire d'inscription des coopératives.
 *
 * Le formulaire avait été fermé le 31/08/2026, les nouvelles coopératives devant
 * passer par le SIDORE ; il est de nouveau ouvert. Ces tests remplacent
 * InscriptionFermeeTest et vérifient la propriété inverse, sur les MÊMES quatre
 * points d'entrée : les deux pages (GET) et les deux soumissions AJAX (POST).
 * Vérifier les pages sans les POST laisserait la moitié du formulaire fermée,
 * la saisie s'arrêtant alors au moment de l'envoi.
 *
 * Les POST ne sont pas testés sur un enregistrement complet — c'est le rôle de
 * SignupStepTwoAccessTest et de CooperativeSignupServiceTest. Ce qu'on vérifie
 * ici est plus étroit : qu'ils ne répondent plus le refus « unavailable », donc
 * que la route atteint bien le contrôleur d'origine et son FormRequest.
 */
class InscriptionOuverteTest extends TestCase
{
    use DatabaseTransactions;

    public function test_l_etape_1_affiche_le_formulaire(): void
    {
        $this->get('/inscription')
            ->assertOk()
            ->assertViewIs('backend.auth.signup-step-1');
    }

    /**
     * Sans brouillon, l'étape 2 renvoie au début du formulaire.
     *
     * C'est le comportement d'origine du contrôleur, et non une fermeture : ce
     * qui compte ici est que la destination soit /inscription et non la page
     * d'indisponibilité.
     */
    public function test_l_etape_2_sans_brouillon_renvoie_a_l_etape_1(): void
    {
        $this->get('/inscription_?matricule=CI-1234')
            ->assertRedirect('/inscription');
    }

    public function test_la_soumission_de_l_etape_1_atteint_la_validation(): void
    {
        $response = $this->postJson('/signup-step-1', []);

        $this->assertNotEquals(403, $response->getStatusCode());
        $response->assertJsonMissing(['status' => 'unavailable']);
    }

    public function test_la_soumission_de_l_etape_2_atteint_le_controleur(): void
    {
        $response = $this->postJson('/signup-step-2', []);

        $this->assertNotEquals(403, $response->getStatusCode());
        $response->assertJsonMissing(['status' => 'unavailable']);
    }

    /**
     * La page d'indisponibilité reste servie, mais plus aucune route du
     * formulaire n'y mène : elle est prête pour une éventuelle refermeture.
     */
    public function test_la_page_d_indisponibilite_reste_disponible_mais_isolee(): void
    {
        $this->get('/inscription-indisponible')
            ->assertOk()
            ->assertViewIs('backend.auth.signup-unavailable');
    }
}
