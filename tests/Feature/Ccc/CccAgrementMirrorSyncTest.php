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
 * pas raconter ses événements : aucune colonne de modification, et une
 * `date_agrement` qui se remplit sur place.
 *
 * Ces tests figent les cinq propriétés qui font que le mécanisme est juste :
 *
 *   1. l'amorçage ne déclenche RIEN ;
 *   2. l'agrément accordé déclenche UNE FOIS ;
 *   3. un passage supplémentaire ne redéclenche PAS ;
 *   4. une décision déjà prise (créée, rejetée) n'est JAMAIS remise en cause ;
 *   5. `validation_agrement` ne vaut RIEN comme critère.
 *
 * La quatrième est la moins évidente : sans elle, rejeter une demande au
 * back-office ne servirait à rien, puisque le rejet supprime la ligne et que
 * l'agrément, lui, reste accordé chez le Conseil.
 *
 * La cinquième est celle qui a coûté le plus cher à établir. Voir
 * CccAgrementState::estUnAgrementAccorde().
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
        $this->reader->ajouterAgrementAccorde('SC000001')
            ->ajouterAgrementAccorde('SC000002')
            ->ajouterDemande('SC000003');

        $compte = $this->sync->rafraichir(2026, true);

        $this->assertSame(3, $compte['nouvelles']);
        $this->assertSame(0, $compte['transitions'], "L'amorçage ne doit déclencher aucune reprise.");
        $this->assertSame(0, $compte['candidats']);

        // Deux lignes seulement sont figées en « amorce » : celles déjà agréées.
        //
        // La troisième est une demande encore en attente de décision, et elle
        // reste en « ignore ». La différence est capitale : l'état « amorce »
        // pose `traite_le`, qui fait sortir une ligne du circuit POUR TOUJOURS.
        // Figer une demande non instruite reviendrait à jeter par avance la
        // décision que le Conseil prendra la semaine suivante.
        //
        // Ce test attendait 3 lignes « amorce », ce qui était précisément le
        // bogue corrigé par le commit b53e943f — en production, l'amorçage avait
        // neutralisé d'un coup 1 828 demandes non instruites. L'assertion n'avait
        // pas été mise à jour avec le correctif.
        $this->assertSame(
            2,
            CccAgrementState::where('etat', CccAgrementState::ETAT_AMORCE)->count(),
            'Seuls les agréments DÉJÀ accordés doivent être figés.'
        );

        $this->assertSame(
            1,
            CccAgrementState::where('etat', CccAgrementState::ETAT_IGNORE)->count(),
            'La demande non instruite doit rester observable.'
        );
    }

    public function test_un_agrement_accorde_devient_candidat(): void
    {
        // Vue une première fois : déposée, pas encore instruite.
        $this->reader->ajouterDemande('SC000001');
        $this->sync->rafraichir(2026);

        $this->assertSame(0, CccAgrementState::enAttente(2026)->count());

        // Le Conseil accorde l'agrément : la date se remplit SUR PLACE.
        $this->reader->accorder(0);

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
        $this->reader->ajouterDemande('SC000001');
        $this->sync->rafraichir(2026);

        $this->reader->accorder(0);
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
        $this->reader->ajouterAgrementAccorde('SC000001');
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
        $this->reader->ajouterAgrementAccorde('SC000001');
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
        $this->reader->ajouterAgrementAccorde('SC000001');
        $this->sync->rafraichir(2026, true);

        $this->reader->ajouterAgrementAccorde('SC000002');
        $compte = $this->sync->rafraichir(2026);

        $this->assertSame(1, $compte['transitions']);
        $this->assertSame(['SC000002'], CccAgrementState::enAttente(2026)->pluck('code_op')->all());
    }

    /**
     * Une demande DÉJÀ DÉPOSÉE mais pas encore instruite au moment de l'amorçage
     * doit rester observable : c'est la décision à venir qu'on guette.
     *
     * Le test précédent ne couvrait que les lignes APPARUES après l'amorçage.
     * Or l'amorçage posait `traite_le` sur toutes les lignes photographiées,
     * agréées ou non — et `traite_le` fait sortir une ligne du circuit pour
     * toujours. En production, sur la campagne 2026, cela a neutralisé d'un
     * coup les 1 828 demandes en attente : le Conseil instruit au fil des
     * semaines, et aucune de ses décisions n'aurait plus jamais été vue.
     *
     * L'échec était silencieux — l'import tournait chaque heure en rapportant
     * zéro candidat. D'où ce test.
     */
    public function test_une_demande_en_attente_a_l_amorcage_est_reprise_quand_le_conseil_accorde(): void
    {
        // Déposée, pas encore instruite : elle est photographiée sans décision.
        $this->reader->ajouterDemande('SC000001');
        $this->sync->rafraichir(2026, true);

        $this->assertSame(0, CccAgrementState::enAttente(2026)->count());

        // Le Conseil tranche, des semaines plus tard.
        $this->reader->accorder(0);
        $compte = $this->sync->rafraichir(2026);

        $this->assertSame(1, $compte['transitions']);
        $this->assertSame(['SC000001'], CccAgrementState::enAttente(2026)->pluck('code_op')->all());
    }

    /** Le Conseil retire un agrément avant qu'on ne l'ait traité : on renonce. */
    public function test_un_agrement_retire_avant_traitement_sort_de_la_file(): void
    {
        $this->reader->ajouterAgrementAccorde('SC000001');
        $this->sync->rafraichir(2026);
        $this->assertSame(1, CccAgrementState::enAttente(2026)->count());

        $this->reader->retirerAgrement(0);
        $this->sync->rafraichir(2026);

        $this->assertSame(0, CccAgrementState::enAttente(2026)->count());
        $this->assertSame('pas_encore_agree', CccAgrementState::first()->motif);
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
        $this->reader->ajouterDemande('SC000001')->ajouterDemande('SC000002');
        $this->sync->rafraichir(2026);

        // Le planificateur est en panne pendant que les deux sont agréés.
        $this->reader->accorder(0)->accorder(1);

        $compte = $this->sync->rafraichir(2026);

        $this->assertSame(2, $compte['transitions'], 'Aucun basculement ne doit se perdre.');
    }

    /**
     * ⚠️ LA propriété qui a motivé la correction du 31/08/2026.
     *
     * `validation_agrement = 1` est posé DÈS LE DÉPÔT de la demande. Sur la
     * campagne 2026, il valait 1 pour la totalité des 1 933 lignes, dont 13
     * seulement étaient réellement agréées. Le critère naïf aurait donc fabriqué
     * une demande pour toutes les coopératives ayant déposé un dossier.
     */
    public function test_validation_agrement_seule_ne_vaut_pas_agrement(): void
    {
        // Trois demandes déposées, toutes à validation_agrement = 1 comme en
        // production, et une seule réellement agréée.
        $this->reader->ajouterDemande('SC000001')
            ->ajouterDemande('SC000002', ['control_agrem' => 1])
            ->ajouterAgrementAccorde('SC000003');

        $this->sync->rafraichir(2026);

        $this->assertSame(
            [1, 1, 1],
            array_column($this->reader->agrements, 'validation_agrement'),
            'Le jeu de test doit bien reproduire le piège : 1 partout.'
        );

        $this->assertSame(['SC000003'], CccAgrementState::enAttente(2026)->pluck('code_op')->all());
    }

    /**
     * SYDORE porte des dates sentinelles : deux lignes de la campagne 2025 sont
     * datées du 1er janvier 1900. Elles ne valent pas agrément.
     */
    public function test_une_date_sentinelle_ne_vaut_pas_agrement(): void
    {
        $this->reader->ajouterDemande('SC000001', ['date_agrement' => '1900-01-01 00:00:00'])
            ->ajouterDemande('SC000002', ['date_agrement' => ''])
            ->ajouterAgrementAccorde('SC000003');

        $this->sync->rafraichir(2026);

        $this->assertSame(['SC000003'], CccAgrementState::enAttente(2026)->pluck('code_op')->all());
    }

    /**
     * À la clôture d'une campagne, le Conseil remet `validation_agrement` ET
     * `control_agrem` à -1 sur toutes les lignes, en gardant les dates. Ce
     * ménage ne doit pas se lire comme un retrait d'agrément.
     */
    public function test_la_cloture_de_campagne_ne_retire_pas_les_agrements(): void
    {
        $this->reader->ajouterAgrementAccorde('SC000001');
        $this->sync->rafraichir(2026);
        $this->assertSame(1, CccAgrementState::enAttente(2026)->count());

        $this->reader->agrements[0]['validation_agrement'] = -1;
        $this->reader->agrements[0]['control_agrem'] = -1;

        $compte = $this->sync->rafraichir(2026);

        $this->assertSame(0, $compte['transitions'], 'La clôture ne rejoue rien.');
        $this->assertSame(1, CccAgrementState::enAttente(2026)->count());
        $this->assertSame(CccAgrementState::ETAT_CANDIDAT, CccAgrementState::first()->etat);
    }
}
