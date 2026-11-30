<?php

namespace Tests\Feature\Support;

use App\Models\Agribusiness;
use App\Models\User;
use App\Support\InteroperabiliteAccess;
use Tests\TestCase;

/**
 * ============================================================================
 *  LA RÈGLE : config/interoperabilite.php, clé cooperatives_ouvertes
 * ============================================================================
 *
 *   références  -> seulement celles-là, sans tenir compte des majuscules
 *   liste vide  -> aucune (la valeur livrée)
 *
 * Rien n'est écrit en base : les modèles sont construits avec make().
 */
class InteroperabiliteAccessTest extends TestCase
{
    private function delegueDe(?string $reference): User
    {
        $coop = Agribusiness::factory()->make(['reference' => $reference]);
        $user = User::factory()->make(['agribusiness_id' => 42]);
        $user->setRelation('agribusiness', $coop);

        return $user;
    }

    private function liste(array $references): void
    {
        config(['interoperabilite.cooperatives_ouvertes' => $references]);
    }

    /**
     * ⚠️ DÉCISION DU TECH LEAD : au déploiement, seules les coopératives
     * inscrites ont le Mobile Money. La config livrée reprend le pilote du
     * chargement sans scan : une coopérative du pilote passe, les autres non.
     */
    public function test_la_config_livree_n_ouvre_que_les_cooperatives_inscrites(): void
    {
        $livree = require base_path('config/interoperabilite.php');
        $this->liste($livree['cooperatives_ouvertes']);

        $this->assertNotContains('*', $livree['cooperatives_ouvertes']);
        $this->assertTrue(InteroperabiliteAccess::autorise($this->delegueDe('SC010005')));       // COOP CA YAWOUBE, pilote
        $this->assertTrue(InteroperabiliteAccess::autorise($this->delegueDe('Exercitation invento'))); // coopérative de test
        $this->assertFalse(InteroperabiliteAccess::autorise($this->delegueDe('SC080778')));      // hors pilote
    }

    /** « * » n'a aucun sens particulier : comme pour le chargement sans scan. */
    public function test_l_etoile_n_ouvre_pas_toutes_les_cooperatives(): void
    {
        $this->liste(['*']);

        $this->assertFalse(InteroperabiliteAccess::autorise($this->delegueDe('SC010005')));
    }

    public function test_seules_les_references_listees_sont_ouvertes(): void
    {
        $this->liste(['SC010005', 'SC020049']);

        $this->assertTrue(InteroperabiliteAccess::autorise($this->delegueDe('SC020049')));
        $this->assertFalse(InteroperabiliteAccess::autorise($this->delegueDe('SC030039')));
    }

    /**
     * ⚠️ Le piège du chargement sans scan : une référence écrite en minuscules
     * dans la config n'y est jamais reconnue. Ici, les deux côtés sont normalisés.
     */
    public function test_majuscules_et_espaces_sont_ignores_des_deux_cotes(): void
    {
        $this->liste([' exercitation invento ', 'sc010005']);

        $this->assertTrue(InteroperabiliteAccess::autorise($this->delegueDe('Exercitation Invento')));
        $this->assertTrue(InteroperabiliteAccess::autorise($this->delegueDe(' SC010005')));
    }

    public function test_une_liste_vide_ferme_toutes_les_cooperatives(): void
    {
        $this->liste([]);

        $this->assertFalse(InteroperabiliteAccess::autorise($this->delegueDe('SC010005')));
        $this->assertSame(InteroperabiliteAccess::PARCOURS_DIRECT, InteroperabiliteAccess::parcours($this->delegueDe('SC010005')));
    }

    public function test_une_cooperative_sans_reference_est_fermee(): void
    {
        $this->liste(['SC010005']);

        $this->assertFalse(InteroperabiliteAccess::autorise($this->delegueDe(null)));
        $this->assertFalse(InteroperabiliteAccess::autorise($this->delegueDe('')));
    }

    /** PARTNER, PANELYS : pas de coopérative, pas concernés, même avec une liste vide. */
    public function test_un_compte_sans_cooperative_reste_ouvert(): void
    {
        $this->liste([]);

        $this->assertTrue(InteroperabiliteAccess::autorise(User::factory()->make(['agribusiness_id' => null])));
    }

    public function test_sans_utilisateur_l_acces_est_refuse(): void
    {
        $this->liste(['SC010005']);

        $this->assertFalse(InteroperabiliteAccess::autorise(null));
    }
}
