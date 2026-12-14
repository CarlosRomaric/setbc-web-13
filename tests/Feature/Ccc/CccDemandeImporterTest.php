<?php

namespace Tests\Feature\Ccc;

use App\Models\Agribusiness;
use App\Models\AgribusinessSign;
use App\Models\CccAgrementState;
use App\Models\CccLocalisation;
use App\Models\Delegation;
use App\Models\Departement;
use App\Services\Ccc\CccAgrementMirrorSync;
use App\Services\Ccc\CccDemandeBuilder;
use App\Services\Ccc\CccDemandeImporter;
use App\Services\Ccc\CccContactNormalizer;
use App\Services\Ccc\CccDocumentStore;
use App\Services\Signup\CooperativeSignupService;
use App\Services\Signup\DemandeCooperative;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeCccDocumentFetcher;
use Tests\Support\FakeCccReader;
use Tests\TestCase;

/**
 * ============================================================================
 *  DE L'AGRÉMENT APPROUVÉ À LA DEMANDE DE CRÉATION
 * ============================================================================
 *
 * Le parcours complet, avec un faux référentiel et un faux partage de documents :
 * ni VPN, ni SQL Server, ni réseau.
 *
 * Deux familles de propriétés sont vérifiées ici :
 *
 *   - ce qui DOIT être produit : une demande identique à celle qu'un humain
 *     aurait déposée, tracée comme venant du Conseil ;
 *   - ce qui doit être REFUSÉ, et surtout de quelle manière. La distinction
 *     entre un refus définitif (rien à espérer) et un refus temporaire (la
 *     coopérative reste dans la file et sera reprise) est le mécanisme qui
 *     permet d'activer la reprise avant que toutes les correspondances de
 *     départements ne soient calibrées.
 */
class CccDemandeImporterTest extends TestCase
{
    use DatabaseTransactions;

    /** @var FakeCccReader */
    private $reader;

    /** @var FakeCccDocumentFetcher */
    private $fetcher;

    /** @var CccDemandeImporter */
    private $importeur;

    /** @var CccAgrementMirrorSync */
    private $sync;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        // La suite ne sort jamais sur le réseau : ni Panelys, ni serveur de mail.
        config(['ccc.verifier_push' => false]);

        Delegation::factory()->create(['identifier' => '07']);

        // `departements.region_id` porte une clé étrangère : il faut une région.
        $regionId = DB::table('regions')->insertGetId([
            'name' => 'REGION DE TEST',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $departement = Departement::create([
            'name' => 'DIVO',
            'delegation_id' => '07',
            'code_ccc' => '20',
            'region_id' => $regionId,
        ]);

        // La correspondance de département, telle que la calibration l'établit.
        CccLocalisation::create([
            'code_depart' => '07001',
            'departement_id' => $departement->id,
            'delegation_identifier' => '07',
            'occurrences' => 40,
            'confiance' => 100,
        ]);

        $this->reader = new FakeCccReader();
        $this->fetcher = new FakeCccDocumentFetcher();

        $store = new CccDocumentStore($this->fetcher, 2048);

        $this->sync = new CccAgrementMirrorSync($this->reader);
        $this->importeur = new CccDemandeImporter(
            $this->reader,
            new CccDemandeBuilder(new CccContactNormalizer(), $store),
            $store,
            $this->app->make(CooperativeSignupService::class)
        );

    }

    /** Prépare une coopérative complète dont le Conseil a accordé l'agrément. */
    private function coopAgreee(string $codeOp = 'SC070965'): void
    {
        $this->reader->ajouterAgrementAccorde($codeOp)
            ->ajouterOperateur($codeOp)
            ->ajouterGerant($codeOp);

        $this->sync->rafraichir(2026);
    }

    private function importer(bool $simulation = false, int $limite = 20): array
    {
        return $this->importeur->importer(2026, $limite, $simulation);
    }

    // ------------------------------------------------------------------
    //  Le cas nominal
    // ------------------------------------------------------------------

    public function test_un_agrement_approuve_produit_une_demande_complete(): void
    {
        $this->coopAgreee();

        $resultat = $this->importer();

        $this->assertSame(['SC070965'], $resultat['creees']);

        $demande = AgribusinessSign::where('matricule', 'SC070965')->first();

        $this->assertNotNull($demande);
        $this->assertSame('COOPERATIVE DE TEST', $demande->name);
        $this->assertSame('CDT', $demande->sigle);
        $this->assertSame('0707070707', $demande->phone_pca);
        $this->assertSame('0505050505', $demande->phone);
        $this->assertSame('awa.traore@example.com', $demande->email);
        $this->assertSame('TRAORE', $demande->managerlastname);
        $this->assertSame('Awa', $demande->managerfistname);
        $this->assertSame('307', (string) $demande->producers_number);
    }

    /** La reprise CCC passe par EnvoiDemandePush : photoPieceIdentite part en String (DTO PUSH). */
    public function test_la_reprise_envoie_a_push_photo_piece_identite_en_chaine(): void
    {
        config(['panelys-push.host' => 'https://push.test']);
        $this->app->bind(\App\Services\Signup\EnvoiDemandePush::class, function () {
            return new class extends \App\Services\Signup\EnvoiDemandePush {
                protected function jeton()
                {
                    return 'jeton-de-test';
                }
            };
        });
        \Illuminate\Support\Facades\Http::fake([
            'https://push.test/api/initCoopCreation' => \Illuminate\Support\Facades\Http::response(['status' => true]),
        ]);

        $this->coopAgreee();
        $this->assertSame(['SC070965'], $this->importer()['creees']);

        \Illuminate\Support\Facades\Http::assertSent(function (\Illuminate\Http\Client\Request $request) {
            if ($request->url() !== 'https://push.test/api/initCoopCreation') {
                return false;
            }
            $corps = json_decode($request->body(), true);
            $this->assertCount(23, $corps);
            foreach ($corps as $cle => $valeur) {
                $this->assertIsString($valeur, "Champ {$cle} non String");
            }
            $piece = json_decode($corps['photoPieceIdentite'], true);
            $this->assertSame(JSON_ERROR_NONE, json_last_error());
            $this->assertSame(['pca', 'gerant'], array_keys($piece));

            return $corps['matriculeCooperative'] === 'SC070965'
                && strpos($piece['gerant']['recto'], url('/storage').'/') === 0;
        });
    }

    /** Le nom et les prénoms du PCA viennent d'un champ unique, découpé. */
    public function test_le_representant_est_decoupe_en_nom_et_prenoms(): void
    {
        $this->coopAgreee();
        $this->importer();

        $demande = AgribusinessSign::where('matricule', 'SC070965')->first();

        $this->assertSame('KOUASSI', $demande->name_pca);
        $this->assertSame('Jean Baptiste', $demande->firstname_pca);
    }

    /**
     * L'email du PCA n'existe nulle part chez le Conseil : il est fabriqué, sur
     * un domaine non routable, et doit différer de celui du gérant.
     */
    public function test_l_email_du_pca_est_fabrique_et_distinct(): void
    {
        $this->coopAgreee();
        $this->importer();

        $demande = AgribusinessSign::where('matricule', 'SC070965')->first();

        $this->assertSame('pca.sc070965@cooperatives.setbc.invalid', $demande->email_pca);
        $this->assertNotSame($demande->email, $demande->email_pca);
    }

    public function test_la_demande_est_tracee_comme_venant_du_conseil(): void
    {
        $this->coopAgreee();
        $this->importer();

        $demande = AgribusinessSign::where('matricule', 'SC070965')->first();

        $this->assertSame(DemandeCooperative::ORIGINE_CCC, $demande->origine);
        $this->assertSame('2026-SC070965-2025', $demande->ccc_agrement_id);
    }

    public function test_les_pieces_sont_rangees_sur_le_disque_public(): void
    {
        $this->coopAgreee();
        $this->importer();

        $demande = AgribusinessSign::where('matricule', 'SC070965')->first();

        foreach ([
            $demande->photo_commercial_register,
            $demande->photo_dfe,
            $demande->picture_front_identity_document_pca,
            $demande->portrait_photo_manager,
            $demande->picture_front_identity_document_manager,
        ] as $chemin) {
            $this->assertNotSame('', $chemin);
            Storage::disk('public')->assertExists($chemin);
        }
    }

    public function test_la_ligne_du_miroir_passe_a_creee(): void
    {
        $this->coopAgreee();
        $this->importer();

        $ligne = CccAgrementState::first();

        $this->assertSame(CccAgrementState::ETAT_CREEE, $ligne->etat);
        $this->assertNotNull($ligne->traite_le);
        $this->assertNotNull($ligne->agribusiness_sign_id);
    }

    public function test_un_second_passage_ne_cree_pas_de_doublon(): void
    {
        $this->coopAgreee();
        $this->importer();

        $this->sync->rafraichir(2026);
        $resultat = $this->importer();

        $this->assertSame([], $resultat['creees']);
        $this->assertSame(1, AgribusinessSign::where('matricule', 'SC070965')->count());
    }

    // ------------------------------------------------------------------
    //  Le mode à blanc
    // ------------------------------------------------------------------

    /**
     * Le mode à blanc va au bout de tous les contrôles — c'est ce qui rend son
     * rapport crédible — mais ne laisse aucune trace, ni en base ni sur disque.
     */
    public function test_le_mode_a_blanc_n_ecrit_nulle_part(): void
    {
        $this->coopAgreee();

        $resultat = $this->importer(true);

        $this->assertSame(['SC070965'], $resultat['creees'], 'Le rapport doit annoncer ce qui serait créé.');
        $this->assertSame(0, AgribusinessSign::where('matricule', 'SC070965')->count());
        $this->assertSame(CccAgrementState::ETAT_CANDIDAT, CccAgrementState::first()->etat);
        $this->assertEmpty(Storage::disk('public')->allFiles(), 'Aucun fichier ne doit rester.');
    }

    // ------------------------------------------------------------------
    //  Les refus DÉFINITIFS — il n'y a rien à espérer d'un passage ultérieur
    // ------------------------------------------------------------------

    public function test_une_cooperative_deja_creee_est_ecartee_definitivement(): void
    {
        Agribusiness::factory()->create(['reference' => 'SC070965']);
        $this->coopAgreee();

        $resultat = $this->importer();

        $this->assertSame([], $resultat['creees']);
        $this->assertSame(1, $resultat['motifs']['deja_cooperative']);

        $ligne = CccAgrementState::first();
        $this->assertSame(CccAgrementState::ETAT_IGNORE, $ligne->etat);
        $this->assertNotNull($ligne->traite_le, 'Un refus définitif sort la ligne de la file.');
    }

    /**
     * Les traiteurs et exportateurs portent des codes en « T… » : ils ne peuvent
     * pas satisfaire « SC + 6 chiffres ». Le filtre « coopératives seulement »
     * est donc déjà contenu dans la règle du formulaire.
     */
    public function test_un_matricule_de_traiteur_est_ecarte_definitivement(): void
    {
        $this->reader->ajouterAgrementAccorde('T1200022')
            ->ajouterOperateur('T1200022')
            ->ajouterGerant('T1200022');
        $this->sync->rafraichir(2026);

        $resultat = $this->importer();

        $this->assertSame([], $resultat['creees']);
        $this->assertSame(1, $resultat['motifs']['matricule_hors_format']);
        $this->assertNotNull(CccAgrementState::first()->traite_le);
    }

    // ------------------------------------------------------------------
    //  Les refus TEMPORAIRES — la coopérative reste dans la file
    // ------------------------------------------------------------------

    /**
     * ⚠️ La propriété qui permet de mettre en service progressivement.
     *
     * Un département pas encore calibré n'élimine pas la coopérative : elle
     * reste candidate, et sera reprise toute seule dès que la correspondance
     * sera renseignée. Rien n'est à rejouer à la main.
     */
    public function test_un_departement_non_calibre_laisse_la_cooperative_dans_la_file(): void
    {
        $this->reader->ajouterAgrementAccorde('SC070965')
            ->ajouterOperateur('SC070965', ['CODE_DEPART' => '99999'])
            ->ajouterGerant('SC070965');
        $this->sync->rafraichir(2026);

        $resultat = $this->importer();

        $this->assertSame([], $resultat['creees']);
        $this->assertSame(1, $resultat['motifs']['departement_inconnu']);

        $ligne = CccAgrementState::first();
        $this->assertSame(CccAgrementState::ETAT_CANDIDAT, $ligne->etat, 'La ligne doit rester dans la file.');
        $this->assertNull($ligne->traite_le);

        // Une fois la correspondance renseignée, le passage suivant la reprend.
        CccLocalisation::create([
            'code_depart' => '99999',
            'departement_id' => Departement::first()->id,
            'delegation_identifier' => '07',
        ]);

        $this->rebatirImporteur();

        $this->assertSame(['SC070965'], $this->importer()['creees']);
    }

    public function test_un_document_indisponible_laisse_la_cooperative_dans_la_file(): void
    {
        $this->coopAgreee();
        $this->fetcher->disponible = false;

        $resultat = $this->importer();

        $this->assertSame([], $resultat['creees']);
        $this->assertSame(1, $resultat['motifs']['documents_indisponibles']);
        $this->assertSame(CccAgrementState::ETAT_CANDIDAT, CccAgrementState::first()->etat);

        // Le partage revient : la coopérative est reprise sans intervention.
        $this->fetcher->disponible = true;

        $this->assertSame(['SC070965'], $this->importer()['creees']);
    }

    public function test_un_telephone_illisible_ecarte_la_cooperative(): void
    {
        // Ancien numéro à huit chiffres : on refuse de deviner son préfixe.
        $this->reader->ajouterAgrementAccorde('SC070965')
            ->ajouterOperateur('SC070965', ['CONTACT' => '07070707'])
            ->ajouterGerant('SC070965');
        $this->sync->rafraichir(2026);

        $resultat = $this->importer();

        $this->assertSame(1, $resultat['motifs']['telephone_pca_invalide']);
        $this->assertSame(0, AgribusinessSign::where('matricule', 'SC070965')->count());
    }

    public function test_un_gerant_sans_email_ecarte_la_cooperative(): void
    {
        // L'email du gérant reçoit vraiment les identifiants à la validation :
        // un substitut fabriqué laisserait la coopérative sans accès.
        $this->reader->ajouterAgrementAccorde('SC070965')
            ->ajouterOperateur('SC070965')
            ->ajouterGerant('SC070965', ['email' => '']);
        $this->sync->rafraichir(2026);

        $this->assertSame(1, $this->importer()['motifs']['email_gerant_manquant']);
    }

    public function test_deux_gerants_egalement_plausibles_ecartent_la_cooperative(): void
    {
        $this->reader->ajouterAgrementAccorde('SC070965')
            ->ajouterOperateur('SC070965')
            ->ajouterGerant('SC070965', ['gerant_ID' => 'A', 'date_lien' => '2026-01-15'])
            ->ajouterGerant('SC070965', ['gerant_ID' => 'B', 'date_lien' => '2026-01-15']);
        $this->sync->rafraichir(2026);

        $resultat = $this->importer();

        $this->assertSame(1, $resultat['motifs']['gerants_multiples']);
        $this->assertSame(0, AgribusinessSign::where('matricule', 'SC070965')->count());
    }

    public function test_le_gerant_le_plus_recent_l_emporte_quand_les_dates_different(): void
    {
        $this->reader->ajouterAgrementAccorde('SC070965')
            ->ajouterOperateur('SC070965')
            ->ajouterGerant('SC070965', ['NOM_gerant' => 'ANCIEN', 'date_lien' => '2025-01-15'])
            ->ajouterGerant('SC070965', ['NOM_gerant' => 'RECENT', 'date_lien' => '2026-06-01']);
        $this->sync->rafraichir(2026);

        $this->importer();

        $this->assertSame('RECENT', AgribusinessSign::where('matricule', 'SC070965')->first()->managerlastname);
    }

    /** Aucun fichier ne doit rester quand la coopérative est finalement écartée. */
    public function test_les_fichiers_sont_effaces_quand_la_demande_echoue(): void
    {
        // Les documents de l'opérateur passent, mais le gérant n'a pas d'email :
        // l'échec survient APRÈS l'écriture de plusieurs fichiers.
        $this->reader->ajouterAgrementAccorde('SC070965')
            ->ajouterOperateur('SC070965')
            ->ajouterGerant('SC070965', ['email' => 'invalide']);
        $this->sync->rafraichir(2026);

        $this->importer();

        $this->assertEmpty(Storage::disk('public')->allFiles(), 'Aucun fichier orphelin ne doit subsister.');
    }

    // ------------------------------------------------------------------
    //  Justificatifs en plusieurs pages
    // ------------------------------------------------------------------

    /** Prépare une coopérative dont le Conseil a scanné le RC et le DFE en plusieurs images. */
    private function coopAvecPages(array $surcharges): void
    {
        $this->reader->ajouterAgrementAccorde('SC070965')
            ->ajouterOperateur('SC070965', $surcharges + [
                'chem_rc' => 'rc-1.jpg',
                'chem_rc2' => 'rc-2.jpg',
                'chem_dfe' => 'dfe-1.jpg',
                'chem_dfe1' => 'dfe-2.jpg',
                'chem_dfe2' => 'dfe-3.jpg',
            ])
            ->ajouterGerant('SC070965');
        $this->sync->rafraichir(2026);
    }

    private function nombreDePages(string $chemin): int
    {
        return preg_match_all('#/Type\s*/Page(?!s)#', Storage::disk('public')->get($chemin));
    }

    public function test_les_pages_du_dfe_et_du_rc_sont_reunies_dans_un_seul_pdf(): void
    {
        $this->coopAvecPages([]);

        $this->assertSame(['SC070965'], $this->importer()['creees']);

        $demande = AgribusinessSign::where('matricule', 'SC070965')->first();

        $this->assertStringEndsWith('.pdf', $demande->photo_dfe);
        $this->assertStringStartsWith('%PDF-', Storage::disk('public')->get($demande->photo_dfe));
        $this->assertSame(3, $this->nombreDePages($demande->photo_dfe));

        $this->assertStringEndsWith('.pdf', $demande->photo_commercial_register);
        $this->assertSame(2, $this->nombreDePages($demande->photo_commercial_register));
    }

    public function test_les_colonnes_vides_ou_bouchees_ne_font_pas_de_page(): void
    {
        $this->coopAvecPages(['chem_dfe1' => '#####', 'chem_dfe2' => null]);

        $this->importer();

        $demande = AgribusinessSign::where('matricule', 'SC070965')->first();

        // Une seule vraie page : elle est rangée telle quelle, sans PDF fabriqué.
        $this->assertStringEndsWith('.png', $demande->photo_dfe);
    }

    public function test_une_meme_image_saisie_deux_fois_ne_fait_qu_une_page(): void
    {
        $this->coopAvecPages(['chem_dfe1' => 'dfe-1.jpg']);

        $this->importer();

        $demande = AgribusinessSign::where('matricule', 'SC070965')->first();

        $this->assertSame(2, $this->nombreDePages($demande->photo_dfe));
    }

    public function test_une_page_introuvable_ecarte_la_piece_entiere(): void
    {
        $this->coopAvecPages([]);
        $this->fetcher->introuvables = ['dfe-3.jpg'];

        $resultat = $this->importer();

        $this->assertSame([], $resultat['creees']);
        $this->assertSame('document_introuvable:photo_dfe', CccAgrementState::first()->motif);
        $this->assertEmpty(Storage::disk('public')->allFiles(), 'Le RC déjà assemblé doit être effacé.');
    }

    public function test_un_pdf_parmi_plusieurs_pages_ecarte_la_piece(): void
    {
        $this->coopAvecPages([]);
        $this->fetcher->enPdf = ['rc-2.jpg'];

        $this->importer();

        $this->assertSame('document_non_assemblable:photo_commercial_register', CccAgrementState::first()->motif);
    }

    // ------------------------------------------------------------------
    //  Volume et doublons
    // ------------------------------------------------------------------

    public function test_la_limite_par_passage_est_respectee(): void
    {
        foreach (['SC070001', 'SC070002', 'SC070003'] as $codeOp) {
            $this->reader->ajouterAgrementAccorde($codeOp)
                ->ajouterOperateur($codeOp, ['CONTACT' => '070707'.substr($codeOp, -4)])
                ->ajouterGerant($codeOp, [
                    'TELEPHONE' => '050505'.substr($codeOp, -4),
                    'email' => strtolower($codeOp).'@example.com',
                ]);
        }
        $this->sync->rafraichir(2026);

        $this->assertCount(2, $this->importer(false, 2)['creees']);
    }

    /**
     * ⚠️ (CODE_OP, CAM_CODE) n'est PAS unique chez le Conseil : une coopérative
     * qui redépose sa demande produit une seconde ligne d'agrément.
     */
    public function test_un_redepot_ne_produit_qu_une_seule_demande(): void
    {
        $this->reader->ajouterOperateur('SC070965')->ajouterGerant('SC070965');
        $this->reader->ajouterAgrementAccorde('SC070965', [
            'Agrement_id' => '2026-SC070965-2024',
            'camp_encours' => 2024,
            'DATE_demande' => '2026-01-01 10:00:00',
        ]);
        $this->reader->ajouterAgrementAccorde('SC070965', [
            'Agrement_id' => '2026-SC070965-2025',
            'camp_encours' => 2025,
            'DATE_demande' => '2026-08-01 10:00:00',
        ]);
        $this->sync->rafraichir(2026);

        $resultat = $this->importer();

        $this->assertSame(['SC070965'], $resultat['creees']);
        $this->assertSame(1, AgribusinessSign::where('matricule', 'SC070965')->count());

        // Le dépôt le plus ancien est sorti de la file pour de bon.
        $this->assertSame(
            CccAgrementState::ETAT_IGNORE,
            CccAgrementState::find('2026-SC070965-2024')->etat
        );
    }

    /** Reconstruit l'importeur pour que le builder relise les correspondances. */
    private function rebatirImporteur(): void
    {
        $store = new CccDocumentStore($this->fetcher, 2048);

        $this->importeur = new CccDemandeImporter(
            $this->reader,
            new CccDemandeBuilder(new CccContactNormalizer(), $store),
            $store,
            $this->app->make(CooperativeSignupService::class)
        );
    }
}
