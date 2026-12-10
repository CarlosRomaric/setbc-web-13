<?php

namespace Tests\Feature\Nova;

use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Depotvente;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Gate;
use Laravel\Nova\Nova;
use Tests\TestCase;

/**
 * ============================================================================
 *  RECETTE QA DES CORRECTIFS NOVA « LIENS QUI S'EFFAÇAIENT » — LES BORDS
 * ============================================================================
 *
 * Complète NovaEnregistrementCooperativeTest, qui couvre la MODIFICATION des
 * fiches utilisateur et magasin. Ici, ce que la recette du 28/10/2026 a ajouté :
 *
 *   1. la CRÉATION d'un compte (POST) : le verrou s'applique aussi, alors que
 *      le compte n'existe pas encore (`$this->resource` est un modèle vide) ;
 *   2. le dépôt-vente : un lien vidé est refusé, sur la vraie route ;
 *   3. la recherche d'une coopérative depuis un formulaire est plafonnée à 50 ;
 *   4. la liste et la fiche Nova des comptes s'affichent toujours (la règle
 *      est une fermeture évaluée à la validation, pas à l'affichage) ;
 *   5. 🔴 LE SUPPORT DOIT POUVOIR RENSEIGNER LA DÉLÉGATION D'UN PRODUCTEUR
 *      DANS NOVA. Le journal de PROD montre 541 saisies de ce champ (172 depuis
 *      le 1er octobre 2026) contre 9 effacements. Retirer le champ du
 *      formulaire supprime l'outil, pas seulement le défaut. Ce test échoue
 *      tant que le champ est en « exceptOnForms() » : c'est voulu, il documente
 *      l'anomalie bloquante de la recette.
 *
 * ⚠️ Accès à Nova et politique des ressources : même montage que
 * NovaEnregistrementCooperativeTest (porte redéfinie sur ServingNova, actions
 * « update » et « create » ouvertes par Gate::before()), expliqué là-bas.
 */
class NovaRecetteCooperativeTest extends TestCase
{
    use DatabaseTransactions;

    private User $agent;

    private Agribusiness $cooperative;

    protected function setUp(): void
    {
        parent::setUp();

        $this->agent = User::factory()->create(['type' => 'AUTRES']);
        $this->cooperative = Agribusiness::factory()->create();

        Nova::serving(function () {
            Gate::define('viewNova', fn () => true);
        });

        // Ces tests portent sur les ressources Nova, pas sur le second facteur
        // (couvert par NovaTwoFactorTest).
        config(['two_factor.nova_enabled' => false]);

        Gate::before(fn ($user, $ability) => in_array($ability, ['update', 'create'], true) ? true : null);
    }

    /** Un numéro ivoirien à 10 chiffres, tiré au hasard pour ne croiser aucune donnée locale. */
    private function telephone(): string
    {
        return '07' . str_pad((string) mt_rand(0, 99999999), 8, '0', STR_PAD_LEFT);
    }

    /** Le formulaire de création d'un compte, tel que Nova l'envoie. */
    private function creerCompte(string $type, string $cooperative)
    {
        return $this->actingAs($this->agent)->postJson('/nova-api/users', [
            'lastname' => 'Recette',
            'firstname' => 'QA',
            'username' => 'qa' . mt_rand(100000, 999999),
            'phone' => $this->telephone(),
            'email' => 'qa' . mt_rand(100000, 999999) . '@example.test',
            'password' => 'Recette2026',
            'type' => $type,
            'agribusiness' => $cooperative,
        ]);
    }

    /** @test */
    public function la_creation_d_un_delegue_sans_cooperative_est_refusee()
    {
        $avant = User::count();

        $this->creerCompte('DELEGUE', '')
            ->assertStatus(422)
            ->assertJsonValidationErrors('agribusiness');

        $this->assertSame($avant, User::count(), 'Aucun compte ne doit avoir été créé.');
    }

    /** @test */
    public function la_creation_d_un_delegue_avec_cooperative_passe()
    {
        $this->creerCompte('DELEGUE', trim($this->cooperative->id))->assertStatus(201);
    }

    /** @test */
    public function la_creation_d_un_compte_conseil_sans_cooperative_passe()
    {
        $this->creerCompte('CONSEIL', '')->assertStatus(201);
    }

    /** @test */
    public function un_depot_vente_dont_on_vide_l_achat_est_refuse()
    {
        $achat = Purchase::factory()->create();

        $depot = Depotvente::create([
            'agribusiness_id' => $this->cooperative->id,
            'farmer_id' => $achat->farmer_id,
            'purchase_id' => $achat->id,
            'due_date' => '2026-12-31',
        ]);

        $this->actingAs($this->agent)->putJson('/nova-api/depot-ventes/' . trim($depot->id), [
            'agribusiness' => trim($this->cooperative->id),
            'farmer' => trim($achat->farmer_id),
            'purchase' => '',
            'due_date' => '2026-12-31',
        ])->assertStatus(422)->assertJsonValidationErrors('purchase');

        $this->assertSame(trim($achat->id), trim($depot->fresh()->purchase_id));
    }

    /** @test */
    public function la_recherche_d_une_cooperative_depuis_la_fiche_utilisateur_est_plafonnee()
    {
        // 60 coopératives qui répondent toutes au même mot : sans plafond, Nova
        // les renverrait toutes.
        $mot = 'RECETTEQA' . mt_rand(1000, 9999);
        Agribusiness::factory()->count(60)->sequence(fn ($s) => ['name' => "{$mot} {$s->index}"])->create();

        $reponse = $this->actingAs($this->agent)
            ->getJson('/nova-api/users/associatable/agribusiness?search=' . $mot)
            ->assertOk();

        $this->assertCount(50, $reponse->json('resources'));
    }

    /** @test */
    public function la_liste_et_la_fiche_des_comptes_s_affichent_toujours()
    {
        $delegue = User::factory()->create(['type' => 'DELEGUE', 'agribusiness_id' => $this->cooperative->id]);

        $this->actingAs($this->agent)->getJson('/nova-api/users')->assertOk();
        $this->actingAs($this->agent)->getJson('/nova-api/users/' . trim($delegue->id))->assertOk();
        $this->actingAs($this->agent)
            ->getJson('/nova-api/users/' . trim($delegue->id) . '/update-fields')
            ->assertOk();
    }

    /** @test */
    public function le_support_peut_renseigner_la_delegation_d_un_producteur()
    {
        Delegation::factory()->create();
        $producteur = Farmer::factory()->create(['delegation' => null]);

        // Le geste du support observé en PROD : choisir la délégation dans la
        // fiche producteur. Le formulaire doit encore PROPOSER ce champ.
        $champs = collect(
            $this->actingAs($this->agent)
                ->getJson('/nova-api/farmers/' . trim($producteur->id) . '/update-fields')
                ->assertOk()
                ->json('fields')
        )->pluck('attribute');

        $this->assertContains(
            'delegationRegional',
            $champs,
            'La délégation du producteur doit rester modifiable dans Nova : le support la renseigne '
                . '(541 saisies en PROD). Le champ a été retiré des formulaires par exceptOnForms().'
        );
    }

    // ------------------------------------------------------------------------
    // LA DÉLÉGATION DU PRODUCTEUR, PAR LA VRAIE ROUTE
    // ------------------------------------------------------------------------

    /**
     * Un producteur prêt à être modifié dans Nova, avec la délégation donnée.
     *
     * ⚠️ LE DÉPARTEMENT EST OBLIGATOIRE dans ce formulaire (BelongsTo sans
     * « nullable() ») : sans un département réel en base, Nova refuserait
     * l'enregistrement pour une raison qui n'a rien à voir avec la délégation.
     * Pas de factory pour les départements : une ligne minimale, rattachée à la
     * délégation de test (clé étrangère `delegation_id`).
     *
     * @return array{0: Farmer, 1: int} le producteur et l'identifiant du département
     */
    private function producteur(Delegation $delegation, ?string $delegationActuelle): array
    {
        $nom = 'DEPT QA ' . mt_rand(1000, 9999);
        $departement = \Illuminate\Support\Facades\DB::table('departements')->insertGetId([
            'name' => $nom,
            'delegation_id' => $delegation->id,
        ]);

        $producteur = Farmer::factory()->create([
            'delegation' => $delegationActuelle,
            'departement' => $nom,
        ]);

        return [$producteur, $departement];
    }

    /** Le formulaire Nova d'un producteur, tel que le navigateur l'envoie. */
    private function enregistrerProducteur(Farmer $producteur, int $departement, string $delegation)
    {
        return $this->actingAs($this->agent)->putJson('/nova-api/farmers/' . trim($producteur->id), [
            'identifier' => $producteur->identifier,
            'lastname' => $producteur->lastname,
            'firstname' => $producteur->firstname,
            'phone' => $producteur->phone,
            'departementRelation' => $departement,
            'delegationRegional' => $delegation,
        ]);
    }

    /** @test */
    public function choisir_une_delegation_ecrit_son_nom_et_pas_son_identifiant()
    {
        $delegation = Delegation::factory()->create();
        [$producteur, $departement] = $this->producteur($delegation, null);

        $this->enregistrerProducteur($producteur, $departement, trim($delegation->id))->assertOk();

        // ⚠️ La colonne attend un NOM : un identifiant écrit ici casserait tous
        // les regroupements par délégation, sans erreur visible.
        $this->assertSame($delegation->delegation_name, $producteur->fresh()->delegation);
    }

    /** @test */
    public function un_enregistrement_vide_n_efface_pas_la_delegation_existante()
    {
        $delegation = Delegation::factory()->create();
        [$producteur, $departement] = $this->producteur($delegation, $delegation->delegation_name);

        // Exactement ce que produit la course : le champ part vide.
        $this->enregistrerProducteur($producteur, $departement, '')->assertOk();

        $this->assertSame($delegation->delegation_name, $producteur->fresh()->delegation);
    }

    /** @test */
    public function changer_de_delegation_fonctionne_toujours()
    {
        $ancienne = Delegation::factory()->create();
        $nouvelle = Delegation::factory()->create();
        [$producteur, $departement] = $this->producteur($ancienne, $ancienne->delegation_name);

        $this->enregistrerProducteur($producteur, $departement, trim($nouvelle->id))->assertOk();

        $this->assertSame($nouvelle->delegation_name, $producteur->fresh()->delegation);
    }
}
