<?php

namespace Tests\Feature\Ccc;

use App\Models\AgribusinessSign;
use App\Models\CccAgrementState;
use App\Models\Role;
use App\Models\User;
use App\Services\Signup\DemandeCooperative;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ============================================================================
 *  REJETER UNE DEMANDE VENUE DU CONSEIL, ET QU'ELLE NE REVIENNE PAS
 * ============================================================================
 *
 * Dans SETBC, rejeter une demande la SUPPRIME purement et simplement — il n'y a
 * pas de colonne de statut, l'état est déduit de l'existence des lignes.
 *
 * Pour une demande saisie au formulaire, cela suffit : personne ne la
 * ressaisira. Pour une demande issue du référentiel du Conseil, cela ne suffit
 * pas du tout : l'agrément, lui, reste « approuvé » chez le Conseil. Au passage
 * suivant, la reprise constaterait une coopérative agréée sans demande ni
 * compte, et recréerait exactement le dossier qu'un humain vient d'écarter.
 * Puis encore, toutes les heures.
 *
 * Ce test verrouille la seule chose qui l'en empêche : la trace laissée dans la
 * table miroir.
 */
class RejetDemandeCccTest extends TestCase
{
    use DatabaseTransactions;

    private function administrateur(): User
    {
        $user = User::factory()->create(['is_active' => 1, 'first_activation' => 0]);
        $role = Role::firstOrCreate(['name' => 'ADMINISTRATEUR']);

        DB::table('role_user')->insert([
            'role_id' => $role->id,
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    /** Une demande issue du Conseil, avec sa ligne de miroir. */
    private function demandeVenueDuConseil(string $agrementId = '2026-SC070965-2025'): AgribusinessSign
    {
        CccAgrementState::create([
            'agrement_id' => $agrementId,
            'code_op' => 'SC070965',
            'cam_code' => 2026,
            'validation_agrement' => 1,
            'etat' => CccAgrementState::ETAT_CREEE,
            'traite_le' => now(),
        ]);

        $sign = new AgribusinessSign;
        $sign->id = (string) Str::uuid();
        $sign->matricule = 'SC070965';
        $sign->name = 'COOPERATIVE REPRISE DU CONSEIL';
        $sign->sigle = 'CRC';
        $sign->phone_pca = '0700000123';
        $sign->phone = '0500000123';
        $sign->email = 'gerant@example.com';
        $sign->origine = DemandeCooperative::ORIGINE_CCC;
        $sign->ccc_agrement_id = $agrementId;
        $sign->save();

        return $sign;
    }

    public function test_le_rejet_d_une_demande_ccc_empeche_sa_recreation(): void
    {
        Mail::shouldReceive('send')->once();

        $sign = $this->demandeVenueDuConseil();

        $this->actingAs($this->administrateur())
            ->post(route('backend.cooperative.reject'), [
                'phone' => $sign->phone_pca,
                'raison' => 'pièces non conformes',
            ])
            ->assertOk();

        // La demande est bien supprimée — c'est le comportement historique.
        $this->assertSame(0, AgribusinessSign::where('matricule', 'SC070965')->count());

        // Et le miroir garde la mémoire de la décision humaine.
        $ligne = CccAgrementState::find('2026-SC070965-2025');

        $this->assertSame(CccAgrementState::ETAT_REJETEE_BO, $ligne->etat);
        $this->assertNotNull($ligne->traite_le);
        $this->assertStringContainsString('pièces non conformes', $ligne->motif);
    }

    /**
     * Une demande saisie au formulaire n'a pas de ligne de miroir : le rejet doit
     * fonctionner exactement comme avant, sans rien chercher côté Conseil.
     */
    public function test_le_rejet_d_une_demande_du_formulaire_reste_inchange(): void
    {
        Mail::shouldReceive('send')->once();

        $sign = new AgribusinessSign;
        $sign->id = (string) Str::uuid();
        $sign->matricule = 'SC111111';
        $sign->name = 'COOPERATIVE SAISIE A LA MAIN';
        $sign->sigle = 'CSM';
        $sign->phone_pca = '0700000999';
        $sign->phone = '0500000999';
        $sign->email = 'gerant2@example.com';
        $sign->save();

        $this->actingAs($this->administrateur())
            ->post(route('backend.cooperative.reject'), [
                'phone' => $sign->phone_pca,
                'raison' => 'documents illisibles',
            ])
            ->assertOk();

        $this->assertSame(0, AgribusinessSign::where('matricule', 'SC111111')->count());
        $this->assertSame(0, CccAgrementState::count());
    }

    /**
     * Le marquage ne doit jamais empêcher un rejet.
     *
     * Si la ligne de miroir a disparu, l'administrateur doit tout de même
     * pouvoir écarter la demande : le pire scénario est un dossier recréé —
     * visible, et rejetable à nouveau — pas un rejet impossible.
     */
    public function test_un_miroir_manquant_n_empeche_pas_le_rejet(): void
    {
        Mail::shouldReceive('send')->once();

        $sign = new AgribusinessSign;
        $sign->id = (string) Str::uuid();
        $sign->matricule = 'SC222222';
        $sign->name = 'COOPERATIVE SANS MIROIR';
        $sign->sigle = 'CSMI';
        $sign->phone_pca = '0700000888';
        $sign->phone = '0500000888';
        $sign->email = 'gerant3@example.com';
        $sign->origine = DemandeCooperative::ORIGINE_CCC;
        $sign->ccc_agrement_id = '2026-INEXISTANT-2025';
        $sign->save();

        $this->actingAs($this->administrateur())
            ->post(route('backend.cooperative.reject'), [
                'phone' => $sign->phone_pca,
                'raison' => 'test',
            ])
            ->assertOk();

        $this->assertSame(0, AgribusinessSign::where('matricule', 'SC222222')->count());
    }
}
