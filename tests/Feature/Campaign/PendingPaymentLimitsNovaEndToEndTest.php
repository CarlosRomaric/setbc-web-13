<?php

namespace Tests\Feature\Campaign;

use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * De bout en bout, chemin Nova : un administrateur des campagnes fixe la
 * limite de paiements en attente dans Nova, et l'application mobile la lit
 * sur GET /api/v1/pending-payment-limits.
 *
 * Seuls les comptes listés dans YearPolicy (kone, eric, nadou, conseilcc)
 * peuvent modifier une campagne dans Nova.
 */
class PendingPaymentLimitsNovaEndToEndTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Year::query()->where('state', 1)->update(['state' => 2]);
    }

    private function adminNova(): User
    {
        return User::where('username', 'eric')->first()
            ?? User::factory()->create(['username' => 'eric']);
    }

    private function limiteLueParLeMobile(Year $year)
    {
        Passport::actingAs(User::factory()->create());

        return collect($this->getJson('/api/v1/pending-payment-limits')->assertOk()->json('data.campaigns'))
            ->firstWhere('year_id', (string) $year->id)['pending_payments_limit'];
    }

    public function test_une_limite_fixee_dans_nova_est_lue_par_le_mobile(): void
    {
        $year = Year::factory()->current()->create();

        $this->actingAs($this->adminNova())
            ->putJson("/nova-api/years/{$year->id}", ['pending_payments_limit' => 10])
            ->assertOk();

        $this->assertSame(10, $this->limiteLueParLeMobile($year));
    }

    /** La limite est obligatoire dans Nova : la vider est refusé, l'ancienne reste. */
    public function test_vider_le_champ_dans_nova_est_refuse(): void
    {
        $year = Year::factory()->current()->create(['pending_payments_limit' => 10]);

        $this->actingAs($this->adminNova())
            ->putJson("/nova-api/years/{$year->id}", ['pending_payments_limit' => null])
            ->assertStatus(422)
            ->assertJsonValidationErrors('pending_payments_limit');

        $this->assertSame(10, (int) $year->fresh()->pending_payments_limit);
        $this->assertSame(10, $this->limiteLueParLeMobile($year));
    }

    /** Une modification Nova qui n'envoie pas la limite est refusée elle aussi. */
    public function test_une_modification_nova_sans_limite_est_refusee(): void
    {
        $year = Year::factory()->current()->create(['pending_payments_limit' => null]);

        $this->actingAs($this->adminNova())
            ->putJson("/nova-api/years/{$year->id}", ['price' => 1300])
            ->assertStatus(422)
            ->assertJsonValidationErrors('pending_payments_limit');
    }

    public function test_nova_refuse_une_limite_negative(): void
    {
        $year = Year::factory()->current()->create(['pending_payments_limit' => 5]);

        $this->actingAs($this->adminNova())
            ->putJson("/nova-api/years/{$year->id}", ['pending_payments_limit' => -2])
            ->assertStatus(422)
            ->assertJsonValidationErrors('pending_payments_limit');

        $this->assertSame(5, (int) $year->fresh()->pending_payments_limit);
    }

    public function test_nova_refuse_un_compte_hors_liste(): void
    {
        $year = Year::factory()->current()->create(['pending_payments_limit' => 5]);

        $this->actingAs(User::factory()->create(['username' => 'qa_hors_liste']))
            ->putJson("/nova-api/years/{$year->id}", ['pending_payments_limit' => 40])
            ->assertForbidden();

        $this->assertSame(5, (int) $year->fresh()->pending_payments_limit);
    }
}
