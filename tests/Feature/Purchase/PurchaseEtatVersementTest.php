<?php

namespace Tests\Feature\Purchase;

use App\Models\Agribusiness;
use App\Models\FarmerPayout;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use App\Services\Purchase\PurchaseListService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ============================================================================
 *  COLONNE « ÉTAT » — L'ARGENT EST-IL ARRIVÉ CHEZ LE PRODUCTEUR ?
 * ============================================================================
 *
 * Deux niveaux, testés séparément parce qu'ils peuvent casser indépendamment :
 *
 *  1. LA RÈGLE — Purchase::etatVersement() traduit un canal et un état en un
 *     verdict lisible. Testable sans base : on construit l'objet en mémoire.
 *
 *  2. LE RAPPROCHEMENT — PurchaseListService retrouve l'opération Panelys de
 *     chaque achat en une seule sous-requête. C'est là que se joue le risque
 *     réel : afficher le versement d'un producteur sur l'achat d'un autre.
 *
 * ----------------------------------------------------------------------------
 *  LE CAS QUI JUSTIFIE TOUTE LA COLONNE
 * ----------------------------------------------------------------------------
 *
 * Un achat Mobile Money marqué « PAYE » dont le producteur n'a rien reçu. Ce
 * n'est pas une anomalie : l'achat passe PAYE dès que le DÉPÔT aboutit, et le
 * versement vers le téléphone échoue parfois ensuite. Sans cette colonne, rien à
 * l'écran ne distingue ce cas d'un paiement réussi.
 */
class PurchaseEtatVersementTest extends TestCase
{
    use DatabaseTransactions;

    // ========================================================================
    // 1. LA RÈGLE
    // ========================================================================

    public function test_un_achat_carte_paye_prouve_le_credit_de_la_carte(): void
    {
        $achat = new Purchase();
        $achat->gateway = null;
        $achat->status = 'PAYE';
        $achat->amount_push = 14000;
        $achat->cash_amount = 0;

        $etat = $achat->etatVersement();

        $this->assertSame('ok', $etat['ton']);
        $this->assertSame('Credite sur la carte', $etat['libelle']);
    }

    public function test_un_achat_carte_impaye_signale_un_echec(): void
    {
        $achat = new Purchase();
        $achat->gateway = null;
        $achat->status = 'IMPAYE';
        $achat->amount_push = 14000;
        $achat->cash_amount = 0;

        $this->assertSame('echec', $achat->etatVersement()['ton']);
    }

    /**
     * Un achat réglé intégralement en espèces n'a rien envoyé sur une carte :
     * annoncer « crédité sur la carte » y serait faux, même si le statut est PAYE.
     */
    public function test_un_achat_tout_en_especes_ne_parle_pas_de_carte(): void
    {
        $achat = new Purchase();
        $achat->gateway = null;
        $achat->status = 'PAYE';
        $achat->amount_push = 0;
        $achat->cash_amount = 14000;

        $etat = $achat->etatVersement();

        $this->assertSame('neutre', $etat['ton']);
        $this->assertStringContainsString('especes', $etat['libelle']);
    }

    public function test_un_versement_mobile_money_regle_est_le_seul_etat_vert(): void
    {
        $achat = $this->achatMobileMoney(FarmerPayout::STATE_PAID);

        $etat = $achat->etatVersement();

        $this->assertSame('ok', $etat['ton']);
        $this->assertSame('Recu sur le telephone', $etat['libelle']);
    }

    /**
     * ⚠️ LE CŒUR DU SUJET.
     *
     * L'achat est PAYE — le dépôt a abouti — et pourtant le producteur n'a rien
     * reçu. La colonne doit alerter, surtout pas rassurer.
     */
    public function test_un_achat_paye_dont_le_versement_a_echoue_reste_alertant(): void
    {
        $achat = $this->achatMobileMoney(FarmerPayout::STATE_PAYOUT_FAILED);
        $achat->status = 'PAYE';

        $etat = $achat->etatVersement();

        $this->assertSame('alerte', $etat['ton'], "Un achat payé au dépôt mais non reçu ne doit jamais s'afficher en vert.");
        $this->assertSame('Sorti, non recu', $etat['libelle']);
    }

    public function test_un_echec_de_depot_est_le_seul_echec_sans_argent_sorti(): void
    {
        $etat = $this->achatMobileMoney(FarmerPayout::STATE_DEPOSIT_FAILED)->etatVersement();

        $this->assertSame('echec', $etat['ton']);
        $this->assertStringContainsString("Rien n'est sorti", $etat['detail']);
    }

    public function test_un_versement_en_cours_de_reglement_est_en_attente(): void
    {
        $etat = $this->achatMobileMoney(FarmerPayout::STATE_COMPLETED_PENDING_SETTLEMENT)->etatVersement();

        $this->assertSame('attente', $etat['ton']);
    }

    /**
     * Sans attribut « etat_versement », on répond « introuvable » — on ne
     * déclenche SURTOUT PAS la relation farmerPayout(), qui ferait une requête
     * par ligne affichée.
     */
    public function test_un_achat_mobile_money_sans_versement_rapproche_le_dit(): void
    {
        $achat = new Purchase();
        $achat->gateway = Purchase::GATEWAY_MOBILE_MONEY;

        $this->assertSame('Versement introuvable', $achat->etatVersement()['libelle']);
    }

    // ========================================================================
    // 2. LE RAPPROCHEMENT EN BASE
    // ========================================================================

    /**
     * La sous-requête retrouve le versement par le MOTIF de l'opération, bâti sur
     * la référence d'origine de l'achat.
     */
    public function test_la_liste_rapproche_le_versement_par_le_motif(): void
    {
        [$coop, $delegue, $annee] = $this->contexte();

        $achat = $this->achatEnBase($delegue, $annee, 'SETBC-001', 'SETBC-001');
        $this->versementEnBase($achat->farmer_id, [
            'transaction_reason' => Purchase::PAYOUT_REASON_PREFIX . 'SETBC-001',
            'state' => FarmerPayout::STATE_PAID,
        ]);

        $ligne = $this->ligneDeListe($delegue, $coop, $annee, $achat->id);

        $this->assertSame(FarmerPayout::STATE_PAID, $ligne->etat_versement);
        $this->assertSame('ok', $ligne->etatVersement()['ton']);
    }

    /**
     * Une fois le dépôt abouti, purchases.reference porte la référence de dépôt.
     * Le motif ne correspond alors plus qu'à setbc_reference — d'où les deux clés.
     */
    public function test_la_liste_rapproche_encore_apres_le_remplacement_de_la_reference(): void
    {
        [$coop, $delegue, $annee] = $this->contexte();

        // reference remplacée par celle du dépôt, setbc_reference garde l'originale.
        $achat = $this->achatEnBase($delegue, $annee, 'DEPOT-XYZ', 'SETBC-002');
        $this->versementEnBase($achat->farmer_id, [
            'transaction_reason' => Purchase::PAYOUT_REASON_PREFIX . 'SETBC-002',
            'state' => FarmerPayout::STATE_PAYOUT_FAILED,
        ]);

        $ligne = $this->ligneDeListe($delegue, $coop, $annee, $achat->id);

        $this->assertSame(FarmerPayout::STATE_PAYOUT_FAILED, $ligne->etat_versement);
    }

    /**
     * ⚠️ Le rapprochement est borné au producteur de l'achat. Sans cela, on
     * afficherait le versement d'un producteur sur l'achat d'un autre.
     */
    public function test_le_versement_d_un_autre_producteur_n_est_jamais_rapproche(): void
    {
        [$coop, $delegue, $annee] = $this->contexte();

        $achat = $this->achatEnBase($delegue, $annee, 'SETBC-003', 'SETBC-003');

        // Même motif, mais rattaché à un AUTRE producteur bien réel : la clé
        // étrangère farmer_payouts.farmer_id interdit un identifiant inventé.
        $autreProducteur = \App\Models\Farmer::factory()->create();

        $this->versementEnBase($autreProducteur->id, [
            'transaction_reason' => Purchase::PAYOUT_REASON_PREFIX . 'SETBC-003',
            'state' => FarmerPayout::STATE_PAID,
        ]);

        $ligne = $this->ligneDeListe($delegue, $coop, $annee, $achat->id);

        $this->assertNull($ligne->etat_versement, "Le versement d'un autre producteur ne doit pas remonter.");
    }

    /** Deux opérations pour un même achat : c'est la plus récente qui décrit l'état. */
    public function test_la_liste_retient_le_versement_le_plus_recent(): void
    {
        [$coop, $delegue, $annee] = $this->contexte();

        $achat = $this->achatEnBase($delegue, $annee, 'SETBC-004', 'SETBC-004');

        $this->versementEnBase($achat->farmer_id, [
            'transaction_reason' => Purchase::PAYOUT_REASON_PREFIX . 'SETBC-004',
            'state' => FarmerPayout::STATE_DEPOSIT_FAILED,
        ]);
        $this->versementEnBase($achat->farmer_id, [
            'transaction_reason' => Purchase::PAYOUT_REASON_PREFIX . 'SETBC-004',
            'state' => FarmerPayout::STATE_PAID,
        ]);

        $ligne = $this->ligneDeListe($delegue, $coop, $annee, $achat->id);

        $this->assertSame(FarmerPayout::STATE_PAID, $ligne->etat_versement);
    }

    // ========================================================================
    // OUTILLAGE
    // ========================================================================

    private function achatMobileMoney(string $etat): Purchase
    {
        $achat = new Purchase();
        $achat->gateway = Purchase::GATEWAY_MOBILE_MONEY;
        $achat->etat_versement = $etat;

        return $achat;
    }

    /** @return array{0: Agribusiness, 1: User, 2: Year} */
    private function contexte(): array
    {
        $cacao = Speculation::factory()->cacao()->create();
        $annee = Year::factory()->current()->forSpeculation($cacao)->create();
        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'DELEGUE']);

        return [$coop, $delegue, $annee];
    }

    private function achatEnBase(User $delegue, Year $annee, string $reference, string $setbcReference): Purchase
    {
        $achat = Purchase::factory()->byUser($delegue)->forYear($annee)->create([
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            'status' => 'PAYE',
        ]);

        // Références posées après coup : la factory en génère les siennes.
        DB::table('purchases')->where('id', $achat->id)->update([
            'reference' => $reference,
            'setbc_reference' => $setbcReference,
        ]);

        return $achat->fresh();
    }

    private function versementEnBase($farmerId, array $attributs): void
    {
        FarmerPayout::create(array_merge([
            'partner_reference' => (string) Str::uuid(),
            'farmer_id' => $farmerId,
            'matricule' => 'M-TEST',
            'sender_number' => '0700000000',
            'pos_id' => 1,
            'deposit_amount' => 10000,
            'payout_amount' => 10000,
            'receiver_prefix' => '225',
            'receiver_reference' => '0700000001',
            'gateway' => FarmerPayout::GATEWAY_MOBILE_MONEY,
        ], $attributs));
    }

    /** La ligne telle que l'écran la reçoit, sous-requête d'état comprise. */
    private function ligneDeListe(User $delegue, Agribusiness $coop, Year $annee, $achatId): Purchase
    {
        $ligne = (new PurchaseListService($delegue, $coop->id, 'tout', $annee->id))
            ->query()
            ->where('purchases.id', $achatId)
            ->first();

        $this->assertNotNull($ligne, "L'achat doit être visible dans la liste du délégué.");

        return $ligne;
    }
}
