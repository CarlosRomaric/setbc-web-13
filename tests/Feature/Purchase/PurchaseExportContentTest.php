<?php

namespace Tests\Feature\Purchase;

use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use App\Services\Purchase\PurchaseExportService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE CONTENU DU FICHIER D'EXTRACTION DES ACHATS — CARACTÉRISATION
 * ============================================================================
 *
 * Ce fichier fige, colonne par colonne, ce que l'extraction Excel des achats
 * contient AUJOURD'HUI. Il est écrit avant que le moteur d'écriture ne soit
 * remplacé, et son unique raison d'être est celle-ci : **le fichier envoyé aux
 * utilisateurs ne doit pas changer d'une virgule** pendant qu'on change la façon
 * de le produire.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI ON RELIT LE VRAI FICHIER
 * ----------------------------------------------------------------------------
 *
 * On aurait pu vérifier un tableau de valeurs avant écriture. On ne le fait pas :
 * ce que reçoit l'utilisateur, c'est un FICHIER. Un test qui s'arrête au tableau
 * laisserait passer une colonne décalée, un en-tête perdu ou un classeur
 * illisible. On écrit donc le fichier, puis on le rouvre avec PhpSpreadsheet.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ CE QUE CE FICHIER RÉVÈLE, ET QU'IL NE FAUT PAS « CORRIGER » AU PASSAGE
 * ----------------------------------------------------------------------------
 *
 * Deux singularités sont figées ici DÉLIBÉRÉMENT, parce qu'elles touchent à des
 * montants et que les changer est une décision métier, pas un choix technique :
 *
 *  1. **Le montant total n'est pas celui de l'écran.** Le fichier additionne les
 *     sacs (purchase_items.amount), là où l'écran privilégie le total transmis
 *     par le mobile (Purchase::displayTotalAmount()). Pour les achats qui
 *     portent les deux, les deux chiffres peuvent différer.
 *
 *  2. **Le nom du producteur se termine par une espace.** Elle vient d'une
 *     concaténation, elle est visible dans les cellules, et des traitements en
 *     aval peuvent en dépendre.
 *
 * Ces deux points sont remontés dans le rapport de refactorisation. Tant qu'ils
 * n'ont pas été tranchés, ce test les garde tels quels.
 */
class PurchaseExportContentTest extends TestCase
{
    use DatabaseTransactions;

    /** Les seize en-têtes du fichier, dans l'ordre exact où ils sont écrits. */
    private const ENTETES = [
        'Reférence',
        'Date',
        'Heure',
        'Quantité achetée (Kg)',
        'Spéculation',
        "Mode d'achat",
        "Type d'achat",
        'Statut',
        'Montant (FCFA)',
        'Montant réglé sur carte',
        'Montant réglé en Espèce (FCFA)',
        'Producteur',
        'Numéro de Téléphone Producteur',
        'Délégué',
        'Numéro de Téléphone Délégué',
        "Date d'echeance",
    ];

    private Speculation $cacao;
    private Year $campagne;
    private Agribusiness $coop;
    private User $delegue;
    private User $conseil;

    /** @var string[] Fichiers à nettoyer en fin de test. */
    private array $fichiers = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->cacao = Speculation::factory()->cacao()->create();
        $this->campagne = Year::factory()->current()->forSpeculation($this->cacao)->create();

        $delegation = Delegation::factory()->create(['delegation_name' => 'NORD']);
        $this->coop = Agribusiness::factory()->forDelegation($delegation)->create();

        $this->delegue = User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $this->coop->id,
            'lastname' => 'KOUAME',
            'firstname' => 'Yao',
            'phone' => '0102030405',
        ]);

        // Profil national : il exporte sans qu'aucune coopérative ne soit imposée,
        // ce qui isole ce test des questions de périmètre (traitées ailleurs).
        $this->conseil = User::factory()->create(['type' => 'CONSEIL']);

        session(['speculation_id' => $this->cacao->id]);
    }

    protected function tearDown(): void
    {
        foreach ($this->fichiers as $fichier) {
            @unlink($fichier);
        }

        parent::tearDown();
    }

    // ------------------------------------------------------------------------
    // LE MONTAGE
    // ------------------------------------------------------------------------

    /** Un achat complet, avec son producteur et ses sacs. */
    private function achatComplet(): Purchase
    {
        $farmer = Farmer::factory()->create([
            'lastname' => 'TRAORE',
            'firstname' => 'Awa',
            'phone' => '0708091011',
        ]);

        $purchase = Purchase::factory()
            ->byUser($this->delegue)
            ->forYear($this->campagne)
            ->forFarmer($farmer)
            ->create([
                'reference' => 'ACH-CONTENU-1',
                'origin' => 'ONLINE',
                'status' => 'IMPAYE',
                'amount_push' => 20000,
                // ⚠️ Renseigné exprès, et pourtant IGNORÉ par le fichier : c'est la
                // divergence n°1 décrite en tête. L'écran afficherait 99 999.
                'total_amount_purchase' => 99999,
                'created_at' => '2026-03-15 08:30:00',
            ]);

        // Les sacs : insertion SQL directe, il n'existe pas de factory.
        $this->sac($purchase, 'SAC-A', 100, 60000);
        $this->sac($purchase, 'SAC-B', 50, 30000);

        return $purchase;
    }

    private function sac(Purchase $purchase, string $code, float $poids, float $montant): void
    {
        DB::table('purchase_items')->insert([
            'id' => (string) Str::uuid(),
            'purchase_id' => $purchase->id,
            'code' => $code,
            'weight' => $poids,
            'amount' => $montant,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Le fichier produit, relu ligne par ligne.
     *
     * ⚠️ POINT D'ENTRÉE UNIQUE, ET C'EST TOUT L'INTÉRÊT DE CETTE MÉTHODE.
     *
     * Le moteur d'écriture A ÉTÉ REMPLACÉ pendant la vie de ce fichier : on
     * passait par un classeur PhpSpreadsheet monté en mémoire, on écrit désormais
     * le XLSX au fil de l'eau. **Seule cette méthode a changé.** Les assertions,
     * elles, sont restées identiques au caractère près — et elles passent. C'est
     * la preuve que le fichier reçu par les utilisateurs n'a pas bougé.
     *
     * On écrit le classeur sans passer par le job, qui enverrait un mail : un
     * test de contenu n'a aucune raison de déclencher un envoi.
     */
    private function lignesExportees(array $criteres, string $debut, string $fin): array
    {
        $chemin = tempnam(sys_get_temp_dir(), 'export') . '.xlsx';
        $this->fichiers[] = $chemin;

        $service = new PurchaseExportService(array_merge($criteres, [
            'start_date' => $debut,
            'end_date' => $fin,
        ]));

        $service->ecrireClasseur($chemin);

        $lignes = IOFactory::load($chemin)->getActiveSheet()->toArray();

        /**
         * ⚠️ UNE CELLULE VIDE SE RELIT « null », PAS « '' ».
         *
         * C'est un artefact du LECTEUR, pas du contenu : dans les deux cas, la
         * cellule s'affiche vide dans Excel. Sans cette normalisation, le test
         * échouerait sur ce seul détail le jour où le moteur d'écriture change,
         * en laissant croire à une régression là où il n'y en a aucune.
         */
        return array_map(
            fn (array $ligne) => array_map(fn ($cellule) => $cellule ?? '', $ligne),
            $lignes
        );
    }

    /** Les critères transmis au job par l'écran. */
    private function criteres(array $ajouts = []): array
    {
        return array_merge([
            'userId' => $this->conseil->id,
            'user_id' => $this->conseil->id,
            'year_id' => $this->campagne->id,
            'purchase_type' => 'TOUT',
        ], $ajouts);
    }

    // ------------------------------------------------------------------------
    // LES ASSERTIONS
    // ------------------------------------------------------------------------

    /** Les seize en-têtes, dans l'ordre. */
    public function test_le_fichier_porte_les_seize_entetes_attendus(): void
    {
        $this->achatComplet();

        $lignes = $this->lignesExportees($this->criteres(), '2026-03-01', '2026-03-31');

        $this->assertSame(self::ENTETES, $lignes[0]);
    }

    /**
     * Une ligne d'achat, colonne par colonne.
     *
     * C'est l'assertion centrale du fichier : elle fige simultanément l'ordre des
     * colonnes, le format des dates, celui des montants et les libellés traduits.
     */
    public function test_une_ligne_d_achat_est_ecrite_colonne_par_colonne(): void
    {
        $this->achatComplet();

        $lignes = $this->lignesExportees($this->criteres(), '2026-03-01', '2026-03-31');

        $this->assertCount(2, $lignes, 'Une seule ligne de données était attendue.');

        $this->assertSame([
            'ACH-CONTENU-1',
            '15/03/2026',
            '08:30:00',
            '150',                      // 100 + 50, la somme des sacs
            'Cacao',
            'EN LIGNE',                 // origin = ONLINE
            'VENTE DIRECTE',            // aucun dépôt-vente
            'PAIEMENT EN ATTENTE',      // statut != PAYE et aucun dépôt-vente
            '90 000',                   // ⚠️ somme des sacs, PAS total_amount_purchase
            '20 000',                   // amount_push
            '70 000',                   // 90 000 - 20 000
            'TRAORE Awa ',              // ⚠️ espace finale conservée
            '0708091011',
            'KOUAME Yao',
            '0102030405',
            '',                         // aucune échéance
        ], $lignes[1]);
    }

    /**
     * Un dépôt-vente change trois colonnes à la fois : le type d'achat, le statut
     * et la date d'échéance.
     */
    public function test_un_depot_vente_change_le_type_le_statut_et_l_echeance(): void
    {
        $purchase = $this->achatComplet();

        DB::table('depotventes')->insert([
            'id' => (string) Str::uuid(),
            'agribusiness_id' => $this->coop->id,
            'farmer_id' => $purchase->farmer_id,
            'purchase_id' => $purchase->id,
            'due_date' => '2026-04-30',
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $ligne = $this->lignesExportees($this->criteres(), '2026-03-01', '2026-03-31')[1];

        $this->assertSame('DEPOT VENTE', $ligne[6]);
        $this->assertSame('PAIEMENT NON EFFECTUÉ', $ligne[7]);
        $this->assertStringStartsWith('2026-04-30', (string) $ligne[15]);
    }

    /**
     * ⚠️ UN DÉPÔT-VENTE NON RÉGLÉ (status = 0) MET LA PART ESPÈCES À ZÉRO.
     *
     * Règle discrète, écrite en une seule ligne ternaire dans le service, et
     * invisible à la lecture. Sans ce test, une réécriture la perdrait sans que
     * rien ne le signale — et le fichier annoncerait des espèces jamais reçues.
     */
    public function test_un_depot_vente_non_regle_annule_la_part_especes(): void
    {
        $purchase = $this->achatComplet();

        DB::table('depotventes')->insert([
            'id' => (string) Str::uuid(),
            'agribusiness_id' => $this->coop->id,
            'farmer_id' => $purchase->farmer_id,
            'purchase_id' => $purchase->id,
            'due_date' => '2026-04-30',
            'status' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $ligne = $this->lignesExportees($this->criteres(), '2026-03-01', '2026-03-31')[1];

        $this->assertSame('0', (string) $ligne[10], 'La part espèces doit être nulle sur un dépôt-vente non réglé.');
    }

    /** Les bornes de date excluent ce qui tombe en dehors. */
    public function test_la_periode_borne_le_fichier(): void
    {
        $this->achatComplet();

        $lignes = $this->lignesExportees($this->criteres(), '2026-04-01', '2026-04-30');

        $this->assertCount(1, $lignes, 'Seul l\'en-tête devait subsister hors période.');
    }
}
