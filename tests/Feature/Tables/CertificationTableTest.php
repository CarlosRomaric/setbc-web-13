<?php

namespace Tests\Feature\Tables;

use App\Http\Livewire\Certification\CertificationTable;
use App\Models\Certification;
use App\Models\Speculation;
use App\Models\User;
use App\Tables\Column;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  POC TABLE MAISON — la liste des certifications sans rappasoft
 * ============================================================================
 *
 * Chaque test joue le rôle d'un navigateur malveillant : il écrit directement
 * dans les propriétés publiques du composant (ce que Livewire permet à
 * n'importe qui), sans passer par les boutons de l'écran.
 *
 * Les lignes créées portent un préfixe unique ($this->jeton) et chaque test
 * filtre sur ce jeton : la base setbc_testing est partagée et contient déjà
 * d'autres certifications.
 */
class CertificationTableTest extends TestCase
{
    use DatabaseTransactions;

    private string $jeton;
    private Speculation $speculation;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->jeton = 'POC'.Str::random(8);
        $this->speculation = Speculation::factory()->create();
        $this->user = User::factory()->create();
    }

    private function certification(string $suffixe, string $creeLe = '2026-01-15 10:00:00'): Certification
    {
        return Certification::create([
            'id' => (string) Str::uuid(),
            'name' => $this->jeton.'-'.$suffixe,
            'code' => 'C-'.$suffixe,
            'speculation_id' => $this->speculation->id,
            'created_at' => $creeLe,
            'updated_at' => $creeLe,
        ]);
    }

    private function table()
    {
        return Livewire::actingAs($this->user)->test(CertificationTable::class);
    }

    private function noms($composant): array
    {
        return collect($composant->viewData('rows')->items())->pluck('name')->all();
    }

    /** @test */
    public function le_rendu_reprend_le_gabarit_tailwind_de_rappasoft(): void
    {
        $this->certification('alpha');

        $this->table()
            ->set('search', $this->jeton)
            ->assertSeeHtml('class="min-w-full divide-y divide-gray-200 dark:divide-none"')
            // Même libellé que la table rappasoft actuelle (la traduction de Nova l'emporte).
            ->assertSeeHtml('placeholder="Rechercher"')
            ->assertSeeHtml('px-3 py-2 md:px-6 md:py-4 text-sm leading-5 text-gray-900 dark:text-white whitespace-nowrap')
            ->assertSee($this->jeton.'-alpha')
            ->assertSee('Filtres');
    }

    /** @test */
    public function une_injection_sql_dans_la_recherche_ne_ramene_rien(): void
    {
        $this->certification('alpha');

        foreach (["' OR 1=1 -- ", $this->jeton."' OR '1'='1", '") OR ("1"="1'] as $charge) {
            $composant = $this->table()->set('search', $charge);

            $this->assertSame(0, $composant->viewData('rows')->total(), "Charge : {$charge}");
        }

        $this->assertDatabaseHas('certifications', ['name' => $this->jeton.'-alpha']);
    }

    /** @test */
    public function les_jokers_like_sont_cherches_litteralement(): void
    {
        $this->certification('50%');
        $this->certification('500');
        $this->certification('5_0');
        $this->certification('520');

        $this->assertSame([$this->jeton.'-50%'], $this->noms($this->table()->set('search', $this->jeton.'-50%')));
        $this->assertSame([$this->jeton.'-5_0'], $this->noms($this->table()->set('search', $this->jeton.'-5_0')));
    }

    /** @test */
    public function une_recherche_trop_longue_est_tronquee_sans_erreur(): void
    {
        $this->table()
            ->set('search', str_repeat('a', 10000))
            ->assertOk();
    }

    /** @test */
    public function un_tri_sur_une_cle_inconnue_est_ignore(): void
    {
        $this->certification('a');
        $this->certification('b');

        $composant = $this->table()
            ->set('search', $this->jeton)
            ->call('sortBy', 'name desc, (SELECT SLEEP(5))')
            ->assertSet('sortField', null);

        // Écriture directe de la propriété, sans passer par sortBy().
        $composant->set('sortField', 'id; DROP TABLE certifications')->assertOk();

        // Tri par défaut (nom décroissant) conservé, table intacte.
        $this->assertSame([$this->jeton.'-b', $this->jeton.'-a'], $this->noms($composant));
        $this->assertTrue(Schema::hasTable('certifications'));
    }

    /** @test */
    public function un_sens_de_tri_falsifie_retombe_sur_asc(): void
    {
        $this->certification('a');
        $this->certification('b');

        $composant = $this->table()
            ->set('search', $this->jeton)
            ->set('sortField', 'name')
            ->set('sortDirection', 'desc; DROP TABLE certifications');

        $this->assertSame([$this->jeton.'-a', $this->jeton.'-b'], $this->noms($composant));
    }

    /** @test */
    public function le_tri_de_l_en_tete_fonctionne(): void
    {
        $this->certification('a');
        $this->certification('b');

        $composant = $this->table()->set('search', $this->jeton)->call('sortBy', 'name');
        $this->assertSame([$this->jeton.'-a', $this->jeton.'-b'], $this->noms($composant));

        $composant->call('sortBy', 'name');
        $this->assertSame([$this->jeton.'-b', $this->jeton.'-a'], $this->noms($composant));

        $composant->call('sortBy', 'name')->assertSet('sortField', null);
    }

    /** @test */
    public function une_colonne_ne_peut_pas_declarer_un_identifiant_sql_douteux(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Column::make('Nom', 'name')->sortable('name desc, (SELECT 1)');
    }

    /** @test */
    public function le_nombre_de_lignes_par_page_est_borne(): void
    {
        $this->assertSame(10, $this->table()->set('perPage', 1000000)->viewData('rows')->perPage());
        $this->assertSame(10, $this->table()->set('perPage', '-1')->viewData('rows')->perPage());
        $this->assertSame(25, $this->table()->set('perPage', '25')->viewData('rows')->perPage());
    }

    /** @test */
    public function un_filtre_invalide_ou_inconnu_est_ignore(): void
    {
        $this->certification('janvier', '2026-01-15 10:00:00');
        $this->certification('juin', '2026-06-15 10:00:00');

        $composant = $this->table()
            ->set('search', $this->jeton)
            ->set('filters.start_date', "2026-01-01' OR 1=1 --")
            ->set('filters.inconnu', 'x')
            ->set('filters.end_date', '2026-02-31');

        $this->assertCount(2, $this->noms($composant));

        $composant->set('filters.start_date', '2026-03-01');
        $this->assertSame([$this->jeton.'-juin'], $this->noms($composant));
    }

    /** @test */
    public function la_suppression_groupee_exige_le_droit(): void
    {
        $ligne = $this->certification('a');

        $this->table()
            ->set('selected', [$ligne->id])
            ->call('destroySelected')
            ->assertForbidden();

        $this->assertDatabaseHas('certifications', ['id' => $ligne->id]);
    }

    /** @test */
    public function la_suppression_groupee_ignore_les_identifiants_falsifies(): void
    {
        Gate::define('CERTIFICATION SUPPRESSION', fn () => true);

        $visee = $this->certification('a');
        $autre = $this->certification('b');

        $this->table()
            ->set('selected', [$visee->id."' OR '1'='1", ['tableau'], $visee->id])
            ->call('destroySelected');

        $this->assertDatabaseMissing('certifications', ['id' => $visee->id]);
        $this->assertDatabaseHas('certifications', ['id' => $autre->id]);
    }

    /** @test */
    public function une_propriete_verrouillee_ne_peut_pas_etre_modifiee_par_le_navigateur(): void
    {
        Livewire::actingAs($this->user)
            ->test(LockedTableStub::class, ['speculationId' => (string) $this->speculation->id])
            ->set('speculationId', (string) Str::uuid())
            ->assertForbidden();
    }
}
