<?php

namespace Tests\Feature\Purchase;

use App\Http\Livewire\PaiementFailed\PaiementFailedTable;
use App\Models\Farmer;
use App\Models\PaiementFailed;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Year;
use App\Nova\Filters\PaiementFailedEtatFilter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE BACK-OFFICE DISTINGUE « ÉCHEC » ET « EN VÉRIFICATION »
 * ============================================================================
 *
 * Les deux sont IMPAYE en base. Mais un ÉCHEC, c'est Push qui a refusé : on
 * relance. Une VÉRIFICATION, c'est Push qui n'a pas répondu : le producteur a
 * peut-être été payé, on ne relance PAS. L'opérateur doit le voir d'un coup
 * d'œil (orange contre rouge) et pouvoir filtrer l'un ou l'autre.
 */
class PaiementEnVerificationBackOfficeTest extends TestCase
{
    use DatabaseTransactions;

    private User $delegue;
    private Farmer $farmer;
    private Year $year;

    protected function setUp(): void
    {
        parent::setUp();

        $this->delegue = User::factory()->create(['type' => 'DELEGUE', 'phone' => '0505050507']);
        $this->farmer = Farmer::factory()->create(['phone' => '0700000033', 'identifier' => 'MAT-BO-1']);
        $this->year = Year::factory()->create();
    }

    private function achat(string $reference, bool $enVerification): Purchase
    {
        $purchase = Purchase::forceCreate([
            'reference' => $reference,
            'farmer_id' => $this->farmer->id,
            'user_id' => $this->delegue->id,
            'year_id' => $this->year->id,
            'status' => 'IMPAYE',
            'origin' => 'ONLINE',
            'type' => 'INDIVIDUELLE',
            'amount_push' => 10000,
            'cash_amount' => 0,
            'total_weight' => 2,
        ]);

        PaiementFailed::forceCreate([
            'reference' => $reference,
            'pos_id' => '1143',
            'sender' => '2250752970757',
            'receiver' => $this->farmer->phone,
            'amount' => 10000,
            'type' => 'ONLINE',
            'reason' => $enVerification ? PaiementFailed::MOTIF_VERIFICATION : 'Solde insuffisant',
            'user_id' => $this->delegue->id,
            'status' => 'IMPAYE',
            'pending_verification' => $enVerification,
        ]);

        return $purchase->fresh();
    }

    public function test_l_etat_lisible_d_une_ligne_separe_echec_verification_et_paye(): void
    {
        $echec = $this->achat('P-BO-ECHEC', false)->paiementFaileds->first();
        $verif = $this->achat('P-BO-VERIF', true)->paiementFaileds->first();

        $this->assertSame(PaiementFailed::ETAT_ECHEC, $echec->etat());
        $this->assertSame(PaiementFailed::ETAT_VERIFICATION, $verif->etat());
        $this->assertStringContainsString('ne pas relancer', $verif->libelleEtat());

        $verif->status = 'PAYE';
        $this->assertSame(PaiementFailed::ETAT_PAYE, $verif->etat());
    }

    public function test_l_achat_sait_s_il_attend_push_plutot_qu_une_relance(): void
    {
        $this->assertFalse($this->achat('P-BO-ECHEC', false)->paiementEnVerification());
        $this->assertTrue($this->achat('P-BO-VERIF', true)->paiementEnVerification());
    }

    public function test_la_colonne_mode_de_paiement_affiche_orange_pour_une_verification_et_rouge_pour_un_echec(): void
    {
        $verif = view('backend.paiement-failed.payment-type', ['row' => $this->achat('P-BO-VERIF', true)])->render();
        $echec = view('backend.paiement-failed.payment-type', ['row' => $this->achat('P-BO-ECHEC', false)])->render();

        $this->assertStringContainsString('EN VERIFICATION PUSH', $verif);
        $this->assertStringContainsString('text-amber-600', $verif);
        $this->assertStringNotContainsString('ECHEC', $verif);

        $this->assertStringContainsString('ECHEC - A RELANCER', $echec);
        $this->assertStringContainsString('text-red-600', $echec);
        $this->assertStringNotContainsString('VERIFICATION', $echec);
    }

    public function test_la_fiche_achat_dit_verification_plutot_que_paiement_en_attente(): void
    {
        $verif = view('backend.purchase.origin', ['row' => $this->achat('P-BO-VERIF', true)])->render();
        $echec = view('backend.purchase.origin', ['row' => $this->achat('P-BO-ECHEC', false)])->render();

        $this->assertStringContainsString('PAIEMENT EN VERIFICATION PUSH', $verif);
        $this->assertStringNotContainsString('PAIEMENT EN ATTENTE', $verif);

        $this->assertStringContainsString('PAIEMENT EN ATTENTE', $echec);
        $this->assertStringNotContainsString('VERIFICATION', $echec);
    }

    public function test_la_fenetre_raison_explique_qu_une_verification_n_est_pas_un_echec(): void
    {
        // html_entity_decode : Blade echappe l'apostrophe de « l'echec » en &#039;.
        $verif = html_entity_decode(view('livewire.paiement-failed.show', ['paiementFailed' => $this->achat('P-BO-VERIF', true)->paiementFaileds->first()])->render());
        $echec = html_entity_decode(view('livewire.paiement-failed.show', ['paiementFailed' => $this->achat('P-BO-ECHEC', false)->paiementFaileds->first()])->render());

        $this->assertStringContainsString('Paiement en verification chez Push', $verif);
        $this->assertStringContainsString("n'est pas un echec", $verif);
        $this->assertStringContainsString("Raison de l'echec", $echec);
        $this->assertStringNotContainsString("n'est pas un echec", $echec);
    }

    public function test_le_tableau_des_paiements_en_attente_filtre_echec_ou_verification(): void
    {
        $cooperative = User::factory()->create(['type' => 'COOPERATIVE', 'agribusiness_id' => $this->delegue->agribusiness_id]);
        $this->actingAs($cooperative);

        $this->achat('P-BO-ECHEC', false);
        $this->achat('P-BO-VERIF', true);

        $tableau = new PaiementFailedTable('tableau-test');

        $tous = $tableau->query()->pluck('reference')->all();
        $this->assertContains('P-BO-ECHEC', $tous);
        $this->assertContains('P-BO-VERIF', $tous);

        $tableau->filters = ['etat' => 'verification'];
        $this->assertSame(['P-BO-VERIF'], $tableau->query()->pluck('reference')->all());

        $tableau->filters = ['etat' => 'echec'];
        $this->assertSame(['P-BO-ECHEC'], $tableau->query()->pluck('reference')->all());
    }

    public function test_le_filtre_nova_separe_les_deux_etats(): void
    {
        $this->achat('P-BO-ECHEC', false);
        $this->achat('P-BO-VERIF', true);

        $filtre = new PaiementFailedEtatFilter();
        $base = fn () => PaiementFailed::query()->whereIn('reference', ['P-BO-ECHEC', 'P-BO-VERIF']);

        $this->assertSame(['P-BO-VERIF'], $filtre->apply(new Request(), $base(), PaiementFailed::ETAT_VERIFICATION)->pluck('reference')->all());
        $this->assertSame(['P-BO-ECHEC'], $filtre->apply(new Request(), $base(), PaiementFailed::ETAT_ECHEC)->pluck('reference')->all());
        $this->assertSame([], $filtre->apply(new Request(), $base(), PaiementFailed::ETAT_PAYE)->pluck('reference')->all());
        $this->assertArrayHasKey(PaiementFailed::LIBELLES_ETAT[PaiementFailed::ETAT_VERIFICATION], $filtre->options(new Request()));
    }
}
