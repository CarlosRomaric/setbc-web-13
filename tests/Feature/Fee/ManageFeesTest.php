<?php

namespace Tests\Feature\Fee;

use App\Http\Livewire\Fee\CreateFee;
use App\Http\Livewire\Fee\FeeTable;
use App\Models\Fee;
use App\Models\User;
use App\Support\FeeAccess;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\Support\GrantsPermissions;
use Tests\TestCase;

/**
 * ============================================================================
 *  L'ÉCRAN DE GESTION DES FRAIS
 * ============================================================================
 *
 * Deux préoccupations, comme pour le guide interactif :
 *
 *   1. l'ACCÈS : seul un détenteur de la permission FRAIS GESTION entre. Ces
 *      taux s'affichent à des milliers de producteurs — une valeur fausse
 *      engage la parole de la coopérative sur le terrain.
 *   2. le CONTENU : saisir un barème, le mettre en vigueur, le retirer, le
 *      supprimer — et surtout ne JAMAIS laisser deux barèmes en vigueur en même
 *      temps, car c'est alors l'ordre de tri qui déciderait lequel s'applique.
 */
class ManageFeesTest extends TestCase
{
    use DatabaseTransactions;
    use GrantsPermissions;

    protected function setUp(): void
    {
        parent::setUp();

        // Le barème est mis en cache : sans ce vidage, un test lirait celui du
        // test précédent.
        Cache::forget(Fee::CACHE_KEY);
    }

    /** Un gestionnaire des frais : un utilisateur à qui on a donné la permission. */
    private function manager(): User
    {
        $user = $this->userWithRole('DEVELOPER');
        $this->grantPermission($user, FeeAccess::PERMISSION_MANAGE);

        return $user;
    }

    private function fee(int $mobileMoney, int $push, bool $active): Fee
    {
        return Fee::create([
            'fees_mobile_money' => $mobileMoney,
            'fees_push' => $push,
            'is_active' => $active,
        ]);
    }

    // ------------------------------------------------------------------------
    // ACCÈS
    // ------------------------------------------------------------------------

    public function test_la_route_refuse_sans_la_permission(): void
    {
        // Un admin coopérative n'a pas la permission : porte fermée.
        $coop = $this->userWithRole('ADMIN. COOPERATIVE');

        $this->actingAs($coop)
            ->get(route('backend.fees.index'))
            ->assertForbidden();
    }

    /**
     * C'est la PERMISSION qui décide, pas le rôle en dur : un administrateur peut
     * donc confier la mise à jour des frais à qui il veut, sans redéploiement.
     * (On teste la décision, pas le rendu complet du layout, qui dépend d'un
     * contexte de session hors sujet.)
     */
    public function test_la_permission_ouvre_l_acces(): void
    {
        $this->assertTrue(FeeAccess::canManage($this->manager()));
        $this->assertFalse(FeeAccess::canManage($this->userWithRole('ADMIN. COOPERATIVE')));
    }

    // NB : l'accès est prouvé par les tests ci-dessus. Chaque action d'écriture
    // des composants applique EXACTEMENT le même garde (authorizeManager -> 403) ;
    // le vérifier via le faux endpoint HTTP de Livewire reviendrait à tester la
    // gestion d'exception du framework, pas notre logique.

    // ------------------------------------------------------------------------
    // SAISIE
    // ------------------------------------------------------------------------

    public function test_un_gestionnaire_saisit_un_bareme(): void
    {
        // Des TAUX, en pourcentage : 1 % côté Mobile Money, 20 % côté carte push.
        Livewire::actingAs($this->manager())
            ->test(CreateFee::class)
            ->set('feesMobileMoney', 1)
            ->set('feesPush', 20)
            ->set('isActive', true)
            ->call('save')
            ->assertHasNoErrors()
            ->assertEmitted('refreshList');

        $fee = Fee::first();

        $this->assertNotNull($fee);
        $this->assertSame(1, (int) $fee->fees_mobile_money);
        $this->assertSame(20, (int) $fee->fees_push);
        $this->assertTrue($fee->is_active);
    }

    /** Un taux négatif n'a pas de sens : la saisie est refusée. */
    public function test_un_taux_negatif_est_refuse(): void
    {
        Livewire::actingAs($this->manager())
            ->test(CreateFee::class)
            ->set('feesMobileMoney', -1)
            ->set('feesPush', 0)
            ->call('save')
            ->assertHasErrors('feesMobileMoney');

        $this->assertSame(0, Fee::count());
    }

    /**
     * Au-delà de 100 %, les frais dépasseraient le montant même de l'achat.
     * C'est toujours une erreur de saisie — souvent un montant en francs tapé
     * dans un champ qui attend un pourcentage.
     */
    public function test_un_taux_superieur_a_cent_pour_cent_est_refuse(): void
    {
        Livewire::actingAs($this->manager())
            ->test(CreateFee::class)
            ->set('feesMobileMoney', 150)
            ->set('feesPush', 0)
            ->call('save')
            ->assertHasErrors('feesMobileMoney');

        $this->assertSame(0, Fee::count());
    }

    /**
     * ⚠️ UN TAUX À VIRGULE EST REFUSÉ, ET C'EST VOLONTAIRE.
     *
     * La colonne est entière : « 1,5 » y serait tronqué à 1 EN SILENCE, et le
     * gestionnaire repartirait convaincu d'avoir enregistré 1,5 %. Mieux vaut un
     * refus visible. Le jour où un taux fractionnaire sera nécessaire, il faudra
     * d'abord passer la colonne en decimal — voir la migration.
     */
    public function test_un_taux_a_virgule_est_refuse(): void
    {
        Livewire::actingAs($this->manager())
            ->test(CreateFee::class)
            ->set('feesMobileMoney', 1.5)
            ->set('feesPush', 0)
            ->call('save')
            ->assertHasErrors('feesMobileMoney');

        $this->assertSame(0, Fee::count());
    }

    /** Zéro est une valeur légitime : un canal peut être sans frais. */
    public function test_des_frais_a_zero_sont_acceptes(): void
    {
        Livewire::actingAs($this->manager())
            ->test(CreateFee::class)
            ->set('feesMobileMoney', 0)
            ->set('feesPush', 0)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(1, Fee::count());
    }

    // ------------------------------------------------------------------------
    // UN SEUL BARÈME EN VIGUEUR
    // ------------------------------------------------------------------------

    /**
     * ⚠️ LA RÈGLE QUI PORTE TOUT L'ÉCRAN.
     *
     * Saisir un nouveau barème doit faire basculer le précédent dans l'historique.
     * Si les deux restaient en vigueur, c'est l'ordre de tri qui déciderait lequel
     * s'applique — un résultat parfaitement déterministe, et parfaitement
     * inexplicable devant la liste affichée.
     */
    public function test_un_nouveau_bareme_retire_le_precedent(): void
    {
        $ancien = $this->fee(1, 20, true);

        Livewire::actingAs($this->manager())
            ->test(CreateFee::class)
            ->set('feesMobileMoney', 2)
            ->set('feesPush', 30)
            ->set('isActive', true)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertFalse((bool) $ancien->fresh()->is_active);
        $this->assertSame(1, Fee::query()->active()->count());
        $this->assertSame(2, (int) Fee::current()->fees_mobile_money);
    }

    /** Remettre un ancien barème en vigueur retire celui qui l'était. */
    public function test_remettre_un_ancien_bareme_en_vigueur_retire_l_autre(): void
    {
        $ancien = $this->fee(1, 20, false);
        $courant = $this->fee(2, 30, true);

        Livewire::actingAs($this->manager())
            ->test(FeeTable::class)
            ->call('activate', $ancien->id);

        $this->assertTrue((bool) $ancien->fresh()->is_active);
        $this->assertFalse((bool) $courant->fresh()->is_active);
        $this->assertSame(1, Fee::query()->active()->count());
    }

    /**
     * Retirer le barème en vigueur sans en mettre un autre est un choix légitime :
     * mieux vaut ne rien annoncer qu'annoncer un taux faux. L'application mobile
     * masque alors la ligne des frais.
     */
    public function test_retirer_le_bareme_laisse_l_application_sans_frais(): void
    {
        $fee = $this->fee(1, 20, true);

        Livewire::actingAs($this->manager())
            ->test(FeeTable::class)
            ->call('deactivate', $fee->id);

        $this->assertFalse((bool) $fee->fresh()->is_active);
        $this->assertNull(Fee::current());
    }

    // ------------------------------------------------------------------------
    // MODIFICATION ET SUPPRESSION
    // ------------------------------------------------------------------------

    public function test_un_gestionnaire_modifie_un_bareme_existant(): void
    {
        $fee = $this->fee(1, 20, true);

        Livewire::actingAs($this->manager())
            ->test(CreateFee::class, ['feeId' => $fee->id])
            ->set('feesMobileMoney', 5)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(5, (int) $fee->fresh()->fees_mobile_money);
        // Et on n'a pas créé un doublon au passage.
        $this->assertSame(1, Fee::count());
    }

    public function test_la_suppression_n_a_lieu_qu_apres_confirmation(): void
    {
        $fee = $this->fee(1, 20, false);

        $component = Livewire::actingAs($this->manager())
            ->test(FeeTable::class)
            ->call('askDelete', $fee->id);

        // Après la demande seule, le barème est TOUJOURS là : c'est tout l'intérêt
        // du parcours en deux temps.
        $this->assertSame(1, Fee::where('id', $fee->id)->count());

        $component->call('performDelete');

        $this->assertSame(0, Fee::where('id', $fee->id)->count());
    }

    // ------------------------------------------------------------------------
    // LE CACHE
    // ------------------------------------------------------------------------

    /**
     * ⚠️ TEST DU PIÈGE LE PLUS SILENCIEUX DE CETTE FONCTIONNALITÉ.
     *
     * Le barème est mis en cache (chaque appareil le relit à la synchronisation).
     * Si le cache n'était pas vidé à l'enregistrement, un gestionnaire corrigerait
     * les frais et les délégués continueraient à voir les anciens pendant une
     * heure — sans erreur, sans message, sans moyen de comprendre.
     */
    public function test_le_cache_est_vide_quand_le_bareme_change(): void
    {
        $this->fee(1, 20, true);

        // On force la mise en cache.
        $this->assertSame(1, (int) Fee::current()->fees_mobile_money);

        Livewire::actingAs($this->manager())
            ->test(CreateFee::class)
            ->set('feesMobileMoney', 3)
            ->set('feesPush', 30)
            ->set('isActive', true)
            ->call('save')
            ->assertHasNoErrors();

        // Sans le vidage du cache, on lirait encore 1 ici.
        $this->assertSame(3, (int) Fee::current()->fees_mobile_money);
    }
}
