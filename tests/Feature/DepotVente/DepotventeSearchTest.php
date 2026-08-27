<?php

namespace Tests\Feature\DepotVente;

use App\Http\Livewire\DepotVente\DepotventeTable;
use App\Models\Agribusiness;
use App\Models\Depotvente;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  LA RECHERCHE DE L'ÉCRAN « DÉPÔT VENTE »
 * ============================================================================
 *
 * Deux garanties très différentes sont vérifiées ici, et la seconde est la plus
 * importante des deux.
 *
 *  1. CONFORT — un numéro de téléphone tapé avec des espaces trouve quand même
 *     le producteur. L'écran affiche « 05 76 91 99 99 » ; un utilisateur qui
 *     recopie ce qu'il voit ne doit pas se retrouver devant une liste vide.
 *
 *  2. CLOISONNEMENT — une recherche ne doit JAMAIS faire remonter le
 *     dépôt-vente d'une autre coopérative. C'est ce que faisait l'ancien code :
 *     le « orWhereHas » sur la référence d'achat n'était pas groupé, et comme le
 *     ET lie plus fort que le OU en SQL, il se détachait du filtre de
 *     coopérative. Aucune erreur n'apparaissait — juste des lignes qui n'auraient
 *     pas dû être là.
 */
class DepotventeSearchTest extends TestCase
{
    use DatabaseTransactions;

    private Agribusiness $maCooperative;
    private Agribusiness $autreCooperative;
    private Farmer $monProducteur;

    protected function setUp(): void
    {
        parent::setUp();

        $speculation = Speculation::factory()->create(['speculation_name' => 'Cacao']);
        $campagne = Year::factory()->create(['speculation_id' => $speculation->id, 'state' => 1]);

        $this->maCooperative = Agribusiness::factory()->create();
        $this->autreCooperative = Agribusiness::factory()->create();

        // Le numero est stocke SANS separateur, comme en production.
        $this->monProducteur = Farmer::factory()->create([
            'lastname' => 'KOUAME',
            'firstname' => 'Yao',
            'phone' => '0576919999',
            'agribusiness_id' => $this->maCooperative->id,
        ]);

        $this->creerDepotVente($this->maCooperative, $this->monProducteur, $campagne, 'ACH-MOI-001');

        $producteurVoisin = Farmer::factory()->create([
            'agribusiness_id' => $this->autreCooperative->id,
        ]);

        $this->creerDepotVente($this->autreCooperative, $producteurVoisin, $campagne, 'ACH-VOISIN-002');

        // L'ecran lit la cooperative dans la session, comme le fait le controleur.
        $utilisateur = User::factory()->coop($this->maCooperative)->create();
        $this->actingAs($utilisateur);
        session()->put('currentUser', $utilisateur);
        session()->put('speculation_id', $speculation->id);
    }

    private function creerDepotVente(Agribusiness $cooperative, Farmer $producteur, Year $campagne, string $reference): Depotvente
    {
        $achat = Purchase::factory()->create([
            'reference' => $reference,
            'farmer_id' => $producteur->id,
            'year_id' => $campagne->id,
        ]);

        return Depotvente::forceCreate([
            'agribusiness_id' => $cooperative->id,
            'farmer_id' => $producteur->id,
            'purchase_id' => $achat->id,
            'due_date' => now()->addDays(30)->toDateString(),
            'status' => 0,
        ]);
    }

    /** Les references trouvees par l'ecran pour un terme donne. */
    private function chercher(string $terme): array
    {
        return Livewire::test(DepotventeTable::class)
            ->set('filters.search', $terme)
            ->instance()
            ->query()
            ->get()
            ->map(fn ($ligne) => $ligne->purchase->reference)
            ->all();
    }

    /** Le cas de reference : le numero colle, tel qu'il est stocke. */
    public function test_le_numero_sans_espace_trouve_le_producteur(): void
    {
        $this->assertSame(['ACH-MOI-001'], $this->chercher('0576919999'));
    }

    /**
     * ⚠️ LE CAS DEMANDE : le numero tel que l'ECRAN l'affiche.
     *
     * format_phone() presente « 05 76 91 99 99 ». Avant correction, ces espaces
     * partaient tels quels dans le LIKE et la recherche ne rendait rien.
     */
    public function test_le_numero_avec_des_espaces_trouve_le_producteur(): void
    {
        $this->assertSame(['ACH-MOI-001'], $this->chercher('05 76 91 99 99'));
    }

    /** Les autres separateurs courants passent par la meme regle. */
    public function test_les_separateurs_et_l_indicatif_sont_ignores(): void
    {
        $this->assertSame(['ACH-MOI-001'], $this->chercher('05-76.91-99.99'));
    }

    /** La recherche par nom continue de fonctionner, elle n'est pas normalisee. */
    public function test_la_recherche_par_nom_fonctionne_toujours(): void
    {
        $this->assertSame(['ACH-MOI-001'], $this->chercher('KOUAME'));
    }

    /**
     * ⚠️ LE TEST QUI COMPTE : la reference d'une AUTRE cooperative ne remonte pas.
     *
     * Avant correction, ce terme rendait « ACH-VOISIN-002 » : le OU non groupe
     * court-circuitait le filtre de cooperative, celui de campagne et le
     * « status = 0 ».
     */
    public function test_la_reference_d_une_autre_cooperative_ne_remonte_pas(): void
    {
        $this->assertSame([], $this->chercher('ACH-VOISIN-002'));
    }

    /** Ma propre reference, elle, reste trouvable. */
    public function test_ma_propre_reference_reste_trouvable(): void
    {
        $this->assertSame(['ACH-MOI-001'], $this->chercher('ACH-MOI-001'));
    }
}
