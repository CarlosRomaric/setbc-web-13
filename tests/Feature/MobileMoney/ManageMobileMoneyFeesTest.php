<?php

namespace Tests\Feature\MobileMoney;

use App\Http\Livewire\MobileMoneyFee\CreateMobileMoneyFee;
use App\Http\Livewire\MobileMoneyFee\MobileMoneyFeeTable;
use App\Models\MobileMoneyFee;
use App\Models\User;
use App\Support\MobileMoneyFeeAccess;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\Support\GrantsPermissions;
use Tests\TestCase;

/**
 * ============================================================================
 *  L'ÉCRAN DE GESTION DES FRAIS MOBILE MONEY
 * ============================================================================
 *
 * Deux préoccupations, comme pour le guide interactif :
 *
 *   1. l'ACCÈS : seul un détenteur de la permission FRAIS MOBILE MONEY GESTION
 *      entre. Ces tarifs s'affichent à des milliers de producteurs — une valeur
 *      fausse engage la parole de la plateforme sur le terrain.
 *   2. le CONTENU : ajouter, modifier, activer/désactiver, supprimer une règle,
 *      et refuser les saisies qui produiraient une grille silencieusement fausse.
 */
class ManageMobileMoneyFeesTest extends TestCase
{
    use DatabaseTransactions;
    use GrantsPermissions;

    protected function setUp(): void
    {
        parent::setUp();

        // La grille est mise en cache : sans ce vidage, un test lirait celle du
        // test précédent.
        Cache::forget(MobileMoneyFee::CACHE_KEY);
    }

    /** Un gestionnaire des frais : un utilisateur à qui on a donné la permission. */
    private function manager(): User
    {
        $user = $this->userWithRole('DEVELOPER');
        $this->grantPermission($user, MobileMoneyFeeAccess::PERMISSION_MANAGE);

        return $user;
    }

    // ------------------------------------------------------------------------
    // ACCÈS
    // ------------------------------------------------------------------------

    public function test_la_route_refuse_sans_la_permission(): void
    {
        // Un admin coopérative n'a pas la permission : porte fermée.
        $coop = $this->userWithRole('ADMIN. COOPERATIVE');

        $this->actingAs($coop)
            ->get(route('backend.mobile-money-fees.index'))
            ->assertForbidden();
    }

    /**
     * C'est la PERMISSION qui décide, pas le rôle en dur : un administrateur peut
     * donc confier la mise à jour des tarifs à qui il veut, sans redéploiement.
     * (On teste la décision, pas le rendu complet du layout, qui dépend d'un
     * contexte de session hors sujet.)
     */
    public function test_la_permission_ouvre_l_acces(): void
    {
        $this->assertTrue(MobileMoneyFeeAccess::canManage($this->manager()));
        $this->assertFalse(MobileMoneyFeeAccess::canManage($this->userWithRole('ADMIN. COOPERATIVE')));
    }

    // NB : l'accès est prouvé par les tests ci-dessus. Chaque action d'écriture
    // des composants applique EXACTEMENT le même garde (authorizeManager -> 403) ;
    // le vérifier via le faux endpoint HTTP de Livewire reviendrait à tester la
    // gestion d'exception du framework, pas notre logique.

    // ------------------------------------------------------------------------
    // CONTENU
    // ------------------------------------------------------------------------

    public function test_un_gestionnaire_ajoute_une_regle(): void
    {
        Livewire::actingAs($this->manager())
            ->test(CreateMobileMoneyFee::class)
            ->set('operator', 'ORANGE')
            ->set('kind', MobileMoneyFee::KIND_MIXED)
            ->set('minAmount', 0)
            ->set('maxAmount', 50000)
            ->set('fixedAmount', 100)
            ->set('percentRate', 1.5)
            ->set('maxFee', 2000)
            ->set('label', 'Frais Orange Money')
            ->call('save')
            ->assertHasNoErrors()
            ->assertEmitted('refreshList');

        $rule = MobileMoneyFee::where('operator', 'ORANGE')->first();

        $this->assertNotNull($rule);
        $this->assertSame(MobileMoneyFee::KIND_MIXED, $rule->kind);
        $this->assertSame(100, (int) $rule->fixed_amount);
        $this->assertSame(1.5, (float) $rule->percent_rate);
        $this->assertSame(2000, (int) $rule->max_fee);
        $this->assertTrue($rule->is_active);
    }

    /**
     * ⚠️ UN CHAMP FACULTATIF LAISSÉ VIDE DOIT DEVENIR NULL, PAS ZÉRO.
     *
     * En base, « max_fee = NULL » veut dire « pas de plafond », et « max_fee = 0 »
     * veut dire « plafond à zéro franc », soit AUCUN frais. Les deux se
     * ressemblent à l'écran (un champ vide), et donnent des résultats opposés.
     */
    public function test_un_champ_facultatif_vide_devient_null_et_non_zero(): void
    {
        Livewire::actingAs($this->manager())
            ->test(CreateMobileMoneyFee::class)
            ->set('kind', MobileMoneyFee::KIND_FIXED)
            ->set('minAmount', 0)
            ->set('maxAmount', '')
            ->set('fixedAmount', 100)
            ->set('minFee', '')
            ->set('maxFee', '')
            ->call('save')
            ->assertHasNoErrors();

        $rule = MobileMoneyFee::first();

        $this->assertNull($rule->max_amount);
        $this->assertNull($rule->min_fee);
        $this->assertNull($rule->max_fee);
    }

    /**
     * ⚠️ TEST DE NON-RÉGRESSION — un bug réel, trouvé par ce test.
     *
     * « 1 %, au maximum 2 000 F » est le tarif le plus répandu chez les
     * opérateurs : un plafond, SANS plancher. La règle de validation comparait le
     * plafond au plancher même quand ce dernier était vide, et refusait la saisie
     * avec un message incompréhensible. La comparaison n'a lieu, désormais, que
     * s'il y a bien deux valeurs à comparer.
     */
    public function test_un_plafond_sans_plancher_est_accepte(): void
    {
        Livewire::actingAs($this->manager())
            ->test(CreateMobileMoneyFee::class)
            ->set('kind', MobileMoneyFee::KIND_PERCENT)
            ->set('minAmount', 0)
            ->set('percentRate', 1)
            ->set('minFee', '')
            ->set('maxFee', 2000)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(2000, (int) MobileMoneyFee::first()->max_fee);
    }

    public function test_un_gestionnaire_modifie_une_regle_existante(): void
    {
        $rule = MobileMoneyFee::create([
            'operator' => 'MTN',
            'kind' => MobileMoneyFee::KIND_FIXED,
            'min_amount' => 0,
            'fixed_amount' => 100,
            'percent_rate' => 0,
            'is_active' => true,
        ]);

        Livewire::actingAs($this->manager())
            ->test(CreateMobileMoneyFee::class, ['feeId' => $rule->id])
            ->set('fixedAmount', 250)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(250, (int) $rule->fresh()->fixed_amount);
        // Et on n'a pas créé un doublon au passage.
        $this->assertSame(1, MobileMoneyFee::count());
    }

    /**
     * Deux règles au même départ de tranche pour le même opérateur se
     * recouvriraient. Le résolveur trancherait — correctement, mais de façon
     * inexplicable devant une grille affichée à l'écran. On refuse à la saisie.
     */
    public function test_une_regle_en_double_est_refusee(): void
    {
        MobileMoneyFee::create([
            'operator' => 'ORANGE',
            'kind' => MobileMoneyFee::KIND_FIXED,
            'min_amount' => 0,
            'fixed_amount' => 100,
            'percent_rate' => 0,
            'is_active' => true,
        ]);

        Livewire::actingAs($this->manager())
            ->test(CreateMobileMoneyFee::class)
            ->set('operator', 'ORANGE')
            ->set('minAmount', 0)
            ->set('fixedAmount', 200)
            ->call('save')
            ->assertHasErrors('minAmount');

        $this->assertSame(1, MobileMoneyFee::count());
    }

    /**
     * Le taux est un POURCENTAGE : 1,5 pour 1,5 %. Au-delà de 100, c'est
     * forcément une confusion — et des frais supérieurs au montant de l'achat.
     */
    public function test_un_taux_superieur_a_cent_pour_cent_est_refuse(): void
    {
        Livewire::actingAs($this->manager())
            ->test(CreateMobileMoneyFee::class)
            ->set('kind', MobileMoneyFee::KIND_PERCENT)
            ->set('percentRate', 150)
            ->call('save')
            ->assertHasErrors('percentRate');
    }

    /** Une tranche « de 10 000 à 5 000 » ne couvrirait jamais aucun montant. */
    public function test_une_tranche_a_l_envers_est_refusee(): void
    {
        Livewire::actingAs($this->manager())
            ->test(CreateMobileMoneyFee::class)
            ->set('minAmount', 10000)
            ->set('maxAmount', 5000)
            ->call('save')
            ->assertHasErrors('maxAmount');
    }

    public function test_desactiver_une_regle_la_retire_de_la_grille(): void
    {
        $rule = MobileMoneyFee::create([
            'operator' => null,
            'kind' => MobileMoneyFee::KIND_FIXED,
            'min_amount' => 0,
            'fixed_amount' => 100,
            'percent_rate' => 0,
            'is_active' => true,
        ]);

        Livewire::actingAs($this->manager())
            ->test(MobileMoneyFeeTable::class)
            ->call('toggleActive', $rule->id);

        $this->assertFalse((bool) $rule->fresh()->is_active);
    }

    public function test_la_suppression_n_a_lieu_qu_apres_confirmation(): void
    {
        $rule = MobileMoneyFee::create([
            'operator' => null,
            'kind' => MobileMoneyFee::KIND_FIXED,
            'min_amount' => 0,
            'fixed_amount' => 100,
            'percent_rate' => 0,
            'is_active' => true,
        ]);

        $component = Livewire::actingAs($this->manager())
            ->test(MobileMoneyFeeTable::class)
            ->call('askDelete', $rule->id);

        // Après la demande seule, la règle est TOUJOURS là : c'est tout l'intérêt
        // du parcours en deux temps.
        $this->assertSame(1, MobileMoneyFee::where('id', $rule->id)->count());

        $component->call('performDelete');

        $this->assertSame(0, MobileMoneyFee::where('id', $rule->id)->count());
    }
}
