<?php

namespace Tests\Feature\Purchase;

use App\Http\Livewire\Purchase\PurchaseExcel;
use App\Http\Livewire\Year\PurchaseExcel as YearPurchaseExcel;
use App\Jobs\PurchaseExportDataJob;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  LA FENÊTRE D'EXTRACTION DES ACHATS PENDANT QU'ON TAPE UNE DATE
 * ============================================================================
 *
 * ----------------------------------------------------------------------------
 *  L'INCIDENT
 * ----------------------------------------------------------------------------
 *
 * Production, du 30/10 au 01/11/2026 : 19 erreurs SQLSTATE[22007], quatre
 * coopératives, dont douze en trois minutes pour une seule. La requête rejetée :
 *
 *     purchases.created_at >= 0002-09-01 00:00:00
 *
 * L'utilisateur tapait « 2025 » au clavier. Pour un champ date, « 0002 » est
 * déjà une année complète : le navigateur envoie la date, la fenêtre compte
 * aussitôt les achats de la période (pour annoncer le volume), et SQL Server
 * refuse toute date antérieure à 1753. Une fenêtre d'erreur à chaque chiffre.
 *
 * Le même piège existe dans l'autre sens : un champ date accepte jusqu'à six
 * chiffres d'année (« 20255 »), au-delà de ce que SQL Server sait stocker.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI ON ÉCOUTE LES REQUÊTES
 * ----------------------------------------------------------------------------
 *
 * MySQL, en local, compare « 0002-09-01 » sans broncher : un test sur l'erreur
 * serait vert avant comme après. On vérifie donc la CAUSE : aucune requête de
 * comptage ne doit partir tant qu'une date n'est pas vraisemblable.
 */
class PurchaseExportSaisieDateTest extends TestCase
{
    use DatabaseTransactions;

    private Speculation $cacao;
    private User $conseil;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cacao = Speculation::factory()->cacao()->create();
        $campagne = Year::factory()->current()->forSpeculation($this->cacao)->create();

        $coop = Agribusiness::factory()->forDelegation(Delegation::factory()->create())->create();
        $delegue = User::factory()->create(['type' => 'DELEGUE', 'agribusiness_id' => $coop->id]);

        // Un achat dans la période valide, pour que le comptage ait un sens.
        Purchase::factory()->byUser($delegue)->forYear($campagne)->create(['created_at' => '2025-09-15 10:00:00']);

        $this->conseil = User::factory()->create(['type' => 'CONSEIL']);

        session(['speculation_id' => $this->cacao->id]);
    }

    /** Les deux fenêtres qui comptent les achats pendant la saisie. */
    public function fenetres(): array
    {
        return [
            'historique des achats' => [PurchaseExcel::class],
            'achats d\'une campagne' => [YearPurchaseExcel::class],
        ];
    }

    /**
     * Les dates par lesquelles passe un utilisateur qui tape « 2025 » au
     * clavier, plus une année à cinq chiffres.
     */
    public function datesEnCoursDeSaisie(): array
    {
        return [
            'année 0002 (premier chiffre)' => ['0002-09-01'],
            'année 0020' => ['0020-09-01'],
            'année 0202' => ['0202-09-01'],
            'année à cinq chiffres' => ['20255-09-01'],
            'texte qui n\'est pas une date' => ['2025-13-45'],
        ];
    }

    public function fenetresEtDates(): array
    {
        $cas = [];

        foreach ($this->fenetres() as $nomFenetre => [$classe]) {
            foreach ($this->datesEnCoursDeSaisie() as $nomDate => [$date]) {
                $cas["{$nomFenetre} — {$nomDate}"] = [$classe, $date];
            }
        }

        return $cas;
    }

    private function fenetre(string $classe)
    {
        return Livewire::actingAs($this->conseil)
            ->test($classe, ['queryPurchase' => [
                'userId' => $this->conseil->id,
                'speculation_id' => $this->cacao->id,
            ]])
            ->set('email', 'destinataire@example.test')
            ->set('endDate', '2025-09-30');
    }

    /** Les requêtes qui comptent les achats, pendant l'appel. */
    private function comptages(callable $appel): array
    {
        $requetes = [];

        DB::listen(function ($requete) use (&$requetes) {
            if (stripos($requete->sql, 'count(') !== false && stripos($requete->sql, 'purchases') !== false) {
                $requetes[] = $requete->bindings;
            }
        });

        $appel();

        return $requetes;
    }

    /**
     * @dataProvider fenetresEtDates
     */
    public function test_une_date_en_cours_de_saisie_ne_lance_aucun_comptage(string $classe, string $date): void
    {
        $fenetre = $this->fenetre($classe);

        $comptages = $this->comptages(fn () => $fenetre->set('startDate', $date));

        $this->assertSame([], $comptages, "La date « {$date} » a lancé un comptage : SQL Server le rejetterait.");
        $fenetre->assertSet('lignesEstimees', null);
        // Pas de message pendant la saisie : l'utilisateur n'a pas fini de taper.
        $fenetre->assertSet('dateError', '');
    }

    /**
     * Le même contrôle au clic sur « Valider » : une date impossible est
     * refusée avec un message, et rien n'est mis en file.
     *
     * @dataProvider fenetresEtDates
     */
    public function test_valider_avec_une_date_impossible_est_refuse(string $classe, string $date): void
    {
        Queue::fake();

        $fenetre = $this->fenetre($classe)->set('startDate', $date);

        $comptages = $this->comptages(fn () => $fenetre->call('exportSelected'));

        $this->assertSame([], $comptages);
        $fenetre->assertSet('dateError', 'Veuillez saisir une date valide (année entre 2000 et 2100)');
        Queue::assertNothingPushed();
    }

    /**
     * Une fois l'année complète, le comptage reprend : le contrôle ne doit pas
     * empêcher l'estimation normale.
     *
     * @dataProvider fenetres
     */
    public function test_une_fois_l_annee_complete_le_comptage_reprend(string $classe): void
    {
        $fenetre = $this->fenetre($classe);

        $comptages = $this->comptages(fn () => $fenetre->set('startDate', '2025-09-01'));

        $this->assertCount(1, $comptages);
        $fenetre->assertSet('lignesEstimees', 1);
    }

    /** Et l'export part normalement avec une période valide. */
    public function test_l_export_part_avec_une_periode_valide(): void
    {
        Queue::fake();

        $this->fenetre(PurchaseExcel::class)
            ->set('startDate', '2025-09-01')
            ->call('exportSelected')
            ->assertSet('dateError', '');

        Queue::assertPushed(PurchaseExportDataJob::class);
    }
}
