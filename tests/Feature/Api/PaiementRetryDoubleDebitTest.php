<?php

namespace Tests\Feature\Api;

use App\Models\FarmerPayout;
use App\Models\PaiementFailed;
use App\Models\Purchase;
use App\Services\PanelysPushClient;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakePanelysPushClient;
use Tests\Support\FakePush;
use Tests\TestCase;

/**
 * ============================================================================
 *  LA RELANCE NE PAIE QU'UNE FOIS (/api/v1/payment-retry)
 * ============================================================================
 *
 * ⚠️ 21 APPELS, 3 DÉBITS RÉELS. Constaté en QA le 03/09/2026.
 *
 * Un délégué a relancé 21 fois le paiement d'un même achat Mobile Money. Trois
 * relances sont allées au bout : il a été débité trois fois, et le producteur a
 * reçu trois dépôts. Les dix-huit autres ont rendu une erreur 500 — ce qui a
 * probablement poussé le mobile à insister.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI TROIS DÉBITS ET NON UN
 * ----------------------------------------------------------------------------
 *
 * La relance faisait « je vérifie, puis j'agis » : elle lisait la ligne
 * paiement_failed, envoyait l'argent, PUIS supprimait la ligne. Cette
 * suppression — arrivée en DERNIER — était la SEULE chose qui empêchait une
 * deuxième relance. Tout le temps de l'aller-retour avec Panelys constituait
 * donc une fenêtre pendant laquelle une autre requête relisait la même ligne,
 * la croyait encore à payer, et repartait avec une référence neuve. Trois
 * références différentes : pour Panelys, trois opérations distinctes, que sa
 * propre protection anti-doublon ne pouvait pas rapprocher.
 *
 * Ces tests couvrent les quatre défenses ajoutées, chacune suffisante à elle
 * seule pour que l'incident n'ait pas lieu.
 */
class PaiementRetryDoubleDebitTest extends TestCase
{
    use DatabaseTransactions;

    private FakePanelysPushClient $pushClient;

    private FakePush $push;

    protected function setUp(): void
    {
        parent::setUp();

        // Les deux canaux sont remplacés : laisser l'un des deux réel enverrait
        // de vrais ordres de paiement à la passerelle.
        $this->pushClient = new FakePanelysPushClient();
        $this->app->instance(PanelysPushClient::class, $this->pushClient);

        $this->push = new FakePush();
        $this->app->instance('push', $this->push);

        // ⚠️ SANS CECI, LA SUITE ENVOIE DE VRAIS SMS.
        //
        // QUEUE_CONNECTION vaut « sync » en test : SendSmsJob::dispatch() n'est
        // pas mis en file, il s'EXÉCUTE sur place et appelle la passerelle SMS.
        // Plusieurs tests d'ici font aboutir une relance — donc un reçu d'achat
        // réel à chaque exécution. Même raison que dans
        // PaiementRetryMobileMoneyTest, où le symptôme n'était même pas un test
        // en échec : PHP mourait à l'extinction, après le « OK ».
        Queue::fake();
    }

    /** L'achat Mobile Money en échec de l'incident, réduit à l'essentiel. */
    private function achatEnEchec(string $reference = 'P-DOUBLE-001'): array
    {
        $delegue = \App\Models\User::factory()->create(['type' => 'DELEGUE']);
        $farmer = \App\Models\Farmer::factory()->create(['phone' => '0700000021']);
        $year = \App\Models\Year::factory()->create();

        $purchase = Purchase::forceCreate([
            'reference' => $reference,
            'farmer_id' => $farmer->id,
            'user_id' => $delegue->id,
            'year_id' => $year->id,
            'status' => 'IMPAYE',
            'origin' => 'ONLINE',
            'type' => 'INDIVIDUELLE',
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            'deposit_amount' => 14000,
            'mobile_money_phone' => '0788547647',
            'amount_push' => 0,
            'cash_amount' => 0,
            'total_weight' => 2,
        ]);

        $echec = PaiementFailed::forceCreate([
            'reference' => $reference,
            'pos_id' => '1143',
            'sender' => '2250752970757',
            'receiver' => '0788547647',
            'amount' => 14000,
            'type' => 'ONLINE',
            'reason' => 'Le transfert producteur est momentanement indisponible',
            'user_id' => $delegue->id,
            'status' => 'IMPAYE',
        ]);

        $this->actingAs($delegue, 'api');

        return [$purchase, $echec, $delegue, $farmer];
    }

    /**
     * ========================================================================
     *  (a) LE VERROU — la défense qui ferme la fenêtre
     * ========================================================================
     *
     * ⚠️ CE TEST REPRODUIT LE CHEVAUCHEMENT, PAS UN DOUBLE CLIC.
     *
     * On ne peut pas lancer deux requêtes HTTP simultanées depuis un test
     * séquentiel. On tient donc le verrou à la main — exactement l'état dans
     * lequel se trouve le système pendant qu'une première relance attend la
     * réponse de Panelys — et on envoie la seconde requête dans cette fenêtre.
     *
     * L'assertion qui compte est la SECONDE : aucun appel n'atteint Panelys. Un
     * refus qui laisserait quand même partir le dépôt ne servirait à rien.
     */
    public function test_une_relance_pendant_une_autre_est_refusee_sans_atteindre_panelys(): void
    {
        [$purchase, $echec] = $this->achatEnEchec();

        $premiere = Cache::lock('payment-retry:'.$echec->id, 120);
        $this->assertTrue($premiere->get(), 'Le verrou de la premiere relance n\'a pas pu etre pris.');

        $this->postJson('/api/v1/payment-retry', ['id' => $echec->id])->assertStatus(409);

        $this->assertCount(0, $this->pushClient->calls, 'Une relance concurrente est partie chez Panelys.');
        $this->assertSame('IMPAYE', $purchase->fresh()->status);

        $premiere->release();
    }

    /**
     * Et le verrou est RENDU à la fin : sinon un échec réseau rendrait le
     * paiement irrelançable pendant deux minutes, ce qui serait un second
     * incident greffé sur le premier.
     */
    public function test_le_verrou_est_relache_apres_la_relance(): void
    {
        [$purchase, $echec] = $this->achatEnEchec();

        $this->postJson('/api/v1/payment-retry', ['id' => $echec->id])->assertOk();

        $verrou = Cache::lock('payment-retry:'.$echec->id, 120);
        $this->assertTrue($verrou->get(), 'Le verrou n\'a pas ete relache : le paiement reste bloque.');
        $verrou->release();
    }

    /** Même après un refus de Panelys, le verrou est rendu et la relance reste possible. */
    public function test_le_verrou_est_relache_meme_quand_panelys_refuse(): void
    {
        [$purchase, $echec] = $this->achatEnEchec();
        $this->pushClient->shouldFailWithReference = true;

        $this->postJson('/api/v1/payment-retry', ['id' => $echec->id])->assertStatus(400);

        $verrou = Cache::lock('payment-retry:'.$echec->id, 120);
        $this->assertTrue($verrou->get(), 'Un refus de Panelys ne doit pas condamner le paiement.');
        $verrou->release();
    }

    /**
     * ========================================================================
     *  (b) LE REFUS LISIBLE — ce qui a arrêté la boucle du mobile
     * ========================================================================
     *
     * ⚠️ 500 CONTRE 409, ET LA DIFFÉRENCE N'EST PAS COSMÉTIQUE.
     *
     * La ligne paiement_failed disparaît dès qu'une relance aboutit : ne plus la
     * trouver signifie « déjà payé », pas « panne ». Avant, on lisait une
     * propriété sur null et le serveur rendait 500 — que le mobile traite comme
     * une panne passagère, donc il recommence. C'est ce qui a produit 18 des 21
     * appels de l'incident.
     */
    public function test_une_relance_dont_la_ligne_a_disparu_est_refusee_et_non_plantee(): void
    {
        [$purchase, $echec] = $this->achatEnEchec();
        $idSupprime = $echec->id;
        $echec->delete();

        $reponse = $this->postJson('/api/v1/payment-retry', ['id' => $idSupprime]);

        $reponse->assertStatus(409);
        $reponse->assertJson(['success' => false]);
        $this->assertCount(0, $this->pushClient->calls);
    }

    /**
     * ⚠️ SECOND GARDE-FOU, INDÉPENDANT DE LA LIGNE D'ÉCHEC.
     *
     * Si celle-ci survit à un paiement abouti — réponse Panelys perdue,
     * suppression échouée — c'est le statut de l'achat qui doit arrêter la
     * relance. Sans lui, un achat déjà payé serait repayé sans discussion.
     */
    public function test_un_achat_deja_paye_n_est_pas_repaye(): void
    {
        [$purchase, $echec] = $this->achatEnEchec();
        $purchase->update(['status' => 'PAYE']);

        $this->postJson('/api/v1/payment-retry', ['id' => $echec->id])->assertStatus(409);

        $this->assertCount(0, $this->pushClient->calls, 'Un achat deja paye est reparti chez Panelys.');
    }

    /**
     * ========================================================================
     *  (c) LA GARDE DE FOND — la seule qui couvre les deux portes d'entrée
     * ========================================================================
     *
     * Un dépôt déjà abouti pour le même achat fait foi, quoi qu'il reste en base
     * ailleurs. On rend l'opération existante au lieu d'en lancer une seconde :
     * l'achat est marqué payé exactement comme la première fois, et la relance
     * devient rejouable sans risque — ce qui est tout son intérêt.
     */
    public function test_un_depot_deja_abouti_pour_cet_achat_n_est_pas_rejoue(): void
    {
        [$purchase, $echec, $delegue, $farmer] = $this->achatEnEchec();

        $abouti = FarmerPayout::forceCreate([
            'partner_reference' => 'DEJA-PAYE-001',
            'farmer_id' => $farmer->id,
            'matricule' => $farmer->identifier,
            'delegue_id' => $delegue->id,
            'sender_number' => '2250752970757',
            'pos_id' => 1143,
            'deposit_amount' => 14000,
            'payout_amount' => 14000,
            'receiver_prefix' => '225',
            'receiver_reference' => '0788547647',
            'gateway' => FarmerPayout::GATEWAY_MOBILE_MONEY,
            // ⚠️ La clé du rapprochement : l'achat, pas le montant.
            'transaction_reason' => 'Achat '.$purchase->reference,
            'state' => FarmerPayout::STATE_COMPLETED_PENDING_SETTLEMENT,
            'deposit_reference' => 'DEPOT-DEJA-FAIT',
            'attempts' => 1,
        ]);

        $this->postJson('/api/v1/payment-retry', ['id' => $echec->id])->assertOk();

        $this->assertCount(0, $this->pushClient->calls, 'Un depot deja abouti a ete rejoue : le delegue est debite deux fois.');
        $this->assertSame(1, (int) $abouti->fresh()->attempts, 'L\'operation existante ne doit pas etre re-emise.');
        $this->assertSame(1, FarmerPayout::where('transaction_reason', 'Achat '.$purchase->reference)->count());

        // L'achat est refermé malgré tout : c'est ce qui rend la relance idempotente.
        $this->assertSame('PAYE', $purchase->fresh()->status);
        $this->assertNull(PaiementFailed::find($echec->id));
    }

    /**
     * ⚠️ UN MONTANT MODIFIÉ NE DOIT PAS ROUVRIR LA PORTE.
     *
     * Le rapprochement des opérations en cours filtre sur le montant : un
     * montant différent d'une relance à l'autre suffisait à créer une opération
     * neuve. La garde de fond, elle, se rapproche sur l'achat — donc elle tient
     * même quand le montant bouge.
     */
    public function test_un_montant_different_ne_permet_pas_un_second_depot(): void
    {
        [$purchase, $echec, $delegue, $farmer] = $this->achatEnEchec();

        FarmerPayout::forceCreate([
            'partner_reference' => 'DEJA-PAYE-002',
            'farmer_id' => $farmer->id,
            'matricule' => $farmer->identifier,
            'delegue_id' => $delegue->id,
            'sender_number' => '2250752970757',
            'pos_id' => 1143,
            // Montant volontairement différent de celui de l'achat.
            'deposit_amount' => 9000,
            'payout_amount' => 9000,
            'receiver_prefix' => '225',
            'receiver_reference' => '0788547647',
            'gateway' => FarmerPayout::GATEWAY_MOBILE_MONEY,
            'transaction_reason' => 'Achat '.$purchase->reference,
            'state' => FarmerPayout::STATE_PAID,
            'attempts' => 1,
        ]);

        $this->postJson('/api/v1/payment-retry', ['id' => $echec->id]);

        $this->assertCount(0, $this->pushClient->calls, 'Un montant modifie a suffi a relancer un depot.');
    }

    /**
     * ⚠️ UN DÉPÔT EN ÉCHEC, LUI, RESTE RELANÇABLE.
     *
     * La garde ne doit bloquer que ce qui a ABOUTI. Confondre les deux
     * transformerait un échec technique en achat définitivement impayable.
     */
    public function test_un_depot_en_echec_reste_relancable(): void
    {
        [$purchase, $echec, $delegue, $farmer] = $this->achatEnEchec();

        FarmerPayout::forceCreate([
            'partner_reference' => 'ECHEC-001',
            'farmer_id' => $farmer->id,
            'matricule' => $farmer->identifier,
            'delegue_id' => $delegue->id,
            'sender_number' => '2250752970757',
            'pos_id' => 1143,
            'deposit_amount' => 14000,
            'payout_amount' => 14000,
            'receiver_prefix' => '225',
            'receiver_reference' => '0788547647',
            'gateway' => FarmerPayout::GATEWAY_MOBILE_MONEY,
            'transaction_reason' => 'Achat '.$purchase->reference,
            'state' => FarmerPayout::STATE_DEPOSIT_FAILED,
            'attempts' => 1,
        ]);

        $this->postJson('/api/v1/payment-retry', ['id' => $echec->id]);

        $this->assertCount(1, $this->pushClient->calls, 'Un depot refuse doit rester relancable.');
    }

    /**
     * ========================================================================
     *  ⚠️ UN ÉCHEC NE DOIT PAS CONDAMNER LE PAIEMENT
     * ========================================================================
     *
     * Le risque de toute protection anti-doublon : bloquer aussi ce qui n'a
     * JAMAIS abouti. Un délégué dont la première relance est refusée doit
     * pouvoir en lancer une seconde — sinon l'achat devient impayable, le
     * producteur n'est jamais réglé, et le correctif du double débit aurait
     * créé un incident pire que celui qu'il ferme.
     *
     * Ce test rejoue le parcours complet : refus de Panelys, puis relance.
     */
    public function test_une_relance_refusee_peut_etre_relancee_et_aboutir(): void
    {
        [$purchase, $echec] = $this->achatEnEchec();

        // Première relance : Panelys refuse le dépôt.
        $this->pushClient->shouldFailWithReference = true;
        $this->postJson('/api/v1/payment-retry', ['id' => $echec->id])->assertStatus(400);

        $this->assertSame('IMPAYE', $purchase->fresh()->status);
        $this->assertNotNull(PaiementFailed::find($echec->id), 'La ligne d\'echec doit rester relancable.');

        // Seconde relance : Panelys accepte.
        $this->pushClient->shouldFailWithReference = false;
        $this->postJson('/api/v1/payment-retry', ['id' => $echec->id])->assertOk();

        $this->assertCount(2, $this->pushClient->calls, 'La seconde relance n\'a pas atteint Panelys.');
        $this->assertSame('PAYE', $purchase->fresh()->status);
        $this->assertNull(PaiementFailed::find($echec->id));
    }

    /**
     * ⚠️ ET LA SECONDE RELANCE PORTE UNE RÉFÉRENCE NEUVE.
     *
     * Panelys refuse une référence déjà traitée (code 10001). Réutiliser celle
     * du dépôt refusé ferait échouer toutes les relances suivantes,
     * indéfiniment — un blocage silencieux, qui ressemblerait à une panne de la
     * passerelle.
     */
    public function test_la_seconde_relance_ne_rejoue_pas_la_reference_refusee(): void
    {
        [$purchase, $echec] = $this->achatEnEchec();

        $this->pushClient->shouldFailWithReference = true;
        $this->postJson('/api/v1/payment-retry', ['id' => $echec->id]);
        $premiere = $this->pushClient->lastCall()['partnerReference'];

        $this->pushClient->shouldFailWithReference = false;
        $this->postJson('/api/v1/payment-retry', ['id' => $echec->id]);
        $seconde = $this->pushClient->lastCall()['partnerReference'];

        $this->assertNotSame($premiere, $seconde, 'La relance rejoue une reference deja refusee par Panelys.');
    }

    /**
     * ⚠️ UN DÉPÔT RESTÉ SANS RÉPONSE, LUI, GARDE SA RÉFÉRENCE.
     *
     * C'est l'exception, et elle va dans l'autre sens : quand le sort d'une
     * opération est INCONNU (état SENT après une coupure réseau), lui donner une
     * référence neuve reviendrait à demander un second paiement pour le premier.
     * On rejoue donc la MÊME référence, et c'est Panelys qui tranche — soit il
     * l'exécute, soit il la refuse en doublon (10001).
     *
     * La relance reste donc possible dans ce cas aussi : rien n'est bloqué.
     */
    public function test_un_depot_reste_sans_reponse_est_rejoue_avec_sa_reference(): void
    {
        [$purchase, $echec, $delegue, $farmer] = $this->achatEnEchec();

        FarmerPayout::forceCreate([
            'partner_reference' => 'SANS-REPONSE-001',
            'farmer_id' => $farmer->id,
            'matricule' => $farmer->identifier,
            'delegue_id' => $delegue->id,
            'sender_number' => '2250752970757',
            'pos_id' => 1143,
            'deposit_amount' => 14000,
            'payout_amount' => 14000,
            'receiver_prefix' => '225',
            'receiver_reference' => '0788547647',
            'gateway' => FarmerPayout::GATEWAY_MOBILE_MONEY,
            'transaction_reason' => 'Achat '.$purchase->reference,
            // Envoyé, sort inconnu : la coupure réseau a eu lieu après l'envoi.
            'state' => FarmerPayout::STATE_SENT,
            'attempts' => 1,
        ]);

        $this->postJson('/api/v1/payment-retry', ['id' => $echec->id])->assertOk();

        $this->assertCount(1, $this->pushClient->calls, 'Un depot au sort inconnu doit pouvoir etre rejoue.');
        $this->assertSame(
            'SANS-REPONSE-001',
            $this->pushClient->lastCall()['partnerReference'],
            'Un depot au sort inconnu doit garder sa reference, sinon on paie deux fois.'
        );
    }

    /**
     * ========================================================================
     *  (d) LE LIMITEUR — le filet, pas la protection de tête
     * ========================================================================
     *
     * ⚠️ IL EST CLÉ SUR LE PAIEMENT, PAS SUR L'APPELANT.
     *
     * Plafonner par IP punirait tout un village : les mobiles des délégués
     * sortent derrière le NAT de l'opérateur. Ce qu'il faut borner, c'est le
     * nombre de fois qu'UN MÊME paiement peut être relancé — la boucle de 21
     * appels de l'incident, pas le délégué.
     */
    public function test_la_boucle_de_relances_est_arretee_par_le_limiteur(): void
    {
        [$purchase, $echec] = $this->achatEnEchec();
        $echec->delete(); // refus immédiat : on mesure le limiteur, pas le paiement

        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/api/v1/payment-retry', ['id' => $echec->id])->assertStatus(409);
        }

        $this->postJson('/api/v1/payment-retry', ['id' => $echec->id])->assertStatus(429);
    }

    /** Et il ne déborde pas sur les autres paiements du même délégué. */
    public function test_le_limiteur_n_empeche_pas_de_relancer_un_autre_paiement(): void
    {
        [$purchase, $echec] = $this->achatEnEchec('P-DOUBLE-002');
        $echec->delete();

        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/api/v1/payment-retry', ['id' => $echec->id]);
        }

        // Un autre identifiant : la clé change, le compteur repart.
        $this->postJson('/api/v1/payment-retry', ['id' => 'un-autre-paiement'])->assertStatus(409);
    }
}
