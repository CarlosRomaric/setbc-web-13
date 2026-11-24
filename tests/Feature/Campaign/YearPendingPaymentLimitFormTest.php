<?php

namespace Tests\Feature\Campaign;

use App\Http\Livewire\Year\CreateYear;
use App\Http\Livewire\Year\EditYear;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\Support\GrantsPermissions;
use Tests\TestCase;

/**
 * La limite de paiements en attente se saisit dans les formulaires de
 * campagne (création et modification). Vide = pas de limite.
 * Livewire 2 n'enregistre une propriété du modèle que si elle a une règle :
 * ces tests gardent cette règle en place.
 */
class YearPendingPaymentLimitFormTest extends TestCase
{
    use DatabaseTransactions;
    use GrantsPermissions;

    /** Un gestionnaire des campagnes : création et modification autorisées. */
    private function gestionnaire(): User
    {
        $user = $this->userWithRole('QA GESTION CAMPAGNES');
        $this->grantPermission($user, 'CAMPAGNE AJOUT');
        $this->grantPermission($user, 'CAMPAGNE EDITION');

        return $user;
    }

    /** Une campagne qui passe toutes les règles de la modale de modification. */
    private function campagne(array $attributs = []): Year
    {
        return Year::factory()->create(array_merge([
            'name' => 'Campagne principale 2026-2027',
            'year' => '2027',
            'year_start_at' => '2026-09-01',
            'year_end_at' => '2027-08-31',
            'price' => 1200,
            'push_percent' => 10,
            'max_weight' => 1000,
            'min_weight' => 1,
        ], $attributs));
    }

    /** Une campagne remplie comme le ferait l'administrateur dans « Ajouter ». */
    private function creation()
    {
        $speculation = \App\Models\Speculation::factory()->create();

        return Livewire::test(CreateYear::class)
            ->set('year.type', 'Campagne principale')
            ->set('year.speculation_id', (string) $speculation->id)
            ->set('year.year', '2027-10-01')
            ->set('year.year_start_at', '2027-10-01')
            ->set('year.year_end_at', '2028-09-30')
            ->set('year.month_start_at', '10')
            ->set('year.month_end_at', '09')
            ->set('year.price', 1500)
            ->set('year.yield', 999)
            ->set('year.tare', 1)
            ->set('year.min_weight', 1)
            ->set('year.max_weight', 1000)
            ->set('year.push_percent', 10)
            ->set('year.tolerance_min_chargement', 1)
            ->set('year.tolerance_max_chargement', 1);
    }

    /**
     * Anomalie A1 (recette du 2026-11-24) : la création échouait faute de nom
     * en local, et créait une campagne sans nom sur SQL Server. Le nom est
     * maintenant calculé, et la limite saisie à l'ajout est enregistrée.
     */
    public function test_la_creation_enregistre_la_limite_et_un_nom(): void
    {
        $this->actingAs($this->gestionnaire());

        $this->creation()
            ->set('year.pending_payments_limit', 5)
            ->call('save')
            ->assertHasNoErrors();

        $year = Year::where('year_start_at', '2027-10-01')->where('type', 'Campagne principale')->latest('created_at')->first();

        $this->assertNotNull($year, 'La campagne doit être créée.');
        $this->assertSame('Campagne principale 2027-2028', $year->name);
        $this->assertSame(5, (int) $year->pending_payments_limit);
    }

    /** La limite est obligatoire à la création : sans elle, rien n'est créé. */
    public function test_une_creation_sans_limite_est_refusee(): void
    {
        $this->actingAs($this->gestionnaire());

        $this->creation()
            ->set('year.pending_payments_limit', '')
            ->call('save')
            ->assertHasErrors(['year.pending_payments_limit' => 'required']);

        $this->assertSame(0, Year::where('year_start_at', '2027-10-01')->where('type', 'Campagne principale')->count());
    }

    /** Anomalie A2 : le message d'erreur nomme le champ en français. */
    public function test_le_message_d_erreur_nomme_le_champ_en_francais(): void
    {
        $this->actingAs($this->gestionnaire());

        $composant = Livewire::test(EditYear::class, ['year' => $this->campagne()])
            ->set('year.pending_payments_limit', -1)
            ->call('update');

        // Livewire 2 n'a pas ->errors() : le sac d'erreurs est exposé tel quel.
        $message = $composant->lastErrorBag->first('year.pending_payments_limit');
        $this->assertStringContainsString('limite de paiements en attente', $message);
        $this->assertStringNotContainsString('pending', $message);
    }

    /** @dataProvider noms */
    public function test_le_nom_reprend_le_format_des_campagnes_existantes(string $type, string $debut, string $fin, string $attendu): void
    {
        $this->assertSame($attendu, CreateYear::nomDeCampagne($type, $debut, $fin));
    }

    public function noms(): array
    {
        return [
            'deux années' => ['Campagne principale', '2026-09-01', '2027-08-31', 'Campagne principale 2026-2027'],
            'une seule année' => ['Campagne intermédiaire', '2027-04-01', '2027-09-30', 'Campagne intermédiaire 2027'],
            'espaces autour du type' => [' Campagne principale ', '2026-09-01', '2027-08-31', 'Campagne principale 2026-2027'],
        ];
    }

    public function test_la_creation_part_sans_limite_et_valide_la_saisie(): void
    {
        $this->actingAs($this->gestionnaire());

        Livewire::test(CreateYear::class)
            ->assertSet('year.pending_payments_limit', null)
            ->set('year.pending_payments_limit', 10)
            ->assertSet('year.pending_payments_limit', 10)
            ->call('save')
            ->assertHasNoErrors('year.pending_payments_limit');

        Livewire::test(CreateYear::class)
            ->set('year.pending_payments_limit', -3)
            ->call('save')
            ->assertHasErrors(['year.pending_payments_limit' => 'min']);
    }

    public function test_la_modification_refuse_une_limite_negative(): void
    {
        $this->actingAs($this->gestionnaire());

        Livewire::test(EditYear::class, ['year' => $this->campagne()])
            ->set('year.pending_payments_limit', -1)
            ->call('update')
            ->assertHasErrors(['year.pending_payments_limit' => 'min']);
    }

    public function test_la_modification_enregistre_une_limite(): void
    {
        $this->actingAs($this->gestionnaire());
        $year = $this->campagne();

        Livewire::test(EditYear::class, ['year' => $year])
            ->set('year.pending_payments_limit', 10)
            ->call('denied')
            ->assertHasNoErrors();

        $this->assertSame(10, (int) $year->fresh()->pending_payments_limit);
    }

    /**
     * La limite est obligatoire à la modification : vider le champ est refusé
     * et la limite en place est conservée. (Sans ce refus, SQL Server aurait
     * converti la chaîne vide en 0 et bloqué tout le terrain.)
     */
    public function test_vider_le_champ_est_refuse(): void
    {
        $this->actingAs($this->gestionnaire());
        $year = $this->campagne(['pending_payments_limit' => 10]);

        Livewire::test(EditYear::class, ['year' => $year])
            ->set('year.pending_payments_limit', '')
            ->call('denied')
            ->assertHasErrors(['year.pending_payments_limit' => 'required']);

        $this->assertSame(10, (int) $year->fresh()->pending_payments_limit);
    }

    /**
     * Une campagne enregistrée avant cette règle n'a pas de limite : l'ouvrir
     * en modification oblige à en saisir une avant d'enregistrer.
     */
    public function test_une_campagne_sans_limite_doit_en_recevoir_une_a_la_modification(): void
    {
        $this->actingAs($this->gestionnaire());
        $year = $this->campagne(['pending_payments_limit' => null]);

        Livewire::test(EditYear::class, ['year' => $year])
            ->call('update')
            ->assertHasErrors(['year.pending_payments_limit' => 'required']);
    }

    public function test_zero_est_une_limite_valide(): void
    {
        $this->actingAs($this->gestionnaire());
        $year = $this->campagne();

        Livewire::test(EditYear::class, ['year' => $year])
            ->set('year.pending_payments_limit', 0)
            ->call('denied')
            ->assertHasNoErrors();

        $this->assertSame(0, (int) $year->fresh()->pending_payments_limit);
        $this->assertNotNull($year->fresh()->pending_payments_limit);
    }
}
