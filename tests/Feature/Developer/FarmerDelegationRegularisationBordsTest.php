<?php

namespace Tests\Feature\Developer;

use App\Console\Commands\CompleterDelegationsProducteurs;
use App\Models\Delegation;
use App\Models\Departement;
use App\Models\Farmer;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Les CAS LIMITES de l'écran /developer/delegations-producteurs.
 *
 * FarmerDelegationRegularisationPageTest couvre le parcours normal. Ici, on
 * vérifie ce qu'un utilisateur fait sans le vouloir : coller depuis Excel (espaces
 * insécables, retours Windows), saisir une valeur vide, relancer après un refus.
 * Ces cas ne se voient pas en relisant le code : ils se voient en l'exécutant.
 *
 * Les matricules (`02990000001` et consorts) sont fictifs, et toutes les écritures
 * sont annulées en fin de test par DatabaseTransactions.
 */
class FarmerDelegationRegularisationBordsTest extends TestCase
{
    use DatabaseTransactions;

    private const CONFIRMATION = ['appliquer' => true, 'confirmation' => 'REGULARISER'];

    /** CSV de sauvegarde présents avant le test, pour ne supprimer que les nôtres. */
    private array $sauvegardesAvant = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->sauvegardesAvant = glob(storage_path('app/relocalisations/delegations_*.csv')) ?: [];

        Delegation::factory()->create(['identifier' => '02', 'delegation_name' => 'ABIDJAN']);
        Delegation::factory()->create(['identifier' => '07', 'delegation_name' => 'SAN PEDRO']);
        Departement::create(['name' => 'Lakota', 'delegation_id' => '07', 'code_ccc' => '45']);
    }

    protected function tearDown(): void
    {
        // La commande laisse un CSV à chaque écriture, et DatabaseTransactions
        // n'annule que la base : les fichiers sont à retirer à la main.
        foreach (array_diff(glob(storage_path('app/relocalisations/delegations_*.csv')) ?: [], $this->sauvegardesAvant) as $csv) {
            unlink($csv);
        }
        parent::tearDown();
    }

    private function developpeur(): User
    {
        $user = User::factory()->create(['is_active' => 1]);
        $role = Role::firstOrCreate(['name' => 'developer']);

        DB::table('role_user')->insert([
            'role_id' => $role->id,
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user->fresh();
    }

    private function producteur(string $matricule, ?string $delegation = null, array $autres = []): Farmer
    {
        return Farmer::factory()->create(array_merge([
            'identifier' => $matricule,
            'kyc' => '1',
            'delegation' => $delegation,
            'departement' => null,
            'agribusiness_id' => null,
        ], $autres));
    }

    private function lancer(User $qui, array $champs)
    {
        return $this->actingAs($qui)->postJson(route('developer.delegations-producteurs.run'), $champs);
    }

    /**
     * Excel colle des retours Windows (\r\n) et des tabulations : ce sont de vrais
     * séparateurs, le périmètre doit rester le même que saisi à la main.
     *
     * @test
     */
    public function un_collage_excel_avec_retours_windows_et_tabulations_est_compris(): void
    {
        $this->producteur('02990000001');
        $this->producteur('02990000002');

        $reponse = $this->lancer($this->developpeur(), ['matricules' => "02990000001\r\n02990000002\t02990000001;"])
            ->assertOk();

        $this->assertStringContainsString('2 producteurs examines', $reponse->json('sortie'));
    }

    /**
     * Excel et les pages web collent souvent une ESPACE INSÉCABLE (U+00A0), que
     * l'on ne distingue pas à l'œil. Elle ne doit ni élargir le périmètre, ni
     * produire une 500 : on attend une réponse lisible, en JSON valide.
     *
     * @test
     */
    public function une_espace_insecable_ou_un_accent_donne_une_reponse_lisible(): void
    {
        $dev = $this->developpeur();

        // Depuis Laravel 9, TrimStrings retire aussi les espaces Unicode en début
        // et fin de saisie (« 02990000001 » + espace insécable devient valide) :
        // seule une espace insécable AU MILIEU reste à refuser lisiblement.
        foreach (["02990\u{00A0}000001", "0299\u{00A0}0000001 02990000002", 'matricule-é'] as $saisie) {
            $reponse = $this->lancer($dev, ['matricules' => $saisie])->assertStatus(422);

            $this->assertStringContainsString('Matricules refusés', $reponse->json('message'));
        }
    }

    /**
     * Un message avec des centaines de valeurs invalides serait illisible : on en
     * montre 20, et les points de suspension disent qu'il y en a d'autres.
     *
     * @test
     */
    public function le_message_de_refus_reste_lisible_avec_beaucoup_de_valeurs(): void
    {
        $saisie = implode(' ', array_map(function ($n) {
            return 'X' . $n;
        }, range(1, 25)));

        $message = $this->lancer($this->developpeur(), ['matricules' => $saisie])
            ->assertStatus(422)
            ->json('message');

        $this->assertStringContainsString('X20', $message);
        $this->assertStringNotContainsString('X21', $message);
        $this->assertStringContainsString('…', $message);
    }

    /**
     * Un tableau à la place du texte, et un texte trop long, sont arrêtés par la
     * validation : ils n'atteignent ni preg_split ni la commande.
     *
     * @test
     */
    public function un_format_de_saisie_inattendu_est_refuse_par_la_validation(): void
    {
        $dev = $this->developpeur();

        $this->lancer($dev, ['matricules' => ['02990000001']])->assertStatus(422);
        $this->lancer($dev, ['matricules' => str_repeat('1', 20001)])->assertStatus(422);
    }

    /**
     * Un matricule inconnu n'est pas une erreur : la commande ne trouve personne.
     *
     * @test
     */
    public function un_matricule_inconnu_n_examine_personne(): void
    {
        $reponse = $this->lancer($this->developpeur(), ['matricules' => '02999999999'])->assertOk();

        $this->assertStringContainsString('0 producteurs examines', $reponse->json('sortie'));
    }

    /**
     * Une saisie refusée ne doit pas effacer une simulation valable : l'utilisateur
     * corrige sa faute de frappe et continue sans repartir de zéro.
     *
     * @test
     */
    public function une_saisie_refusee_ne_perd_pas_la_simulation_precedente(): void
    {
        $farmer = $this->producteur('02990000001');
        $dev = $this->developpeur();

        $this->lancer($dev, ['matricules' => '02990000001'])->assertOk();
        $this->lancer($dev, ['matricules' => 'FAUTE'])->assertStatus(422);

        $this->lancer($dev, ['matricules' => '02990000001'] + self::CONFIRMATION)->assertOk();
        $this->assertSame('ABIDJAN', $farmer->fresh()->delegation);
    }

    /**
     * Après un refus du verrou, l'écran grise « Écrire » : le serveur doit dire la
     * même chose. Une autre écriture vient de passer, il faut donc re-simuler.
     *
     * @test
     */
    public function apres_un_refus_du_verrou_il_faut_simuler_de_nouveau(): void
    {
        $farmer = $this->producteur('02990000001');
        $dev = $this->developpeur();
        $champs = ['matricules' => '02990000001'];

        $this->lancer($dev, $champs)->assertOk();

        $verrou = Cache::lock(CompleterDelegationsProducteurs::VERROU, 60);
        $this->assertTrue($verrou->get());

        try {
            $this->lancer($dev, $champs + self::CONFIRMATION)->assertStatus(409);
        } finally {
            $verrou->release();
        }

        $this->lancer($dev, $champs + self::CONFIRMATION)->assertStatus(422);
        $this->assertNull($farmer->fresh()->delegation);

        $this->lancer($dev, $champs)->assertOk();
        $this->lancer($dev, $champs + self::CONFIRMATION)->assertOk();
        $this->assertSame('ABIDJAN', $farmer->fresh()->delegation);
    }

    /**
     * Le parcours complet de la correction d'orthographe, vu de l'écran : la valeur
     * d'avant reste au journal (c'est elle qui permet de revenir en arrière), et la
     * règle s'affiche. Le nom officiel comporte une espace : « San-Pédro » doit le
     * retrouver malgré le tiret et l'accent.
     *
     * @test
     */
    public function la_correction_d_orthographe_est_journalisee_et_visible_a_l_ecran(): void
    {
        $farmer = $this->producteur('FRMAB12349', 'San-Pédro');
        $dev = $this->developpeur();
        $champs = ['hors_referentiel' => true];

        $this->lancer($dev, $champs)->assertOk();
        $lot = $this->lancer($dev, $champs + self::CONFIRMATION)->assertOk()->json('lot.id');

        $this->assertSame('SAN PEDRO', $farmer->fresh()->delegation);

        $ligne = DB::table('farmer_delegation_regularisations')->where('lot', $lot)->where('identifier', 'FRMAB12349')->first();
        $this->assertSame('San-Pédro', $ligne->delegation_avant);
        $this->assertSame('orthographe', $ligne->regle);

        $this->actingAs($dev)
            ->get(route('developer.delegations-producteurs', ['lot' => $lot]))
            ->assertOk()
            ->assertSee('orthographe');
    }

    /**
     * Une espace AU DÉBUT de la valeur : le producteur est hors référentiel pour la
     * base, mais son nom une fois nettoyé est exact.
     *
     * @test
     */
    public function une_dr_valide_precedee_d_une_espace_est_nettoyee_avec_hors_referentiel(): void
    {
        $farmer = $this->producteur('FRMAB12350', ' ABIDJAN');

        $this->artisan('farmers:completer-delegations', ['--appliquer' => true, '--hors-referentiel' => true])
            ->assertExitCode(0);

        $this->assertSame('ABIDJAN', $farmer->fresh()->delegation);
    }

    /**
     * Pré-enregistré (KYC -2) : son id EST son matricule. Le correctif ne doit pas
     * casser la relecture par id de ces producteurs.
     *
     * @test
     */
    public function un_pre_enregistre_dont_l_id_est_le_matricule_est_traite(): void
    {
        $farmer = $this->producteur('02990000009', null, ['id' => '02990000009', 'kyc' => '-2']);
        $dev = $this->developpeur();
        $champs = ['kyc' => ['-2'], 'matricules' => '02990000009'];

        $this->lancer($dev, $champs)->assertOk();
        $this->lancer($dev, $champs + self::CONFIRMATION)->assertOk()->assertJsonPath('lot.producteurs', 1);

        $this->assertSame('ABIDJAN', Farmer::find('02990000009')->delegation);
    }
}
