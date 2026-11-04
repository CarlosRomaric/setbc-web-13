<?php

namespace Tests\Feature\Exports;

use App\Http\Livewire\Chargement\ChargementTable;
use App\Http\Livewire\Lot\LotTable;
use App\Http\Livewire\PaiementFailed\PaiementFailedTable;
use App\Http\Livewire\Purchase\PurchaseUserTable;
use App\Http\Livewire\Rechargement\RechargementPosTable;
use App\Http\Livewire\Rechargement\RechargementTable;
use App\Http\Livewire\Year\ChargementTable as YearChargementTable;
use App\Http\Livewire\Year\PaiementFailedTable as YearPaiementFailedTable;
use App\Http\Livewire\Year\RechargementPosTable as YearRechargementPosTable;
use App\Http\Livewire\Year\RechargementTable as YearRechargementTable;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * ============================================================================
 *  UN COMPOSANT LIVEWIRE GARDE SON IDENTIFIANT
 * ============================================================================
 *
 * Livewire construit chaque composant avec son identifiant : new Table($id).
 * Dix tableaux redéfinissaient __construct() et appelaient
 * parent::__construct() SANS le transmettre : le parent en tirait un nouveau au
 * hasard, et le composant changeait d'identité à chaque requête.
 *
 * ⚠️ POURQUOI ON CONSTRUIT LE COMPOSANT À LA MAIN
 *
 * C'est exactement ce que fait Livewire à chaque requête (LivewireManager,
 * « new $componentClass($id) »). Monter les tableaux par Livewire::test()
 * demanderait de reconstituer pour chacun session, campagne et profil, sans
 * rien prouver de plus sur ce point précis.
 */
class LivewireIdentifiantTest extends TestCase
{
    use DatabaseTransactions;

    public function tableaux(): array
    {
        return [
            'chargements' => [ChargementTable::class],
            'lots' => [LotTable::class],
            'paiements échoués' => [PaiementFailedTable::class],
            'achats d\'un utilisateur' => [PurchaseUserTable::class],
            'rechargements POS' => [RechargementPosTable::class],
            'rechargements' => [RechargementTable::class],
            'chargements de la campagne' => [YearChargementTable::class],
            'paiements échoués de la campagne' => [YearPaiementFailedTable::class],
            'rechargements POS de la campagne' => [YearRechargementPosTable::class],
            'rechargements de la campagne' => [YearRechargementTable::class],
        ];
    }

    /**
     * @dataProvider tableaux
     */
    public function test_le_tableau_garde_l_identifiant_que_livewire_lui_donne(string $classe): void
    {
        // Certains constructeurs (LotTable) lisent l'utilisateur connecté.
        $this->actingAs(User::factory()->create(['type' => 'CONSEIL']));

        $composant = new $classe('identifiant-attendu');

        $this->assertSame('identifiant-attendu', $composant->id);
    }

    /**
     * GARDE SUR LE CODE : aucun composant Livewire ne doit appeler le
     * constructeur parent sans lui transmettre l'identifiant.
     */
    public function test_aucun_composant_livewire_ne_perd_son_identifiant(): void
    {
        $fautifs = [];

        $fichiers = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Http/Livewire')));

        foreach ($fichiers as $fichier) {
            if ($fichier->getExtension() !== 'php') {
                continue;
            }

            // Les classes d'export Excel (ExportExcel, etc.) ont un constructeur
            // à elles, sans parent Livewire : seul compte l'appel au parent.
            if (preg_match('/parent::__construct\(\s*\)/', file_get_contents($fichier->getPathname()))) {
                $fautifs[] = $fichier->getFilename();
            }
        }

        $this->assertSame([], $fautifs, 'parent::__construct() appelé sans l\'identifiant dans : ' . implode(', ', $fautifs));
    }
}
