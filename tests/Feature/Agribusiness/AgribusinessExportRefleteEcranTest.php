<?php

namespace Tests\Feature\Agribusiness;

use App\Http\Livewire\Agribusiness\AgribusinessTable;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Role;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use App\Services\Agribusiness\AgribusinessExportService;
use App\Services\Agribusiness\AgribusinessListService;
use App\Support\CampagnePeriode;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\NeutralizesShutdownObservers;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE FICHIER CONTIENT EXACTEMENT CE QUE L'ÉCRAN MONTRE
 * ============================================================================
 *
 * L'utilisateur filtre la liste des coopératives, lance l'extraction, et doit
 * recevoir CES lignes-là. Pas un périmètre plus large, pas les critères d'avant.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI CE TEST N'EXISTAIT PAS ENCORE
 * ----------------------------------------------------------------------------
 *
 * AgribusinessExportScopeTest garde le PÉRIMÈTRE — qui a le droit d'exporter
 * quelles coopératives — et rien d'autre. Les CRITÈRES de l'écran, eux,
 * n'étaient vérifiés nulle part de bout en bout : on savait qu'ils voyageaient
 * jusqu'au job, on ne vérifiait pas qu'ils produisaient le même ensemble de
 * lignes des deux côtés.
 *
 * C'est pourtant l'écart le plus coûteux : il ne lève aucune erreur. Un critère
 * oublié en route donne un fichier PLUS LARGE que l'écran, et son destinataire
 * n'a aucun moyen de s'en apercevoir — il croit lire ce qu'on lui a montré.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ LA RÈGLE VÉRIFIÉE : LE FICHIER EST UN SOUS-ENSEMBLE DE L'ÉCRAN
 * ----------------------------------------------------------------------------
 *
 * Jamais une ligne dans le fichier qui ne soit à l'écran. Dans l'autre sens, il
 * a le droit d'en contenir moins : l'export borne certains profils plus
 * étroitement que ne le ferait la requête de liste, et c'est une barrière, pas
 * une incohérence à « harmoniser ».
 *
 * ⚠️ ET NON : UN PROFIL COOPERATIVE OU ADG NE VOIT PAS CET ÉCRAN. La permission
 * « COOPERATIVE LISTE » ne leur est pas accordée, et l'export n'a qu'un point
 * d'entrée — AgribusinessTable::exportSelected(). Ils ne déclenchent donc pas
 * d'extraction du tout. Le bornage de l'export pour ces profils est une DÉFENSE
 * EN PROFONDEUR, pas le pendant d'un écran qu'ils consulteraient : voir le test
 * qui porte ce nom plus bas.
 */
class AgribusinessExportRefleteEcranTest extends TestCase
{
    use DatabaseTransactions, NeutralizesShutdownObservers;

    private Speculation $cacao;
    private Year $campagne;
    private Year $campagnePrecedente;
    private Delegation $nord;
    private Delegation $sud;
    private User $conseil;

    protected function setUp(): void
    {
        parent::setUp();

        $this->neutralizeShutdownObservers();

        $this->cacao = Speculation::factory()->cacao()->create();
        $this->campagne = Year::factory()->current()->forSpeculation($this->cacao)->create();
        $this->campagnePrecedente = Year::factory()->past()->forSpeculation($this->cacao)->create();

        $this->nord = Delegation::factory()->create(['delegation_name' => 'NORD']);
        $this->sud = Delegation::factory()->create(['delegation_name' => 'SUD']);

        $this->conseil = User::factory()->create(['type' => 'CONSEIL']);

        session()->put('year_id', $this->campagne->id);
    }

    // ------------------------------------------------------------------------
    // LE MONTAGE
    // ------------------------------------------------------------------------

    private function cooperative(string $reference, ?Delegation $delegation = null, ?string $departement = null): Agribusiness
    {
        return Agribusiness::factory()->create([
            'reference' => $reference,
            'delegation_id' => ($delegation ?? $this->nord)->id,
            'departement' => $departement,
        ]);
    }

    private function achat(Agribusiness $coop, int $poids, string $date, ?Year $campagne = null): void
    {
        $delegue = User::factory()->create(['type' => 'DELEGUE', 'agribusiness_id' => $coop->id]);

        $achat = Purchase::factory()
            ->forFarmer(Farmer::factory()->create())
            ->byUser($delegue)
            ->forYear($campagne ?? $this->campagne)
            ->create(['created_at' => $date, 'updated_at' => $date]);

        PurchaseItem::create([
            'purchase_id' => $achat->id,
            'code' => 'C' . uniqid(),
            'weight' => $poids,
            'amount' => $poids * 10,
        ]);
    }

    /**
     * L'écran ET le fichier, pour les mêmes critères et le même utilisateur.
     *
     * ⚠️ LE CONTEXTE DU FICHIER EST CONSTRUIT COMME LE FAIT exportSelected() :
     * la campagne et les bornes sortent de la période RÉSOLUE par le tableau,
     * pas des critères bruts. Le recopier autrement ici testerait un câblage
     * imaginaire.
     *
     * @return array{ecran: array<int, string>, fichier: array<int, string>}
     */
    private function lesDeux(User $user, array $criteres = []): array
    {
        $composant = Livewire::actingAs($user)->test(AgribusinessTable::class);

        if ($criteres !== []) {
            $composant->set('advancedFilters', $criteres);
        }

        $table = $composant->instance();

        $ecran = $table->query()->get()->pluck('reference')->all();

        $periode = CampagnePeriode::pour(
            $criteres['year_id'] ?? null ?: session()->get('year_id'),
            $criteres['activity_start'] ?? null,
            $criteres['activity_end'] ?? null
        );
        $periode = $periode->campagneId() ? $periode : null;

        $export = new AgribusinessExportService(
            $user,
            session()->get('speculation_id'),
            session()->get('year_id'),
            $periode,
            $criteres
        );

        // ⚠️ rows() rend les LIGNES DÉJÀ MISES EN CELLULES, pas les modèles :
        // on lit donc la colonne « Identifiant », qui porte la référence. C'est
        // d'ailleurs plus fidèle à la question posée — ce sont bien les cellules
        // du fichier qu'on compare à l'écran.
        $fichier = [];
        foreach ($export->rows() as $ligne) {
            $fichier[] = $ligne['Identifiant'];
        }

        sort($ecran);
        sort($fichier);

        return ['ecran' => $ecran, 'fichier' => $fichier];
    }

    /** Le fichier ne contient jamais une ligne absente de l'écran. */
    private function assertFichierInclusDansEcran(array $resultats, string $message = ''): void
    {
        $enTrop = array_diff($resultats['fichier'], $resultats['ecran']);

        $this->assertSame(
            [],
            array_values($enTrop),
            $message ?: 'Le fichier contient des cooperatives que l ecran ne montre pas : '
                . implode(', ', $enTrop)
        );
    }

    // ------------------------------------------------------------------------
    // CHAQUE CRITÈRE, DE L'ÉCRAN AU FICHIER
    // ------------------------------------------------------------------------

    /** @test */
    public function le_critere_de_departement_se_retrouve_dans_le_fichier(): void
    {
        $this->cooperative('SCKORHOGO', $this->nord, 'KORHOGO');
        $this->cooperative('SCSANPEDRO', $this->sud, 'SAN-PEDRO');

        $resultats = $this->lesDeux($this->conseil, ['departement' => 'KORHOGO']);

        $this->assertSame(['SCKORHOGO'], $resultats['ecran']);
        $this->assertSame($resultats['ecran'], $resultats['fichier']);
    }

    /** @test */
    public function le_critere_de_delegation_se_retrouve_dans_le_fichier(): void
    {
        $this->cooperative('SCNORD', $this->nord);
        $this->cooperative('SCSUD', $this->sud);

        $resultats = $this->lesDeux($this->conseil, ['delegation_filter' => (string) $this->nord->id]);

        $this->assertSame(['SCNORD'], $resultats['ecran']);
        $this->assertSame($resultats['ecran'], $resultats['fichier']);
    }

    /** @test */
    public function le_critere_d_activite_se_retrouve_dans_le_fichier(): void
    {
        $active = $this->cooperative('SCACTIVE');
        $this->cooperative('SCINACTIVE');

        $this->achat($active, 500, '2025-11-05 08:00:00');

        $resultats = $this->lesDeux($this->conseil, [
            'activity_status' => AgribusinessListService::ACTIVE,
        ]);

        $this->assertSame(['SCACTIVE'], $resultats['ecran']);
        $this->assertSame($resultats['ecran'], $resultats['fichier']);
    }

    /** @test */
    public function les_criteres_nommes_se_retrouvent_dans_le_fichier(): void
    {
        $this->cooperative('SCNOM1')->update(['name' => 'COOPERATIVE DU NORD']);
        $this->cooperative('SCNOM2')->update(['name' => 'AUTRE STRUCTURE']);

        $resultats = $this->lesDeux($this->conseil, ['nom' => 'COOPERATIVE']);

        $this->assertSame(['SCNOM1'], $resultats['ecran']);
        $this->assertSame($resultats['ecran'], $resultats['fichier']);
    }

    /**
     * ⚠️ LE CRITÈRE LE PLUS RÉCENT, ET LE PLUS FACILE À OUBLIER : choisir une
     * campagne ne garde que les coopératives qui y ont acheté. La règle vit dans
     * appliquerCriteres(), donc l'export la suit — ce test le prouve plutôt que
     * de le supposer.
     *
     * @test
     */
    public function le_critere_de_campagne_se_retrouve_dans_le_fichier(): void
    {
        $acheteuse = $this->cooperative('SCACHETE');
        $this->cooperative('SCRIEN');

        $this->achat($acheteuse, 500, '2025-11-05 08:00:00');

        $resultats = $this->lesDeux($this->conseil, ['year_id' => (string) $this->campagne->id]);

        $this->assertSame(['SCACHETE'], $resultats['ecran']);
        $this->assertSame($resultats['ecran'], $resultats['fichier']);
    }

    /** @test */
    public function plusieurs_criteres_combines_donnent_le_meme_ensemble(): void
    {
        $bonne = $this->cooperative('SCBONNE', $this->nord, 'KORHOGO');
        $this->cooperative('SCMAUVAISEDELEG', $this->sud, 'KORHOGO');
        $this->cooperative('SCMAUVAISDEPT', $this->nord, 'BOUAKE');
        $this->cooperative('SCSANSACHAT', $this->nord, 'KORHOGO');

        $this->achat($bonne, 500, '2025-11-05 08:00:00');
        $this->achat($this->cooperative('SCAILLEURS', $this->sud, 'KORHOGO'), 500, '2025-11-05 08:00:00');

        $resultats = $this->lesDeux($this->conseil, [
            'departement' => 'KORHOGO',
            'delegation_filter' => (string) $this->nord->id,
            'activity_status' => AgribusinessListService::ACTIVE,
        ]);

        $this->assertSame(['SCBONNE'], $resultats['ecran']);
        $this->assertSame($resultats['ecran'], $resultats['fichier']);
    }

    /**
     * ⚠️ LA PÉRIODE EST LE SEUL CRITÈRE DONT LE CÂBLAGE DIFFÈRE.
     *
     * Les autres voyagent tels quels dans « criteres » ; elle, non : le tableau
     * la résout en CampagnePeriode, et c'est cet objet qui part avec le job
     * (voir exportSelected, clés debut_activite / fin_activite). Deux chemins
     * pour une même intention, donc deux occasions de diverger — et c'est
     * justement ce que ce test refuse.
     *
     * @test
     */
    public function la_periode_d_activite_se_retrouve_dans_le_fichier(): void
    {
        // ⚠️ LA FABRIQUE MET UNE ANNÉE SEULE dans year_start_at (« 2025 »), et
        // CampagnePeriode ne retient que les dates AAAA-MM-JJ : sans bornes
        // réelles, la campagne n'en a aucune et la période ne recadre rien. On
        // les pose donc explicitement pour ce test.
        $this->campagne->update([
            'year_start_at' => '2025-10-01',
            'year_end_at' => '2026-08-31',
        ]);

        $dansLaFenetre = $this->cooperative('SCDANS');
        $horsFenetre = $this->cooperative('SCHORS');

        // Deux achats sur la même campagne, à deux moments différents.
        $this->achat($dansLaFenetre, 500, '2025-10-05 08:00:00');
        $this->achat($horsFenetre, 500, '2025-12-20 08:00:00');

        $resultats = $this->lesDeux($this->conseil, [
            'year_id' => (string) $this->campagne->id,
            'activity_start' => '2025-10-01',
            'activity_end' => '2025-10-31',
        ]);

        $this->assertSame(['SCDANS'], $resultats['ecran']);
        $this->assertSame(
            $resultats['ecran'],
            $resultats['fichier'],
            'La periode appliquee a l ecran ne borne pas le fichier de la meme facon.'
        );
    }

    /** @test */
    public function sans_aucun_critere_les_deux_donnent_la_meme_liste(): void
    {
        $this->cooperative('SCUNE', $this->nord);
        $this->cooperative('SCDEUX', $this->sud);

        $resultats = $this->lesDeux($this->conseil);

        $this->assertSame(['SCDEUX', 'SCUNE'], $resultats['ecran']);
        $this->assertSame($resultats['ecran'], $resultats['fichier']);
    }

    // ------------------------------------------------------------------------
    // LA RÈGLE GÉNÉRALE
    // ------------------------------------------------------------------------

    /**
     * ⚠️ DÉFENSE EN PROFONDEUR, ET NON MIROIR D'UN ÉCRAN.
     *
     * Un profil COOPERATIVE ou ADG **n'atteint pas** la liste des coopératives :
     * la permission « COOPERATIVE LISTE » ne lui est pas accordée, et
     * l'extraction n'a qu'un point d'entrée, cet écran. Il ne devrait donc
     * jamais arriver jusqu'ici.
     *
     * ⚠️ CE TEST GARDE QUAND MÊME LE BORNAGE, et ce n'est pas de la précaution
     * gratuite : **les permissions vivent en base, et diffèrent d'un
     * environnement à l'autre**. Accorder « COOPERATIVE LISTE » à ce rôle en QA
     * ou en production est une manipulation d'écran, qui ne passe par aucune
     * revue de code. Le jour où elle a lieu, le fichier doit rester borné à la
     * seule coopérative du demandeur — sans quoi il partirait avec celles des
     * voisines.
     *
     * @test
     */
    public function un_profil_cooperative_reste_borne_a_sa_propre_cooperative(): void
    {
        $sienne = $this->cooperative('SCSIENNE', $this->nord);
        $this->cooperative('SCVOISINE', $this->nord);

        $gerant = User::factory()->create([
            'type' => 'COOPERATIVE',
            'agribusiness_id' => $sienne->id,
            'delegation_id' => $this->nord->id,
        ]);

        $resultats = $this->lesDeux($gerant->fresh());

        $this->assertSame(
            ['SCSIENNE'],
            $resultats['fichier'],
            'Le fichier doit se limiter a la cooperative du demandeur, meme si la requete de liste est plus large.'
        );

        $this->assertFichierInclusDansEcran($resultats);
    }

    /**
     * La règle, pour tous les profils et sur un décor varié : rien dans le
     * fichier qui ne soit à l'écran.
     *
     * @test
     */
    public function aucun_profil_n_exporte_une_ligne_absente_de_son_ecran(): void
    {
        $nord = $this->cooperative('SCNORD', $this->nord, 'KORHOGO');
        $this->cooperative('SCSUD', $this->sud, 'SAN-PEDRO');
        $this->achat($nord, 500, '2025-11-05 08:00:00');

        $delegation = User::factory()->create([
            'type' => 'DELEGATION',
            'delegation_id' => $this->nord->id,
        ]);

        $admin = User::factory()->create();
        $role = Role::firstOrCreate(['name' => 'ADMINISTRATEUR']);
        DB::table('role_user')->insert([
            'role_id' => $role->id,
            'user_id' => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $criteres = [
            [],
            ['departement' => 'KORHOGO'],
            ['activity_status' => AgribusinessListService::ACTIVE],
            ['year_id' => (string) $this->campagne->id],
        ];

        foreach ([$this->conseil, $delegation->fresh(), $admin->fresh()] as $user) {
            foreach ($criteres as $jeu) {
                $this->assertFichierInclusDansEcran(
                    $this->lesDeux($user, $jeu),
                    "Profil {$user->type}, criteres " . json_encode(array_keys($jeu))
                        . ' : le fichier deborde de l ecran.'
                );
            }
        }
    }
}
