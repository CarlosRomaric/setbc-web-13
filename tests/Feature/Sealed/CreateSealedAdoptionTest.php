<?php

namespace Tests\Feature\Sealed;

use App\Models\Delegation;
use App\Models\Sealed;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * « sealed:create » face aux scellés déjà créés à l'usage : il les rattache au
 * nouveau lot au lieu de refuser la plage. Un scellé appartenant déjà à un lot
 * continue de bloquer.
 */
class CreateSealedAdoptionTest extends TestCase
{
    use DatabaseTransactions;

    private function creerLot(int $debut, int $fin)
    {
        return $this->artisan('sealed:create', [
            '--delegation' => '13',
            '--year' => '2728',
            '--start' => $debut,
            '--end' => $fin,
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Delegation::factory()->create(['identifier' => '13']);
    }

    public function test_les_scelles_crees_a_l_usage_sont_rattaches_au_lot(): void
    {
        $auto = Sealed::factory()->used()->create([
            'code' => '13272899990150',
            'auto_created_at' => now(),
            'lot_id' => null,
        ]);

        $this->creerLot(99990101, 99990300)->assertExitCode(0);

        $auto = $auto->fresh();
        $this->assertNotNull($auto->lot_id);
        $this->assertNotNull($auto->sealed_badge_id);
        $this->assertSame('USED', $auto->statut);

        // Pas de seconde ligne pour le code rattaché, et la plage est complète.
        $this->assertSame(1, Sealed::where('code', '13272899990150')->count());
        $this->assertSame(200, Sealed::where('code', '>=', '13272899990101')
            ->where('code', '<=', '13272899990300')->count());

        // Le scellé rattaché partage le carnet de ses voisins (101–200).
        $voisin = Sealed::where('code', '13272899990149')->first();
        $this->assertSame($voisin->sealed_badge_id, $auto->sealed_badge_id);
        $this->assertSame($voisin->lot_id, $auto->lot_id);
        $this->assertSame('NO USED', $voisin->statut);
    }

    public function test_un_scelle_d_un_lot_existant_bloque_toujours_la_plage(): void
    {
        $this->creerLot(99990401, 99990500)->assertExitCode(0);

        $this->creerLot(99990450, 99990600)->assertExitCode(1);

        $this->assertSame(0, Sealed::where('code', '>', '13272899990500')
            ->where('code', '<=', '13272899990600')->count());
    }
}
