<?php

namespace Tests\Feature\Api;

use App\Http\Controllers\API\MobileStatisticsController;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Tests\Support\NeutralizesShutdownObservers;
use Tests\TestCase;

/**
 * ============================================================================
 *  STATISTIQUES KPI — UN POIDS RÉEL, ET DES CHIFFRES DU JOUR
 * ============================================================================
 *
 * Deux défauts constatés en production, tous deux invisibles à l'usage.
 *
 * ----------------------------------------------------------------------------
 *  🐞 1. LA CARTE « CACAO TRACE » NE LISAIT AUCUN POIDS
 * ----------------------------------------------------------------------------
 *
 * Elle affichait des tonnes obtenues en divisant un MONTANT par 2 800 FCFA/kg,
 * un prix écrit en dur dans le JavaScript de la vue :
 *
 *     const weightInKg = data.payments.total_amount / 2800;
 *
 * Vérifiable sur les captures de production : 32 001 360 376 ÷ 2 800 ÷ 1 000 =
 * 11 429,06 — exactement le nombre affiché, pendant que le tableau de bord, qui
 * somme les vrais poids, en annonçait 48 621.
 *
 * La carte devenait donc fausse dès que le prix campagne s'écartait de 2 800, et
 * elle était structurellement fausse pour le café.
 *
 * ----------------------------------------------------------------------------
 *  🐞 2. L'ONGLET « CAMPAGNE PRINCIPALE » ÉTAIT CACHÉ SIX MOIS
 * ----------------------------------------------------------------------------
 *
 * 15 552 000 secondes, contre 300 pour tous les autres onglets. Deux captures
 * prises le 21 septembre montraient un écran annonçant la période 01/09 – 14/09.
 * La borne de fin de cet onglet étant « aujourd'hui 23:59:59 », calculée à
 * l'exécution, une fin au 14/09 ne pouvait signifier qu'une chose : la réponse
 * avait été calculée sept jours plus tôt et resservie telle quelle.
 *
 * ⚠️ CE N'ÉTAIT PAS UN ÉCRAN LENT, C'ÉTAIT UN ÉCRAN QUI MENTAIT. Une durée de
 * vie longue parie sur un mécanisme extérieur qui maintient l'entrée à jour
 * (KpiStatisticsWarmer). Quand ce pari est perdu, six mois n'achètent pas de la
 * vitesse : ils affichent des chiffres périmés comme s'ils étaient du jour.
 */
class MobileStatisticsPoidsEtFraicheurTest extends TestCase
{
    use DatabaseTransactions, NeutralizesShutdownObservers;

    protected function setUp(): void
    {
        parent::setUp();

        /**
         * ⚠️ SANS CE GARDE, CETTE SUITE AFFICHE « 6 passed » PUIS MEURT EN
         * FATAL, CODE DE SORTIE 255.
         *
         * Les observateurs d'achat recalculent le hash via
         * register_shutdown_function() : le code s'exécute à l'EXTINCTION DE PHP,
         * après tous les tests, après le rollback et après la destruction du
         * conteneur. Purchase::find() n'a alors plus de connexion à résoudre, et
         * l'erreur qui en découle n'est rattrapée par personne.
         *
         * C'est du rouge INVISIBLE : l'affichage dit « passed ». Cette suite crée
         * des achats ET leurs lignes, elle est donc concernée — contrairement aux
         * suites KPI voisines, qui ne créent pas de PurchaseItem.
         */
        $this->neutralizeShutdownObservers();

        Cache::flush();
    }

    // ------------------------------------------------------------------------
    // LE MONTAGE
    // ------------------------------------------------------------------------

    /**
     * Un achat du jour, dont le poids et le montant ne sont PAS dans le rapport
     * de 2 800 FCFA/kg.
     *
     * ⚠️ C'EST TOUT L'INTÉRÊT DU DÉCOR. Avec un prix de 2 800, l'ancien calcul
     * et le nouveau donneraient le même nombre, et le test passerait au vert sur
     * le code défectueux.
     */
    private function achat(float $poidsKg, float $montant): Purchase
    {
        $achat = Purchase::factory()
            ->forFarmer(Farmer::factory()->create())
            ->byUser(User::factory()->create(['type' => 'DELEGUE']))
            ->create();

        PurchaseItem::create([
            'purchase_id' => $achat->id,
            'code' => 'C' . uniqid(),
            'weight' => $poidsKg,
            'amount' => $montant,
        ]);

        return $achat;
    }

    private function reponse(string $periode = 'today'): array
    {
        return (new MobileStatisticsController())
            ->index(Request::create('/api/v1/mobile-statistics', 'GET', ['period' => $periode]))
            ->getData(true);
    }

    // ------------------------------------------------------------------------
    // LE POIDS
    // ------------------------------------------------------------------------

    /** @test */
    public function le_poids_rendu_est_la_somme_des_poids_et_non_un_montant_divise(): void
    {
        // 1 000 kg vendus 5 000 000 FCFA, soit 5 000 FCFA/kg : très loin de 2 800.
        $this->achat(600, 3000000);
        $this->achat(400, 2000000);

        $paiements = $this->reponse()['data']['payments'];

        $this->assertSame(
            1000.0,
            (float) $paiements['total_weight_kg'],
            'Le poids doit etre la somme de purchase_items.weight.'
        );

        // 🔴 LA PREUVE QUE L'ANCIEN CALCUL EST MORT : il aurait donné
        // 5 000 000 / 2 800 ≈ 1 785,7 kg, soit 78 % de trop.
        $ancienCalcul = ((float) $paiements['total_amount']) / 2800;

        $this->assertNotEqualsWithDelta(
            $ancienCalcul,
            (float) $paiements['total_weight_kg'],
            1.0,
            "Le poids ne doit plus etre deduit du montant par un prix en dur."
        );
    }

    /**
     * ⚠️ UNE PÉRIODE SANS ACHAT REND ZÉRO, PAS NULL.
     *
     * L'écran distingue les deux : un tiret quand la donnée n'est pas venue, un
     * zéro quand il n'y a rien eu. Si l'API rendait null pour « rien », l'écran
     * afficherait un tiret là où zéro est la bonne réponse.
     *
     * @test
     */
    public function une_periode_sans_achat_rend_un_poids_nul_et_non_absent(): void
    {
        $paiements = $this->reponse()['data']['payments'];

        $this->assertArrayHasKey('total_weight_kg', $paiements);
        $this->assertSame(0.0, (float) $paiements['total_weight_kg']);
    }

    /**
     * ⚠️ LA VUE NE DOIT PLUS CONTENIR LE PRIX EN DUR.
     *
     * Ce test regarde le FICHIER et non un résultat, faute de pouvoir exécuter
     * le JavaScript ici. C'est assumé : le défaut vivait précisément dans une
     * ligne de script que rien côté PHP n'atteignait, et c'est ce qui l'a rendu
     * durable.
     *
     * @test
     */
    public function la_vue_ne_divise_plus_par_un_prix_au_kilo_ecrit_en_dur(): void
    {
        $vue = file_get_contents(resource_path('views/backend/kpi-statistics/index.blade.php'));

        $this->assertStringNotContainsString(
            'total_amount / 2800',
            $vue,
            "Le poids ne doit plus etre reconstitue depuis le montant dans le navigateur."
        );

        $this->assertStringContainsString(
            'total_weight_kg',
            $vue,
            "La vue doit lire le poids rendu par l'API."
        );
    }

    // ------------------------------------------------------------------------
    // LA FRAÎCHEUR
    // ------------------------------------------------------------------------

    /**
     * 🔴 LE CŒUR DU SECOND DÉFAUT.
     *
     * Passé cinq minutes, l'entrée doit avoir expiré et l'écran recalculer. Sur
     * le code d'avant, l'onglet « campaign_start » servait la même réponse
     * pendant six mois — et rien, ni dans la charge utile ni à l'écran, ne
     * permettait de s'en apercevoir.
     *
     * @test
     */
    public function la_campagne_principale_ne_se_cache_pas_plus_de_cinq_minutes(): void
    {
        $premiere = $this->reponse('campaign_start');
        $this->assertFalse($premiere['from_cache'], 'Le premier appel calcule.');

        // Dans la foulée : servi depuis le cache, c'est le comportement voulu.
        $this->assertTrue($this->reponse('campaign_start')['from_cache']);

        // Six minutes plus tard, l'entrée ne doit plus exister.
        $this->travel(6)->minutes();

        $this->assertFalse(
            $this->reponse('campaign_start')['from_cache'],
            "Passe 300 s, l'onglet doit recalculer : c'est ce qui l'empeche de servir les chiffres d'un autre jour."
        );
    }

    /**
     * ⚠️ LA MÊME RÈGLE POUR TOUS LES ONGLETS. « campaign_start » était le seul à
     * recevoir une exception ; ce test fige le fait qu'il n'y en a plus.
     *
     * @test
     */
    public function aucun_onglet_ne_beneficie_d_une_exception_de_duree_de_vie(): void
    {
        foreach (['today', 'campaign_start', 'mid_campaign'] as $onglet) {
            Cache::flush();

            $this->reponse($onglet);
            $this->assertTrue(
                $this->reponse($onglet)['from_cache'],
                "L'onglet {$onglet} doit se mettre en cache."
            );

            $this->travel(6)->minutes();

            $this->assertFalse(
                $this->reponse($onglet)['from_cache'],
                "L'onglet {$onglet} doit expirer comme les autres."
            );

            $this->travelBack();
        }
    }

    /**
     * ⚠️ L'HORODATAGE DOIT PORTER LA DATE, PAS SEULEMENT L'HEURE.
     *
     * 🐞 La vue imprimait `toLocaleTimeString`, qui ne produit que l'heure : un
     * cache vieux d'une minute et un cache vieux d'une semaine s'affichaient à
     * l'identique. C'est ce qui a rendu le gel invisible sept jours durant.
     *
     * @test
     */
    public function la_vue_affiche_la_date_du_cache_et_signale_un_cache_perime(): void
    {
        $vue = file_get_contents(resource_path('views/backend/kpi-statistics/index.blade.php'));

        $this->assertStringContainsString(
            'toLocaleDateString',
            $vue,
            "L'horodatage doit porter la date : une heure seule ne peut pas paraitre perimee."
        );

        $this->assertStringContainsString(
            'chiffres non actualisés',
            $vue,
            'Un cache ecrit un autre jour doit etre signale a l ecran.'
        );
    }
}
