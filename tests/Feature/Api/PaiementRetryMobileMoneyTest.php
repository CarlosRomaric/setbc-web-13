<?php

namespace Tests\Feature\Api;

use App\Models\FarmerPayout;
use App\Models\PaiementFailed;
use App\Models\Purchase;
use App\Services\PanelysPushClient;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakePanelysPushClient;
use Tests\Support\FakePush;
use Tests\TestCase;

/**
 * ============================================================================
 *  RELANCER UN PAIEMENT MOBILE MONEY (/api/v1/payment-retry)
 * ============================================================================
 *
 * ⚠️ LA RELANCE CHANGEAIT DE CANAL SANS LE DIRE.
 *
 * Quand un achat Mobile Money échouait, le délégué le relançait depuis l'écran
 * « Paiement en attente ». Mais la relance appelait transferByMatricule() —
 * c'est-à-dire un transfert PUSH, qui crédite la CARTE du producteur — alors
 * que l'achat avait promis un versement sur son TÉLÉPHONE.
 *
 * Le producteur attendait de l'argent sur son Mobile Money et le retrouvait, au
 * mieux, ailleurs. Rien à l'écran ne signalait la substitution : l'achat passait
 * simplement en « PAYE ».
 *
 * Ces tests fixent le canal : une relance emprunte le MÊME chemin que l'achat.
 */
class PaiementRetryMobileMoneyTest extends TestCase
{
    use DatabaseTransactions;

    private FakePanelysPushClient $pushClient;

    private FakePush $push;

    protected function setUp(): void
    {
        parent::setUp();

        // ⚠️ DEUX CLIENTS, DEUX CANAUX, ET IL FAUT LES DEUX FAUX.
        //
        //   PanelysPushClient  -> dépôt + versement Mobile Money
        //   « push » (façade)  -> transfert PUSH par matricule
        //
        // Toute la question de ces tests étant de savoir LEQUEL des deux est
        // appelé, laisser l'un des deux non remplacé enverrait de vrais appels à
        // la passerelle — et rendrait le résultat ininterprétable.
        $this->pushClient = new FakePanelysPushClient();
        $this->app->instance(PanelysPushClient::class, $this->pushClient);

        $this->push = new FakePush();
        $this->app->instance('push', $this->push);

        // ⚠️ SANS CECI, LA SUITE ENVOIE DE VRAIS SMS.
        //
        // QUEUE_CONNECTION vaut « sync » en test : SendSmsJob::dispatch() n'est
        // pas mis en file, il s'EXÉCUTE sur place et appelle la passerelle SMS.
        // Une relance qui aboutit déclenche un reçu d'achat — donc un message
        // réel, à chaque exécution de la suite. Le symptôme n'était même pas une
        // erreur de test : les tests passaient, et PHP mourait à l'extinction.
        Queue::fake();
    }

    /**
     * Un achat Mobile Money en échec, tel qu'il existe après un dépôt refusé.
     *
     * Les deux valeurs qui comptent sont FIGÉES SUR L'ACHAT au moment de la
     * vente : le montant du dépôt et le numéro Mobile Money confirmé. La relance
     * doit les reprendre telles quelles.
     */
    private function achatMobileMoneyEnEchec(): array
    {
        $delegue = \App\Models\User::factory()->create(['type' => 'DELEGUE']);
        $farmer = \App\Models\Farmer::factory()->create(['phone' => '0700000009']);
        $year = \App\Models\Year::factory()->create();

        $purchase = Purchase::forceCreate([
            'reference' => 'P-RETRY-001',
            'farmer_id' => $farmer->id,
            'user_id' => $delegue->id,
            'year_id' => $year->id,
            'status' => 'IMPAYE',
            'origin' => 'ONLINE',
            'type' => 'INDIVIDUELLE',
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            'deposit_amount' => 14000,
            // ⚠️ Différent du téléphone de la fiche : c'est tout l'enjeu.
            'mobile_money_phone' => '0788547647',
            'amount_push' => 0,
            'cash_amount' => 0,
            'total_weight' => 2,
        ]);

        $echec = PaiementFailed::forceCreate([
            'reference' => 'P-RETRY-001',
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
     *  CE QUE LE MOBILE REÇOIT POUR AFFICHER « PAIEMENT EN ATTENTE »
     * ========================================================================
     *
     * La relance elle-même n'envoie qu'un identifiant : c'est le SERVEUR qui
     * décide du canal, en lisant le gateway de l'achat. Le mobile n'a donc rien
     * à savoir pour que la relance parte du bon côté.
     *
     * Mais il a besoin de savoir pour AFFICHER : montrer « 14 000 F sur le
     * 07 88 54 76 47 » plutôt qu'un montant nu. Ces trois informations doivent
     * donc lui parvenir dans la liste.
     *
     * ⚠️ ET LE MONTANT DE LA LIGNE DOIT ÊTRE LE BON. failed() recopie
     * « amount_push » dans le montant de chaque pesée — or sur un achat Mobile
     * Money ce champ vaut ZÉRO, puisque rien ne transite par le compte push. Le
     * délégué lisait donc « 0 F » en face d'un achat de 14 000 : un chiffre
     * parfaitement lisible, et faux, sur l'écran même où il décide de relancer.
     */
    public function test_la_liste_des_paiements_en_attente_decrit_le_canal(): void
    {
        [$purchase, $echec] = $this->achatMobileMoneyEnEchec();

        /**
         * La pesée : c'est la ligne dont le mobile affiche le montant.
         *
         * ⚠️ INSÉRÉE PAR LE QUERY BUILDER, ET NON PAR LE MODÈLE. Créer un
         * App\Models\PurchaseItem fait mourir PHP à l'extinction du processus
         * — après que PHPUnit a affiché « OK », mais avec un code de sortie 255
         * qui casserait une intégration continue.
         *
         * La cause est dans le modèle, pas ici : ses « $appends » exécutent des
         * requêtes (getTotalWeightAttribute fait un where() sur lui-même,
         * getTypeAttribute lit $value[0] sans vérifier que la relation a rendu
         * quelque chose). Vérifié : la même insertion par DB::table() ne pose
         * aucun problème.
         *
         * Le modèle n'apporte rien pour une donnée de test — ni événement, ni
         * valeur par défaut utile. On l'évite donc, et le défaut du modèle reste
         * à traiter séparément.
         */
        \Illuminate\Support\Facades\DB::table('purchase_items')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'purchase_id' => $purchase->id,
            'code' => '01242500000127',
            'weight' => 2,
            'amount' => 14000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $reponse = $this->getJson('/api/v1/payment-failed')->assertOk();

        $ligne = collect($reponse->json('data'))->firstWhere('reference', 'P-RETRY-001');
        $this->assertNotNull($ligne, "L'achat en echec ne remonte pas dans la liste.");

        // De quoi reconnaître un paiement Mobile Money et l'annoncer.
        $this->assertSame(Purchase::GATEWAY_MOBILE_MONEY, $ligne['purchase']['gateway']);
        $this->assertSame('0788547647', $ligne['purchase']['mobile_money_phone']);
        $this->assertEquals(14000, (int) $ligne['purchase']['deposit_amount']);

        // ⚠️ Le montant affiché en face de la pesée.
        $this->assertEquals(
            14000,
            (int) $ligne['purchase']['purchase_items'][0]['amount'],
            "Le mobile affiche 0 F pour un achat Mobile Money de 14 000 : "
                . "failed() recopie amount_push, qui est nul sur ce canal."
        );
    }

    /** Un achat PUSH classique en échec : ni gateway, ni numéro Mobile Money. */
    private function achatPushEnEchec(): array
    {
        $delegue = \App\Models\User::factory()->create(['type' => 'DELEGUE']);
        $farmer = \App\Models\Farmer::factory()->create(['phone' => '0700000011']);
        $year = \App\Models\Year::factory()->create();

        $purchase = Purchase::forceCreate([
            'reference' => 'P-RETRY-PUSH-001',
            'farmer_id' => $farmer->id,
            'user_id' => $delegue->id,
            'year_id' => $year->id,
            'status' => 'IMPAYE',
            'origin' => 'ONLINE',
            'type' => 'INDIVIDUELLE',
            // Pas de gateway : c'est ce qui fait de cet achat un achat push.
            'gateway' => null,
            'amount_push' => 0,
            'cash_amount' => 0,
            'total_weight' => 2,
        ]);

        $echec = PaiementFailed::forceCreate([
            'reference' => 'P-RETRY-PUSH-001',
            'pos_id' => '1143',
            'sender' => '2250752970757',
            // Sur un achat push, le destinataire EST le téléphone de la fiche :
            // c'est par lui que la relance retrouve le producteur.
            'receiver' => '0700000011',
            'amount' => 9000,
            'type' => 'ONLINE',
            'reason' => 'Solde insuffisant',
            'user_id' => $delegue->id,
            'status' => 'IMPAYE',
        ]);

        $this->actingAs($delegue, 'api');

        return [$purchase, $echec, $delegue, $farmer];
    }

    /**
     * Un achat Mobile Money MIXTE en échec, tel que relevé en QA.
     *
     * 70 000 au total : 50 000 à verser sur le téléphone, 20 000 en espèces DÉJÀ
     * remis de la main à la main. Seul le versement a échoué — c'est donc lui,
     * et lui seul, que la relance rejoue.
     */
    private function achatMobileMoneyMixteEnEchec(): array
    {
        $delegue = \App\Models\User::factory()->create(['type' => 'DELEGUE']);
        $farmer = \App\Models\Farmer::factory()->create(['phone' => '0700000021']);
        $year = \App\Models\Year::factory()->create();

        $purchase = Purchase::forceCreate([
            'reference' => 'P-RETRY-MIXTE-001',
            'farmer_id' => $farmer->id,
            'user_id' => $delegue->id,
            'year_id' => $year->id,
            'status' => 'IMPAYE',
            'origin' => 'ONLINE',
            'type' => 'INDIVIDUELLE',
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            'total_amount_purchase' => 70000,
            'deposit_amount' => 50000,
            'cash_amount' => 20000,
            'amount_push' => 0,
            'mobile_money_phone' => '0748977081',
            'total_weight' => 10,
        ]);

        $echec = PaiementFailed::forceCreate([
            'reference' => 'P-RETRY-MIXTE-001',
            'pos_id' => '1143',
            'sender' => '2250752970757',
            'receiver' => '0748977081',
            // ⚠️ Le montant EN ÉCHEC est la part Mobile Money, pas le total.
            'amount' => 50000,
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
     *  ⚠️ LE DÉLÉGUÉ PEUT CHANGER LA RÉPARTITION À LA RELANCE
     * ========================================================================
     *
     * Constaté en QA. Achat de 70 000 : 50 000 promis sur le téléphone, 20 000
     * déjà remis en espèces. Le versement échoue. À la relance, le délégué
     * choisit une AUTRE répartition : 30 000 sur le téléphone, 20 000 de plus en
     * espèces. L'achat vaut désormais 40 000 en espèces et 30 000 en Mobile
     * Money.
     *
     * Le serveur ignorait ce choix : il redemandait les 50 000 d'origine. Le
     * producteur aurait touché 40 000 en espèces PLUS 50 000 sur son téléphone,
     * soit 90 000 pour un achat de 70 000. Et le back-office affichait toujours
     * l'ancienne répartition, puisque rien n'était réécrit.
     *
     * ⚠️ LE PAYLOAD EST REPRIS TEL QUEL DE LA QA, champs inversés compris : la
     * part Mobile Money arrive dans « amount_espece » et la part espèces dans
     * « deposit_amount ». Un test qui « corrigerait » les noms en passant
     * testerait un mobile qui n'existe pas.
     */
    public function test_une_relance_mobile_money_prend_la_nouvelle_repartition(): void
    {
        [$purchase, $echec] = $this->achatMobileMoneyMixteEnEchec();

        $this->postJson('/api/v1/payment-retry', [
            'id' => $echec->id,
            'amount_push' => '0',
            'amount_espece' => '30000.0',
            'gateway' => 'MOBILE MONEY',
            'deposit_amount' => 20000,
            'mobile_money_phone' => '0748977081',
        ])->assertOk();

        // Ce qui part reellement chez Panelys, c'est la NOUVELLE part.
        $envoi = $this->pushClient->lastCall();
        $this->assertSame(30000, (int) $envoi['depositAmount'], 'Panelys a recu l ancienne part.');
        $this->assertSame(30000, (int) $envoi['payoutAmount']);

        $achat = $purchase->fresh();

        $this->assertEquals(30000, (int) $achat->deposit_amount, "Le back-office affichera l'ancienne repartition.");
        $this->assertEquals(40000, (int) $achat->cash_amount);

        // ⚠️ L'invariant qui compte : les parts font le total, ni plus ni moins.
        $this->assertEquals(
            70000,
            (int) $achat->deposit_amount + (int) $achat->cash_amount,
            'Les parts ne font plus le total de l achat.'
        );

        // Et le canal n'a pas glissé : rien sur le push.
        $this->assertEquals(0, (int) $achat->amount_push);
    }

    /**
     * ⚠️ UNE PART QUI DÉPASSE LE MONTANT EN ÉCHEC N'EN EST PAS UNE.
     *
     * Une relance rejoue un paiement manqué, elle n'en crée pas un nouveau. Le
     * mobile ayant déjà envoyé des TOTAUX là où des PARTS sont attendues, une
     * valeur supérieure à ce qui a échoué est le défaut connu, pas un choix du
     * délégué. Sans ce garde-fou, un « amount_espece: 70000 » ferait déposer le
     * TOTAL de l'achat sur le téléphone alors que 20 000 sont déjà en poche.
     */
    public function test_une_part_superieure_au_montant_en_echec_ne_change_rien(): void
    {
        [$purchase, $echec] = $this->achatMobileMoneyMixteEnEchec();

        $this->postJson('/api/v1/payment-retry', [
            'id' => $echec->id,
            'amount_espece' => '70000.0',
        ])->assertOk();

        $envoi = $this->pushClient->lastCall();
        $this->assertSame(50000, (int) $envoi['depositAmount'], 'Le total a ete depose comme une part.');

        $achat = $purchase->fresh();
        $this->assertEquals(50000, (int) $achat->deposit_amount);
        $this->assertEquals(20000, (int) $achat->cash_amount);
    }

    /**
     * Sans nouvelle part annoncée, la relance rejoue le paiement d'origine.
     *
     * C'est le cas où le délégué ne touche à rien : l'achat avait promis 50 000
     * sur le téléphone, ce sont 50 000 qui repartent.
     */
    public function test_sans_nouvelle_part_la_repartition_d_origine_est_rejouee(): void
    {
        [$purchase, $echec] = $this->achatMobileMoneyMixteEnEchec();

        $this->postJson('/api/v1/payment-retry', ['id' => $echec->id])->assertOk();

        $this->assertSame(50000, (int) $this->pushClient->lastCall()['depositAmount']);

        $achat = $purchase->fresh();
        $this->assertEquals(50000, (int) $achat->deposit_amount);
        $this->assertEquals(20000, (int) $achat->cash_amount);
    }

    /**
     * ========================================================================
     *  ⚠️ LA RELANCE PUSH N'A PAS BOUGÉ
     * ========================================================================
     *
     * L'ajout du Mobile Money introduit une bifurcation dans une méthode qui
     * n'en avait pas. Le risque n'est pas que le Mobile Money marche mal — il
     * est testé — mais que le chemin PUSH, lui, parte du mauvais côté.
     *
     * Ce test le vérifie des deux côtés à la fois : le transfert push a bien eu
     * lieu, ET le client Mobile Money n'a PAS été appelé. La seconde assertion
     * est la plus importante : sans elle, un achat push relancé par le canal
     * Mobile Money passerait inaperçu.
     */
    public function test_la_relance_d_un_achat_push_reste_un_transfert_push(): void
    {
        [$purchase, $echec, $delegue, $farmer] = $this->achatPushEnEchec();

        $this->postJson('/api/v1/payment-retry', ['id' => $echec->id])->assertOk();

        $this->assertCount(1, $this->push->transfers, 'Le transfert push a ete saute.');
        $this->assertCount(0, $this->pushClient->calls, 'Un achat push a ete relance par le canal Mobile Money.');

        $transfert = $this->push->transfers[0];
        $this->assertEquals(9000, (int) $transfert['amount']);
        $this->assertSame($farmer->identifier, $transfert['matricule']);
    }

    /** Et l'achat push relancé est payé, avec son montant sur le compte push. */
    public function test_une_relance_push_qui_aboutit_paie_l_achat(): void
    {
        [$purchase, $echec] = $this->achatPushEnEchec();

        $this->postJson('/api/v1/payment-retry', ['id' => $echec->id])->assertOk();

        $achat = $purchase->fresh();

        $this->assertSame('PAYE', $achat->status);
        // ⚠️ Ici, contrairement au Mobile Money, amount_push DOIT être renseigné.
        $this->assertEquals(9000, (int) $achat->amount_push);
        $this->assertNotNull($achat->date_paiement, 'La date de paiement doit etre posee.');
        $this->assertNull(PaiementFailed::find($echec->id));
    }

    /**
     * ========================================================================
     *  ⚠️ UN ACHAT MIXTE RELANCÉ NE DOIT PAS SE METTRE À VALOIR PLUS CHER
     * ========================================================================
     *
     * Constaté en QA sur un achat PUSH mixte de 4 000 F : 2 000 sur la carte,
     * 2 000 en espèces. Le mobile a relancé avec
     *
     *     amount_push   : 2000      la part carte, correcte
     *     amount_espece : 4000      le TOTAL de l'achat, et non la part espèces
     *
     * Le transfert push, lui, était juste : 2 000 sont bien partis sur la carte.
     * Mais le serveur a enregistré les deux valeurs telles quelles, si bien que
     * l'achat porte 2 000 + 4 000 = 6 000 réglés pour un achat de 4 000.
     *
     * Aucun franc n'est créé — les espèces passent de la main à la main — mais
     * la comptabilité de l'achat devient fausse, et elle alimente l'historique,
     * les exports et les rapprochements. C'est le même défaut que sur l'achat
     * Mobile Money mixte : le mobile met le TOTAL dans un champ qui attend une
     * PART.
     *
     * La part espèces est donc recalculée : c'est ce qui reste du total une fois
     * retirée la part réellement versée.
     */
    public function test_une_relance_mixte_ne_gonfle_pas_le_montant_de_l_achat(): void
    {
        [$purchase, $echec, $delegue, $farmer] = $this->achatPushEnEchec();

        // Un achat de 4 000 : 2 000 sur la carte, 2 000 en especes.
        \Illuminate\Support\Facades\DB::table('purchases')->where('id', $purchase->id)->update([
            'total_amount_purchase' => 4000,
        ]);

        $this->postJson('/api/v1/payment-retry', [
            'id' => $echec->id,
            'amount_push' => '2000.0',
            // Ce que le mobile envoie reellement : le TOTAL, pas la part.
            'amount_espece' => '4000.0',
        ])->assertOk();

        $achat = $purchase->fresh();

        // Le transfert push est juste : c'est la part carte qui part.
        $this->assertEquals(2000, (int) $this->push->transfers[0]['amount']);
        $this->assertEquals(2000, (int) $achat->amount_push);

        // ⚠️ Et la part especes est ce qui RESTE, pas ce que le mobile a dit.
        $this->assertEquals(
            2000,
            (int) $achat->cash_amount,
            "L'achat porte plus que son total : la part especes a ete recopiee du total."
        );

        $this->assertEquals(
            4000,
            (int) $achat->amount_push + (int) $achat->cash_amount,
            "La somme des parts doit faire le total de l'achat."
        );
    }

    /** Une relance push refusée laisse l'achat impayé et la ligne en place. */
    public function test_une_relance_push_refusee_ne_paie_pas_l_achat(): void
    {
        [$purchase, $echec] = $this->achatPushEnEchec();
        $this->push->shouldFail = true;

        $this->postJson('/api/v1/payment-retry', ['id' => $echec->id])->assertStatus(400);

        $this->assertSame('IMPAYE', $purchase->fresh()->status);
        $this->assertNotNull(PaiementFailed::find($echec->id));
    }

    /**
     * ⚠️ LE TEST QUI COMPTE : la relance passe par le dépôt Mobile Money.
     *
     * Si elle repassait par le transfert push, le faux client ne serait jamais
     * appelé — c'est exactement ce que vérifie l'assertion sur « calls ».
     */
    public function test_la_relance_rejoue_un_paiement_mobile_money(): void
    {
        [$purchase, $echec] = $this->achatMobileMoneyEnEchec();

        $this->postJson('/api/v1/payment-retry', ['id' => $echec->id]);

        $this->assertCount(
            1,
            $this->pushClient->calls,
            'La relance n\'est pas passée par le dépôt Mobile Money : elle a changé de canal.'
        );

        $envoi = $this->pushClient->lastCall();

        $this->assertSame('0788547647', $envoi['receiverReference'], 'Le numéro Mobile Money de l\'achat doit être repris.');
        $this->assertSame(14000, $envoi['depositAmount']);
        $this->assertSame(14000, $envoi['payoutAmount']);
        $this->assertSame(FarmerPayout::GATEWAY_MOBILE_MONEY, $envoi['gateway']);
    }

    /** La relance qui aboutit paie l'achat, et referme la ligne d'échec. */
    public function test_une_relance_qui_aboutit_paie_l_achat(): void
    {
        [$purchase, $echec] = $this->achatMobileMoneyEnEchec();

        $this->postJson('/api/v1/payment-retry', ['id' => $echec->id])->assertOk();

        $this->assertSame('PAYE', $purchase->fresh()->status);
        $this->assertNull(PaiementFailed::find($echec->id), 'La ligne d\'échec devrait avoir été refermée.');
    }

    /**
     * ⚠️ « amount_push » DOIT RESTER NUL.
     *
     * L'ancienne relance y écrivait le montant relancé. Sur un achat Mobile
     * Money, rien ne transite par le compte push : l'achat serait apparu comme
     * un paiement par carte dans l'historique et dans les exports, et personne
     * n'aurait plus pu distinguer les deux canaux après coup.
     */
    public function test_la_relance_ne_transforme_pas_l_achat_en_paiement_carte(): void
    {
        [$purchase, $echec] = $this->achatMobileMoneyEnEchec();

        $this->postJson('/api/v1/payment-retry', ['id' => $echec->id]);

        $this->assertEquals(0, (int) $purchase->fresh()->amount_push);
    }

    /**
     * Une relance refusée laisse l'achat impayé et la ligne d'échec en place.
     *
     * Sans cette garantie, un délégué croirait avoir payé et le producteur
     * n'aurait rien — la ligne aurait disparu de son écran, donc plus aucun
     * moyen de rattraper.
     */
    public function test_une_relance_refusee_ne_paie_pas_l_achat(): void
    {
        [$purchase, $echec] = $this->achatMobileMoneyEnEchec();
        $this->pushClient->shouldFailWithReference = true;

        $this->postJson('/api/v1/payment-retry', ['id' => $echec->id])->assertStatus(400);

        $this->assertSame('IMPAYE', $purchase->fresh()->status);
        $this->assertNotNull(PaiementFailed::find($echec->id), 'La ligne d\'échec doit rester relançable.');
    }

    /**
     * ⚠️ UNE RELANCE PORTE UNE RÉFÉRENCE NEUVE.
     *
     * Panelys refuse une référence déjà traitée (code 10001). Réutiliser celle
     * de l'opération échouée ferait échouer toutes les relances, indéfiniment.
     */
    public function test_une_relance_porte_une_reference_partenaire_neuve(): void
    {
        [$purchase, $echec, $delegue, $farmer] = $this->achatMobileMoneyEnEchec();

        $ancienne = FarmerPayout::forceCreate([
            'partner_reference' => 'REFERENCE-DEJA-BRULEE',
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
            'state' => FarmerPayout::STATE_DEPOSIT_FAILED,
            'attempts' => 1,
        ]);

        $this->postJson('/api/v1/payment-retry', ['id' => $echec->id]);

        $this->assertNotSame(
            'REFERENCE-DEJA-BRULEE',
            $this->pushClient->lastCall()['partnerReference'],
            'La relance rejoue une référence déjà refusée par Panelys.'
        );
    }

    /**
     * ⚠️ UNE RELANCE N'EST JAMAIS BLOQUÉE PAR LA LISTE DE L'INTEROPÉRABILITÉ.
     *
     * config/interoperabilite.php réserve les NOUVEAUX achats Mobile Money aux
     * coopératives inscrites. Une relance porte sur un achat déjà engagé : la
     * bloquer laisserait le producteur sans son argent parce que sa coopérative
     * a été retirée entre-temps. Ici le délégué appartient à une coopérative
     * ABSENTE de la liste (les autres tests de ce fichier n'ont pas de
     * coopérative, ce qui ne prouvait rien sur ce point).
     */
    public function test_une_relance_mobile_money_passe_meme_pour_une_cooperative_hors_liste(): void
    {
        [$purchase, $echec, $delegue] = $this->achatMobileMoneyEnEchec();

        $coop = \App\Models\Agribusiness::factory()->create();
        $delegue->update(['agribusiness_id' => $coop->id]);
        config(['interoperabilite.cooperatives_ouvertes' => ['SC999999']]);
        $this->actingAs($delegue->fresh(), 'api');

        $this->assertFalse(\App\Support\InteroperabiliteAccess::autorise($delegue->fresh()), 'Précondition : la coopérative doit être hors liste.');

        $this->postJson('/api/v1/payment-retry', ['id' => $echec->id])->assertOk();

        $this->assertCount(1, $this->pushClient->calls, 'La relance doit partir chez Panelys malgré la coopérative hors liste.');
        $this->assertSame('PAYE', $purchase->fresh()->status);
    }
}
