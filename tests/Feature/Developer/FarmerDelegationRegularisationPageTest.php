<?php

namespace Tests\Feature\Developer;

use App\Console\Commands\CompleterDelegationsProducteurs;
use App\Models\Delegation;
use App\Models\Farmer;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use ZipArchive;

/**
 * L'écran /developer/delegations-producteurs lance farmers:completer-delegations,
 * qui ÉCRIT farmers.delegation, puis montre et exporte le journal des
 * producteurs régularisés.
 *
 * Ce qui est vérifié, par ordre d'importance :
 *
 *   1. personne d'autre qu'un développeur n'atteint l'écran, ni l'export ;
 *   2. la simulation (mode par défaut) ne modifie RIEN, ni producteur ni journal ;
 *   3. aucune écriture sans la phrase de confirmation (Artisan::call() saute la
 *      question posée en console : la phrase est la seule confirmation humaine) ;
 *   4. une écriture remplit le journal, avec le compte qui l'a lancée, et
 *      l'export Excel contient bien ces producteurs.
 */
class FarmerDelegationRegularisationPageTest extends TestCase
{
    use DatabaseTransactions;

    /** CSV de sauvegarde présents avant le test, pour ne supprimer que les nôtres. */
    private array $sauvegardesAvant = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->sauvegardesAvant = $this->sauvegardes();

        Delegation::factory()->create(['identifier' => '02', 'delegation_name' => 'ABIDJAN']);
    }

    protected function tearDown(): void
    {
        // La commande laisse un CSV sur disque à chaque écriture : DatabaseTransactions
        // n'annule pas les fichiers, on les retire nous-mêmes.
        foreach (array_diff($this->sauvegardes(), $this->sauvegardesAvant) as $csv) {
            unlink($csv);
        }
        parent::tearDown();
    }

    private function sauvegardes(): array
    {
        return glob(storage_path('app/relocalisations/delegations_*.csv')) ?: [];
    }

    private function developpeur(): User
    {
        $user = User::factory()->create(['is_active' => 1]);
        $role = Role::firstOrCreate(['name' => 'developer']);

        // Pivot maison role_user (pas Spatie), comme dans LoginTest.
        DB::table('role_user')->insert([
            'role_id' => $role->id,
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user->fresh();
    }

    /** Un producteur KYC 1 sans DR, dont le matricule 02… désigne ABIDJAN. */
    private function producteurSansDr(): Farmer
    {
        return Farmer::factory()->create([
            'identifier' => '02990000001',
            'kyc' => '1',
            'delegation' => null,
            'departement' => null,
            'lastname' => 'KOUAME',
            'firstname' => 'Ama',
        ]);
    }

    /** Lance la commande depuis l'écran, ciblée sur notre seul producteur. */
    private function lancer(User $qui, array $champs = [])
    {
        return $this->actingAs($qui)->postJson(route('developer.delegations-producteurs.run'), array_merge([
            'kyc' => ['0', '1'],
            'matricules' => '02990000001',
        ], $champs));
    }

    /** @test */
    public function un_compte_sans_role_developpeur_n_atteint_ni_l_ecran_ni_l_export(): void
    {
        $simple = User::factory()->create(['is_active' => 1]);

        $this->actingAs($simple)->get(route('developer.delegations-producteurs'))->assertForbidden();
        $this->actingAs($simple)->get(route('developer.delegations-producteurs.export'))->assertForbidden();
        $this->actingAs($simple)->postJson(route('developer.delegations-producteurs.run'))->assertForbidden();
    }

    /** @test */
    public function un_visiteur_non_connecte_est_renvoye_a_la_connexion(): void
    {
        $this->get(route('developer.delegations-producteurs'))->assertRedirect();
    }

    /** @test */
    public function l_ecran_s_affiche_pour_un_developpeur(): void
    {
        $this->actingAs($this->developpeur())
            ->get(route('developer.delegations-producteurs'))
            ->assertOk()
            ->assertSee('Délégations des producteurs')
            ->assertSee('REGULARISER');
    }

    /** @test */
    public function la_simulation_rend_le_rapport_sans_rien_modifier(): void
    {
        $farmer = $this->producteurSansDr();

        $reponse = $this->lancer($this->developpeur())
            ->assertOk()
            ->assertJson(['success' => true, 'applique' => false, 'lot' => null]);

        $this->assertStringContainsString('1 a modifier', $reponse->json('sortie'));
        $this->assertNull($farmer->fresh()->delegation);
        $this->assertSame(0, DB::table('farmer_delegation_regularisations')->where('identifier', '02990000001')->count());
    }

    /** @test */
    public function aucune_ecriture_sans_la_phrase_de_confirmation(): void
    {
        $farmer = $this->producteurSansDr();

        $this->lancer($this->developpeur(), ['appliquer' => true, 'confirmation' => 'oui'])
            ->assertStatus(422);

        $this->assertNull($farmer->fresh()->delegation);
    }

    /** @test */
    public function un_statut_kyc_inconnu_est_refuse_avant_la_commande(): void
    {
        // La liste blanche : rien d'autre que '0', '1', '-1', '-2' n'atteint la commande.
        $this->lancer($this->developpeur(), ['kyc' => ['0; DROP TABLE farmers']])
            ->assertStatus(422);
    }

    /** @test */
    public function l_ecriture_remplit_la_dr_et_le_journal_puis_l_ecran_et_l_excel_les_montrent(): void
    {
        $farmer = $this->producteurSansDr();
        $dev = $this->developpeur();

        $this->lancer($dev)->assertOk(); // la simulation, préalable obligatoire
        $reponse = $this->lancer($dev, ['appliquer' => true, 'confirmation' => 'REGULARISER'])
            ->assertOk()
            ->assertJson(['success' => true, 'applique' => true])
            ->assertJsonPath('lot.producteurs', 1);

        $this->assertSame('ABIDJAN', $farmer->fresh()->delegation);

        $lot = $reponse->json('lot.id');
        $ligne = DB::table('farmer_delegation_regularisations')->where('lot', $lot)->first();
        $this->assertSame((string) $dev->id, $ligne->user_id);

        // Le suivi : l'écran filtré sur ce lot montre le producteur.
        $this->actingAs($dev)
            ->get(route('developer.delegations-producteurs', ['lot' => $lot]))
            ->assertOk()
            ->assertSee('02990000001')
            ->assertSee('KOUAME Ama');

        // Le rapport : le fichier Excel du lot contient le matricule et le nom.
        $export = $this->actingAs($dev)->get(route('developer.delegations-producteurs.export', ['lot' => $lot]));
        $export->assertOk();
        $this->assertStringContainsString('.xlsx', $export->headers->get('content-disposition'));

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($export->baseResponse->getFile()->getPathname()) === true);
        $contenu = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        $this->assertStringContainsString('02990000001', $contenu);
        $this->assertStringContainsString('KOUAME Ama', $contenu);
        $this->assertStringContainsString('ABIDJAN', $contenu);

        @unlink($export->baseResponse->getFile()->getPathname());
    }

    /**
     * ⚠️ Sous SQL Server, `lot` est un uniqueidentifier : y comparer « abc »
     * lève une erreur de conversion, donc une 500. MySQL ne dit rien — ce test
     * vérifie que la validation arrête la valeur AVANT la requête.
     */
    /** @test */
    public function un_lot_qui_n_est_pas_un_uuid_est_refuse_sur_l_ecran_et_l_export(): void
    {
        $dev = $this->developpeur();

        $this->actingAs($dev)->get(route('developer.delegations-producteurs', ['lot' => 'abc']))->assertStatus(422);
        $this->actingAs($dev)->get(route('developer.delegations-producteurs.export', ['lot' => 'abc/../x']))->assertStatus(422);
    }

    /** @test */
    public function on_ne_peut_pas_ecrire_sans_avoir_simule_ces_parametres_exacts(): void
    {
        $farmer = $this->producteurSansDr();
        $dev = $this->developpeur();
        $ecrire = ['appliquer' => true, 'confirmation' => 'REGULARISER'];

        // 1. Aucune simulation : refus.
        $this->lancer($dev, $ecrire)->assertStatus(422);

        // 2. Simulation sur KYC 0/1, puis écriture en ajoutant -2 : refus.
        $this->lancer($dev)->assertOk();
        $this->lancer($dev, $ecrire + ['kyc' => ['0', '1', '-2']])->assertStatus(422);
        $this->assertNull($farmer->fresh()->delegation);

        // 3. Même périmètre, cases cochées dans un autre ordre : accepté.
        $this->lancer($dev)->assertOk();
        $this->lancer($dev, $ecrire + ['kyc' => ['1', '0']])->assertOk()->assertJson(['applique' => true]);
        $this->assertSame('ABIDJAN', $farmer->fresh()->delegation);

        // 4. Une simulation ne vaut que pour UNE écriture.
        $this->lancer($dev, $ecrire)->assertStatus(422);
    }

    /**
     * Un matricule non numérique est refusé, jamais retiré en silence : seul
     * dans la liste, son retrait la viderait, et une liste vide veut dire
     * « tous les producteurs sans DR ». La réponse doit aussi nommer la valeur,
     * pour que l'utilisateur sache quoi corriger.
     *
     * @test
     */
    public function un_matricule_invalide_est_refuse_au_lieu_d_elargir_le_perimetre(): void
    {
        $farmer = $this->producteurSansDr();
        $dev = $this->developpeur();

        foreach (['FRMAB12346', '02990000001, FRMAB12346'] as $saisie) {
            $reponse = $this->lancer($dev, ['matricules' => $saisie])->assertStatus(422);

            $this->assertStringContainsString('FRMAB12346', $reponse->json('message'));
        }

        // La simulation refusée n'a rien armé : l'écriture reste impossible.
        $this->lancer($dev, ['matricules' => 'FRMAB12346', 'appliquer' => true, 'confirmation' => 'REGULARISER'])
            ->assertStatus(422);
        $this->assertNull($farmer->fresh()->delegation);
    }

    /**
     * Une écriture bloquée par le verrou n'est pas un succès : avant le
     * correctif, l'écran affichait « Écriture terminée » sans rien avoir écrit.
     *
     * @test
     */
    public function une_ecriture_bloquee_par_le_verrou_n_est_pas_annoncee_comme_reussie(): void
    {
        $farmer = $this->producteurSansDr();
        $dev = $this->developpeur();
        $this->lancer($dev)->assertOk();

        // On prend le verrou à la place d'une autre écriture en cours.
        $verrou = Cache::lock(CompleterDelegationsProducteurs::VERROU, 60);
        $this->assertTrue($verrou->get());

        try {
            $this->lancer($dev, ['appliquer' => true, 'confirmation' => 'REGULARISER'])
                ->assertStatus(409)
                ->assertJson(['success' => false, 'applique' => false, 'code_sortie' => 1])
                ->assertJsonPath('message', 'Une autre ecriture est deja en cours : rien n a ete modifie. Reessayer quand elle sera terminee.');
        } finally {
            $verrou->release();
        }

        $this->assertNull($farmer->fresh()->delegation);
        $this->assertSame(0, DB::table('farmer_delegation_regularisations')->where('identifier', '02990000001')->count());
    }

    /** @test */
    public function l_export_ne_laisse_pas_de_fichier_vide_dans_le_dossier_temporaire(): void
    {
        $dev = $this->developpeur();
        $orphelins = function () {
            // tempnam() crée « dr-XXXX » (« dr-XXXX.tmp » sous Windows) : on compte
            // tout ce qui commence par dr- et n'est pas le classeur lui-même.
            return array_filter(glob(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dr-*') ?: [], function ($f) {
                return substr($f, -5) !== '.xlsx';
            });
        };
        $avant = count($orphelins());

        $export = $this->actingAs($dev)->get(route('developer.delegations-producteurs.export'));
        $export->assertOk();
        @unlink($export->baseResponse->getFile()->getPathname());

        $this->assertCount($avant, $orphelins());
    }
}
