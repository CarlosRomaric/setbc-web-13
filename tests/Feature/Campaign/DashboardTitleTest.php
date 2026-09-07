<?php

namespace Tests\Feature\Campaign;

use App\Http\Controllers\Admin\DashboardController;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Titre affiché à côté de « Tableau de bord » : DashboardController::year_name().
 *
 * Chaque spéculation a SA propre campagne ouverte (state = 1) : il y en a donc
 * plusieurs en même temps. Le titre doit nommer celle du produit sélectionné.
 *
 * Régression corrigée : year_name() renvoyait « Year::where('state', 1)->get()[0] »,
 * la première campagne ouverte rendue par la base, sans regarder la sélection.
 * Un utilisateur passé sur Café lisait le nom de la campagne Cacao. Le test
 * « cafe » ci-dessous est celui qui attrape ce défaut ; les autres verrouillent
 * les cas voisins pour qu'une correction ne les casse pas au passage.
 */
class DashboardTitleTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Deux campagnes ouvertes en même temps, une par spéculation.
     *
     * Le Cacao est créé EN PREMIER à dessein : c'est lui que l'ancienne
     * implémentation renvoyait quoi qu'il arrive, donc un test qui attend le
     * Café échoue tant que la sélection n'est pas prise en compte.
     *
     * @return array{0: Speculation, 1: Year, 2: Speculation, 3: Year}
     */
    private function seedDeuxCampagnes(): array
    {
        $cacao = Speculation::factory()->cacao()->create();
        $anneeCacao = Year::factory()->current()->forSpeculation($cacao)->create(['name' => 'Campagne Cacao 2025 - 2026']);

        $cafe = Speculation::factory()->cafe()->create();
        $anneeCafe = Year::factory()->current()->forSpeculation($cafe)->create(['name' => 'Campagne Café 2023']);

        $this->actingAs(User::factory()->create(['type' => 'ADMIN']));

        return [$cacao, $anneeCacao, $cafe, $anneeCafe];
    }

    /**
     * Pose la sélection en session comme le fait le contrôleur en production.
     *
     * Le cast en chaîne n'est pas cosmétique : GetSelectedYear teste
     * « session('year_id') == 0 », et comparer un objet UUID à un entier lève une
     * erreur. En production la valeur vient d'un modèle relu en base, donc d'une
     * chaîne ; une factory garde un objet Uuid en mémoire. On reproduit la forme
     * réelle plutôt que la forme accidentelle.
     */
    private function selectionner($speculationId, $yearId = null): void
    {
        session([
            'speculation_id' => is_string($speculationId) ? $speculationId : (string) $speculationId,
            'year_id' => (string) $yearId,
        ]);
    }

    private function titre(): string
    {
        return app(DashboardController::class)->year_name();
    }

    public function test_le_titre_nomme_la_campagne_du_cacao_quand_le_cacao_est_choisi(): void
    {
        [$cacao, $anneeCacao] = $this->seedDeuxCampagnes();

        $this->selectionner($cacao->id, $anneeCacao->id);

        $this->assertSame('Campagne Cacao 2025 - 2026', $this->titre());
    }

    public function test_le_titre_nomme_la_campagne_du_cafe_quand_le_cafe_est_choisi(): void
    {
        [, , $cafe, $anneeCafe] = $this->seedDeuxCampagnes();

        $this->selectionner($cafe->id, $anneeCafe->id);

        // C'est ici que l'ancienne version renvoyait « Campagne Cacao 2025 - 2026 ».
        $this->assertSame('Campagne Café 2023', $this->titre());
    }

    public function test_la_selection_tout_ne_nomme_aucune_campagne(): void
    {
        [, $anneeCacao] = $this->seedDeuxCampagnes();

        // « TOUT » agrège les deux campagnes : aucune ne peut être nommée seule.
        // La vue supprime alors le séparateur et n'affiche que « Tableau de bord ».
        $this->selectionner('tout', $anneeCacao->id);

        $this->assertSame('', $this->titre());
    }

    public function test_sans_selection_le_titre_retombe_sur_la_campagne_cacao(): void
    {
        $this->seedDeuxCampagnes();

        // Première visite : le sélecteur pré-coche le Cacao, le titre doit suivre.
        session()->forget(['speculation_id', 'year_id']);

        $this->assertSame('Campagne Cacao 2025 - 2026', $this->titre());
    }
}
