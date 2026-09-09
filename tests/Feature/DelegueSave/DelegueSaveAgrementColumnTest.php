<?php

namespace Tests\Feature\DelegueSave;

use App\Models\CccAgrementState;
use App\Models\DelegueSave;
use Tests\TestCase;

/**
 * ============================================================================
 *  COLONNE « AGRÉMENT » DES DEMANDES DE CRÉATION DE DÉLÉGUÉS
 * ============================================================================
 *
 * Une coopérative non agréée par le Conseil ne devrait pas voir ses délégués
 * créés. Le savoir AVANT de traiter la demande évite le travail inutile — c'est
 * toute la raison d'être de cette colonne.
 *
 * ----------------------------------------------------------------------------
 *  CE QUE CES TESTS GARDENT
 * ----------------------------------------------------------------------------
 *
 *  1. LE CRITÈRE RESTE CELUI DU MODÈLE CCC. « Agréé » n'est ni
 *     validation_agrement ni control_agrem — le premier vaut 1 dès le dépôt de
 *     la demande, et les deux sont remis à -1 à la clôture d'une campagne alors
 *     que la date survit. Seule date_agrement fait foi, et un plancher au
 *     31/08/2026 écarte les dates sentinelles de SYDORE.
 *
 *  2. TROIS SITUATIONS RESTENT DISTINCTES. « Pas encore agréée » et « inconnue
 *     de l'import » se ressemblent à l'écran ; la première attend le Conseil, la
 *     seconde signale un import en panne. Les confondre ferait chercher au
 *     mauvais endroit.
 *
 * Ces tests portent sur la règle seule : aucune base n'est nécessaire, les
 * attributs étant ceux que les sous-requêtes de DelegueSaveTable déposent.
 */
class DelegueSaveAgrementColumnTest extends TestCase
{
    /**
     * Une demande telle que la liste la remet à la vue.
     *
     * @param string|null $etatCcc      témoin de présence dans le miroir
     * @param string|null $dateAgrement la date, seule porteuse du verdict
     */
    private function demande($etatCcc, $dateAgrement, $avecCooperative = true): DelegueSave
    {
        $demande = new DelegueSave();
        $demande->agribusiness_id = $avecCooperative ? 'coop-uuid' : null;
        $demande->ccc_etat = $etatCcc;
        $demande->ccc_date_agrement = $dateAgrement;

        return $demande;
    }

    public function test_une_cooperative_agreee_est_annoncee_avec_sa_date(): void
    {
        config(['ccc.campagne' => 2026]);

        $etat = $this->demande(CccAgrementState::ETAT_CANDIDAT, '2026-09-02 13:11:00')->etatAgrement();

        $this->assertSame('ok', $etat['ton']);
        $this->assertStringContainsString('02-09-2026', $etat['libelle']);
    }

    public function test_une_demande_connue_mais_non_agreee_reste_en_attente(): void
    {
        config(['ccc.campagne' => 2026]);

        $etat = $this->demande(CccAgrementState::ETAT_AMORCE, null)->etatAgrement();

        $this->assertSame('Pas encore agreee', $etat['libelle']);
        $this->assertSame('attente', $etat['ton']);
    }

    /**
     * ⚠️ Absente du miroir ≠ pas encore agréée. Sans le témoin de présence, les
     * deux rendraient une date nulle et se confondraient.
     */
    public function test_une_cooperative_absente_du_miroir_est_signalee_comme_telle(): void
    {
        config(['ccc.campagne' => 2026]);

        $etat = $this->demande(null, null)->etatAgrement();

        $this->assertStringContainsString("Inconnue de l'import", $etat['libelle']);
        $this->assertSame('neutre', $etat['ton']);
    }

    /**
     * ⚠️ LE PLANCHER.
     *
     * SYDORE porte des dates sentinelles au 1er janvier 1900 qui passeraient
     * autrement pour des agréments. La règle du modèle les écarte, et la colonne
     * doit hériter de cette protection plutôt que de retester la nullité.
     */
    public function test_une_date_sentinelle_de_sydore_ne_vaut_pas_agrement(): void
    {
        config(['ccc.campagne' => 2026]);

        $etat = $this->demande(CccAgrementState::ETAT_AMORCE, '1900-01-01 00:00:00')->etatAgrement();

        $this->assertSame('Pas encore agreee', $etat['libelle']);
        $this->assertNotSame('ok', $etat['ton']);
    }

    /**
     * Sans campagne configuree, aucun rapprochement n'est possible. La colonne
     * doit le dire, et surtout pas annoncer « inconnue de l'import » partout —
     * ce serait un diagnostic faux, qui enverrait chercher une panne d'import
     * là où il ne manque qu'une variable d'environnement.
     */
    public function test_sans_campagne_configuree_la_colonne_le_dit(): void
    {
        config(['ccc.campagne' => null]);

        $etat = $this->demande(null, null)->etatAgrement();

        $this->assertStringContainsString('Campagne CCC non configuree', $etat['libelle']);
        $this->assertSame('neutre', $etat['ton']);
    }

    public function test_une_demande_sans_cooperative_ne_parle_pas_d_agrement(): void
    {
        config(['ccc.campagne' => 2026]);

        $etat = $this->demande(null, null, false)->etatAgrement();

        $this->assertSame('Sans cooperative', $etat['libelle']);
    }

    /**
     * La relation portait une faute de frappe — « agribusienss() » — dont Laravel
     * déduisait la clé étrangère « agribusienss_id », inexistante. Elle rendait
     * donc toujours null, en silence, et c'est elle qui alimente la colonne
     * « Matricule coopérative ».
     */
    public function test_la_relation_cooperative_vise_la_bonne_cle_etrangere(): void
    {
        $this->assertSame(
            'agribusiness_id',
            (new DelegueSave())->agribusiness()->getForeignKeyName()
        );
    }
}
