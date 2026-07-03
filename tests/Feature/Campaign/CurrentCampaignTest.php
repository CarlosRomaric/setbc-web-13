<?php

namespace Tests\Feature\Campaign;

use App\Models\Speculation;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Test de caractérisation de la notion de « campagne en cours ».
 *
 * Règle métier figée ici : une campagne (Year) est « en cours » quand state = 1.
 * Le filtrage par spéculation (Cacao / Café) sélectionne uniquement les
 * campagnes de la spéculation concernée. C'est la brique de base réutilisée par
 * countImpactedFarmers, countCooperatives, activeInCurrentCampaignsQuery, etc.
 *
 * Base de test : setbc_testing (pré-migrée), isolation par transaction.
 */
class CurrentCampaignTest extends TestCase
{
    use DatabaseTransactions;

    public function test_les_factories_persistent_sur_setbc_testing(): void
    {
        // La connexion se nomme « mysql » mais vise le schéma isolé setbc_testing.
        $this->assertSame('mysql', config('database.default'));
        $this->assertSame('setbc_testing', config('database.connections.mysql.database'));

        $speculation = Speculation::factory()->cacao()->create();

        $this->assertDatabaseHas('speculations', [
            'id' => $speculation->id,
            'speculation_name' => 'Cacao',
        ]);
        // La clé primaire est un UUID (char(36)) auto-généré par App\Models\Model.
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $speculation->id);
    }

    public function test_seules_les_campagnes_state_1_sont_en_cours_par_speculation(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $cafe = Speculation::factory()->cafe()->create();

        $cacaoEnCours = Year::factory()->current()->forSpeculation($cacao)->create();
        Year::factory()->past()->forSpeculation($cacao)->create();       // passée
        Year::factory()->current()->forSpeculation($cafe)->create();     // autre spéculation

        $enCoursCacao = Year::query()
            ->where('state', 1)
            ->where('speculation_id', $cacao->id)
            ->get();

        $this->assertCount(1, $enCoursCacao);
        $this->assertTrue($enCoursCacao->contains('id', $cacaoEnCours->id));
    }
}
