<?php

namespace Tests\Feature\Purchase;

use App\Models\Purchase;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ============================================================================
 *  LA REPRISE DES ACHATS DONT LES PARTS DÉPASSENT LE TOTAL
 * ============================================================================
 *
 * Une relance de paiement enregistrait la part espèces telle que le mobile
 * l'envoyait, or celui-ci y met le TOTAL de l'achat. Un achat de 4 000 réglé
 * 2 000 sur la carte s'est ainsi retrouvé avec 2 000 + 4 000 = 6 000.
 *
 * Le défaut est corrigé à la source ; cette commande répare les lignes déjà
 * écrites.
 *
 * ⚠️ CE QUI EST TESTÉ ICI N'EST PAS TANT LA CORRECTION QUE SA RETENUE. Une
 * reprise de données qui recalculerait tout ce qui ne tombe pas juste
 * détruirait des corrections faites à la main, sans que personne ne s'en
 * aperçoive. La commande ne touche qu'à l'empreinte EXACTE du défaut.
 */
class CorrigerPartEspecesTest extends TestCase
{
    use DatabaseTransactions;

    private function achat(array $attributs = []): Purchase
    {
        $delegue = \App\Models\User::factory()->create(['type' => 'DELEGUE']);
        $farmer = \App\Models\Farmer::factory()->create();
        $year = \App\Models\Year::factory()->create();

        return Purchase::forceCreate(array_merge([
            'reference' => 'P-REPRISE-' . Str::random(6),
            'farmer_id' => $farmer->id,
            'user_id' => $delegue->id,
            'year_id' => $year->id,
            'status' => 'PAYE',
            'origin' => 'ONLINE',
            'type' => 'INDIVIDUELLE',
            'total_weight' => 2,
        ], $attributs));
    }

    /**
     * ⚠️ LE CAS DU DÉFAUT : la part espèces vaut le total entier.
     *
     * 4 000 d'achat, 2 000 sur la carte, et 4 000 enregistrés en espèces. La
     * part espèces doit redevenir 2 000, soit ce qui reste du total.
     */
    public function test_un_achat_gonfle_par_la_relance_est_corrige(): void
    {
        $achat = $this->achat([
            'total_amount_purchase' => 4000,
            'amount_push' => 2000,
            'cash_amount' => 4000,
        ]);

        $this->artisan('achats:corriger-part-especes --appliquer')->assertExitCode(0);

        $this->assertEquals(2000, (int) $achat->fresh()->cash_amount);
    }

    /** Le même achat, en Mobile Money : c'est le dépôt qui fait la part versée. */
    public function test_un_achat_mobile_money_gonfle_est_corrige(): void
    {
        $achat = $this->achat([
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            'total_amount_purchase' => 28000,
            'deposit_amount' => 20000,
            'amount_push' => 0,
            'cash_amount' => 28000,
        ]);

        $this->artisan('achats:corriger-part-especes --appliquer');

        $this->assertEquals(8000, (int) $achat->fresh()->cash_amount);
    }

    /**
     * ⚠️ LA SIMULATION N'ÉCRIT RIEN.
     *
     * C'est la seule façon honnête de proposer une reprise de données : on
     * regarde d'abord, on décide ensuite. Si ce test tombe, la commande écrit
     * sans qu'on le lui ait demandé.
     */
    public function test_sans_le_drapeau_rien_n_est_ecrit(): void
    {
        $achat = $this->achat([
            'total_amount_purchase' => 4000,
            'amount_push' => 2000,
            'cash_amount' => 4000,
        ]);

        $this->artisan('achats:corriger-part-especes')->assertExitCode(0);

        $this->assertEquals(4000, (int) $achat->fresh()->cash_amount);
    }

    /**
     * ⚠️ UN ÉCART D'UNE AUTRE NATURE N'EST PAS TOUCHÉ.
     *
     * Ici les parts ne tombent pas juste, mais la part espèces ne vaut PAS le
     * total : ce n'est donc pas l'empreinte du défaut. Ce peut être une
     * correction passée à la main, une pesée modifiée après coup. La commande
     * doit le signaler, pas l'écraser — sans quoi elle détruirait une
     * information que personne ne saurait reconstituer.
     */
    public function test_un_ecart_d_une_autre_nature_est_laisse_intact(): void
    {
        $achat = $this->achat([
            'total_amount_purchase' => 4000,
            'amount_push' => 2000,
            'cash_amount' => 1500,
        ]);

        $this->artisan('achats:corriger-part-especes --appliquer');

        $this->assertEquals(1500, (int) $achat->fresh()->cash_amount);
    }

    /** Un achat dont les parts tombent juste n'est pas modifié. */
    public function test_un_achat_correct_n_est_pas_modifie(): void
    {
        $achat = $this->achat([
            'total_amount_purchase' => 4000,
            'amount_push' => 2000,
            'cash_amount' => 2000,
        ]);

        $this->artisan('achats:corriger-part-especes --appliquer');

        $this->assertEquals(2000, (int) $achat->fresh()->cash_amount);
    }

    /**
     * Sans total connu, on ne peut rien affirmer : l'achat est laissé tel quel.
     *
     * Déduire une part d'un total nul écrirait un zéro qui effacerait la part
     * espèces — une perte, là où l'on ne savait simplement pas.
     */
    public function test_un_achat_sans_total_connu_est_laisse_intact(): void
    {
        $achat = $this->achat([
            'total_amount_purchase' => null,
            'amount_push' => 2000,
            'cash_amount' => 4000,
        ]);

        $this->artisan('achats:corriger-part-especes --appliquer');

        $this->assertEquals(4000, (int) $achat->fresh()->cash_amount);
    }

    /** Le total peut venir des pesées quand la colonne n'est pas renseignée. */
    public function test_le_total_peut_venir_des_pesees(): void
    {
        $achat = $this->achat([
            'total_amount_purchase' => null,
            'amount_push' => 2000,
            'cash_amount' => 4000,
        ]);

        // Inséré par le query builder : créer un modèle PurchaseItem dans un test
        // fait mourir PHP à l'extinction (ses $appends exécutent des requêtes).
        DB::table('purchase_items')->insert([
            'id' => (string) Str::uuid(),
            'purchase_id' => $achat->id,
            'code' => 'REPRISE-001',
            'weight' => 2,
            'amount' => 4000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('achats:corriger-part-especes --appliquer');

        $this->assertEquals(2000, (int) $achat->fresh()->cash_amount);
    }
}
