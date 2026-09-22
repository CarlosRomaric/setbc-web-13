<?php

namespace Tests\Feature\Farmer;

use App\Http\Livewire\Farmer\FarmerExcel;
use App\Jobs\ExportFarmerDataJob;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE NOM DU FICHIER D'EXTRACTION DIT CE QU'IL CONTIENT
 * ============================================================================
 *
 * ----------------------------------------------------------------------------
 *  🐞 CE QUE CES TESTS ONT CORRIGÉ
 * ----------------------------------------------------------------------------
 *
 * Le nom ne portait QUE les dates de la période. Or une extraction sur une
 * campagne entière n'en a aucune : `debut()` et `fin()` valent alors null (voir
 * CampagnePeriode), donc `start_date` et `end_date` arrivaient vides et le
 * fichier s'appelait « document-liste-des-producteurs-2026-09-22 » — la date du
 * jour, et rien de la campagne demandée.
 *
 * Conséquence concrète : deux extractions de deux campagnes différentes lancées
 * le même jour arrivaient sous le MÊME nom dans la boîte mail. Impossible de
 * les distinguer sans les ouvrir, et impossible de savoir, trois semaines plus
 * tard, ce que contenait celle qu'on avait gardée.
 *
 * La fenêtre annonçait pourtant déjà ce périmètre à l'écran
 * (`getPerimetreProperty`). C'est le fichier qu'on retrouve plus tard, pas
 * l'écran : les deux doivent dire la même chose.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ LE NOM TRAVERSE DEUX ENDROITS DANGEREUX
 * ----------------------------------------------------------------------------
 *
 * Il devient un CHEMIN DE FICHIER (`exports/<nom>-xxxxxxxx.xlsx`) et un EN-TÊTE
 * DE COURRIEL (`'as' => <nom>.xlsx`). Un nom de campagne contenant « / »
 * écrirait donc ailleurs que dans le dossier prévu. D'où le test sur les
 * caractères spéciaux, qui n'est pas un test de confort.
 */
class FarmerExportNomFichierTest extends TestCase
{
    use DatabaseTransactions;

    private function campagne(string $nom): Year
    {
        return Year::factory()
            ->forSpeculation(Speculation::factory()->cacao()->create())
            ->create(['name' => $nom]);
    }

    /**
     * Le nom que la fenêtre remettrait au job pour ce contexte.
     *
     * ⚠️ On passe par le JOB plutôt que par la méthode privée : c'est le nom
     * réellement transmis qui compte, et c'est lui qui finira sur la pièce
     * jointe. Tester la méthode seule laisserait passer un oubli de câblage.
     */
    private function nomTransmis(array $contexte): string
    {
        Queue::fake();

        Livewire::actingAs(User::factory()->create())
            ->test(FarmerExcel::class, ['userId' => 1, 'contexte' => $contexte])
            ->set('email', 'destinataire@example.test')
            ->call('exportSelected');

        $nom = null;

        Queue::assertPushed(ExportFarmerDataJob::class, function ($job) use (&$nom) {
            $nom = $job->filename;

            return true;
        });

        $this->assertNotNull($nom, "Aucun job d'extraction n'a ete mis en file.");

        return $nom;
    }

    // ------------------------------------------------------------------------
    // LA CAMPAGNE
    // ------------------------------------------------------------------------

    /** @test */
    public function le_nom_porte_la_campagne_choisie(): void
    {
        $campagne = $this->campagne('Campagne principale 2026 - 2027');

        $nom = $this->nomTransmis(['year_id' => $campagne->id]);

        $this->assertStringContainsString('Campagne-principale-2026-2027', $nom);
    }

    /**
     * Le cas qui manquait : une campagne entière n'a pas de dates, et le nom
     * n'avait donc rien pour la désigner.
     *
     * @test
     */
    public function une_campagne_entiere_est_nommee_meme_sans_periode(): void
    {
        $campagne = $this->campagne('Campagne intermediaire 2026');

        $nom = $this->nomTransmis([
            'year_id' => $campagne->id,
            'start_date' => null,
            'end_date' => null,
        ]);

        $this->assertStringContainsString('Campagne-intermediaire-2026', $nom);
        $this->assertStringNotContainsString('-du-', $nom, "Sans periode choisie, le nom ne doit pas annoncer de bornes.");
    }

    /** @test */
    public function deux_campagnes_differentes_donnent_deux_noms_differents(): void
    {
        // Le cœur du défaut : le même jour, ces deux extractions portaient le
        // même nom dans la boîte mail.
        $a = $this->campagne('Campagne principale 2025 - 2026');
        $b = $this->campagne('Campagne principale 2026 - 2027');

        $this->assertNotSame(
            $this->nomTransmis(['year_id' => $a->id]),
            $this->nomTransmis(['year_id' => $b->id])
        );
    }

    // ------------------------------------------------------------------------
    // LA PÉRIODE, QUAND ELLE EST CHOISIE
    // ------------------------------------------------------------------------

    /** @test */
    public function la_periode_s_ajoute_a_la_campagne(): void
    {
        $campagne = $this->campagne('Campagne principale 2026 - 2027');

        $nom = $this->nomTransmis([
            'year_id' => $campagne->id,
            'start_date' => '2026-03-01',
            'end_date' => '2026-04-30',
        ]);

        $this->assertStringContainsString('Campagne-principale-2026-2027', $nom);
        $this->assertStringContainsString('du-2026-03-01', $nom);
        $this->assertStringContainsString('au-2026-04-30', $nom);
    }

    /** @test */
    public function sans_campagne_le_nom_le_dit(): void
    {
        // « toutes-campagnes » plutôt qu'un nom muet : l'utilisateur doit
        // pouvoir distinguer un export complet d'un export de campagne.
        $nom = $this->nomTransmis([]);

        $this->assertStringContainsString('toutes-campagnes', $nom);
        // Sans repère de campagne ni de période, la date d'extraction évite que
        // deux fichiers portent le même nom.
        $this->assertStringContainsString(date('Y-m-d'), $nom);
    }

    // ------------------------------------------------------------------------
    // CE QUI REND LE NOM SÛR
    // ------------------------------------------------------------------------

    /**
     * ⚠️ Le nom devient un chemin de fichier : un « / » dans le nom de campagne
     * écrirait ailleurs que dans le dossier prévu.
     *
     * @test
     */
    public function les_caracteres_dangereux_ne_survivent_pas_au_nom(): void
    {
        $campagne = $this->campagne('Campagne 2026/2027 <test>');

        $nom = $this->nomTransmis(['year_id' => $campagne->id]);

        $this->assertStringNotContainsString('/', $nom);
        $this->assertStringNotContainsString('<', $nom);
        $this->assertStringNotContainsString('>', $nom);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]+$/', $nom);
    }

    /**
     * ⚠️ Str::ascii() AVANT le nettoyage : celui-ci travaille octet par octet,
     * et un « é » en UTF-8 en occupe deux — il devenait donc DEUX tirets, et
     * « intermédiaire » s'écrivait « interm--diaire ».
     *
     * @test
     */
    public function les_accents_sont_translitteres_et_non_haches(): void
    {
        $campagne = $this->campagne('Campagne intermédiaire 2026');

        $nom = $this->nomTransmis(['year_id' => $campagne->id]);

        $this->assertStringContainsString('Campagne-intermediaire-2026', $nom);
    }

    /** @test */
    public function les_tirets_consecutifs_sont_replies(): void
    {
        // « 2026 - 2027 » produit trois tirets d'affilée sans repli.
        $campagne = $this->campagne('Campagne principale 2026 - 2027');

        $nom = $this->nomTransmis(['year_id' => $campagne->id]);

        $this->assertStringNotContainsString('--', $nom);
    }
}
