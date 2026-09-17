<?php

namespace Tests\Feature\Campaign;

use App\Models\Speculation;
use App\Models\Year;
use App\Models\Purchase;
use App\Support\CampagnePeriode;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * ============================================================================
 *  LA RÈGLE CAMPAGNE / PÉRIODE
 * ============================================================================
 *
 * ⚠️ **LE TEST CENTRAL DE CE FICHIER EST celui_des_achats_antidates().** Tout le
 * reste vérifie des cas de bord de saisie ; celui-là garde la seule règle dont
 * l'oubli fausserait des chiffres SANS RIEN CASSER À L'ÉCRAN.
 *
 * Rappel de la règle (l'en-tête de CampagnePeriode la démontre) : la date
 * d'activité retenue est `created_at` RAMENÉE dans la fenêtre de la campagne,
 * et cette opération se réécrit exactement en un intervalle sur `created_at`,
 * donc en une comparaison indexable. Concrètement, demander « toute la
 * campagne » ne doit poser AUCUNE condition de date — faute de quoi les achats
 * que les TPE ont antidatés (68 en production au 2026-09-15) disparaîtraient du
 * total filtré.
 */
class CampagnePeriodeTest extends TestCase
{
    use DatabaseTransactions;

    private Year $campagne;

    protected function setUp(): void
    {
        parent::setUp();

        // ⚠️ La fabrique met « 2025 » dans year_start_at — une ANNÉE, pas une
        // date. C'est volontaire de sa part et sans conséquence ailleurs, mais
        // ici ce sont précisément les bornes qu'on éprouve : on les pose donc
        // explicitement, au format que porte la production.
        $this->campagne = Year::factory()
            ->forSpeculation(Speculation::factory()->create(['speculation_name' => 'Cacao']))
            ->create([
                'name' => 'Campagne principale 2025-2026',
                'year_start_at' => '2025-10-01',
                'year_end_at' => '2026-03-31',
                'ccc_id' => 25,
            ]);
    }

    /** @test */
    public function elle_expose_les_bornes_de_la_campagne_choisie(): void
    {
        $periode = CampagnePeriode::pour($this->campagne->id);

        $this->assertSame((string) $this->campagne->id, $periode->campagneId());
        $this->assertSame('2025-10-01', $periode->debutCampagne());
        $this->assertSame('2026-03-31', $periode->finCampagne());
    }

    /**
     * ⚠️ LE TEST À NE PAS CASSER.
     *
     * Aucune période saisie, ou une période qui couvre toute la campagne : la
     * requête ne doit porter AUCUNE condition de date. C'est ce qui fait entrer
     * dans le résultat les achats dont l'horloge du terminal a placé la date en
     * 2023 ou 2024 alors qu'ils appartiennent bien à cette campagne.
     *
     * @test
     */
    public function celui_des_achats_antidates(): void
    {
        // Aucune période : la campagne entière.
        $entiere = CampagnePeriode::pour($this->campagne->id);

        $this->assertNull($entiere->borneBasse());
        $this->assertNull($entiere->borneHaute());
        $this->assertFalse($entiere->estRestreinte());

        // Une période explicitement égale à la campagne : même conclusion.
        $explicite = CampagnePeriode::pour($this->campagne->id, '2025-10-01', '2026-03-31');

        $this->assertNull($explicite->borneBasse());
        $this->assertNull($explicite->borneHaute());
    }

    /** @test */
    public function une_periode_interieure_borne_des_deux_cotes(): void
    {
        $periode = CampagnePeriode::pour($this->campagne->id, '2025-11-01', '2025-11-30');

        $this->assertSame('2025-11-01T00:00:00', $periode->borneBasse());
        $this->assertSame('2025-11-30T23:59:59', $periode->borneHaute());
        $this->assertTrue($periode->estRestreinte());
    }

    /**
     * Une seule borne : l'autre côté reste ouvert, donc ramassé par le
     * recadrage. Demander « à partir du 1er novembre » ne doit pas faire
     * disparaître la fin de campagne.
     *
     * @test
     */
    public function une_seule_borne_laisse_l_autre_cote_ouvert(): void
    {
        $depuis = CampagnePeriode::pour($this->campagne->id, '2025-11-01', null);

        $this->assertSame('2025-11-01T00:00:00', $depuis->borneBasse());
        $this->assertNull($depuis->borneHaute());

        $jusqua = CampagnePeriode::pour($this->campagne->id, null, '2025-11-30');

        $this->assertNull($jusqua->borneBasse());
        $this->assertSame('2025-11-30T23:59:59', $jusqua->borneHaute());
    }

    /**
     * Une date hors campagne est RAMENÉE à la borne la plus proche, pas refusée.
     * Sinon, changer de campagne viderait l'écran jusqu'à ce que l'utilisateur
     * ressaisisse ses deux dates.
     *
     * @test
     */
    public function les_dates_hors_campagne_sont_ramenees_dans_la_campagne(): void
    {
        $periode = CampagnePeriode::pour($this->campagne->id, '2024-01-01', '2027-12-31');

        $this->assertSame('2025-10-01', $periode->debut());
        $this->assertSame('2026-03-31', $periode->fin());

        // Et comme elles couvrent toute la campagne, plus aucune condition.
        $this->assertNull($periode->borneBasse());
        $this->assertNull($periode->borneHaute());
    }

    /** @test */
    public function deux_dates_a_l_envers_sont_remises_dans_l_ordre(): void
    {
        $periode = CampagnePeriode::pour($this->campagne->id, '2025-12-25', '2025-11-01');

        $this->assertSame('2025-11-01', $periode->debut());
        $this->assertSame('2025-12-25', $periode->fin());
    }

    /**
     * La correspondance avec le référentiel d'agrément du Conseil.
     *
     * ⚠️ `years.ccc_id` = 25 pour la campagne 2025-2026, mais le Conseil écrit
     * 2025 dans `ccc_agrement_states.cam_code`. Se tromper de sens ferait
     * chercher la campagne 25 — inexistante — et déclarerait toutes les
     * coopératives « non agréées » sans la moindre erreur.
     *
     * @test
     */
    public function la_campagne_du_conseil_est_l_annee_complete(): void
    {
        $this->assertSame(2025, CampagnePeriode::pour($this->campagne->id)->campagneCcc());
    }

    /**
     * Une campagne demandée mais introuvable ne doit PAS retomber en silence sur
     * la campagne en cours : l'écran afficherait des chiffres qui ne
     * correspondent pas au libellé choisi.
     *
     * @test
     */
    public function une_campagne_introuvable_ne_retombe_pas_sur_la_campagne_en_cours(): void
    {
        $periode = CampagnePeriode::pour('00000000-0000-0000-0000-000000000000');

        $this->assertNull($periode->campagne());
        $this->assertNull($periode->campagneId());
    }

    /**
     * Sans campagne du tout, les dates saisies s'appliquent telles quelles : il
     * n'y a aucune fenêtre dans laquelle les ramener.
     *
     * @test
     */
    public function sans_campagne_les_dates_saisies_valent_telles_quelles(): void
    {
        $periode = CampagnePeriode::pour('00000000-0000-0000-0000-000000000000', '2025-11-01', '2025-11-30');

        $this->assertSame('2025-11-01T00:00:00', $periode->borneBasse());
        $this->assertSame('2025-11-30T23:59:59', $periode->borneHaute());
    }

    /**
     * ============================================================================
     *  LES BORNES PARTENT EN ISO 8601, AVEC UN « T »
     * ============================================================================
     *
     * 🐞 Panne constatee en QA, invisible en local :
     *
     *     SQLSTATE[22007] … La conversion d'un type de donnees nvarchar en type
     *     de donnees datetime a cree une valeur hors limites.
     *
     * SQL Server convertit une borne nvarchar selon la LANGUE de la session.
     * Pour une colonne datetime, « AAAA-MM-JJ hh:mm:ss » — avec une espace — est
     * lu selon le DATEFORMAT courant ; le serveur de QA etant en francais, donc
     * en jj/mm/aaaa, « 2025-01-02 00:00:00 » designe le JOUR 2025. Il n'existe
     * pas : « valeur hors limites ».
     *
     * ⚠️ CE TEST NE PEUT PAS REPRODUIRE LA PANNE. Le local tourne sur MySQL, qui
     * accepte les deux formes et ignore la notion de DATEFORMAT. Il fige donc le
     * FORMAT EMIS, pas le comportement du serveur — c'est tout ce qu'on peut
     * garder d'ici, et c'est deja ce qui empechera quelqu'un de « simplifier »
     * le T en espace en constatant que les tests restent verts.
     *
     * @test
     */
    public function les_bornes_partent_au_format_iso_8601(): void
    {
        $periode = CampagnePeriode::pour(
            (string) $this->campagne->id,
            '2025-11-01',
            '2025-11-30'
        );

        $this->assertStringContainsString('T', (string) $periode->borneBasse());
        $this->assertStringContainsString('T', (string) $periode->borneHaute());

        $this->assertStringNotContainsString(' ', (string) $periode->borneBasse());
        $this->assertStringNotContainsString(' ', (string) $periode->borneHaute());
    }

    /**
     * ============================================================================
     *  UNE PERIODE QUI NE CROISE PAS LA CAMPAGNE NE REND RIEN
     * ============================================================================
     *
     * 🐞 Constate en QA : une periode du 01/01/2024 au 01/06/2024 rendait les 116
     * lignes de la campagne, dont des activites de juillet 2024. Le recadrage
     * tirait les deux dates jusqu'au bord de la campagne, ou la regle des bornes
     * les eliminait l'une apres l'autre — il ne restait AUCUNE condition.
     *
     * Montrer plus que ce qui est demande est le pire des comportements : rien a
     * l'ecran ne dit que la demande a ete ignoree.
     *
     * @test
     */
    public function une_periode_hors_campagne_ne_rend_aucune_ligne(): void
    {
        $periode = CampagnePeriode::pour(
            (string) $this->campagne->id,
            '2000-01-01',
            '2000-06-01'
        );

        $this->assertTrue($periode->estSansIntersection());

        // ⚠️ estRestreinte() doit le dire AUSSI : « aucune intersection »
        // restreint au maximum, a rien du tout. Repondre false ferait annoncer
        // a l'ecran qu'aucun filtre n'est pose alors qu'il n'affiche rien.
        $this->assertTrue($periode->estRestreinte());
    }

    /**
     * La condition impossible doit REELLEMENT atteindre la requete, et pas
     * seulement le drapeau : c'est appliquerA() que les services appellent.
     *
     * @test
     */
    public function la_periode_hors_campagne_pose_une_condition_impossible(): void
    {
        $requete = Purchase::query();

        CampagnePeriode::pour((string) $this->campagne->id, '2000-01-01', '2000-06-01')
            ->appliquerA($requete, 'purchases.created_at');

        $this->assertStringContainsString('1 = 0', $requete->toSql());
        $this->assertSame(0, $requete->count());
    }

    /**
     * ============================================================================
     *  UNE CAMPAGNE AUX DATES INVERSEES N'EFFACE PAS LE FILTRE
     * ============================================================================
     *
     * 🐞 C'est le cas reel qui a produit la capture de QA : « Campagne
     * intermediaire 2023 - 2024 » porte un debut au 2024-04-01 pour une fin au
     * 2023-09-30, en QA comme en local. Les quatre regles de recadrage se
     * contredisent alors et collent les deux dates sur une meme valeur, que les
     * bornes eliminent toutes les deux.
     *
     * Sans fenetre exploitable, on ecarte les bornes de la campagne et on
     * applique les dates de l'utilisateur TELLES QUELLES. La campagne reste posee
     * par « year_id », donc le perimetre reste juste.
     *
     * @test
     */
    public function une_campagne_aux_dates_inversees_laisse_passer_les_dates_saisies(): void
    {
        $cassee = Year::factory()->create([
            'year_start_at' => '2024-04-01',
            'year_end_at' => '2023-09-30',
            'speculation_id' => $this->campagne->speculation_id,
        ]);

        $periode = CampagnePeriode::pour((string) $cassee->id, '2024-01-01', '2024-06-01');

        $this->assertTrue($periode->campagneEstIncoherente());
        $this->assertFalse($periode->estSansIntersection());

        $this->assertSame('2024-01-01T00:00:00', $periode->borneBasse());
        $this->assertSame('2024-06-01T23:59:59', $periode->borneHaute());
    }

    /** @test */
    public function la_liste_des_campagnes_porte_la_speculation(): void
    {
        $options = CampagnePeriode::options();

        $this->assertArrayHasKey((string) $this->campagne->id, $options);
        $this->assertSame(
            'Campagne principale 2025-2026 — Cacao',
            $options[(string) $this->campagne->id]
        );
    }
}
