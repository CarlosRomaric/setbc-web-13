<?php

namespace Tests\Feature\Chargement;

use App\Mail\RetraitScellesMail;
use App\Models\SealedRemoval;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * ============================================================================
 *  RETRAIT DE SCELLÉS — L'ÉCRAN DU PORTAIL DÉVELOPPEUR
 * ============================================================================
 *
 * Deux préoccupations :
 *   1. l'ACCÈS : les routes du portail ne portent que « auth ». Chaque action
 *      doit donc vérifier le rôle developer elle-même — on teste les DEUX
 *      moitiés (le profil interdit est refusé, le profil autorisé passe) ;
 *   2. le PARCOURS : chercher un chargement, lister ses scellés, lire un fichier
 *      Excel, analyser, exécuter.
 */
class RetraitScellesEcranTest extends TestCase
{
    use DatabaseTransactions;
    use DecorDepuisAchats;

    private User $developpeur;

    protected function setUp(): void
    {
        parent::setUp();

        $this->monterLeDecor();
        Mail::fake();

        $this->developpeur = $this->userWithRole('developer');
    }

    // ------------------------------------------------------------------------
    //  ACCÈS
    // ------------------------------------------------------------------------

    public function test_un_compte_sans_le_role_developer_est_refuse_partout(): void
    {
        $this->acheter($this->delegueA, ['07242500001001' => 60]);
        $chargement = $this->chargementScanne(['07242500001001']);
        $corps = ['codes' => ['07242500001001'], 'mode' => 'chargement', 'motif' => 'Tentative sans le rôle developer.', 'attendu' => 1];

        $this->actingAs($this->gestionnaire);

        $this->get(route('developer.retrait-scelles'))->assertForbidden();
        $this->getJson(route('developer.retrait-scelles.chargements', ['q' => 'CHRG']))->assertForbidden();
        $this->getJson(route('developer.retrait-scelles.scelles', ['chargement' => (string) $chargement->id]))->assertForbidden();
        $this->get(route('developer.retrait-scelles.modele'))->assertForbidden();
        $this->postJson(route('developer.retrait-scelles.analyser'), $corps)->assertForbidden();
        $this->postJson(route('developer.retrait-scelles.executer'), $corps)->assertForbidden();

        // Et surtout : rien n'a été retiré.
        $this->assertCount(1, $this->codesDuChargement($chargement));
    }

    public function test_le_role_developer_ouvre_l_ecran(): void
    {
        $this->actingAs($this->developpeur)
            ->get(route('developer.retrait-scelles'))
            ->assertOk()
            ->assertSee('Retrait de scellés')
            ->assertSee('Télécharger le modèle');
    }

    // ------------------------------------------------------------------------
    //  PARCOURS
    // ------------------------------------------------------------------------

    public function test_la_recherche_retrouve_un_chargement_meme_sans_ses_tirets(): void
    {
        $this->acheter($this->delegueA, ['07242500001011' => 60, '07242500001012' => 40]);
        $chargement = $this->chargementScanne(['07242500001011', '07242500001012']);
        $chargement->update(['reference' => 'CHRG-99-00001234-19-80']);

        // Le support recopie souvent la référence en perdant un tiret.
        $reponse = $this->actingAs($this->developpeur)
            ->getJson(route('developer.retrait-scelles.chargements', ['q' => 'CHRG-9900001234']))
            ->assertOk();

        $trouve = collect($reponse->json('chargements'))->firstWhere('reference', 'CHRG-99-00001234-19-80');
        $this->assertNotNull($trouve);
        $this->assertSame(2, $trouve['sacs']);
        $this->assertEquals(100, $trouve['poids']);
    }

    public function test_les_scelles_d_un_chargement_sont_listes_avec_leur_achat(): void
    {
        $achat = $this->acheter($this->delegueA, ['07242500001021' => 60, '07242500001022' => 40]);
        $chargement = $this->chargementScanne(['07242500001021', '07242500001022']);

        $scelles = $this->actingAs($this->developpeur)
            ->getJson(route('developer.retrait-scelles.scelles', ['chargement' => (string) $chargement->id]))
            ->assertOk()
            ->json('scelles');

        $this->assertSame(['07242500001021', '07242500001022'], array_column($scelles, 'code'));
        $this->assertEquals(60, $scelles[0]['poids']);
        $this->assertSame($achat->reference, $scelles[0]['achat']);
    }

    public function test_le_modele_excel_se_telecharge_et_se_relit(): void
    {
        $reponse = $this->actingAs($this->developpeur)->get(route('developer.retrait-scelles.modele'))->assertOk();

        $chemin = tempnam(sys_get_temp_dir(), 'modele') . '.xlsx';
        file_put_contents($chemin, $reponse->streamedContent());
        $feuille = IOFactory::load($chemin)->getActiveSheet();
        @unlink($chemin);

        $this->assertStringContainsString('scellé', $feuille->getCell('A1')->getValue());
        // Le code d'exemple garde son zéro de tête : il est écrit en texte.
        $this->assertSame('06242500230929', $feuille->getCell('A4')->getValue());

        // Et le modèle, rempli puis déposé, est compris par l'import.
        $this->assertSame(
            ['10242500105067', '10242500104907', '06242500230929'],
            $this->deposer($this->classeur([
                ['Numero de scellé', 'Poids net (kg) — facultatif'],
                ['10242500105067', 57],
                ['10242500104907', 29],
                ['06242500230929', 56],
            ]))->json('codes')
        );
    }

    public function test_le_fichier_du_support_est_lu_dans_la_bonne_colonne(): void
    {
        // La mise en page réelle : matricule, code planteur à 14 caractères, puis
        // le scellé — précédé d'une espace, ou saisi en nombre (zéro de tête perdu).
        $reponse = $this->deposer($this->classeur([
            ['Matricule CCC definitif ou provisoir', 'Code planteur (14 caractères)', 'Nom planteur', 'Poids net (kg)', 'Numero de scellé'],
            [10150705233, '902002000I4308', 'BAZONGO ADAMA', 57, ' 10242500105067'],
            [10150705880, '90200200014181', 'DAH PARFAIT', 29, ' 10242500104907'],
            ['0Z31L749514', '902002000C1873', 'KAMBOU LISSOUONTE', 56, 6242500230929],
            [null, null, null, null, null],
            [10150705880, '90200200014181', 'DAH PARFAIT', 29, ' 10242500104907'],
        ], [1 => [1 => true], 2 => [1 => true]]));

        $reponse->assertOk();
        $this->assertSame('Numero de scellé', $reponse->json('colonne'));
        $this->assertSame(['10242500105067', '10242500104907', '06242500230929'], $reponse->json('codes'));
    }

    public function test_analyser_n_ecrit_rien_puis_executer_applique_et_previent(): void
    {
        $this->acheter($this->delegueA, ['07242500001031' => 60, '07242500001032' => 40]);
        $chargement = $this->chargementScanne(['07242500001031', '07242500001032']);
        $corps = ['codes' => ['07242500001031'], 'mode' => 'chargement', 'chargement_id' => (string) $chargement->id];

        $this->actingAs($this->developpeur);

        $analyse = $this->postJson(route('developer.retrait-scelles.analyser'), $corps)->assertOk()->json('analyse');
        $this->assertSame(1, $analyse['resume']['ok']);
        $this->assertCount(2, $this->codesDuChargement($chargement));

        // Sans motif : refus, et toujours rien d'écrit.
        $this->postJson(route('developer.retrait-scelles.executer'), $corps + ['attendu' => 1])
            ->assertStatus(422)
            ->assertJsonValidationErrors('motif');
        $this->assertCount(2, $this->codesDuChargement($chargement));

        $resultat = $this->postJson(route('developer.retrait-scelles.executer'), $corps + [
            'attendu' => $analyse['resume']['ok'],
            'motif' => 'Camion parti sans ce sac (ticket support 4521).',
        ])->assertOk()->json();

        $this->assertTrue($resultat['success']);
        $this->assertSame(['07242500001032'], $this->codesDuChargement($chargement));
        $this->assertEquals(40, $chargement->fresh()->load_quantity);

        $journal = SealedRemoval::findOrFail($resultat['retrait_id']);
        $this->assertSame((string) $this->developpeur->id, (string) $journal->user_id);
        $this->assertStringContainsString('ticket support 4521', $journal->reason);
        Mail::assertSent(RetraitScellesMail::class);

        // L'opération apparaît dans le journal de l'écran.
        $this->get(route('developer.retrait-scelles'))->assertOk()->assertSee('ticket support 4521');
    }

    public function test_un_etat_qui_a_change_depuis_l_apercu_est_refuse_proprement(): void
    {
        $this->acheter($this->delegueA, ['07242500001041' => 60]);
        $chargement = $this->chargementScanne(['07242500001041']);

        $this->actingAs($this->developpeur)
            ->postJson(route('developer.retrait-scelles.executer'), [
                'codes' => ['07242500001041'],
                'mode' => 'chargement',
                'attendu' => 5,
                'motif' => 'Camion parti sans ce sac.',
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertCount(1, $this->codesDuChargement($chargement));
    }

    // ------------------------------------------------------------------------

    /**
     * Un classeur .xlsx temporaire. $enTexte[ligne][colonne] force une cellule
     * en texte (indices à partir de 0).
     */
    private function classeur(array $lignes, array $enTexte = []): UploadedFile
    {
        $classeur = new Spreadsheet();
        $feuille = $classeur->getActiveSheet();

        foreach ($lignes as $l => $ligne) {
            foreach ($ligne as $c => $valeur) {
                if ($valeur === null) {
                    continue;
                }
                $cellule = $feuille->getCellByColumnAndRow($c + 1, $l + 1);
                if (is_string($valeur) || isset($enTexte[$l][$c])) {
                    $cellule->setValueExplicit((string) $valeur, DataType::TYPE_STRING);
                } else {
                    $cellule->setValue($valeur);
                }
            }
        }

        $chemin = tempnam(sys_get_temp_dir(), 'scelles') . '.xlsx';
        (new Xlsx($classeur))->save($chemin);

        return new UploadedFile($chemin, 'SCELLE A RETIRER.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function deposer(UploadedFile $fichier)
    {
        return $this->actingAs($this->developpeur)
            ->post(route('developer.retrait-scelles.fichier'), ['fichier' => $fichier], ['Accept' => 'application/json']);
    }
}
