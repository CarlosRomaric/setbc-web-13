<?php

namespace Tests\Feature\Signup;

use App\Models\Agribusiness;
use App\Models\AgribusinessSign;
use App\Models\Delegation;
use App\Services\Signup\CooperativeSignupService;
use App\Services\Signup\DemandeCooperative;
use App\Services\Signup\DemandeCooperativeExistanteException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE SERVICE D'ENREGISTREMENT D'UNE DEMANDE DE COOPÉRATIVE
 * ============================================================================
 *
 * Ces tests sont un FILET DE CARACTÉRISATION. Ils ne décrivent pas un
 * comportement souhaité dans l'absolu : ils figent celui qui existait déjà dans
 * CooperativeSignupController::signUpFormCoopStepTwo avant que ce code n'en
 * sorte, colonne par colonne.
 *
 * C'est ce qui rend l'extraction sûre. Le jour où la commande de reprise des
 * agréments du Conseil appellera ce même service, on saura qu'elle écrit
 * exactement ce que le formulaire écrivait — pas « à peu près la même chose ».
 *
 * ⚠️ `pousserVersPush: false` partout : AgribusinessSign::post utilise cURL en
 * direct (pas la façade Http), donc Http::fake() ne peut PAS l'intercepter.
 * Sans ce drapeau, la suite tenterait un vrai appel réseau vers Panelys.
 */
class CooperativeSignupServiceTest extends TestCase
{
    use DatabaseTransactions;

    /** @var CooperativeSignupService */
    private $service;

    /**
     * Une délégation réelle : `agribusiness_signs.delegation_id` porte une clé
     * étrangère vers `delegations.id`, un UUID inventé serait rejeté par MySQL.
     *
     * @var Delegation
     */
    private $delegation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->delegation = Delegation::factory()->create();
        $this->service = $this->app->make(CooperativeSignupService::class);
    }

    /**
     * Le jeu de données minimal d'une demande, tel que le contrôleur le compose.
     *
     * @param array<string, mixed> $surcharges
     */
    private function demande(array $surcharges = []): DemandeCooperative
    {
        return new DemandeCooperative($surcharges + [
            'matricule' => 'SC123456',
            'name' => 'COOPERATIVE DE TEST',
            'sigle' => 'CDT',
            'delegation_id' => $this->delegation->id,
            'departement' => '1',
            'address' => 'Adresse de test',
            'area' => 'Zone de test',
            'sub_prefecture' => 'NIABLE',
            'photo_commercial_register' => 'commercial-register/rc.png',
            'photo_dfe' => 'dfe/dfe.png',
            'certification_id' => '["une-certification"]',
            'choice_bank' => '["BNI"]',
            'sections_number' => '5',
            'producers_number' => '250',
            'delegue_number' => '12',
            'name_pca' => 'KOUASSI',
            'firstname_pca' => 'Jean',
            'phone_pca' => '0700000001',
            'email_pca' => 'pca@example.com',
            'picture_front_identity_document_pca' => 'piece-recto-identite-pca/a.png',
            'managerlastname' => 'TRAORE',
            'managerfistname' => 'Awa',
            'phone' => '0500000002',
            'email' => 'gerant@example.com',
            'portrait_photo_manager' => 'photo-portrait-manager/p.png',
            'type_piece_gerant' => 'CNI',
            'picture_front_identity_document_manager' => 'piece-recto-identite-manager/b.png',
        ]);
    }

    public function test_la_demande_est_ecrite_colonne_par_colonne(): void
    {
        $sign = $this->service->enregistrerDemande($this->demande(), false, false);

        $enBase = AgribusinessSign::find($sign->id);

        $this->assertNotNull($enBase, "La demande n'a pas été écrite en base.");
        $this->assertSame('SC123456', $enBase->matricule);
        $this->assertSame('COOPERATIVE DE TEST', $enBase->name);
        $this->assertSame('CDT', $enBase->sigle);
        $this->assertSame('1', (string) $enBase->departement);
        $this->assertSame('Zone de test', $enBase->area);
        // La sous-préfecture est saisie à l'étape 1 depuis toujours, mais
        // n'arrivait jusqu'ici nulle part : la colonne attendait un
        // identifiant (sub_prefecture_id) là où le formulaire donne un
        // libellé. Elle accueille désormais le texte tel quel.
        $this->assertSame('NIABLE', $enBase->sub_prefecture);
        $this->assertSame('dfe/dfe.png', $enBase->photo_dfe);
        $this->assertSame('["BNI"]', $enBase->choice_bank);
        $this->assertSame('250', (string) $enBase->producers_number);
        $this->assertSame('KOUASSI', $enBase->name_pca);
        $this->assertSame('0700000001', $enBase->phone_pca);
        $this->assertSame('TRAORE', $enBase->managerlastname);
        $this->assertSame('Awa', $enBase->managerfistname);
        $this->assertSame('0500000002', $enBase->phone);
        $this->assertSame('CNI', $enBase->type_piece_gerant);
    }

    /**
     * Les champs facultatifs tombent sur les mêmes valeurs par défaut que celles
     * que le contrôleur posait — la chaîne vide, et non NULL.
     *
     * Ce n'est pas un détail cosmétique : AgribusinessSign::post construit son
     * JSON par concaténation de chaînes, et un NULL n'y produit pas la même
     * chose qu'une chaîne vide.
     */
    public function test_les_champs_facultatifs_valent_la_chaine_vide(): void
    {
        $sign = $this->service->enregistrerDemande($this->demande(), false, false);

        $this->assertSame('', $sign->picture_back_identity_document_pca);
        $this->assertSame('', $sign->picture_back_identity_document_manager);
        $this->assertSame('', $sign->producers_file);
        $this->assertSame('', $sign->city);
    }

    /** Par défaut, une demande est réputée saisie au formulaire. */
    public function test_l_origine_par_defaut_est_le_formulaire(): void
    {
        $sign = $this->service->enregistrerDemande($this->demande(), false, false);

        $this->assertSame(DemandeCooperative::ORIGINE_FORMULAIRE, $sign->origine);
        $this->assertNull($sign->ccc_agrement_id);
    }

    public function test_une_demande_venue_du_conseil_est_tracee(): void
    {
        $sign = $this->service->enregistrerDemande($this->demande([
            'origine' => DemandeCooperative::ORIGINE_CCC,
            'ccc_agrement_id' => '2026-SC123456-2025',
        ]), false, false);

        $this->assertSame(DemandeCooperative::ORIGINE_CCC, $sign->origine);
        $this->assertSame('2026-SC123456-2025', $sign->ccc_agrement_id);
    }

    public function test_un_matricule_deja_demande_est_refuse(): void
    {
        $this->service->enregistrerDemande($this->demande(), false, false);

        $this->expectException(DemandeCooperativeExistanteException::class);

        $this->service->enregistrerDemande($this->demande(), false, false);
    }

    /**
     * Le garde ne regarde pas que les demandes : une coopérative DÉJÀ CRÉÉE doit
     * bloquer aussi. Sans ça, la reprise automatique recréerait une demande pour
     * chaque coopérative déjà en production.
     */
    public function test_une_cooperative_deja_creee_bloque_la_demande(): void
    {
        Agribusiness::factory()->create(['reference' => 'SC999999']);

        $this->expectException(DemandeCooperativeExistanteException::class);

        $this->service->enregistrerDemande($this->demande(['matricule' => 'SC999999']), false, false);
    }

    /**
     * ⚠️ On passe par une attente Mockery plutôt que par Mail::fake().
     *
     * Le service appelle Mail::send('backend.user.createCooperative', ...) —
     * une VUE brute, pas un objet Mailable. Or Mail::fake() ne sait enregistrer
     * que des Mailable : assertSent() ne verrait jamais cet envoi et le test
     * passerait au vert sans rien prouver.
     */
    public function test_l_email_a_l_equipe_part_quand_on_le_demande(): void
    {
        Mail::shouldReceive('send')->once();

        $this->service->enregistrerDemande($this->demande(), true, false);
    }

    public function test_l_email_ne_part_pas_quand_on_ne_le_demande_pas(): void
    {
        Mail::shouldReceive('send')->never();

        $this->service->enregistrerDemande($this->demande(), false, false);
    }

    /**
     * Le DTO refuse une colonne inconnue.
     *
     * Les noms de colonnes de cette table sont piégeux — « managerfistname »
     * manque bel et bien son « r ». Une faute de frappe silencieuse produirait
     * une colonne vide que personne ne remarquerait avant la validation au
     * back-office.
     */
    public function test_une_colonne_inconnue_est_refusee_tout_de_suite(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->demande(['managerfirstname' => 'faute de frappe']);
    }

    public function test_une_colonne_obligatoire_manquante_est_refusee(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new DemandeCooperative(['matricule' => 'SC123456']);
    }
}
