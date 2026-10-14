<?php

namespace Tests\Feature\Auth;

use Tests\TestCase;

/**
 * Fermeture du formulaire d'inscription des coopératives.
 *
 * Les nouvelles coopératives passent par leur demande d'agrément auprès du
 * Conseil du Café-Cacao : le formulaire public n'a plus lieu d'être, et aucune
 * demande ne doit pouvoir être créée par ce chemin.
 *
 * Le formulaire a QUATRE points d'entrée, et non deux : les deux pages (GET) et
 * les deux soumissions AJAX (POST). Fermer les pages sans fermer les POST
 * laisserait la création de coopératives accessible à qui reproduit la requête.
 * Ces tests vérifient donc les quatre.
 *
 * La fermeture est posée sur les ROUTES et non dans le contrôleur : les deux
 * POST passent par un FormRequest, dont la validation s'exécute AVANT le corps
 * de la méthode. Une garde interne aurait donc laissé passer les soumissions mal
 * formées vers la redirection de validation, sans jamais s'exécuter.
 */
class InscriptionFermeeTest extends TestCase
{
    public function test_la_page_d_indisponibilite_s_affiche(): void
    {
        // Le libellé suit celui de la page, reformulée depuis (3a6b0783) : elle ne
        // parle plus du SIDORE mais renvoie à la demande d'agrément. Ce qui est
        // vérifié ici n'est pas la formulation exacte, mais qu'on lise bien que
        // le formulaire est indisponible et vers qui se tourner.
        $this->get('/inscription-indisponible')
            ->assertOk()
            ->assertViewIs('backend.auth.signup-unavailable')
            ->assertSee('Inscription au Système National de Traçabilité')
            ->assertSee('est indisponible')
            ->assertSee('Conseil du Café-Cacao', false);
    }

    public function test_l_etape_1_redirige_vers_la_page_d_indisponibilite(): void
    {
        $this->get('/inscription')
            ->assertRedirect('/inscription-indisponible');
    }

    public function test_l_etape_2_redirige_vers_la_page_d_indisponibilite(): void
    {
        // Avec un matricule en paramètre : c'est ainsi que l'étape 1 y menait.
        $this->get('/inscription_?matricule=CI-1234')
            ->assertRedirect('/inscription-indisponible');
    }

    public function test_la_soumission_de_l_etape_1_est_refusee(): void
    {
        $this->postJson('/signup-step-1', ['matricule' => 'CI-1234'])
            ->assertStatus(403)
            ->assertJson(['status' => 'unavailable']);
    }

    public function test_la_soumission_de_l_etape_2_est_refusee(): void
    {
        $this->postJson('/signup-step-2', ['matricule' => 'CI-1234'])
            ->assertStatus(403)
            ->assertJson(['status' => 'unavailable']);
    }

    /**
     * Une soumission vide doit être refusée elle aussi.
     *
     * C'est le cas qui distingue une fermeture posée sur la route d'une garde
     * placée dans le contrôleur : sans champs, le FormRequest aurait repris la
     * main en premier et renvoyé l'utilisateur vers le formulaire.
     */
    public function test_une_soumission_vide_est_refusee_et_non_renvoyee_au_formulaire(): void
    {
        $this->postJson('/signup-step-1', [])
            ->assertStatus(403)
            ->assertJson(['status' => 'unavailable']);
    }
}
