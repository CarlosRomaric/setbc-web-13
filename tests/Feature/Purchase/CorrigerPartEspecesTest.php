<?php

namespace Tests\Feature\Purchase;

use App\Models\Purchase;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ============================================================================
 *  LA REPRISE DES ACHATS DONT LES PARTS DÉPASSENT LE TOTAL
 * ============================================================================
 *
 * Une relance de paiement enregistrait la part espèces telle que le mobile
 * l'envoyait, or celui-ci y met le TOTAL de l'achat. Un achat de 4 000 réglé
 * 2 000 sur la carte s'est ainsi retrouvé avec 2 000 + 4 000 = 6 000.
 *
 * Le défaut est corrigé à la source ; cette commande répare les lignes déjà
 * écrites.
 *
 * ⚠️ CE QUI EST TESTÉ ICI N'EST PAS TANT LA CORRECTION QUE SA RETENUE. Une
 * reprise de données qui recalculerait tout ce qui ne tombe pas juste
 * détruirait des corrections faites à la main, sans que personne ne s'en
 * aperçoive. La commande ne touche qu'à l'empreinte EXACTE du défaut.
 */
class CorrigerPartEspecesTest extends TestCase
{
    use DatabaseTransactions;

    private function achat(array $attributs = []): Purchase
    {
        $delegue = \App\Models\User::factory()->create(['type' => 'DELEGUE']);
        $farmer = \App\Models\Farmer::factory()->create();
        $year = \App\Models\Year::factory()->create();

        return Purchase::forceCreate(array_merge([
            'reference' => 'P-REPRISE-' . Str::random(6),
            'farmer_id' => $farmer->id,
            'user_id' => $delegue->id,
            'year_id' => $year->id,
            'status' => 'PAYE',
            'origin' => 'ONLINE',
            'type' => 'INDIVIDUELLE',
            'total_weight' => 2,
        ], $attributs));
    }

    /**
     * ⚠️ LE CAS DU DÉFAUT : la part espèces vaut le total entier.
     *
     * 4 000 d'achat, 2 000 sur la carte, et 4 000 enregistrés en espèces. La
     * part espèces doit redevenir 2 000, soit ce qui reste du total.
     */
    public function test_un_achat_gonfle_par_la_relance_est_corrige(): void
    {
        $achat = $this->achat([
            'total_amount_purchase' => 4000,
            'amount_push' => 2000,
            'cash_amount' => 4000,
        ]);

        $this->artisan('achats:corriger-part-especes --appliquer')->assertExitCode(0);

        $this->assertEquals(2000, (int) $achat->fresh()->cash_amount);
    }

    /** Le même achat, en Mobile Money : c'est le dépôt qui fait la part versée. */
    public function test_un_achat_mobile_money_gonfle_est_corrige(): void
    {
        $achat = $this->achat([
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            'total_amount_purchase' => 28000,
            'deposit_amount' => 20000,
            'amount_push' => 0,
            'cash_amount' => 28000,
        ]);

        $this->artisan('achats:corriger-part-especes --appliquer');

        $this->assertEquals(8000, (int) $achat->fresh()->cash_amount);
    }

    /**
     * ⚠️ LA SIMULATION N'ÉCRIT RIEN.
     *
     * C'est la seule façon honnête de proposer une reprise de données : on
     * regarde d'abord, on décide ensuite. Si ce test tombe, la commande écrit
     * sans qu'on le lui ait demandé.
     */
    public function test_sans_le_drapeau_rien_n_est_ecrit(): void
    {
        $achat = $this->achat([
            'total_amount_purchase' => 4000,
            'amount_push' => 2000,
            'cash_amount' => 4000,
        ]);

        $this->artisan('achats:corriger-part-especes')->assertExitCode(0);

        $this->assertEquals(4000, (int) $achat->fresh()->cash_amount);
    }

    /**
     * ⚠️ UN ÉCART D'UNE AUTRE NATURE N'EST PAS TOUCHÉ.
     *
     * Ici les parts ne tombent pas juste, mais la part espèces ne vaut PAS le
     * total : ce n'est donc pas l'empreinte du défaut. Ce peut être une
     * correction passée à la main, une pesée modifiée après coup. La commande
     * doit le signaler, pas l'écraser — sans quoi elle détruirait une
     * information que personne ne saurait reconstituer.
     */
    public function test_un_ecart_d_une_autre_nature_est_laisse_intact(): void
    {
        $achat = $this->achat([
            'total_amount_purchase' => 4000,
            'amount_push' => 2000,
            'cash_amount' => 1500,
        ]);

        $this->artisan('achats:corriger-part-especes --appliquer');

        $this->assertEquals(1500, (int) $achat->fresh()->cash_amount);
    }

    /** Un achat dont les parts tombent juste n'est pas modifié. */
    public function test_un_achat_correct_n_est_pas_modifie(): void
    {
        $achat = $this->achat([
            'total_amount_purchase' => 4000,
            'amount_push' => 2000,
            'cash_amount' => 2000,
        ]);

        $this->artisan('achats:corriger-part-especes --appliquer');

        $this->assertEquals(2000, (int) $achat->fresh()->cash_amount);
    }

    /**
     * Sans total connu, on ne peut rien affirmer : l'achat est laissé tel quel.
     *
     * Déduire une part d'un total nul écrirait un zéro qui effacerait la part
     * espèces — une perte, là où l'on ne savait simplement pas.
     */
    public function test_un_achat_sans_total_connu_est_laisse_intact(): void
    {
        $achat = $this->achat([
            'total_amount_purchase' => null,
            'amount_push' => 2000,
            'cash_amount' => 4000,
        ]);

        $this->artisan('achats:corriger-part-especes --appliquer');

        $this->assertEquals(4000, (int) $achat->fresh()->cash_amount);
    }

    /** Le total peut venir des pesées quand la colonne n'est pas renseignée. */
    public function test_le_total_peut_venir_des_pesees(): void
    {
        $achat = $this->achat([
            'total_amount_purchase' => null,
            'amount_push' => 2000,
            'cash_amount' => 4000,
        ]);

        // Inséré par le query builder : créer un modèle PurchaseItem dans un test
        // fait mourir PHP à l'extinction (ses $appends exécutent des requêtes).
        DB::table('purchase_items')->insert([
            'id' => (string) Str::uuid(),
            'purchase_id' => $achat->id,
            'code' => 'REPRISE-001',
            'weight' => 2,
            'amount' => 4000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('achats:corriger-part-especes --appliquer');

        $this->assertEquals(2000, (int) $achat->fresh()->cash_amount);
    }

    // ========================================================================
    //  CE QU'IL FAUT POUR PASSER SUR LE PARC DE PRODUCTION
    // ========================================================================

    /**
     * ========================================================================
     *  🐞 LA COMMANDE NE DOIT PLUS INTERROGER LA BASE UNE FOIS PAR ACHAT
     * ========================================================================
     *
     * Elle parcourait les achats avec « cursor() » tout en demandant
     * « with('purchaseItems') ». Or cursor() ANNULE le chargement anticipé :
     * chaque achat déclenchait sa propre requête pour aller chercher ses pesées.
     * Mesuré avant correction : 21 requêtes pour 20 achats.
     *
     * ⚠️ CE DÉFAUT EST INVISIBLE EN DÉVELOPPEMENT. Sur quelques centaines de
     * lignes, personne ne le remarque. Sur le parc de production, cela fait une
     * requête par achat existant : la reprise n'aurait pas abouti, et aurait
     * occupé la base pendant tout ce temps.
     *
     * Le test fixe la propriété au lieu de la confier à la bonne volonté : si
     * quelqu'un remet un cursor(), le nombre de requêtes explose et ce test
     * rougit.
     */
    public function test_le_parcours_ne_fait_pas_une_requete_par_achat(): void
    {
        foreach (range(1, 12) as $i) {
            $this->achat([
                'total_amount_purchase' => 4000,
                'amount_push' => 2000,
                'cash_amount' => 2000,
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->artisan('achats:corriger-part-especes')->assertExitCode(0);

        $requetes = count(DB::getQueryLog());
        DB::disableQueryLog();

        // Le seuil est volontairement LÂCHE : on ne fige pas un nombre exact,
        // qui casserait au moindre ajout légitime. On interdit seulement la
        // croissance « une requête par achat » — la seule chose qui rende la
        // commande inutilisable en production.
        $this->assertLessThan(
            12,
            $requetes,
            "La commande a emis {$requetes} requetes pour 12 achats : le chargement "
            . "anticipe est de nouveau annule (cursor() ?), et la reprise ne passera "
            . "pas sur le parc de production."
        );
    }

    /**
     * Le détail complet part dans un fichier, MÊME EN SIMULATION.
     *
     * C'est tout l'intérêt : on veut étudier ce qui SERAIT corrigé avant
     * d'autoriser la moindre écriture.
     */
    public function test_le_csv_est_ecrit_en_simulation_et_contient_les_deux_categories(): void
    {
        $this->achat([
            'total_amount_purchase' => 4000,
            'amount_push' => 2000,
            'cash_amount' => 4000,      // la signature du defaut -> CORRIGEABLE
        ]);

        $this->achat([
            'total_amount_purchase' => 5000,
            'amount_push' => 1000,
            'cash_amount' => 3000,      // un ecart d'une autre nature -> A EXAMINER
        ]);

        $chemin = storage_path('app/reprise-part-especes-test.csv');
        @unlink($chemin);

        // ⚠️ LA FORME TABLEAU, ET NON LA CHAINE. Un chemin Windows contient des
        // antislashs, que l'analyse de la ligne de commande interprete comme des
        // echappements : l'option arrivait deformee et le fichier n'etait ecrit
        // nulle part, sans la moindre erreur.
        $code = Artisan::call('achats:corriger-part-especes', ['--csv' => $chemin]);

        $this->assertSame(0, $code);

        $this->assertFileExists($chemin, "Le CSV doit etre ecrit meme sans --appliquer.");

        $contenu = file_get_contents($chemin);

        $this->assertStringContainsString('CORRIGEABLE', $contenu);
        $this->assertStringContainsString('A EXAMINER', $contenu);

        // Le point-virgule et le BOM : sans eux, Excel en configuration francaise
        // ouvre le fichier en une seule colonne et personne ne l'exploite.
        $this->assertStringStartsWith("\xEF\xBB\xBF", $contenu);
        $this->assertStringContainsString(';', $contenu);

        @unlink($chemin);
    }

    /**
     * L'affichage est plafonné, et il annonce ce qu'il ne montre pas.
     *
     * ⚠️ Un plafond SILENCIEUX serait pire que pas de plafond : on croirait
     * avoir tout vu. La ligne « … et N autres » est donc la partie qui compte.
     */
    public function test_l_affichage_est_plafonne_et_annonce_le_reste(): void
    {
        foreach (range(1, 4) as $i) {
            $this->achat([
                'total_amount_purchase' => 5000,
                'amount_push' => 1000,
                'cash_amount' => 3000,  // ecart -> signale
            ]);
        }

        $code = Artisan::call('achats:corriger-part-especes', ['--max-lignes' => 2]);

        $this->assertSame(0, $code);
        $this->assertStringContainsString(
            'autres',
            Artisan::output(),
            "Le plafond doit annoncer ce qu'il ne montre pas : un plafond SILENCIEUX "
            . "ferait croire qu'on a tout vu."
        );
    }

    // ========================================================================
    //  LA RÈGLE MÉTIER : LA SOMME DES PARTS VAUT LE TOTAL, OU ZÉRO
    // ========================================================================

    /**
     * ========================================================================
     *  🐞 UN DÉPÔT-VENTE EN ATTENTE ÉTAIT COMPTÉ COMME UNE ANOMALIE
     * ========================================================================
     *
     * Il n'existe que QUATRE façons de régler un achat : tout sur la carte,
     * tout en espèces, un mélange des deux — et le dépôt-vente, où les DEUX
     * parts valent zéro tant que la coopérative n'a pas payé le producteur.
     *
     * Ce quatrième cas a bien deux parts nulles face à un total non nul. Ça
     * ressemble à un désaccord entre les deux écritures ; ce n'en est pas un.
     * C'est l'état NORMAL d'un achat que personne n'a encore réglé.
     *
     * ⚠️ CE N'ÉTAIT PAS UN DÉTAIL D'AFFICHAGE. Mesuré sur la base de
     * développement : 19 des 20 achats à somme nulle sont des dépôts-vente en
     * attente. La liste « à examiner » — celle qu'un humain doit éplucher ligne
     * à ligne avant d'autoriser une écriture en production — était donc remplie
     * de lignes saines. Une liste d'alertes majoritairement fausse finit par ne
     * plus être lue, et c'est ainsi qu'on rate la vraie.
     */
    public function test_un_depot_vente_en_attente_n_est_pas_signale(): void
    {
        $achat = $this->achat([
            'total_amount_purchase' => 4000,
            'amount_push' => 0,
            'cash_amount' => 0,
        ]);

        $this->depotVente($achat, reglé: false);

        $code = Artisan::call('achats:corriger-part-especes');
        $sortie = Artisan::output();

        $this->assertSame(0, $code);
        $this->assertStringNotContainsString(
            $achat->reference,
            $sortie,
            "Un depot-vente en attente a bien ses deux parts a zero : c'est l'etat "
            . "NORMAL d'un achat non regle, pas un ecart a examiner."
        );
    }

    /**
     * Le pendant du test précédent — et c'est lui qui donne sa valeur à l'autre.
     *
     * ⚠️ SANS CE CAS, ON POURRAIT IGNORER TOUTE SOMME NULLE et les deux tests
     * resteraient verts. Un achat réglé nulle part, que personne n'attend, ne
     * s'explique par aucun des quatre cas : il doit rester signalé.
     */
    public function test_une_somme_nulle_sans_depot_vente_reste_signalee(): void
    {
        $achat = $this->achat([
            'total_amount_purchase' => 4000,
            'amount_push' => 0,
            'cash_amount' => 0,
        ]);

        $code = Artisan::call('achats:corriger-part-especes', ['--max-lignes' => 0]);
        $sortie = Artisan::output();

        $this->assertSame(0, $code);
        $this->assertStringContainsString(
            $achat->reference,
            $sortie,
            "Un achat regle nulle part et sans depot-vente n'entre dans aucun des "
            . "quatre cas de la regle metier : il doit etre signale."
        );
    }

    /** Un dépôt-vente DÉJÀ RÉGLÉ ne justifie plus deux parts nulles. */
    public function test_un_depot_vente_regle_ne_justifie_plus_deux_parts_nulles(): void
    {
        $achat = $this->achat([
            'total_amount_purchase' => 4000,
            'amount_push' => 0,
            'cash_amount' => 0,
        ]);

        $this->depotVente($achat, reglé: true);

        $code = Artisan::call('achats:corriger-part-especes', ['--max-lignes' => 0]);
        $sortie = Artisan::output();

        $this->assertSame(0, $code);
        $this->assertStringContainsString(
            $achat->reference,
            $sortie,
            "Le depot-vente est solde : l'argent aurait du etre inscrit quelque part."
        );
    }

    /** Un dépôt-vente attaché à l'achat, réglé ou non. */
    private function depotVente(Purchase $achat, bool $reglé): \App\Models\Depotvente
    {
        $depotvente = \App\Models\Depotvente::create([
            'purchase_id' => $achat->id,
            'agribusiness_id' => \App\Models\Agribusiness::factory()->create()->id,
            'farmer_id' => $achat->farmer_id,
            // Obligatoire en base, sans defaut : c'est l'echeance de reglement.
            'due_date' => now()->addDays(30)->format('Y-m-d'),
        ]);

        // ⚠️ « status » N'EST PAS DANS LE « fillable » DE Depotvente : le passer a
        // create() le fait SILENCIEUSEMENT IGNORER, et la ligne retombe sur son
        // defaut '0'. Le test croyait alors monter un depot-vente regle, et
        // mesurait en realite un depot-vente en attente. D'ou l'ecriture directe.
        \Illuminate\Support\Facades\DB::table('depotventes')
            ->where('id', $depotvente->id)
            ->update(['status' => $reglé ? '1' : '0']);

        return $depotvente->fresh();
    }
}
