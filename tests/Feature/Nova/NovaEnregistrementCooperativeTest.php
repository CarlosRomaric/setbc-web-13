<?php

namespace Tests\Feature\Nova;

use App\Models\Agribusiness;
use App\Models\Storage;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Gate;
use Laravel\Nova\Nova;
use Tests\TestCase;

/**
 * ============================================================================
 *  LES FICHES NOVA UTILISATEUR ET MAGASIN, DE BOUT EN BOUT — PAR LA VRAIE ROUTE
 * ============================================================================
 *
 * Complément de NovaLiensCooperativeTest. Celui-là lit la DÉFINITION des champs ;
 * celui-ci envoie le formulaire comme le navigateur, sur les routes que Nova
 * appelle réellement : `PUT /nova-api/users/{id}` et `PUT /nova-api/storages/{id}`.
 *
 * ⚠️ POURQUOI LES DEUX. Un test qui reconstruit les règles à la main reste vert
 * si quelqu'un déplace la règle dans ->updateRules(), ou si une mise à jour de
 * Nova change sa façon de fusionner les règles. Ici, c'est Nova lui-même qui
 * valide et enregistre : si le verrou cède, c'est la BASE qui le montre.
 *
 * Ce qui est vérifié :
 *
 *   1. un délégué envoyé avec une coopérative VIDE — exactement ce que produit
 *      la course décrite sur App\Nova\User — est refusé (422), et sa
 *      coopérative est INTACTE en base ;
 *   2. le geste réel du support, changer un mot de passe en renvoyant la
 *      coopérative, passe (200) et garde la coopérative ;
 *   3. un profil CONSEIL s'enregistre sans coopérative : le verrou ne bloque
 *      que les profils rattachés ;
 *   4. un magasin envoyé avec une coopérative vide est refusé (422) et garde
 *      la sienne — la coopérative d'un magasin est désormais obligatoire ;
 *   5. un magasin renommé garde sa coopérative.
 *
 * ⚠️ L'ACCÈS À NOVA EST REDÉFINI POUR LE TEST. La porte « viewNova » de
 * NovaServiceProvider n'ouvre qu'à une liste d'identifiants de PROD (kone,
 * nadou…). On ne l'élargit pas dans le code : on la redéfinit ici, le temps du
 * test, pour l'utilisateur qui joue l'agent du support.
 */
class NovaEnregistrementCooperativeTest extends TestCase
{
    use DatabaseTransactions;

    private User $agent;

    private Agribusiness $cooperative;

    protected function setUp(): void
    {
        parent::setUp();

        $this->agent = User::factory()->create(['type' => 'AUTRES']);
        $this->cooperative = Agribusiness::factory()->create();

        /**
         * Tout utilisateur connecté entre dans Nova, le temps du test.
         *
         * ⚠️ UN SIMPLE Gate::define() ICI NE SUFFIT PAS — il a été essayé, et
         * Nova répondait 403. NovaApplicationServiceProvider redéfinit la porte
         * « viewNova » À CHAQUE REQUÊTE, au moment de l'événement ServingNova
         * (méthode authorization(), qui rappelle gate()) : notre définition,
         * posée avant, était écrasée par la liste d'identifiants de PROD.
         *
         * On s'inscrit donc sur ce MÊME événement. Les écouteurs passent dans
         * l'ordre où ils ont été enregistrés : celui du fournisseur d'abord, le
         * nôtre ensuite — c'est donc le nôtre qui a le dernier mot.
         */
        Nova::serving(function () {
            Gate::define('viewNova', fn () => true);
        });
        // Ces tests portent sur les ressources Nova, pas sur le second facteur
        // (couvert par NovaTwoFactorTest).
        config(['two_factor.nova_enabled' => false]);
    }

    /** Un compte du type donné, rattaché à la coopérative de test. */
    private function compte(string $type): User
    {
        return User::factory()->create([
            'type' => $type,
            'agribusiness_id' => $this->cooperative->id,
        ]);
    }

    /**
     * Le formulaire Nova tel que le navigateur l'envoie.
     *
     * Seuls les champs présents dans la requête sont touchés par Nova (il
     * vérifie `$request->exists()` champ par champ) : on envoie donc ce que la
     * fiche affiche réellement, plus la coopérative à éprouver.
     */
    private function enregistrer(User $compte, string $type, string $cooperative, array $plus = [])
    {
        return $this->actingAs($this->agent)->putJson('/nova-api/users/' . trim($compte->id), array_merge([
            'lastname' => $compte->lastname,
            'firstname' => $compte->firstname,
            'phone' => $compte->phone,
            'email' => $compte->email,
            'type' => $type,
            'agribusiness' => $cooperative,
        ], $plus));
    }

    /** @test */
    public function un_delegue_envoye_avec_une_cooperative_vide_est_refuse_et_garde_sa_cooperative()
    {
        $delegue = $this->compte('DELEGUE');

        $this->enregistrer($delegue, 'DELEGUE', '', ['password' => 'NouveauMdp2026'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('agribusiness');

        // ⚠️ La vérification qui compte : la BASE, pas la réponse. Une 422 qui
        // aurait quand même enregistré serait le pire des deux mondes.
        $this->assertSame(
            trim($this->cooperative->id),
            trim($delegue->fresh()->agribusiness_id)
        );
    }

    /** @test */
    public function un_changement_de_mot_de_passe_garde_la_cooperative()
    {
        $delegue = $this->compte('DELEGUE');
        $ancienMotDePasse = $delegue->password;

        $this->enregistrer($delegue, 'DELEGUE', trim($this->cooperative->id), ['password' => 'NouveauMdp2026'])
            ->assertOk();

        $apres = $delegue->fresh();

        $this->assertSame(trim($this->cooperative->id), trim($apres->agribusiness_id));
        $this->assertNotSame($ancienMotDePasse, $apres->password, 'Le mot de passe aurait dû changer.');
    }

    /** @test */
    public function un_profil_conseil_s_enregistre_sans_cooperative()
    {
        $conseil = $this->compte('CONSEIL');

        $this->enregistrer($conseil, 'CONSEIL', '')->assertOk();

        $this->assertNull($conseil->fresh()->agribusiness_id);
    }

    /** @test */
    public function chaque_profil_rattache_est_refuse_sans_cooperative()
    {
        // Le cas du délégué, plus haut, raconte le défaut ; celui-ci balaie la
        // liste ENTIÈRE, pour qu'un type retiré par erreur se voie tout de suite.
        foreach (User::TYPES_RATTACHES_A_UNE_COOPERATIVE as $type) {
            $compte = $this->compte($type);

            $this->enregistrer($compte, $type, '')->assertStatus(422);

            $this->assertSame(
                trim($this->cooperative->id),
                trim($compte->fresh()->agribusiness_id),
                "Un compte {$type} a perdu sa coopérative."
            );
        }
    }

    /** @test */
    public function les_profils_nationaux_et_regionaux_s_enregistrent_sans_cooperative()
    {
        foreach (['CONSEIL', 'DELEGATION', 'AUTRES', 'PANELYS'] as $type) {
            $compte = $this->compte($type);

            $this->enregistrer($compte, $type, '')->assertOk();

            $this->assertNull($compte->fresh()->agribusiness_id, "Un compte {$type} doit pouvoir être sans coopérative.");
        }
    }

    /** @test */
    public function un_type_mal_ecrit_ne_contourne_pas_le_verrou()
    {
        // « Type » est un champ TEXTE LIBRE : casse et espaces ne doivent pas
        // suffire à désactiver la règle.
        foreach (['Delegue', 'delegue', ' DELEGUE ', "DELEGUE\t"] as $saisie) {
            $delegue = $this->compte('DELEGUE');

            $this->enregistrer($delegue, $saisie, '')->assertStatus(422);
        }
    }

    /** @test */
    public function sans_type_dans_la_requete_le_type_enregistre_fait_foi()
    {
        $delegue = $this->compte('DELEGUE');

        // Une requête qui n'envoie PAS « type » : le verrou doit se rabattre sur
        // le type du compte (DELEGUE), au lieu de se désactiver.
        $this->actingAs($this->agent)->putJson('/nova-api/users/' . trim($delegue->id), [
            'lastname' => $delegue->lastname,
            'firstname' => $delegue->firstname,
            'phone' => $delegue->phone,
            'agribusiness' => '',
        ])->assertStatus(422);

        $this->assertSame(trim($this->cooperative->id), trim($delegue->fresh()->agribusiness_id));
    }

    // ------------------------------------------------------------------------
    // LA FICHE MAGASIN
    // ------------------------------------------------------------------------

    /**
     * Un magasin de la coopérative de test.
     *
     * ⚠️ LA MODIFICATION D'UN MAGASIN EST GARDÉE PAR UNE POLITIQUE. Storage hérite
     * de App\Models\Model, que AuthServiceProvider confie à ResourcePolicy : son
     * « update » n'ouvre qu'à trois identifiants de PROD (kone, eric, nadou), et
     * Nova répondait 403 avant même de valider le formulaire.
     *
     * Ce n'est pas ce qu'on teste ici — c'est la VALIDATION. On ouvre donc
     * l'action « update », et elle seule, le temps du test : Gate::before()
     * répond « oui » pour elle et « null » (= laisser décider la politique)
     * pour tout le reste.
     */
    private function magasin(): Storage
    {
        Gate::before(fn ($user, $ability) => $ability === 'update' ? true : null);

        return Storage::factory()->create(['agribusiness_id' => $this->cooperative->id]);
    }

    /** Le formulaire Nova d'un magasin, tel que le navigateur l'envoie. */
    private function enregistrerMagasin(Storage $magasin, string $nom, string $cooperative)
    {
        return $this->actingAs($this->agent)->putJson('/nova-api/storages/' . trim($magasin->id), [
            'name' => $nom,
            'description' => $magasin->description,
            'town' => $magasin->town,
            'agribusiness' => $cooperative,
        ]);
    }

    /** @test */
    public function un_magasin_envoye_avec_une_cooperative_vide_est_refuse_et_garde_sa_cooperative()
    {
        $magasin = $this->magasin();

        $this->enregistrerMagasin($magasin, $magasin->name, '')
            ->assertStatus(422)
            ->assertJsonValidationErrors('agribusiness');

        $this->assertSame(trim($this->cooperative->id), trim($magasin->fresh()->agribusiness_id));
    }

    /** @test */
    public function le_magasin_d_un_acheteur_s_enregistre_sans_cooperative()
    {
        Gate::before(fn ($user, $ability) => $ability === 'update' ? true : null);

        // Un magasin appartient à une coopérative OU à un acheteur. Pas de
        // factory pour les acheteurs : une ligne minimale suffit, avec les seules
        // colonnes obligatoires de la table « buyers ».
        $acheteur = (string) \Illuminate\Support\Str::uuid();
        \Illuminate\Support\Facades\DB::table('buyers')->insert([
            'id' => $acheteur,
            'type' => 'ACHETEUR',
            'firstname' => 'Test',
            'lastname' => 'Acheteur',
            'phone' => '07' . str_pad((string) mt_rand(0, 99999999), 8, '0', STR_PAD_LEFT),
            'departement' => 'ABIDJAN',
        ]);

        $magasin = Storage::factory()->create(['buyer_id' => $acheteur]);

        $this->enregistrerMagasin($magasin, 'Magasin acheteur', '')->assertOk();

        $apres = $magasin->fresh();

        $this->assertSame('Magasin acheteur', $apres->name);
        $this->assertNull($apres->agribusiness_id);
    }

    /** @test */
    public function un_magasin_renomme_garde_sa_cooperative()
    {
        $magasin = $this->magasin();

        $this->enregistrerMagasin($magasin, 'Magasin renommé', trim($this->cooperative->id))
            ->assertOk();

        $apres = $magasin->fresh();

        $this->assertSame('Magasin renommé', $apres->name);
        $this->assertSame(trim($this->cooperative->id), trim($apres->agribusiness_id));
    }
}
