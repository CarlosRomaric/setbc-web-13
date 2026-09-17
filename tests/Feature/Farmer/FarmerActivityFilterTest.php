<?php

namespace Tests\Feature\Farmer;

use App\Http\Livewire\Farmer\FarmerTable;
use App\Models\Agribusiness;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Services\Farmer\FarmerExportService;
use App\Support\CampagnePeriode;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE FILTRE D'ACTIVITÉ DES PRODUCTEURS — ET SON EXTRACTION
 * ============================================================================
 *
 * L'écran ne liste plus « toutes les fiches enregistrées » mais « les
 * producteurs qui ont transacté », sur une campagne et une période.
 *
 * ⚠️ **LE TEST QUI COMPTE LE PLUS ICI EST celui de l'export.** Un écran faux se
 * voit ; un fichier faux part par courriel, se retraite, se diffuse — et quand
 * l'erreur se remarque, il est trop tard. C'est très exactement ce qui se
 * passait : la fenêtre d'export envoyait bien les deux dates au job, mais
 * celui-ci attendait d'autres paramètres à ces positions et les ignorait. Le
 * fichier contenait TOUS les producteurs du périmètre.
 *
 * On ne vérifie donc pas que l'export « fonctionne » : on vérifie qu'il rend
 * EXACTEMENT les mêmes producteurs que l'écran.
 */
class FarmerActivityFilterTest extends TestCase
{
    use DatabaseTransactions;

    private $campagne;

    private $autreCampagne;

    private User $conseil;

    private User $delegue;

    protected function setUp(): void
    {
        parent::setUp();

        $cacao = Speculation::factory()->cacao()->create();

        // La campagne observée : 1er octobre 2025 -> 31 mars 2026.
        $this->campagne = \App\Models\Year::factory()
            ->current()
            ->forSpeculation($cacao)
            ->create([
                'name' => 'Campagne principale 2025-2026',
                'year_start_at' => '2025-10-01',
                'year_end_at' => '2026-03-31',
            ]);

        $this->autreCampagne = \App\Models\Year::factory()
            ->past()
            ->forSpeculation($cacao)
            ->create([
                'name' => 'Campagne principale 2024-2025',
                'year_start_at' => '2024-10-01',
                'year_end_at' => '2025-03-31',
            ]);

        $cooperative = Agribusiness::factory()->create();

        $this->delegue = User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $cooperative->id,
        ]);

        // ⚠️ Le Conseil est un profil NATIONAL : ni administrateur, ni
        // délégation, et SANS coopérative rattachée. C'est précisément le profil
        // que l'ancien cloisonnement faisait tomber dans la branche
        // « coopérative », donc sur une liste vide.
        $this->conseil = User::factory()->create([
            'type' => 'CONSEIL',
            'agribusiness_id' => null,
            'delegation_id' => null,
        ]);
    }

    /** Un achat daté, avec un sac. */
    private function achat(Farmer $farmer, $campagne, string $date, int $poids = 10, int $montant = 1000): void
    {
        $purchase = Purchase::factory()
            ->forFarmer($farmer)
            ->byUser($this->delegue)
            ->forYear($campagne)
            ->create(['created_at' => $date, 'amount_push' => 0]);

        // ⚠️ Les sacs sont insérés en SQL DIRECT, jamais via PurchaseItem::create() :
        // l'observer du modèle programme un register_shutdown_function qui
        // s'exécute APRÈS le rollback de DatabaseTransactions, et l'on récolte une
        // erreur fatale masquée (EXIT 255 alors que la suite s'annonce verte).
        DB::table('purchase_items')->insert([
            'id' => (string) Str::uuid(),
            'purchase_id' => $purchase->id,
            'code' => strtoupper(Str::random(8)),
            'weight' => $poids,
            'amount' => $montant,
            'created_at' => $date,
            'updated_at' => $date,
        ]);
    }

    /** La ligne complète d'un producteur, telle que l'écran la construit. */
    private function ligne(array $filtres, $producteur)
    {
        $composant = Livewire::actingAs($this->conseil)->test(FarmerTable::class);

        if ($filtres !== []) {
            $composant->set('advancedFilters', $filtres);
        }

        return $composant->instance()->query()->get()->firstWhere('id', $producteur->id);
    }

    /** Les matricules affichés, pour la campagne et la période données. */
    private function visibles(array $filtres = []): array
    {
        $composant = Livewire::actingAs($this->conseil)->test(FarmerTable::class);

        // ⚠️ Les critères passent par « advancedFilters », plus par « filters ».
        // La campagne et les deux dates ont quitté le menu déroulant du tableau
        // pour rejoindre le panneau de recherche (Farmer\AdvancedFarmerFilter) ;
        // les CLÉS, elles, n'ont pas changé. Écrire dans « filters » ici ne
        // lèverait aucune erreur : les filtres seraient simplement ignorés, et
        // les tests passeraient au vert en ne mesurant plus rien.
        if ($filtres !== []) {
            $composant->set('advancedFilters', $filtres);
        }

        return $composant->instance()->query()->pluck('identifier')->all();
    }

    // ------------------------------------------------------------------------
    // LE FILTRE
    // ------------------------------------------------------------------------

    /**
     * ⚠️ LE CRITÈRE PORTE SUR LA DATE D'ACTIVITÉ, PAS SUR LA DATE DE CRÉATION
     * DU PRODUCTEUR.
     *
     * Les deux populations n'ont rien à voir : une fiche créée en 2023 peut très
     * bien vendre en novembre 2025, et une fiche créée en novembre 2025 peut
     * n'avoir jamais rien vendu. C'est la seconde que l'ancien écran montrait.
     *
     * @test
     */
    public function seuls_les_producteurs_ayant_transacte_pendant_la_periode_apparaissent(): void
    {
        $enNovembre = Farmer::factory()->create(['created_at' => '2023-01-01']);
        $enJanvier = Farmer::factory()->create(['created_at' => '2025-11-05']);
        $autreCampagne = Farmer::factory()->create();
        $jamaisActif = Farmer::factory()->create(['created_at' => '2025-11-10']);

        $this->achat($enNovembre, $this->campagne, '2025-11-15 08:00:00');
        $this->achat($enJanvier, $this->campagne, '2026-01-20 08:00:00');
        $this->achat($autreCampagne, $this->autreCampagne, '2024-11-15 08:00:00');

        $visibles = $this->visibles([
            'year_id' => (string) $this->campagne->id,
            'activity_start' => '2025-11-01',
            'activity_end' => '2025-11-30',
        ]);

        $this->assertContains($enNovembre->identifier, $visibles);
        $this->assertNotContains($enJanvier->identifier, $visibles, 'Un achat de janvier ne doit pas apparaître dans une période de novembre.');
        $this->assertNotContains($autreCampagne->identifier, $visibles, 'Un achat d\'une autre campagne ne doit jamais apparaître.');
        $this->assertNotContains($jamaisActif->identifier, $visibles, 'Une fiche créée pendant la période mais sans achat n\'est pas une activité.');
    }

    /**
     * ============================================================================
     *  ⚠️ LES ACHATS ANTIDATÉS PAR L'HORLOGE DES TERMINAUX
     * ============================================================================
     *
     * À la synchronisation hors ligne, `created_at` vient de l'horloge du TPE, et
     * les V2s qui perdent l'heure au redémarrage repartent d'une date d'usine :
     * mesuré en production le 2026-09-15, 68 achats (27,6 T) de la campagne en
     * cours portaient une date de 2023 ou 2024. Leur `year_id`, lui, est juste.
     *
     * Ces achats DOIVENT rester comptés quand on demande la campagne entière —
     * sinon le total filtré ne retomberait jamais sur le total de la campagne, et
     * c'est précisément l'écart que le Conseil constate entre ses écrans.
     *
     * @test
     */
    public function un_achat_antidate_par_un_terminal_reste_compte_sur_la_campagne(): void
    {
        $farmer = Farmer::factory()->create();

        // Rattaché à la campagne 2025-2026 par le serveur, mais daté de 2023 par
        // le terminal : le cas réel des SUNMI V2s qui perdent l'heure.
        $this->achat($farmer, $this->campagne, '2023-10-12 16:40:00');

        $surLaCampagne = $this->visibles(['year_id' => (string) $this->campagne->id]);

        $this->assertContains(
            $farmer->identifier,
            $surLaCampagne,
            "Un achat antidaté par l'horloge du terminal a disparu de sa propre campagne."
        );

        // Et il compte comme une activité du PREMIER jour de campagne : demander
        // une période qui commence plus tard doit l'écarter.
        $enNovembre = $this->visibles([
            'year_id' => (string) $this->campagne->id,
            'activity_start' => '2025-11-01',
            'activity_end' => '2025-11-30',
        ]);

        $this->assertNotContains($farmer->identifier, $enNovembre);
    }

    /**
     * Le Conseil est un profil NATIONAL : il voit les producteurs de toutes les
     * coopératives, sans coopérative rattachée à son compte.
     *
     * 🐞 L'ancien cloisonnement ne le traitait pas et le faisait tomber dans la
     * branche « profil coopérative », donc sur `whereRaw('1 = 0')` : l'écran des
     * producteurs était VIDE pour lui, à moins que son compte ne porte par
     * ailleurs le rôle ADMINISTRATEUR.
     *
     * @test
     */
    public function le_conseil_voit_les_producteurs_de_toutes_les_cooperatives(): void
    {
        $autreCoop = Agribusiness::factory()->create();
        $autreDelegue = User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $autreCoop->id,
        ]);

        $chezMoi = Farmer::factory()->create();
        $this->achat($chezMoi, $this->campagne, '2025-11-15 08:00:00');

        $ailleurs = Farmer::factory()->create();
        $achat = Purchase::factory()
            ->forFarmer($ailleurs)
            ->byUser($autreDelegue)
            ->forYear($this->campagne)
            ->create(['created_at' => '2025-11-16 08:00:00']);

        $visibles = $this->visibles(['year_id' => (string) $this->campagne->id]);

        $this->assertContains($chezMoi->identifier, $visibles);
        $this->assertContains($ailleurs->identifier, $visibles);
        $this->assertNotNull($achat->id);
    }

    /**
     * Le tri par défaut : l'activité la plus récente en premier.
     *
     * @test
     */
    public function le_tri_par_defaut_place_les_activites_les_plus_recentes_en_premier(): void
    {
        $ancien = Farmer::factory()->create();
        $recent = Farmer::factory()->create();
        $intermediaire = Farmer::factory()->create();

        $this->achat($ancien, $this->campagne, '2025-10-05 08:00:00');
        $this->achat($recent, $this->campagne, '2026-01-30 08:00:00');
        $this->achat($intermediaire, $this->campagne, '2025-12-15 08:00:00');

        $visibles = $this->visibles(['year_id' => (string) $this->campagne->id]);

        $this->assertSame(
            [$recent->identifier, $intermediaire->identifier, $ancien->identifier],
            $visibles
        );
    }

    /**
     * Un producteur qui a plusieurs achats n'apparaît QU'UNE FOIS.
     *
     * ⚠️ C'est ce que garantit le regroupement par producteur de la table
     * dérivée. Une jointure directe sur « purchases » aurait dupliqué la ligne
     * autant de fois qu'il y a d'achats — et faussé au passage le comptage de la
     * pagination.
     *
     * @test
     */
    public function un_producteur_a_plusieurs_achats_n_apparait_qu_une_fois(): void
    {
        $farmer = Farmer::factory()->create();

        $this->achat($farmer, $this->campagne, '2025-11-15 08:00:00');
        $this->achat($farmer, $this->campagne, '2025-11-16 08:00:00');
        $this->achat($farmer, $this->campagne, '2025-11-17 08:00:00');

        $visibles = $this->visibles(['year_id' => (string) $this->campagne->id]);

        $this->assertSame([$farmer->identifier], $visibles);
    }

    // ------------------------------------------------------------------------
    // L'EXTRACTION
    // ------------------------------------------------------------------------

    /**
     * ⚠️ **LE TEST QUI EMPÊCHE L'EXPORT DE REDEVENIR FAUX.**
     *
     * Le fichier doit contenir EXACTEMENT les producteurs de l'écran filtré — ni
     * plus, ni moins, et dans le même ordre. C'est le seul critère qui compte :
     * l'ancien export, lui, rendait tous les producteurs du périmètre quelles que
     * soient les dates saisies, sans la moindre erreur visible.
     *
     * @test
     */
    public function l_export_rend_exactement_les_memes_producteurs_que_l_ecran(): void
    {
        $dansLaPeriode = Farmer::factory()->create();
        $horsPeriode = Farmer::factory()->create();
        $autreCampagne = Farmer::factory()->create();

        $this->achat($dansLaPeriode, $this->campagne, '2025-11-15 08:00:00');
        $this->achat($horsPeriode, $this->campagne, '2026-02-01 08:00:00');
        $this->achat($autreCampagne, $this->autreCampagne, '2024-11-15 08:00:00');

        $filtres = [
            'year_id' => (string) $this->campagne->id,
            'activity_start' => '2025-11-01',
            'activity_end' => '2025-11-30',
        ];

        $ecran = $this->visibles($filtres);

        $export = collect(
            (new FarmerExportService(
                $this->conseil,
                CampagnePeriode::pour($this->campagne->id, '2025-11-01', '2025-11-30')
            ))->rows()
        )->pluck('Matricule')->all();

        $this->assertSame([$dansLaPeriode->identifier], $ecran);
        $this->assertSame($ecran, $export, "L'export ne contient pas les mêmes producteurs que l'écran.");
        $this->assertNotContains($horsPeriode->identifier, $export);
        $this->assertNotContains($autreCampagne->identifier, $export);
    }

    /**
     * Les totaux du fichier sont bornés au même périmètre que ceux de l'écran.
     *
     * @test
     */
    public function les_totaux_de_l_export_sont_bornes_au_perimetre(): void
    {
        $farmer = Farmer::factory()->create();

        $this->achat($farmer, $this->campagne, '2025-11-15 08:00:00', 10, 1000);
        $this->achat($farmer, $this->campagne, '2026-02-01 08:00:00', 20, 2000);
        $this->achat($farmer, $this->autreCampagne, '2024-11-15 08:00:00', 30, 3000);

        $ligne = collect(
            (new FarmerExportService(
                $this->conseil,
                CampagnePeriode::pour($this->campagne->id, '2025-11-01', '2025-11-30')
            ))->rows()
        )->firstWhere('Matricule', $farmer->identifier);

        $this->assertNotNull($ligne);
        $this->assertSame('10 / 0', $ligne['Qte vendue /Quota']);
        $this->assertSame('1 000', $ligne['Montant réglé (FCFA)']);
    }

    /**
     * ⚠️ L'EXPORT NE DOIT PAS COÛTER UNE REQUÊTE PAR LIGNE.
     *
     * Il n'est pas paginé : il traverse tout le périmètre. L'ancienne version en
     * faisait cinq par producteur — sur une campagne entière, elle ne se
     * terminait pas. On compare un export d'un producteur à un export de six : le
     * nombre de requêtes doit être IDENTIQUE.
     *
     * @test
     */
    public function l_export_ne_coute_pas_une_requete_par_ligne(): void
    {
        $premier = Farmer::factory()->create();
        $this->achat($premier, $this->campagne, '2025-11-15 08:00:00');

        $avec1 = $this->compterRequetesDeLExport();

        foreach (range(1, 5) as $i) {
            $farmer = Farmer::factory()->create();
            $this->achat($farmer, $this->campagne, '2025-11-1' . $i . ' 08:00:00');
        }

        $avec6 = $this->compterRequetesDeLExport();

        $this->assertSame(
            $avec1,
            $avec6,
            "L'export passe de {$avec1} à {$avec6} requêtes quand on ajoute 5 producteurs : "
                . "le coût suit les lignes, l'export ne finira pas en production."
        );
    }

    private function compterRequetesDeLExport(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        (new FarmerExportService($this->conseil, CampagnePeriode::pour($this->campagne->id)))->rows();

        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    }

    /**
     * ============================================================================
     *  LA COLONNE REND LA DERNIERE ACTIVITE **DANS LA PERIODE**
     * ============================================================================
     *
     * Demande explicite : « le resultat doit ramener la derniere activite du
     * producteur dans la periode choisie ».
     *
     * ⚠️ CE N'EST PAS SA DERNIERE ACTIVITE TOUT COURT. Un producteur qui a vendu
     * en mars ET en septembre, cherche sur janvier-juin, doit afficher MARS. Le
     * MAX porte sur les achats DEJA filtres par la periode, pas sur tous ses
     * achats — l'ordre des deux operations est toute la regle.
     *
     * L'inverser ne casserait rien : la ligne resterait la, avec une date hors
     * de la fenetre demandee. C'est exactement ce qui avait ete signale sur la
     * capture de QA, et c'est pourquoi ce test fige la VALEUR et pas seulement
     * la presence de la ligne.
     *
     * @test
     */
    public function la_colonne_rend_la_derniere_activite_contenue_dans_la_periode(): void
    {
        $producteur = Farmer::factory()->create();

        // Deux ventes de la MEME campagne, une seule dans la fenetre demandee.
        $this->achat($producteur, $this->campagne, '2025-11-15 08:00:00');
        $this->achat($producteur, $this->campagne, '2026-01-20 08:00:00');

        $ligne = $this->ligne([
            'year_id' => (string) $this->campagne->id,
            'activity_start' => '2025-11-01',
            'activity_end' => '2025-11-30',
        ], $producteur);

        $this->assertNotNull($ligne, 'Le producteur doit apparaitre : il a vendu en novembre.');
        $this->assertSame(
            '2025-11-15',
            substr((string) $ligne->last_activity, 0, 10),
            'La colonne doit rendre la derniere vente DANS la periode, pas celle de janvier.'
        );
    }

    /**
     * L'export lit la meme colonne, par la meme requete. Le figer ici evite
     * qu'une optimisation de l'un des deux chemins ne les separe.
     *
     * @test
     */
    public function l_export_rend_la_meme_derniere_activite_que_l_ecran(): void
    {
        $producteur = Farmer::factory()->create();

        $this->achat($producteur, $this->campagne, '2025-11-15 08:00:00');
        $this->achat($producteur, $this->campagne, '2026-01-20 08:00:00');

        $lignes = (new FarmerExportService(
            $this->conseil,
            CampagnePeriode::pour($this->campagne->id, '2025-11-01', '2025-11-30')
        ))->rows();

        $ligne = collect($lignes)->firstWhere('Matricule', $producteur->identifier);

        $this->assertNotNull($ligne);
        $this->assertSame('15-11-2025', $ligne['Derniere activite'] ?? $ligne["Dernière activité"]);
    }

    // ------------------------------------------------------------------------
    // « TOUTES LES CAMPAGNES » AVEC UNE PERIODE
    // ------------------------------------------------------------------------

    /**
     * ============================================================================
     *  LES DATES NE DOIVENT PAS ETRE JETEES AVEC LA CAMPAGNE
     * ============================================================================
     *
     * 🐞 Choisir « Toutes les campagnes » ET une periode rendait tout
     * l'historique : les deux dates etaient abandonnees en silence, alors
     * qu'elles restaient affichees a l'ecran juste au-dessus.
     *
     * C'est pourtant le reflexe naturel de qui cherche sur une annee sans savoir
     * a quelle campagne elle appartient.
     *
     * ⚠️ Sans campagne, il n'y a NI recadrage NI rattrapage des achats antidates
     * — les deux supposent une fenetre de reference. Les dates portent donc
     * directement sur created_at, ce qui est exactement ce qui est demande.
     *
     * @test
     */
    public function toutes_les_campagnes_avec_une_periode_borne_quand_meme(): void
    {
        // Deux producteurs, deux CAMPAGNES differentes, deux dates eloignees.
        $enNovembre = Farmer::factory()->create();
        $ailleurs = Farmer::factory()->create();

        $this->achat($enNovembre, $this->campagne, '2025-11-15 08:00:00');
        $this->achat($ailleurs, $this->autreCampagne, '2024-11-15 08:00:00');

        $enNovembre2025 = $this->visibles([
            'year_id' => FarmerTable::TOUTES_CAMPAGNES,
            'activity_start' => '2025-11-01',
            'activity_end' => '2025-11-30',
        ]);

        // ⚠️ LA PREUVE EST DANS LA COMPARAISON, pas dans une liste non vide :
        // celle-ci ne distinguerait pas un filtre pose d'un filtre ignore.
        $this->assertContains($enNovembre->identifier, $enNovembre2025);
        $this->assertNotContains(
            $ailleurs->identifier,
            $enNovembre2025,
            "Un achat de novembre 2024 ne doit pas entrer dans une periode de novembre 2025, "
                . "meme sur « toutes les campagnes »."
        );

        // Et la fenetre qui ne contient rien ne doit rien rendre.
        $this->assertSame([], $this->visibles([
            'year_id' => FarmerTable::TOUTES_CAMPAGNES,
            'activity_start' => '2000-01-01',
            'activity_end' => '2000-01-31',
        ]));
    }

    /**
     * ⚠️ L'EXPORT DOIT SUIVRE, SUR CE CAS AUSSI.
     *
     * L'ecran et le fichier rebatissent leur periode SEPAREMENT — l'un depuis le
     * composant, l'autre dans un job de queue qui n'a ni session ni utilisateur
     * connecte. Les deux peuvent donc diverger sans que rien ne le signale, et
     * c'est exactement ce qui s'etait deja produit : l'export rendait tous les
     * producteurs du perimetre quelles que soient les dates saisies.
     *
     * @test
     */
    public function l_export_suit_aussi_sur_toutes_les_campagnes(): void
    {
        $enNovembre = Farmer::factory()->create();
        $ailleurs = Farmer::factory()->create();

        $this->achat($enNovembre, $this->campagne, '2025-11-15 08:00:00');
        $this->achat($ailleurs, $this->autreCampagne, '2024-11-15 08:00:00');

        $ecran = $this->visibles([
            'year_id' => FarmerTable::TOUTES_CAMPAGNES,
            'activity_start' => '2025-11-01',
            'activity_end' => '2025-11-30',
        ]);

        $export = collect(
            (new FarmerExportService(
                $this->conseil,
                CampagnePeriode::sansCampagne('2025-11-01', '2025-11-30')
            ))->rows()
        )->pluck('Matricule')->all();

        $this->assertSame([$enNovembre->identifier], $ecran);
        $this->assertSame($ecran, $export, "L'export ne contient pas les memes producteurs que l'ecran.");
    }

    /**
     * Sans aucune date, « Toutes les campagnes » garde son sens historique :
     * aucun filtre d'activite, donc les DEUX campagnes a la fois.
     *
     * @test
     */
    public function toutes_les_campagnes_sans_date_ne_borne_rien(): void
    {
        $enNovembre = Farmer::factory()->create();
        $ailleurs = Farmer::factory()->create();

        $this->achat($enNovembre, $this->campagne, '2025-11-15 08:00:00');
        $this->achat($ailleurs, $this->autreCampagne, '2024-11-15 08:00:00');

        $toutes = $this->visibles(['year_id' => FarmerTable::TOUTES_CAMPAGNES]);

        $this->assertContains($enNovembre->identifier, $toutes);
        $this->assertContains($ailleurs->identifier, $toutes);
    }
}
