<?php

namespace Tests\Feature\Chargement;

use App\Http\Controllers\API\PurchaseController;
use App\Http\Livewire\Chargement\CreateChargement;
use App\Jobs\SendSmsJob;
use App\Models\Chargement;
use App\Models\ChargementItem;
use App\Services\Chargement\ConstitutionDepuisAchats;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Redis;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE CHARGEMENT PAR SCAN RESTE INTACT
 * ============================================================================
 *
 * La constitution depuis les achats est un SECOND mode. Le premier — la fenêtre
 * « Nouveau chargement », puis le scan des sacs par le magasinier — doit
 * fonctionner exactement comme avant :
 *
 *   - la fenêtre crée toujours un chargement « En attente », référencé comme
 *     avant (le calcul a été déplacé dans NouveauChargement, pas modifié) ;
 *   - le scan ajoute toujours un sac libre au chargement ;
 *   - le scan refuse un sac déjà chargé depuis les achats — et inversement.
 *
 * ⚠️ findByCode lit la référence du chargement via le helper global request(),
 * pas via son argument : la requête est donc aussi posée dans le conteneur.
 * Il écrit dans Redis (clés chrg:<référence> et mag:<utilisateur>), nettoyées
 * en fin de test.
 */
class ChargementParScanNonRegressionTest extends TestCase
{
    use DatabaseTransactions, DecorDepuisAchats;

    private array $clesRedis = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->monterLeDecor();
    }

    protected function tearDown(): void
    {
        foreach ($this->clesRedis as $cle) {
            Redis::del($cle);
        }

        parent::tearDown();
    }

    public function test_la_fenetre_nouveau_chargement_cree_toujours_un_chargement_en_attente(): void
    {
        Bus::fake([SendSmsJob::class]);

        $adg = $this->compteAvecRole('ADG', $this->coop, 'ADG');

        Livewire::actingAs($adg)
            ->test(CreateChargement::class)
            ->set('speculation', (string) $this->cacao->id)
            ->set('chargement.quantity', 30000)
            ->set('certification', (string) $this->bio->id)
            ->set('storage_id', (string) $this->magasin->id)
            ->call('save')
            ->assertHasNoErrors();

        $chargement = Chargement::where('user_id', $adg->id)->firstOrFail();

        $this->assertSame('En attente', $chargement->status);
        $this->assertSame((string) $this->campagne->id, (string) $chargement->year_id);
        $this->assertMatchesRegularExpression('/^CHRG-07-\d{8}-\d{2}-\d{2}$/', $chargement->reference);
        $this->assertSame((string) $this->magasin->id, (string) $chargement->storages()->value('storages.id'));
        $this->assertSame(0, $chargement->chargementItems()->count());
        Bus::assertDispatched(SendSmsJob::class);
    }

    public function test_le_scan_charge_un_sac_libre_et_refuse_un_sac_charge_depuis_les_achats(): void
    {
        $this->acheter($this->delegueA, ['07242500000401' => 60, '07242500000402' => 62]);

        // Un sac part par la constitution depuis les achats...
        app(ConstitutionDepuisAchats::class)->creer($this->gestionnaire, $this->entete(['quantity' => 60]), ['07242500000401']);

        // ...pendant qu'un chargement classique attend le scan du magasinier.
        $aScanner = $this->chargementScanne([], 'En attente');
        $magasinier = $this->compte('MAGASINIER', $this->coop);

        $refus = $this->scanner($magasinier, $aScanner, '07242500000401');
        $this->assertSame(400, $refus->getStatusCode());
        $this->assertSame('Scellé déjà utilisé.', $refus->getData(true)['message']);

        $accepte = $this->scanner($magasinier, $aScanner, '07242500000402');
        $this->assertSame(200, $accepte->getStatusCode());
        $this->assertSame('Démarré', $aScanner->fresh()->status);
        $this->assertSame(['07242500000402'], $this->codesDuChargement($aScanner));
        $this->assertSame((string) $magasinier->id, (string) ChargementItem::where('chargement_id', $aScanner->id)->value('user_id'));
    }

    public function test_un_sac_scanne_n_est_plus_propose_a_la_constitution_depuis_les_achats(): void
    {
        $achat = $this->acheter($this->delegueA, ['07242500000411' => 60, '07242500000412' => 60]);
        $aScanner = $this->chargementScanne([], 'En attente');

        $this->scanner($this->compte('MAGASINIER', $this->coop), $aScanner, '07242500000411');

        $proposes = (new \App\Services\Chargement\SacsChargeables((string) $this->coop->id, (string) $this->cacao->id, (string) $this->campagne->id))
            ->sacsDisponiblesDeLAchat((string) $achat->id);

        $this->assertSame(['07242500000412'], array_map('strval', array_keys($proposes)));
    }

    public function test_un_demi_sac_sur_deux_achats_sous_91_kg_est_accepte(): void
    {
        $this->acheter($this->delegueA, ['07242500000421' => 40]);
        $this->acheter($this->delegueA, ['07242500000421' => 45]);
        $aScanner = $this->chargementScanne([], 'En attente');

        $reponse = $this->scanner($this->compte('MAGASINIER', $this->coop), $aScanner, '07242500000421');

        $this->assertSame(200, $reponse->getStatusCode());
        $this->assertSame(['07242500000421'], $this->codesDuChargement($aScanner));
    }

    /**
     * CHRG-79-00017387-23-25 (SC040018, 23/11/2026) : un demi-sac de 3 achats
     * (33 + 19 + 23 kg) était enregistré à 19 kg — le premier achat trouvé.
     */
    public function test_un_demi_sac_est_enregistre_au_poids_cumule_de_ses_achats(): void
    {
        $this->acheter($this->delegueA, ['07242500000451' => 33]);
        $this->acheter($this->delegueA, ['07242500000451' => 19]);
        $this->acheter($this->delegueA, ['07242500000451' => 23.5]);
        $aScanner = $this->chargementScanne([], 'En attente');

        $reponse = $this->scanner($this->compte('MAGASINIER', $this->coop), $aScanner, '07242500000451');

        $this->assertSame(200, $reponse->getStatusCode());
        $this->assertEqualsWithDelta(75.5, (float) ChargementItem::where('chargement_id', $aScanner->id)->sum('weight'), 0.001);
        $this->assertSame(1, ChargementItem::where('chargement_id', $aScanner->id)->count());
    }

    public function test_un_scelle_sur_plusieurs_achats_au_dela_de_91_kg_est_rejete(): void
    {
        $this->acheter($this->delegueA, ['07242500000431' => 60]);
        $this->acheter($this->delegueA, ['07242500000431' => 62]);
        $aScanner = $this->chargementScanne([], 'En attente');

        $reponse = $this->scanner($this->compte('MAGASINIER', $this->coop), $aScanner, '07242500000431');

        $this->assertSame(400, $reponse->getStatusCode());
        $this->assertStringContainsString('plusieurs achats', $reponse->getData(true)['message']);
        $this->assertStringContainsString('support SNT', $reponse->getData(true)['message']);
        $this->assertSame([], $this->codesDuChargement($aScanner));
        $this->assertSame('En attente', $aScanner->fresh()->status);
    }

    public function test_un_scelle_unique_au_dela_de_91_kg_est_rejete(): void
    {
        $this->acheter($this->delegueA, ['07242500000441' => 91.01]);
        $aScanner = $this->chargementScanne([], 'En attente');

        $reponse = $this->scanner($this->compte('MAGASINIER', $this->coop), $aScanner, '07242500000441');

        $this->assertSame(400, $reponse->getStatusCode());
        $this->assertStringContainsString('dépasse 91 kg', $reponse->getData(true)['message']);
    }

    /** La limite est inclusive : un sac de 91 kg pile passe. */
    public function test_un_scelle_de_91_kg_pile_est_accepte(): void
    {
        $this->acheter($this->delegueA, ['07242500000461' => 91]);
        $aScanner = $this->chargementScanne([], 'En attente');

        $reponse = $this->scanner($this->compte('MAGASINIER', $this->coop), $aScanner, '07242500000461');

        $this->assertSame(200, $reponse->getStatusCode());
        $this->assertSame(['07242500000461'], $this->codesDuChargement($aScanner));
    }

    private function scanner($magasinier, Chargement $chargement, string $code)
    {
        $this->clesRedis[] = 'chrg:' . $chargement->reference;
        $this->clesRedis[] = 'mag:' . $magasinier->id;

        $this->actingAs($magasinier, 'api');
        $requete = Request::create('/api/v1/purchase/' . $code, 'GET', ['reference' => $chargement->reference]);
        $requete->setUserResolver(function () use ($magasinier) {
            return $magasinier;
        });
        $this->app->instance('request', $requete);

        return (new PurchaseController())->findByCode($requete, $code);
    }
}
