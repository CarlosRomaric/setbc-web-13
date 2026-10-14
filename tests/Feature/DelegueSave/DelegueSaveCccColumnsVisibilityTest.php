<?php

namespace Tests\Feature\DelegueSave;

use App\Http\Livewire\DelegueSave\DelegueSaveTable;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  QUI VOIT LES COLONNES « MATRICULE COOPÉRATIVE » ET « AGRÉMENT »
 * ============================================================================
 *
 * Les administrateurs et les développeurs, personne d'autre pour l'instant.
 *
 * ----------------------------------------------------------------------------
 *  CE N'EST PAS QU'UNE QUESTION D'AFFICHAGE
 * ----------------------------------------------------------------------------
 *
 * Les deux colonnes coûtent deux sous-requêtes corrélées par page. columns() et
 * query() consultent donc la MÊME méthode pour décider, et ces tests gardent les
 * deux faces :
 *
 *   - un profil autorisé voit les colonnes ET reçoit les sous-requêtes ;
 *   - un profil non autorisé ne voit rien ET ne paie rien.
 *
 * Les laisser diverger ne casserait rien de visible : on obtiendrait soit une
 * colonne vide, soit une requête alourdie pour des écrans qui n'en affichent
 * pas le résultat. Deux pannes qu'aucune erreur ne signale.
 */
class DelegueSaveCccColumnsVisibilityTest extends TestCase
{
    use DatabaseTransactions;

    private function utilisateurAvecRole(?string $role, string $type = 'AUTRES'): User
    {
        $user = User::factory()->create(['type' => $type]);

        if ($role !== null) {
            $modele = Role::firstOrCreate(['name' => $role]);
            DB::table('role_user')->insert([
                'role_id' => $modele->id,
                'user_id' => $user->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $user->fresh();
    }

    /** Le composant rendu, tel que l'utilisateur le recevrait. */
    private function ecran(User $user)
    {
        config(['ccc.campagne' => 2026]);

        return Livewire::actingAs($user)->test(DelegueSaveTable::class);
    }

    /** Le nombre de sous-requêtes CCC réellement attachées à la requête. */
    private function sousRequetes(User $user): int
    {
        config(['ccc.campagne' => 2026]);
        $this->actingAs($user);

        return substr_count((new DelegueSaveTable())->query()->toSql(), 'ccc_agrement_states');
    }

    public function test_un_administrateur_voit_les_deux_colonnes(): void
    {
        $admin = $this->utilisateurAvecRole('ADMINISTRATEUR');

        $this->ecran($admin)
            ->assertSee('Matricule cooperative')
            ->assertSee('Agrement');

        $this->assertGreaterThan(0, $this->sousRequetes($admin));
    }

    /**
     * Le développeur diagnostique les imports CCC en panne : « Inconnue de
     * l'import » est précisément le signal qu'il vient chercher.
     */
    public function test_un_developpeur_voit_les_deux_colonnes(): void
    {
        $developpeur = $this->utilisateurAvecRole('DEVELOPER');

        $this->ecran($developpeur)
            ->assertSee('Matricule cooperative')
            ->assertSee('Agrement');

        $this->assertGreaterThan(0, $this->sousRequetes($developpeur));
    }

    /** Un profil sans rôle global ne voit rien — et surtout ne paie rien. */
    public function test_un_autre_profil_ne_voit_ni_ne_paie_les_colonnes(): void
    {
        $delegation = $this->utilisateurAvecRole(null, 'DELEGATION');

        $this->ecran($delegation)->assertDontSee('Matricule cooperative');

        $this->assertSame(
            0,
            $this->sousRequetes($delegation),
            "Un profil qui n'affiche pas les colonnes ne doit pas payer leurs sous-requetes."
        );
    }

    /**
     * Panne de production du 07/10/2026 : « delegue_saves.* » figurait DEUX FOIS
     * dans le SELECT — une fois posé par Laravel au premier addSelect d'une
     * sous-requête, une fois à la main. MySQL tolère le doublon ; SQL Server
     * juge alors « ORDER BY created_at » ambigu et refuse la requête (erreur
     * 209). La liste était inaccessible aux administrateurs.
     */
    public function test_la_table_n_est_selectionnee_qu_une_fois(): void
    {
        $admin = $this->utilisateurAvecRole('ADMINISTRATEUR');

        config(['ccc.campagne' => 2026]);
        $this->actingAs($admin);

        $sql = (new DelegueSaveTable())->query()->toSql();

        $this->assertSame(
            1,
            preg_match_all('/`delegue_saves`\.\*/', $sql),
            "« delegue_saves.* » en double rend ORDER BY created_at ambigu sur SQL Server :\n" . $sql
        );
    }

    /**
     * Sans campagne configurée, les colonnes restent affichées — le modèle
     * l'annonce ligne par ligne — mais aucune sous-requête n'est attachée :
     * comparer cam_code à null ne ramènerait jamais rien.
     */
    public function test_sans_campagne_aucune_sous_requete_n_est_attachee(): void
    {
        $admin = $this->utilisateurAvecRole('ADMINISTRATEUR');

        config(['ccc.campagne' => null]);
        $this->actingAs($admin);

        $this->assertSame(
            0,
            substr_count((new DelegueSaveTable())->query()->toSql(), 'ccc_agrement_states')
        );
    }
}
