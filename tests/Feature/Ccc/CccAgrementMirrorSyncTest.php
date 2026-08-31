<?php

namespace Tests\Feature\Ccc;

use App\Models\CccAgrementState;
use App\Services\Ccc\CccAgrementMirrorSync;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\FakeCccReader;
use Tests\TestCase;

/**
 * ============================================================================
 *  LA DÉTECTION DES AGRÉMENTS QUI VIENNENT D'ÊTRE ACCORDÉS
 * ============================================================================
 *
 * C'est la partie la plus délicate de toute la reprise, parce que SYDORE ne sait
 * pas raconter ses événements : aucune colonne de modification, un statut qui
 * bascule sur place, une `date_agrement` souvent vide.
 *
 * Ces tests figent les quatre propriétés qui font que le mécanisme est juste :
 *
 *   1. l'amorçage ne déclenche RIEN ;
 *   2. un basculement vers « approuvé » déclenche UNE FOIS ;
 *   3. un passage supplémentaire ne redéclenche PAS ;
 *   4. une décision déjà prise (créée, rejetée) n'est JAMAIS remise en cause.
 *
 * La quatrième est la moins évidente et la plus importante : sans elle, rejeter
 * une demande au back-office ne servirait à rien, puisque le rejet supprime la
 * ligne et que l'agrément, lui, reste approuvé chez le Conseil.
 */
class CccAgrementMirrorSyncTest extends TestCase
{
    use DatabaseTransactions;

    /** @var FakeCccReader */
    private $reader;

    /** @var CccAgrementMirrorSync */
    private $sync;

    protected function setUp(): void
    {
        parent::setUp();

        $this->reader = new FakeCccReader();
        $this->sync = new CccAgrementMirrorSync($this->reader);
    }

    public function test_l_amorcage_enregistre_sans_rien_rendre_candidat(): void
    {
        $this->reader->ajouterAgrement('SC000001', 1)
            ->ajouterAgrement('SC000002', 1)
            ->ajouterAgrement('SC000003', -1);

        $compte = $this->sync->rafraichir(2026, true);

        $this->assertSame(3, $compte['nouvelles']);
        $this->assertSame(0, $compte['transitions'], "L'amorçage ne doit déclencher aucune reprise.");
        $this->assertSame(0, $compte['candidats']);

        $this->assertSame(
            3,
            CccAgrementState::where('etat', CccAgrementState::ETAT_AMORCE)->count()
        );
    }

    public function test_un_agrement_qui_passe_a_approuve_devient_candidat(): void
    {
        // Vu une première fois « en attente ».
        $this->reader->ajouterAgrement('SC000001', -1);
        $this->sync->rafraichir(2026);

        $this->assertSame(0, CccAgrementState::enAttente(2026)->count());

        // Le Conseil accorde l'agrément : la valeur bascule SUR PLACE.
        $this->reader->agrements[0]['validation_agrement'] = 1;

        $compte = $this->sync->rafraichir(2026);

        $this->assertSame(1, $compte['transitions']);
        $this->assertSame(1, CccAgrementState::enAttente(2026)->count());
        $this->assertNotNull(CccAgrementState::first()->approuve_vu_le);
    }

    /**
     * Le point qui distingue une détection juste d'une détection naïve : relire
     * le même état approuvé ne doit pas produire un second déclenchement.
     */
    public function test_un_agrement_deja_approuve_ne_redeclenche_pas(): void
    {
        $this->reader->ajouterAgrement('SC000001', -1);
        $this->sync->rafraichir(2026);

        $this->reader->agrements[0]['validation_agrement'] = 1;
        $this->assertSame(1, $this->sync->rafraichir(2026)['transitions']);

        // Deux passages de plus, sans rien changer chez le Conseil.
        $this->assertSame(0, $this->sync->rafraichir(2026)['transitions']);
        $this->assertSame(0, $this->sync->rafraichir(2026)['transitions']);
    }

    /**
     * ⚠️ LA propriété qui protège le travail du back-office.
     *
     * Un rejet supprime la ligne `agribusiness_signs`, mais l'agrément reste
     * approuvé chez le Conseil. Sans ce garde, le passage suivant recréerait
     * fidèlement la demande qu'un humain vient d'écarter — indéfiniment.
     */
    public function test_une_demande_rejetee_au_back_office_n_est_jamais_recreee(): void
    {
        $this->reader->ajouterAgrement('SC000001', 1);
        $this->sync->rafraichir(2026);

        CccAgrementState::first()->fill([
            'etat' => CccAgrementState::ETAT_REJETEE_BO,
            'traite_le' => now(),
        ])->save();

        $this->sync->rafraichir(2026);

        $this->assertSame(0, CccAgrementState::enAttente(2026)->count());
        $this->assertSame(CccAgrementState::ETAT_REJETEE_BO, CccAgrementState::first()->etat);
    }

    public function test_une_demande_deja_creee_n_est_jamais_recreee(): void
    {
        $this->reader->ajouterAgrement('SC000001', 1);
        $this->sync->rafraichir(2026);

        CccAgrementState::first()->fill([
            'etat' => CccAgrementState::ETAT_CREEE,
            'traite_le' => now(),
        ])->save();

        $this->sync->rafraichir(2026);

        $this->assertSame(0, CccAgrementState::enAttente(2026)->count());
    }

    /**
     * Un agrément approuvé APRÈS l'amorçage est bien repris : l'amorçage fige
     * l'existant, il ne condamne pas l'avenir.
     */
    public function test_un_agrement_apparu_apres_l_amorcage_est_repris(): void
    {
        $this->reader->ajouterAgrement('SC000001', 1);
        $this->sync->rafraichir(2026, true);

        $this->reader->ajouterAgrement('SC000002', 1);
        $compte = $this->sync->rafraichir(2026);

        $this->assertSame(1, $compte['transitions']);
        $this->assertSame(['SC000002'], CccAgrementState::enAttente(2026)->pluck('code_op')->all());
    }

    /** Le Conseil retire un agrément avant qu'on ne l'ait traité : on renonce. */
    public function test_un_agrement_retire_avant_traitement_sort_de_la_file(): void
    {
        $this->reader->ajouterAgrement('SC000001', 1);
        $this->sync->rafraichir(2026);
        $this->assertSame(1, CccAgrementState::enAttente(2026)->count());

        $this->reader->agrements[0]['validation_agrement'] = 0;
        $this->sync->rafraichir(2026);

        $this->assertSame(0, CccAgrementState::enAttente(2026)->count());
        $this->assertSame('non_approuve', CccAgrementState::first()->motif);
    }

    /**
     * Un passage manqué ne perd rien.
     *
     * C'est la conséquence directe du choix de comparer à l'état précédent
     * plutôt que de suivre un filigrane temporel : l'information « ceci a
     * changé » est portée par la comparaison, pas par une date qu'on aurait pu
     * dépasser.
     */
    public function test_les_basculements_survivent_a_un_passage_manque(): void
    {
        $this->reader->ajouterAgrement('SC000001', -1)->ajouterAgrement('SC000002', -1);
        $this->sync->rafraichir(2026);

        // Le planificateur est en panne pendant que les deux sont approuvés.
        $this->reader->agrements[0]['validation_agrement'] = 1;
        $this->reader->agrements[1]['validation_agrement'] = 1;

        $compte = $this->sync->rafraichir(2026);

        $this->assertSame(2, $compte['transitions'], 'Aucun basculement ne doit se perdre.');
    }

    /** Le tri-état du Conseil n'est pas un booléen : seul 1 vaut « approuvé ». */
    public function test_seul_l_etat_1_vaut_approbation(): void
    {
        $this->reader->ajouterAgrement('SC000001', -1)
            ->ajouterAgrement('SC000002', 0)
            ->ajouterAgrement('SC000003', 1);

        $this->sync->rafraichir(2026);

        $this->assertSame(['SC000003'], CccAgrementState::enAttente(2026)->pluck('code_op')->all());
    }
}
