<?php

namespace Tests\Feature\Developer;

use App\Models\Agribusiness;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Le mode « seulement doublons » de /developer/username-panelys.
 *
 * C'est la case COCHÉE PAR DÉFAUT de l'écran : c'est donc ce mode-là, et non le
 * traitement complet, qui partira en premier en production. Il ne corrige que
 * les comptes dont l'identifiant PUSH est porté par PLUSIEURS utilisateurs —
 * le cas des 107 comptes sur 0796000001.
 *
 * Ce qui est vérifié ici :
 *
 *   1. un identifiant partagé est bien corrigé, sur CHAQUE compte qui le porte ;
 *   2. un compte non conforme mais SEUL sur sa valeur est laissé intact (c'est
 *      la promesse de la case : ne toucher qu'aux doublons) ;
 *   3. le partage se compte sur toute la base, tous profils confondus — un
 *      administrateur qui partage sa valeur avec un délégué d'une autre
 *      coopérative est bien un doublon ;
 *   4. la simulation annonce le nombre de comptes à corriger, sans rien écrire ;
 *
 * et trois défauts révélés par la recette du 27/10/2026, chacun avec son test
 * de non-régression :
 *
 *   5. « 0796000001 » et « 2250796000001 » désignent le MÊME compte PUSH : les
 *      deux écritures doivent compter comme un seul identifiant partagé ;
 *   6. une correction ne doit jamais CRÉER un doublon en écrivant une valeur
 *      déjà portée par le compte de quelqu'un d'autre ;
 *   7. le superviseur, qui hérite du numéro de son administrateur, doit suivre
 *      la correction au lieu de rester sur l'ancien numéro partagé.
 *
 * ⚠️ Les tests tournent sur la base locale (DatabaseTransactions) : le repérage
 * des doublons regarde TOUTE la table users. Chaque test tire donc ses numéros
 * au hasard, pour ne jamais tomber sur une valeur déjà présente dans les
 * données locales.
 */
class UsernamePanelysDoublonsTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Un numéro national ivoirien à 10 chiffres, tiré au hasard pour ne croiser
     * aucune donnée locale.
     */
    private function telephoneAleatoire(): string
    {
        return '07' . str_pad((string) mt_rand(0, 99999999), 8, '0', STR_PAD_LEFT);
    }

    /**
     * Le même tirage, au format stocké en base pour un identifiant PUSH :
     * « 225 » + 10 chiffres.
     */
    private function identifiantAleatoire(): string
    {
        return '225' . $this->telephoneAleatoire();
    }

    /**
     * Un compte administrateur de coopérative portant l'identifiant donné,
     * alors que sa coopérative a son propre téléphone : il est non conforme.
     */
    private function cooperativePortant(string $identifiant, ?string $telephoneCooperative = null): array
    {
        $cooperative = Agribusiness::factory()->create([
            'phone' => $telephoneCooperative ?: $this->telephoneAleatoire(),
            'reference' => 'SCTEST' . mt_rand(1000, 9999),
        ]);

        $user = User::factory()->create([
            'type' => 'COOPERATIVE',
            'agribusiness_id' => $cooperative->id,
            'username_panelys' => $identifiant,
            'is_active' => 1,
        ]);

        return [$user, $cooperative];
    }

    private function developpeur(): User
    {
        $user = User::factory()->create(['is_active' => 1]);
        $role = Role::firstOrCreate(['name' => 'developer']);

        // Pivot maison role_user (pas Spatie), comme dans LoginTest.
        DB::table('role_user')->insert([
            'role_id' => $role->id,
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user->fresh();
    }

    /**
     * Lance l'écran en mode doublons, avec écriture réelle, et supprime
     * l'instantané produit pour ne pas encombrer storage/ entre deux passages.
     */
    private function appliquerEnModeDoublons(array $parametres)
    {
        $reponse = $this->actingAs($this->developpeur())
            ->postJson(route('developer.username-panelys.run'), array_merge([
                'profil' => 'cooperative',
                'seulement_doublons' => true,
                'appliquer' => true,
                'confirmation' => 'REGULARISER',
            ], $parametres));

        if ($instantane = $reponse->json('instantane')) {
            @unlink(storage_path('app/regularisation-push/' . $instantane['nom']));
        }

        return $reponse;
    }

    /** @test */
    public function un_identifiant_partage_par_deux_cooperatives_est_corrige_sur_les_deux(): void
    {
        $partage = $this->identifiantAleatoire();

        [$premier, $cooperativeA] = $this->cooperativePortant($partage);
        [$second, $cooperativeB] = $this->cooperativePortant($partage);

        $this->appliquerEnModeDoublons(['valeur' => $partage])
            ->assertOk()
            ->assertJsonPath('applique', true);

        // Chacun repart sur le numéro de SA coopérative : corriger un seul des
        // deux laisserait l'autre débiter un compte qui n'est pas le sien.
        $this->assertSame('225' . $cooperativeA->phone, $premier->fresh()->username_panelys);
        $this->assertSame('225' . $cooperativeB->phone, $second->fresh()->username_panelys);
    }

    /** @test */
    public function un_compte_non_conforme_mais_seul_sur_sa_valeur_est_laisse_intact(): void
    {
        $unique = $this->identifiantAleatoire();

        [$user, $cooperative] = $this->cooperativePortant($unique);

        $reponse = $this->appliquerEnModeDoublons(['reference' => $cooperative->reference])
            ->assertOk();

        // C'est la promesse de la case cochée : ne toucher QU'AUX doublons. Le
        // compte est faux, mais il n'est pas partagé — il relève d'un passage
        // complet, décidé à part.
        $this->assertSame($unique, $user->fresh()->username_panelys);
        $this->assertStringContainsString('Ecartes par --seulement-doublons : 1', $reponse->json('sortie'));
    }

    /** @test */
    public function le_partage_se_compte_tous_profils_confondus(): void
    {
        $partage = $this->identifiantAleatoire();

        [$administrateur, $cooperative] = $this->cooperativePortant($partage);

        // Un délégué d'une AUTRE coopérative porte la même valeur. Il n'est pas
        // dans le profil traité, mais c'est lui qui fait de la valeur un doublon.
        $delegue = User::factory()->create([
            'type' => 'DELEGUE',
            'phone' => $this->telephoneAleatoire(),
            'username_panelys' => $partage,
            'is_active' => 1,
        ]);

        $this->appliquerEnModeDoublons(['reference' => $cooperative->reference])
            ->assertOk();

        $this->assertSame('225' . $cooperative->phone, $administrateur->fresh()->username_panelys);

        // Le profil cooperative n'écrit jamais sur un délégué, même quand c'est
        // lui qui a révélé le doublon.
        $this->assertSame($partage, $delegue->fresh()->username_panelys);
    }

    /** @test */
    public function la_simulation_en_mode_doublons_annonce_le_partage_sans_rien_ecrire(): void
    {
        $partage = $this->identifiantAleatoire();

        [$premier, ] = $this->cooperativePortant($partage);
        [$second, ] = $this->cooperativePortant($partage);

        $reponse = $this->actingAs($this->developpeur())
            ->postJson(route('developer.username-panelys.run'), [
                'profil' => 'cooperative',
                'valeur' => $partage,
                'seulement_doublons' => true,
                'appliquer' => false,
            ]);

        $reponse->assertOk()->assertJsonPath('applique', false);

        $sortie = $reponse->json('sortie');
        $this->assertStringContainsString('A CORRIGER                  : 2', $sortie);
        $this->assertStringContainsString('SIMULATION', $sortie);

        $this->assertSame($partage, $premier->fresh()->username_panelys);
        $this->assertSame($partage, $second->fresh()->username_panelys);
    }

    /** @test */
    public function les_deux_ecritures_d_un_meme_numero_comptent_comme_un_doublon(): void
    {
        $numero = $this->telephoneAleatoire();

        // Le cas réel : les 107 comptes portent « 0796000001 », sans le 225,
        // pendant que d'autres portent la forme préfixée. C'est le MÊME compte
        // PUSH — les compter comme deux valeurs distinctes laissait le premier
        // compte hors du mode doublons.
        [$sansPrefixe, $cooperative] = $this->cooperativePortant($numero);
        [$avecPrefixe, ] = $this->cooperativePortant('225' . $numero);

        $this->appliquerEnModeDoublons(['reference' => $cooperative->reference])
            ->assertOk();

        $this->assertSame('225' . $cooperative->phone, $sansPrefixe->fresh()->username_panelys);

        // Le second compte appartient à une autre coopérative, hors du filtre
        // --reference : il n'a pas à bouger dans ce passage.
        $this->assertSame('225' . $numero, $avecPrefixe->fresh()->username_panelys);
    }

    /** @test */
    public function une_correction_qui_creerait_un_nouveau_doublon_est_mise_de_cote(): void
    {
        $partage = $this->identifiantAleatoire();
        $telephoneCooperative = $this->telephoneAleatoire();

        [$administrateur, $cooperative] = $this->cooperativePortant($partage, $telephoneCooperative);
        $this->cooperativePortant($partage);

        // Un délégué, sans lien avec la coopérative, porte DÉJÀ 225 + le
        // téléphone de cette coopérative : c'est son propre compte PUSH. Écrire
        // la même valeur sur l'administrateur ferait débiter l'un pour l'autre.
        $delegue = User::factory()->create([
            'type' => 'DELEGUE',
            'phone' => $telephoneCooperative,
            'username_panelys' => '225' . $telephoneCooperative,
            'is_active' => 1,
        ]);

        $reponse = $this->appliquerEnModeDoublons(['reference' => $cooperative->reference])
            ->assertOk();

        $this->assertSame(
            $partage,
            $administrateur->fresh()->username_panelys,
            "On ne remplace pas un doublon par un autre : le compte doit rester tel quel, à instruire."
        );
        $this->assertSame('225' . $telephoneCooperative, $delegue->fresh()->username_panelys);
        $this->assertStringContainsString('Ecartes (valeur attendue deja portee par un autre compte) : 1', $reponse->json('sortie'));
    }

    /** @test */
    public function le_superviseur_suit_la_correction_de_son_administrateur(): void
    {
        $partage = $this->identifiantAleatoire();

        [$administrateur, $cooperative] = $this->cooperativePortant($partage);
        $this->cooperativePortant($partage);

        // CreateUser::save() recopie le numéro de l'administrateur sur le
        // superviseur qu'il crée : les deux partagent légitimement la valeur.
        $superviseur = User::factory()->create([
            'type' => 'COOPERATIVE-SUPERVISEUR',
            'agribusiness_id' => $cooperative->id,
            'username_panelys' => $partage,
            'is_active' => 1,
        ]);

        // Un superviseur de la même coopérative qui porte AUTRE CHOSE n'a pas
        // hérité de cette valeur : il ne doit pas être aligné.
        $autreValeur = $this->identifiantAleatoire();
        $superviseurIndependant = User::factory()->create([
            'type' => 'COOPERATIVE-SUPERVISEUR',
            'agribusiness_id' => $cooperative->id,
            'username_panelys' => $autreValeur,
            'is_active' => 1,
        ]);

        $reponse = $this->appliquerEnModeDoublons(['reference' => $cooperative->reference])
            ->assertOk();

        $attendu = '225' . $cooperative->phone;

        $this->assertSame($attendu, $administrateur->fresh()->username_panelys);
        $this->assertSame(
            $attendu,
            $superviseur->fresh()->username_panelys,
            "Resté sur l'ancien numéro, le superviseur continuerait de débiter le compte partagé."
        );
        $this->assertSame($autreValeur, $superviseurIndependant->fresh()->username_panelys);

        // Le rapport doit annoncer l'alignement : c'est une écriture sur un
        // compte qui n'appartient pas au profil demandé, elle ne doit pas
        // passer inaperçue.
        $this->assertStringContainsString('Superviseurs alignes sur leur administrateur : 1', $reponse->json('sortie'));
    }
}
