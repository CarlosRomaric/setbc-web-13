<?php

namespace Tests\Feature\Chargement;

use App\Services\Chargement\ConstitutionImpossible;
use App\Http\Livewire\Chargement\ConstituerDepuisAchats;
use App\Http\Livewire\Chargement\CreateChargement;
use App\Http\Livewire\Chargement\EditChargement;
use App\Jobs\SendSmsJob;
use App\Models\Chargement;
use App\Services\Chargement\ConstitutionDepuisAchats;
use App\Support\QuantiteACharger;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Recette QA de la quantité à charger en kilos entiers : cas limites et
 * non-régression qui complètent QuantiteAChargerEntiereTest.
 */
class QuantiteAChargerRecetteTest extends TestCase
{
    use DatabaseTransactions, DecorDepuisAchats;

    protected function setUp(): void
    {
        parent::setUp();

        $this->monterLeDecor();
        Bus::fake([SendSmsJob::class]);
    }

    private function enAttente(float $quantite): Chargement
    {
        $chargement = $this->chargementScanne([], 'En attente', $this->gestionnaire);
        $chargement->update(['quantity' => $quantite]);

        return $chargement->fresh();
    }

    private function ecranSansScan()
    {
        return Livewire::actingAs($this->gestionnaire)->test(ConstituerDepuisAchats::class)
            ->set('speculation', (string) $this->cacao->id)
            ->set('certification', (string) $this->bio->id)
            ->set('storage_id', (string) $this->magasin->id);
    }

    // -- Saisies détournées ---------------------------------------------------

    public function saisiesDetournees(): array
    {
        return [
            'notation scientifique' => ['1e3'],
            'hexadécimal' => ['0x10'],
            'virgule décimale' => ['60,5'],
            'entier suivi de .0' => ['60.0'],
            'texte' => ['soixante'],
            'tableau' => [[60]],
        ];
    }

    /** @dataProvider saisiesDetournees */
    public function test_le_sans_scan_refuse_les_saisies_detournees($quantite): void
    {
        $this->acheter($this->delegueA, ['07242500000801' => 60]);
        $avant = Chargement::count();

        try {
            app(ConstitutionDepuisAchats::class)->creer($this->gestionnaire, $this->entete(['quantity' => $quantite]), ['07242500000801']);
            $this->fail('Saisie détournée acceptée : ' . json_encode($quantite));
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('quantity', $e->errors());
        }

        $this->assertSame($avant, Chargement::count());
    }

    public function test_le_sans_scan_accepte_un_entier_en_texte(): void
    {
        $this->acheter($this->delegueA, ['07242500000802' => 60]);

        $chargement = app(ConstitutionDepuisAchats::class)
            ->creer($this->gestionnaire, $this->entete(['quantity' => '60']), ['07242500000802']);

        $this->assertEquals(60, $chargement->fresh()->quantity);
    }

    // -- Chargements d'un seul sac (prod) ------------------------------------

    public function sacsUniques(): array
    {
        return ['10 kg' => [10, 10.3], '90 kg' => [90, 89.6]];
    }

    /** @dataProvider sacsUniques */
    public function test_un_chargement_d_un_seul_sac_reste_possible(int $quantite, float $poids): void
    {
        $code = '0724250000081' . ($quantite === 10 ? '1' : '2');
        $this->acheter($this->delegueA, [$code => $poids]);

        $chargement = app(ConstitutionDepuisAchats::class)
            ->creer($this->gestionnaire, $this->entete(['quantity' => $quantite]), [$code]);

        $this->assertEquals($quantite, $chargement->fresh()->quantity);
        $this->assertEqualsWithDelta($poids, $chargement->fresh()->load_quantity, 0.001);
    }

    public function test_la_creation_accepte_un_sac_unique_de_10_kg(): void
    {
        Livewire::actingAs($this->compteAvecRole('ADG', $this->coop, 'ADG'))
            ->test(CreateChargement::class)
            ->set('speculation', (string) $this->cacao->id)
            ->set('chargement.quantity', '10')
            ->set('certification', (string) $this->bio->id)
            ->set('storage_id', (string) $this->magasin->id)
            ->call('save')
            ->assertHasNoErrors();
    }

    // -- Écran sans scan (Livewire) -------------------------------------------

    public function test_valider_avec_une_decimale_affiche_l_erreur_sans_creer_de_chargement(): void
    {
        $achat = $this->acheter($this->delegueA, ['07242500000821' => 60]);
        $avant = Chargement::count();

        $this->ecranSansScan()
            ->call('ajouterAchat', $achat->id)
            ->set('quantity', '60.5')
            ->call('valider')
            ->assertHasErrors(['quantity' => 'integer'])
            ->assertSee(QuantiteACharger::MESSAGE_ENTIER, false);

        $this->assertSame($avant, Chargement::count());
    }

    public function test_le_champ_sans_scan_n_accepte_que_des_kilos_entiers(): void
    {
        $this->ecranSansScan()
            ->assertSeeHtml('step="1" min="1"')
            ->assertDontSeeHtml('step="0.1"');
    }

    public function test_utiliser_le_poids_arrondit_au_kilo_superieur_a_partir_de_0_5(): void
    {
        $achat = $this->acheter($this->delegueA, ['07242500000831' => 60.25, '07242500000832' => 60.25]);

        $ecran = $this->ecranSansScan()->call('ajouterAchat', $achat->id)->call('utiliserLePoidsSelectionne');

        $this->assertSame(121, $ecran->get('quantity'));
        $ecran->call('valider')->assertHasNoErrors();
    }

    public function test_utiliser_le_poids_d_un_sac_de_10_kg_valide_le_chargement(): void
    {
        $achat = $this->acheter($this->delegueA, ['07242500000833' => 10.4]);

        $ecran = $this->ecranSansScan()->call('ajouterAchat', $achat->id)->call('utiliserLePoidsSelectionne');

        $this->assertSame(10, $ecran->get('quantity'));
        $ecran->call('valider')->assertHasNoErrors();
        $this->assertSame(1, Chargement::where('user_id', $this->gestionnaire->id)->where('status', 'Terminé')->count());
    }

    /**
     * Limite de la règle (pas un défaut de code) : sous 5 kg, l'arrondi au kilo
     * peut sortir de la tolérance de ±10 %, et aucun entier ne convient à 3,4 kg.
     */
    public function test_sous_5_kg_l_arrondi_peut_sortir_de_la_tolerance(): void
    {
        $achat = $this->acheter($this->delegueA, ['07242500000834' => 3.4]);

        $ecran = $this->ecranSansScan()->call('ajouterAchat', $achat->id)->call('utiliserLePoidsSelectionne');

        $this->assertSame(3, $ecran->get('quantity'));

        $this->expectException(ConstitutionImpossible::class);
        app(ConstitutionDepuisAchats::class)
            ->creer($this->gestionnaire, $this->entete(['quantity' => 3]), ['07242500000834']);
    }

    // -- Chargements existants -----------------------------------------------

    public function test_un_chargement_existant_decimal_n_est_pas_modifie_par_la_lecture(): void
    {
        $chargement = $this->enAttente(73.14);

        Livewire::actingAs($this->gestionnaire)->test(EditChargement::class, ['chargement' => $chargement]);

        $this->assertEquals(73.14, $chargement->fresh()->quantity);
    }

    public function test_un_chargement_existant_decimal_doit_etre_corrige_pour_etre_modifie(): void
    {
        $chargement = $this->enAttente(73.14);

        Livewire::actingAs($this->gestionnaire)->test(EditChargement::class, ['chargement' => $chargement])
            ->call('update')
            ->assertHasErrors(['chargement.quantity' => 'integer']);

        $this->assertEquals(73.14, $chargement->fresh()->quantity);
    }

    public function test_un_chargement_existant_decimal_peut_encore_etre_complete_sans_scan(): void
    {
        $this->acheter($this->delegueA, ['07242500000841' => 70]);
        $chargement = $this->enAttente(73.14);

        $complete = app(ConstitutionDepuisAchats::class)
            ->completer($this->gestionnaire, $chargement, ['07242500000841']);

        $this->assertEquals(73.14, $complete->fresh()->quantity);
        $this->assertEqualsWithDelta(70, $complete->fresh()->load_quantity, 0.001);
    }

    public function test_la_modification_refuse_zero(): void
    {
        $chargement = $this->enAttente(5000);

        Livewire::actingAs($this->gestionnaire)->test(EditChargement::class, ['chargement' => $chargement])
            ->set('chargement.quantity', 0)
            ->call('update')
            ->assertHasErrors(['chargement.quantity' => 'min']);

        $this->assertEquals(5000, $chargement->fresh()->quantity);
    }
}
