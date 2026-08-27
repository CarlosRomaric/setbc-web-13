<?php

namespace Tests\Feature\Rechargement;

use App\Models\Agribusiness;
use App\Models\AgribusinessSign;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE NUMÉRO PUSH DE LA COOPÉRATIVE
 * ============================================================================
 *
 * L'historique des rechargements POS (/rechargements/pos) affiche en tête le
 * « Numéro PUSH Coopérative ». Ce numéro est celui du PCA (président du conseil
 * d'administration), gardé sur la FICHE D'INSCRIPTION de la coopérative.
 *
 * ⚠️ LE PIÈGE DE CE RAPPROCHEMENT : les deux tables ne se rejoignent PAS par un
 * id, mais par le matricule de la coopérative — qui ne porte pas le même nom de
 * chaque côté :
 *
 *   agribusinesses.reference  =  agribusiness_signs.matricule
 *
 * Si quelqu'un « corrige » la relation en la faisant passer par un id, ou inverse
 * les deux clés, ces tests deviennent rouges.
 */
class CooperativePushPhoneTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Crée une fiche d'inscription pour un matricule donné.
     * Seuls matricule, name, phone, address, area et email sont obligatoires.
     */
    private function signFor(string $matricule, ?string $phonePca): AgribusinessSign
    {
        return AgribusinessSign::create([
            'matricule' => $matricule,
            'name' => 'COOPERATIVE DE TEST',
            'phone_pca' => $phonePca,
            'phone' => '0100000000',
            'address' => 'Abengourou',
            'area' => 'Abengourou',
            'email' => 'coop-test@example.com',
        ]);
    }

    /** Le numéro remonte depuis la fiche dont le matricule vaut la référence. */
    public function test_le_numero_pca_remonte_par_le_matricule(): void
    {
        $agribusiness = Agribusiness::factory()->create(['reference' => 'AGB-TEST-001']);
        $this->signFor('AGB-TEST-001', '0576919999');

        $this->assertSame('0576919999', $agribusiness->fresh()->pcaPhone());
    }

    /**
     * La fiche d'une AUTRE coopérative ne doit pas être retenue. C'est ce qui
     * tomberait si la relation rapprochait mal les deux colonnes.
     */
    public function test_la_fiche_d_une_autre_cooperative_n_est_pas_retenue(): void
    {
        $agribusiness = Agribusiness::factory()->create(['reference' => 'AGB-TEST-002']);
        $this->signFor('AGB-TEST-999', '0500000001');

        $this->assertNull($agribusiness->fresh()->pcaPhone());
    }

    /** Sans fiche d'inscription rattachée — les coopératives les plus anciennes. */
    public function test_une_cooperative_sans_fiche_n_a_pas_de_numero(): void
    {
        $agribusiness = Agribusiness::factory()->create(['reference' => 'AGB-TEST-003']);

        $this->assertNull($agribusiness->pcaPhone());
    }

    /**
     * Une fiche existe mais son phone_pca est vide : on renvoie null, et non une
     * chaîne vide. Sans ça, la vue afficherait le libellé « Numéro PUSH
     * Coopérative : » suivi de rien.
     */
    public function test_un_phone_pca_vide_vaut_null(): void
    {
        $agribusiness = Agribusiness::factory()->create(['reference' => 'AGB-TEST-004']);
        $this->signFor('AGB-TEST-004', '');

        $this->assertNull($agribusiness->fresh()->pcaPhone());
    }
}
