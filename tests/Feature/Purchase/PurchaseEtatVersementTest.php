<?php

namespace Tests\Feature\Purchase;

use App\Models\Agribusiness;
use App\Models\Depotvente;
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

    /**
     * « IMPAYE » designe une file d'attente, pas une fin de parcours : la ligne
     * paiement_failed creee au meme moment est ce que le delegue relance depuis
     * son terminal. Le libelle doit donc dicter le geste, pas constater l'echec.
     */
    public function test_un_achat_carte_impaye_demande_une_relance(): void
    {
        $achat = new Purchase();
        $achat->gateway = null;
        $achat->status = 'IMPAYE';
        $achat->amount_push = 14000;
        $achat->cash_amount = 0;

        $etat = $achat->etatVersement();

        $this->assertSame('Relance a effectuer', $etat['libelle']);
        $this->assertSame('alerte', $etat['ton'], "Le rouge reste reserve a ce qu'aucun geste ne denoue.");
        $this->assertStringContainsString('terminal', $etat['detail'], "Le detail doit nommer l'action attendue.");
    }

    /** Un depot-vente non regle prime : il n'y a pas encore de paiement a relancer. */
    public function test_un_depot_vente_impaye_reste_un_depot_vente_a_regler(): void
    {
        $achat = $this->achatEnDepotVente('0', null);
        $achat->status = 'IMPAYE';

        $this->assertSame('Pas encore regle', $achat->etatVersement()['libelle']);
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
    // 1 bis. LE DÉPÔT-VENTE
    // ========================================================================

    /**
     * En dépôt-vente, la coopérative emporte la marchandise et paie plus tard.
     * L'achat reste donc sans statut de paiement — ce qui l'envoyait dans la
     * branche carte et l'affichait « Statut inconnu ». Il n'a rien d'inconnu.
     */
    public function test_un_depot_vente_non_regle_annonce_une_dette_pas_un_statut_inconnu(): void
    {
        $etat = $this->achatEnDepotVente('0', null)->etatVersement();

        $this->assertSame('Pas encore regle', $etat['libelle']);
        $this->assertSame('attente', $etat['ton']);
        $this->assertStringNotContainsString('inconnu', $etat['libelle']);
    }

    /** L'échéance guide l'agent : elle figure dans le détail quand elle est connue. */
    public function test_le_detail_d_un_depot_vente_porte_son_echeance(): void
    {
        $etat = $this->achatEnDepotVente('0', '2026-04-30')->etatVersement();

        $this->assertStringContainsString('30-04-2026', $etat['detail']);
    }

    /**
     * ⚠️ L'ORDRE DES TESTS DANS etatVersement() EST LE SUJET.
     *
     * Le dépôt-vente est examiné AVANT le canal : tant que la coopérative n'a pas
     * payé, la question « par quel canal ? » n'a pas de réponse. Un achat marqué
     * Mobile Money et réglé côté versement ne doit donc pas passer pour reçu.
     */
    public function test_un_depot_vente_non_regle_l_emporte_sur_le_canal_mobile_money(): void
    {
        $achat = $this->achatEnDepotVente('0', null);
        $achat->gateway = Purchase::GATEWAY_MOBILE_MONEY;
        $achat->etat_versement = FarmerPayout::STATE_PAID;

        $this->assertSame('Pas encore regle', $achat->etatVersement()['libelle']);
    }

    /**
     * Une fois réglé, PaiementDepotVente écrit status = 1 sur le dépôt-vente et
     * « PAYE » sur l'achat, avec le montant carte. L'achat se lit alors comme
     * n'importe quel achat carte — le règlement passe bien par la carte.
     */
    public function test_un_depot_vente_regle_redevient_un_achat_carte_ordinaire(): void
    {
        $achat = $this->achatEnDepotVente('1', null);
        $achat->status = 'PAYE';

        $etat = $achat->etatVersement();

        $this->assertSame('Credite sur la carte', $etat['libelle']);
        $this->assertSame('ok', $etat['ton']);
    }

    /** Un statut inattendu compte comme non réglé : mieux vaut annoncer une dette. */
    public function test_un_statut_de_depot_vente_inattendu_est_traite_comme_non_regle(): void
    {
        $this->assertSame('Pas encore regle', $this->achatEnDepotVente(null, null)->etatVersement()['libelle']);
        $this->assertSame('Pas encore regle', $this->achatEnDepotVente('2', null)->etatVersement()['libelle']);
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

    /**
     * Un achat porteur d'une ligne dépôt-vente, sans base : la relation est posée
     * à la main, exactement comme PurchaseListService la précharge dans la liste.
     */
    private function achatEnDepotVente($statutDepotVente, $echeance): Purchase
    {
        $depotvente = new Depotvente();
        $depotvente->status = $statutDepotVente;
        $depotvente->due_date = $echeance;

        $achat = new Purchase();
        $achat->amount_push = 14000;
        $achat->cash_amount = 0;
        $achat->setRelation('depotventes', collect([$depotvente]));

        return $achat;
    }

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
