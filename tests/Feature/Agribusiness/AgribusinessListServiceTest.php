<?php

namespace Tests\Feature\Agribusiness;

use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\Role;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use App\Services\Agribusiness\AgribusinessListService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE SERVICE DE LA LISTE DES COOPÉRATIVES
 * ============================================================================
 *
 * ⚠️ **REGARDEZ CE QUI N'EST PAS DANS CE FICHIER.** Pas de « Livewire::test() »,
 * pas de « actingAs() », pas de session. On construit le service avec des
 * valeurs, on lui demande sa requête, on regarde ce qu'elle rend.
 *
 * C'est tout l'intérêt d'avoir sorti ces règles du composant Livewire. Avant,
 * vérifier « une délégation ne voit que ses coopératives » exigeait de monter un
 * écran complet : un utilisateur connecté, une session, un rendu HTML. On
 * testait l'affichage pour atteindre une règle métier — cher, lent, et fragile
 * au moindre changement de gabarit.
 *
 * ----------------------------------------------------------------------------
 *  CE QUE CE FICHIER PROUVE, ET QUE L'AUTRE NE POUVAIT PAS PROUVER
 * ----------------------------------------------------------------------------
 *
 * Que le service **fonctionne hors d'une requête HTTP**. C'est la condition pour
 * qu'un job de queue ou une commande Artisan puisse s'en servir — et c'est
 * exactement ce dont les exports Excel des coopératives auraient besoin, eux qui
 * refont aujourd'hui leur propre requête à la main, avec le risque d'écart que
 * cela suppose.
 *
 * AgribusinessTableTest reste, lui, le test de L'ÉCRAN : les colonnes, le tri des
 * en-têtes, le nombre de requêtes. Les deux ne font pas double emploi.
 */
class AgribusinessListServiceTest extends TestCase
{
    use DatabaseTransactions;

    private Speculation $cacao;
    private Year $campagne;

    protected function setUp(): void
    {
        parent::setUp();

        // ⚠️ Toute campagne créée ici passe par CETTE spéculation. Sans
        // « forSpeculation() », la factory en fabrique une seconde nommée « Cacao »
        // elle aussi, et la résolution de la campagne de référence — qui prend la
        // première ligne venue — peut tomber sur la mauvaise : toutes les
        // quantités affichent alors 0, sans erreur.
        $this->cacao = Speculation::factory()->cacao()->create();
        $this->campagne = Year::factory()->current()->forSpeculation($this->cacao)->create();
    }

    // ------------------------------------------------------------------------
    // LE MONTAGE
    // ------------------------------------------------------------------------

    /**
     * Une coopérative listable.
     *
     * ⚠️ La référence commence par « SC » : c'est ce préfixe, et lui seul, qui
     * distingue une coopérative d'un ACHETEUR dans la même table. La factory
     * produit « AGB… » par défaut, ce qui la rendrait invisible — et le test vert
     * pour la mauvaise raison.
     */
    private function cooperative(string $reference, ?Delegation $delegation = null, array $attributs = []): Agribusiness
    {
        return Agribusiness::factory()->create(array_merge([
            'reference' => $reference,
            'delegation_id' => optional($delegation)->id,
        ], $attributs));
    }

    /** Un utilisateur porteur d'un rôle (pivot maison « role_user », pas Spatie). */
    private function utilisateurAvecRole(string $role, array $attributs = []): User
    {
        $user = User::factory()->create($attributs);
        $roleModel = Role::firstOrCreate(['name' => $role]);

        DB::table('role_user')->insert([
            'role_id' => $roleModel->id,
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    /** Un achat de la coopérative, avec ses sacs. */
    private function achat(Agribusiness $coop, array $poidsDesSacs, ?Year $campagne = null): void
    {
        $acheteur = User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $coop->id,
        ]);

        $purchase = Purchase::factory()
            ->forFarmer(Farmer::factory()->create())
            ->byUser($acheteur)
            ->forYear($campagne ?? $this->campagne)
            ->create();

        foreach ($poidsDesSacs as $poids) {
            // ⚠️ SQL direct, jamais PurchaseItem::create() : l'observer du modèle
            // programme un register_shutdown_function qui s'exécute APRÈS le
            // rollback de DatabaseTransactions, d'où une erreur fatale masquée
            // (EXIT 255 alors que la suite s'annonce verte). Piège connu du dépôt.
            DB::table('purchase_items')->insert([
                'id' => (string) Str::uuid(),
                'purchase_id' => $purchase->id,
                'weight' => $poids,
                'amount' => $poids * 10,
                'code' => 'SAC' . strtoupper(Str::random(6)),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /** Les références rendues par le service, sans aucun contexte HTTP. */
    private function references(AgribusinessListService $service, array $criteres = []): array
    {
        return $service->query($criteres)->pluck('reference')->all();
    }

    // ------------------------------------------------------------------------
    // LE POINT CENTRAL DE L'EXTRACTION
    // ------------------------------------------------------------------------

    /**
     * ⚠️ LE TEST QUI JUSTIFIE L'EXISTENCE DE CETTE CLASSE.
     *
     * Personne n'est connecté, aucune session n'est ouverte, et pourtant le
     * service répond. C'est la condition pour qu'un job de queue s'en serve : un
     * job n'a NI session NI utilisateur connecté, et une classe qui appelle
     * « session() » y reçoit silencieusement null — puis calcule faux, sans
     * lever la moindre erreur.
     *
     * Si un jour quelqu'un réintroduit un « auth() » ou un « session() » dans le
     * service, ce test devient rouge.
     */
    public function test_le_service_fonctionne_sans_session_ni_utilisateur_connecte(): void
    {
        // ⚠️ Ce test ne vaut QUE si personne n'est connecté : on le vérifie plutôt
        // que de le supposer. (assertGuest() attend un nom de GARDE, pas un
        // message — lui passer une phrase fait chercher une garde de ce nom.)
        $this->assertGuest();

        $delegation = Delegation::factory()->create();
        $this->cooperative('SCHORSLIGNE', $delegation);

        $agent = User::factory()->create(['type' => 'DELEGATION', 'delegation_id' => $delegation->id]);

        $service = new AgribusinessListService($agent, null, null, null);

        $this->assertSame(['SCHORSLIGNE'], $this->references($service));
    }

    // ------------------------------------------------------------------------
    // 🔐 LE CLOISONNEMENT
    // ------------------------------------------------------------------------

    /** Un profil global voit les coopératives de toutes les délégations. */
    public function test_un_profil_global_voit_toutes_les_delegations(): void
    {
        $nord = Delegation::factory()->create();
        $sud = Delegation::factory()->create();

        $this->cooperative('SCNORD1', $nord);
        $this->cooperative('SCSUD1', $sud);

        $service = new AgribusinessListService($this->utilisateurAvecRole('ADMINISTRATEUR'));

        $references = $this->references($service);

        $this->assertContains('SCNORD1', $references);
        $this->assertContains('SCSUD1', $references);
    }

    /**
     * ⚠️ LE CONSEIL DU CAFÉ-CACAO VOIT TOUT LE PAYS, COMME À L'EXPORT.
     *
     * CONSEIL est un profil NATIONAL ; le profil régional, c'est DELEGATION. Les
     * deux se ressemblent dans le code — AgribusinessTable::columns() les traite
     * même ENSEMBLE pour proposer « Consulter le tableau de bord » — et c'est
     * exactement ce qui rend la confusion facile.
     *
     * Elle a eu lieu : l'écran ne reconnaissait pas CONSEIL parmi les profils
     * globaux, si bien qu'un compte Conseil sans rôle d'administrateur se
     * retrouvait borné à une seule délégation — voire ne voyait RIEN du tout,
     * faute de délégation rattachée.
     *
     * ⚠️ Ce compte n'a délibérément AUCUN rôle : c'est son « type » qui doit
     * suffire, comme partout ailleurs dans l'application (voir
     * AgribusinessController). Lui donner le rôle ADMINISTRATEUR ferait passer le
     * test par la mauvaise branche et ne prouverait rien.
     */
    public function test_un_profil_conseil_voit_toutes_les_delegations(): void
    {
        $nord = Delegation::factory()->create();
        $sud = Delegation::factory()->create();

        $this->cooperative('SCNORD1', $nord);
        $this->cooperative('SCSUD1', $sud);

        // Rattaché au Nord, et pourtant NON borné à lui : le rattachement d'un
        // profil national ne réduit pas son périmètre.
        $conseil = User::factory()->create(['type' => 'CONSEIL', 'delegation_id' => $nord->id]);

        $references = $this->references(new AgribusinessListService($conseil));

        $this->assertContains('SCNORD1', $references);
        $this->assertContains('SCSUD1', $references);
    }

    /** 🔐 Tout autre profil est borné à sa délégation. */
    public function test_un_profil_non_global_est_borne_a_sa_delegation(): void
    {
        $nord = Delegation::factory()->create();
        $sud = Delegation::factory()->create();

        $this->cooperative('SCNORD1', $nord);
        $this->cooperative('SCSUD1', $sud);

        $agent = User::factory()->create(['type' => 'DELEGATION', 'delegation_id' => $nord->id]);

        $this->assertSame(['SCNORD1'], $this->references(new AgribusinessListService($agent)));
    }

    /**
     * 🔐 UNE DÉLÉGATION IMPOSÉE REFERME LE PÉRIMÈTRE, MÊME POUR UN ADMINISTRATEUR.
     *
     * C'est le mécanisme de « consultation » d'une délégation précise : tant
     * qu'elle est posée, le profil global cesse de tout voir.
     */
    public function test_une_delegation_imposee_referme_le_perimetre_d_un_administrateur(): void
    {
        $nord = Delegation::factory()->create();
        $sud = Delegation::factory()->create();

        $this->cooperative('SCNORD1', $nord);
        $this->cooperative('SCSUD1', $sud);

        $admin = $this->utilisateurAvecRole('ADMINISTRATEUR');

        $service = new AgribusinessListService($admin, $nord->id);

        $this->assertSame(['SCNORD1'], $this->references($service));
    }

    /**
     * 🔐 UN CLOISONNEMENT QUI ÉCHOUE DOIT FERMER, PAS OUVRIR.
     *
     * Un compte sans délégation rattachée ne voit RIEN. C'est délibéré : mieux
     * vaut une liste vide, qu'on remarque et qu'on signale, qu'une liste complète
     * que personne ne remarque. Ce chemin provoquait auparavant un « property id
     * on null », donc une page blanche.
     */
    public function test_un_compte_sans_delegation_ne_voit_rien(): void
    {
        $this->cooperative('SCINVISIBLE', Delegation::factory()->create());

        $orphelin = User::factory()->create(['type' => 'COOPERATIVE', 'delegation_id' => null]);

        $this->assertSame([], $this->references(new AgribusinessListService($orphelin)));
    }

    /**
     * Le préfixe « SC » sépare les coopératives des ACHETEURS, qui vivent dans la
     * même table. Le retirer ferait apparaître les seconds sans erreur visible.
     */
    public function test_les_acheteurs_ne_sont_pas_listes(): void
    {
        $delegation = Delegation::factory()->create();

        $this->cooperative('SC000001', $delegation);
        $this->cooperative('BUY000001', $delegation);

        $service = new AgribusinessListService($this->utilisateurAvecRole('ADMINISTRATEUR'));

        $references = $this->references($service);

        $this->assertContains('SC000001', $references);
        $this->assertNotContains('BUY000001', $references);
    }

    /**
     * 🔐 LE TEST QUI PORTE LA SÉCURITÉ DE LA RECHERCHE.
     *
     * Rechercher ne doit JAMAIS faire sortir du cloisonnement. L'erreur classique
     * est un « orWhere » posé hors du groupe : en SQL, AND lie plus fort que OR,
     * si bien que le cloisonnement ne s'applique plus qu'à la première condition
     * et que les coopératives des autres délégations apparaissent — sans erreur,
     * sans message. Le défaut a réellement fuité sur l'écran des producteurs.
     *
     * Les deux coopératives portent ici le MÊME sigle : si le groupe saute un
     * jour, celle d'à côté remonte.
     */
    public function test_la_recherche_ne_fait_pas_sortir_du_cloisonnement(): void
    {
        $nord = Delegation::factory()->create();
        $sud = Delegation::factory()->create();

        $this->cooperative('SCNORD1', $nord, ['sigle' => 'COOPX']);
        $this->cooperative('SCSUD1', $sud, ['sigle' => 'COOPX']);

        $agent = User::factory()->create(['type' => 'DELEGATION', 'delegation_id' => $nord->id]);

        $trouvees = $this->references(new AgribusinessListService($agent), ['search' => 'COOPX']);

        $this->assertSame(['SCNORD1'], $trouvees);
    }

    // ------------------------------------------------------------------------
    // LA RÈGLE QUI DÉCIDE QUELS ACHATS COMPTENT
    // ------------------------------------------------------------------------

    /**
     * Sans rien de précisé, la référence est la campagne EN COURS de la
     * spéculation « Cacao ». C'est le comportement par défaut de l'application.
     */
    public function test_sans_precision_la_campagne_de_reference_est_le_cacao_en_cours(): void
    {
        $service = new AgribusinessListService(User::factory()->create());

        $this->assertSame([(string) $this->campagne->id], array_map('strval', $service->campagnes()));
    }

    /** La spéculation « tout » retient TOUTES les campagnes en cours. */
    public function test_la_speculation_tout_retient_toutes_les_campagnes_en_cours(): void
    {
        $cafe = Speculation::factory()->cafe()->create();
        $campagneCafe = Year::factory()->current()->forSpeculation($cafe)->create();

        // Une campagne passée ne doit PAS entrer : « tout » veut dire toutes les
        // spéculations, pas toutes les époques.
        Year::factory()->past()->forSpeculation($this->cacao)->create();

        $service = new AgribusinessListService(User::factory()->create(), null, 'tout');

        $campagnes = array_map('strval', $service->campagnes());

        $this->assertCount(2, $campagnes);
        $this->assertContains((string) $this->campagne->id, $campagnes);
        $this->assertContains((string) $campagneCafe->id, $campagnes);
    }

    /** Une campagne explicitement choisie prime sur la résolution par défaut. */
    public function test_une_campagne_choisie_prime(): void
    {
        $ancienne = Year::factory()->past()->forSpeculation($this->cacao)->create();

        $service = new AgribusinessListService(User::factory()->create(), null, null, $ancienne->id);

        $this->assertSame([(string) $ancienne->id], array_map('strval', $service->campagnes()));
    }

    /**
     * La quantité achetée somme les sacs des achats saisis par les utilisateurs
     * de la coopérative, sur la campagne de référence uniquement.
     */
    public function test_la_quantite_achetee_ne_compte_que_la_campagne_de_reference(): void
    {
        $delegation = Delegation::factory()->create();
        $coop = $this->cooperative('SCQTE', $delegation);

        $ancienne = Year::factory()->past()->forSpeculation($this->cacao)->create();

        $this->achat($coop, [100, 50]);
        $this->achat($coop, [900], $ancienne);

        $service = new AgribusinessListService($this->utilisateurAvecRole('ADMINISTRATEUR'));

        $ligne = $service->query()->get()->firstWhere('reference', 'SCQTE');

        $this->assertSame(150, (int) $ligne->purchased_weight);
    }

    /**
     * Une coopérative sans délégation ne fait plus rien planter : le nom arrive
     * d'une sous-requête, donc l'absence donne NULL et non un accès sur null.
     */
    public function test_une_cooperative_sans_delegation_donne_un_nom_vide(): void
    {
        $this->cooperative('SCSANSDEL', null);

        $service = new AgribusinessListService($this->utilisateurAvecRole('ADMINISTRATEUR'));

        $ligne = $service->query()->get()->firstWhere('reference', 'SCSANSDEL');

        $this->assertNotNull($ligne, 'La coopérative sans délégation a disparu de la liste.');
        $this->assertNull($ligne->delegation_name);
    }
}
