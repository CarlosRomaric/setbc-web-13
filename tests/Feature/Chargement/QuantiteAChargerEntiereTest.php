<?php

namespace Tests\Feature\Chargement;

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
 * ============================================================================
 *  LA QUANTITÉ À CHARGER : DES KILOS ENTIERS, 1 KG MINIMUM
 * ============================================================================
 *
 * Cas remonté le 14/12/2026 (SC111101) : la fenêtre « Création de chargement »
 * acceptait 0,8 kg. Les trois écrans qui saisissent la quantité (création,
 * modification, constitution depuis les achats) obéissent à QuantiteACharger.
 */
class QuantiteAChargerEntiereTest extends TestCase
{
    use DatabaseTransactions, DecorDepuisAchats;

    protected function setUp(): void
    {
        parent::setUp();

        $this->monterLeDecor();
        Bus::fake([SendSmsJob::class]);
    }

    private function chargementEnAttente(float $quantite): Chargement
    {
        $chargement = $this->chargementScanne([], 'En attente', $this->gestionnaire);
        $chargement->update(['quantity' => $quantite]);

        return $chargement->fresh();
    }

    private function creation($quantite)
    {
        $adg = $this->compteAvecRole('ADG', $this->coop, 'ADG');

        return Livewire::actingAs($adg)
            ->test(CreateChargement::class)
            ->set('speculation', (string) $this->cacao->id)
            ->set('chargement.quantity', $quantite)
            ->set('certification', (string) $this->bio->id)
            ->set('storage_id', (string) $this->magasin->id)
            ->call('save');
    }

    // ------------------------------------------------------------------------
    // CRÉATION
    // ------------------------------------------------------------------------

    public function quantitesRefusees(): array
    {
        return [
            'décimale de la capture (0,8)' => [0.8, 'integer'],
            'décimale au-dessus de 1 kg' => [73.14, 'integer'],
            'décimale en texte' => ['1500.5', 'integer'],
            'zéro' => [0, 'min'],
            'négatif' => [-5, 'min'],
            // Vide : l'accesseur du modèle le lit 0, d'où « min » plutôt que « required ».
            'vide' => ['', 'min'],
        ];
    }

    /** @dataProvider quantitesRefusees */
    public function test_la_creation_refuse_une_quantite_non_entiere_ou_nulle($quantite, string $regle): void
    {
        $this->creation($quantite)->assertHasErrors(['chargement.quantity' => $regle]);

        $this->assertSame(0, Chargement::where('user_id', '<>', $this->gestionnaire->id)
            ->whereHas('storages', function ($q) {
                $q->where('storages.id', $this->magasin->id);
            })->where('status', 'En attente')->count());
    }

    public function test_la_creation_accepte_un_kilo_et_un_gros_chargement(): void
    {
        $this->creation(1)->assertHasNoErrors();
        $this->creation('12915')->assertHasNoErrors();

        $this->assertEqualsCanonicalizing(
            [1.0, 12915.0],
            Chargement::where('status', 'En attente')->whereIn('quantity', [1, 12915])->pluck('quantity')->all()
        );
    }

    public function test_le_message_d_erreur_dit_pourquoi_la_decimale_est_refusee(): void
    {
        $this->creation(0.8)
            ->assertSee(QuantiteACharger::MESSAGE_ENTIER, false);
    }

    public function test_le_champ_de_saisie_n_accepte_que_des_kilos_entiers(): void
    {
        $adg = $this->compteAvecRole('ADG', $this->coop, 'ADG');

        Livewire::actingAs($adg)
            ->test(CreateChargement::class)
            ->set('speculation', (string) $this->cacao->id)
            ->assertSeeHtml('step="1" min="1"')
            ->assertDontSeeHtml('step="0.1"');
    }

    // ------------------------------------------------------------------------
    // MODIFICATION
    // ------------------------------------------------------------------------

    public function test_la_modification_refuse_une_quantite_decimale_et_accepte_un_entier(): void
    {
        $chargement = $this->chargementEnAttente(5000);

        $ecran = Livewire::actingAs($this->gestionnaire)->test(EditChargement::class, ['chargement' => $chargement]);

        $ecran->set('chargement.quantity', 0.8)
            ->call('update')
            ->assertHasErrors(['chargement.quantity' => 'integer']);
        $this->assertEquals(5000, $chargement->fresh()->quantity);

        Livewire::actingAs($this->gestionnaire)->test(EditChargement::class, ['chargement' => $chargement->fresh()])
            ->set('chargement.quantity', 6000)
            ->call('update')
            ->assertHasNoErrors(['chargement.quantity']);
        $this->assertEquals(6000, $chargement->fresh()->quantity);
    }

    public function test_la_modification_garde_une_quantite_entiere_deja_en_base(): void
    {
        // La base renvoie « 5000.0 » (accesseur en float) : ce n'est pas une décimale.
        $chargement = $this->chargementEnAttente(5000);

        Livewire::actingAs($this->gestionnaire)->test(EditChargement::class, ['chargement' => $chargement])
            ->call('update')
            ->assertHasNoErrors(['chargement.quantity']);
    }

    // ------------------------------------------------------------------------
    // SANS SCAN
    // ------------------------------------------------------------------------

    public function test_le_sans_scan_refuse_une_quantite_decimale(): void
    {
        $this->acheter($this->delegueA, ['07242500000701' => 60]);

        try {
            app(ConstitutionDepuisAchats::class)->creer($this->gestionnaire, $this->entete(['quantity' => 60.5]), ['07242500000701']);
            $this->fail('Une quantité décimale aurait dû être refusée.');
        } catch (ValidationException $e) {
            $this->assertSame([QuantiteACharger::MESSAGE_ENTIER], $e->errors()['quantity']);
        }

        $this->assertSame(0, Chargement::where('user_id', $this->gestionnaire->id)->count());
    }

    public function test_le_sans_scan_refuse_moins_d_un_kilo(): void
    {
        $this->acheter($this->delegueA, ['07242500000702' => 60]);

        $this->expectException(ValidationException::class);

        app(ConstitutionDepuisAchats::class)->creer($this->gestionnaire, $this->entete(['quantity' => 0]), ['07242500000702']);
    }

    public function test_utiliser_le_poids_selectionne_arrondit_au_kilo(): void
    {
        $achat = $this->acheter($this->delegueA, ['07242500000711' => 60.4, '07242500000712' => 60.3]);

        $ecran = Livewire::actingAs($this->gestionnaire)->test(ConstituerDepuisAchats::class)
            ->set('speculation', (string) $this->cacao->id)
            ->set('certification', (string) $this->bio->id)
            ->set('storage_id', (string) $this->magasin->id)
            ->call('ajouterAchat', $achat->id)
            ->call('utiliserLePoidsSelectionne');

        $this->assertSame(121, $ecran->get('quantity'));

        $ecran->call('valider')->assertHasNoErrors();
        $this->assertSame(1, Chargement::where('user_id', $this->gestionnaire->id)->where('status', 'Terminé')->count());
    }
}
