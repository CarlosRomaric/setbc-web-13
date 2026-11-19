<?php

namespace Tests\Feature\Support;

use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\SupportTicket;
use App\Models\TicketAttachment;
use App\Models\User;
use Mockery;
use App\Services\Support\EnregistrerTicketSupport;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Support\GrantsPermissions;
use Tests\TestCase;

/**
 * Le formulaire « Nouveau ticket » de /support-tickets/visualization enregistre
 * un ticket au même format que l'application mobile Support Call center.
 */
class SupportTicketBackOfficeFormTest extends TestCase
{
    use DatabaseTransactions, GrantsPermissions;

    private Delegation $delegation;
    private Agribusiness $coop;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $this->delegation = Delegation::factory()->create(['delegation_name' => 'DUEKOUE TEST']);
        $this->coop = Agribusiness::factory()->forDelegation($this->delegation)->create([
            'name' => 'COOP TEST SUPPORT',
            'reference' => 'SC999001',
        ]);
    }

    private function donnees(array $surcharge = []): array
    {
        return array_merge([
            'call_type' => 'incoming',
            'phone_number' => '07 77 15 77 65',
            'call_time' => now()->subMinutes(10)->format('Y-m-d\TH:i'),
            'call_duration' => 125,
            'canal_contact' => 'Appel',
            'fonction_appelant' => 'Gestionnaire de chargement',
            'cooperative' => 'COOP TEST SUPPORT',
            'matricule' => 'SC999001',
            'delegation_regionale' => 'DUEKOUE TEST',
            'localite' => 'Duekoue',
            'motif_appel' => 'Anomalies Chargement',
            'domaine_resolution' => 'SUPPORT SETBC',
            'notes' => 'Chargement bloqué au scan.',
            'status' => 'done',
        ], $surcharge);
    }

    public function test_la_page_affiche_le_formulaire_et_ses_listes(): void
    {
        $this->actingAs($this->userWithRole('DEVELOPER'));

        $this->get(route('support.tickets.visualization'))
            ->assertOk()
            ->assertSee('Nouveau ticket de support')
            ->assertSee('Anomalies Chargement')
            ->assertSee('data-delegation="DUEKOUE TEST"', false)
            ->assertSee('data-reference="SC999001"', false)
            ->assertSee('<option value="SC999001" data-cooperative="COOP TEST SUPPORT">', false);
    }

    /** @return array<string, array{string}> */
    public function fonctionsRattacheesACooperative(): array
    {
        return [
            'Directeur de coopérative' => ['Directeur de coopérative'],
            'Délégué' => ['Délégué'],
            'Gestionnaire de chargement' => ['Gestionnaire de chargement'],
            'Magasinier' => ['Magasinier'],
        ];
    }

    /** @dataProvider fonctionsRattacheesACooperative */
    public function test_la_cooperative_est_obligatoire_pour_une_fonction_de_cooperative(string $fonction): void
    {
        $this->actingAs($this->userWithRole('DEVELOPER'));

        $this->postJson(route('support.tickets.store'), $this->donnees([
            'fonction_appelant' => $fonction,
            'cooperative' => '',
            'matricule' => '',
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['cooperative' => 'La coopérative est obligatoire pour cette fonction de l\'appelant.']);
    }

    /** @return array<string, array{string}> */
    public function fonctionsHorsCooperative(): array
    {
        // Les data providers tournent avant le démarrage de l'application : pas de config() ici.
        return [
            'PCA' => ['PCA'],
            'Producteur' => ['Producteur'],
            'Agent CCC' => ['Agent CCC'],
            'Animateur PUSH' => ['Animateur PUSH'],
            'Autres' => ['Autres'],
        ];
    }

    /** @dataProvider fonctionsHorsCooperative */
    public function test_la_cooperative_est_facultative_pour_les_autres_fonctions(string $fonction): void
    {
        $this->actingAs($this->userWithRole('DEVELOPER'));

        $id = $this->postJson(route('support.tickets.store'), $this->donnees([
            'fonction_appelant' => $fonction,
            'cooperative' => '',
            'matricule' => '',
        ]))->assertCreated()->json('ticket.id');

        $ticket = SupportTicket::findOrFail($id);
        $this->assertNull($ticket->cooperative);
        $this->assertNull($ticket->matricule);
    }

    public function test_le_matricule_seul_suffit_la_cooperative_est_deduite(): void
    {
        $this->actingAs($this->userWithRole('DEVELOPER'));

        $id = $this->postJson(route('support.tickets.store'), $this->donnees([
            'cooperative' => '',
            'matricule' => 'SC999001',
        ]))->assertCreated()->json('ticket.id');

        $this->assertSame('COOP TEST SUPPORT', SupportTicket::findOrFail($id)->cooperative);
    }

    public function test_la_cooperative_seule_suffit_le_matricule_est_deduit(): void
    {
        $this->actingAs($this->userWithRole('DEVELOPER'));

        $id = $this->postJson(route('support.tickets.store'), $this->donnees([
            'cooperative' => 'COOP TEST SUPPORT',
            'matricule' => '',
        ]))->assertCreated()->json('ticket.id');

        $this->assertSame('SC999001', SupportTicket::findOrFail($id)->matricule);
    }

    public function test_un_nom_porte_par_deux_cooperatives_ne_devine_pas_le_matricule(): void
    {
        Agribusiness::factory()->create(['name' => 'COOP TEST SUPPORT', 'reference' => 'SC999002']);
        $this->actingAs($this->userWithRole('DEVELOPER'));

        $id = $this->postJson(route('support.tickets.store'), $this->donnees([
            'matricule' => '',
        ]))->assertCreated()->json('ticket.id');

        $this->assertNull(SupportTicket::findOrFail($id)->matricule);
    }

    public function test_un_matricule_d_une_autre_cooperative_est_refuse(): void
    {
        Agribusiness::factory()->create(['name' => 'AUTRE COOP', 'reference' => 'SC999003']);
        $this->actingAs($this->userWithRole('DEVELOPER'));

        $this->postJson(route('support.tickets.store'), $this->donnees([
            'cooperative' => 'COOP TEST SUPPORT',
            'matricule' => 'SC999003',
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['matricule' => 'Ce matricule n\'est pas celui de la coopérative choisie.']);
    }

    public function test_la_carte_cooperatives_compte_chaque_cooperative_une_seule_fois(): void
    {
        $this->actingAs($this->userWithRole('DEVELOPER'));
        $avant = $this->getJson(route('support.tickets.data'))->assertOk()->json('stats.cooperatives');

        Agribusiness::factory()->create(['name' => 'COOP TEST SUPPORT 2', 'reference' => 'SC999004']);
        // Trois tickets pour la même coopérative, un pour une autre, un sans coopérative.
        foreach (range(1, 3) as $i) {
            $this->postJson(route('support.tickets.store'), $this->donnees())->assertCreated();
        }
        $this->postJson(route('support.tickets.store'), $this->donnees([
            'cooperative' => 'COOP TEST SUPPORT 2', 'matricule' => 'SC999004',
        ]))->assertCreated();
        $this->postJson(route('support.tickets.store'), $this->donnees([
            'fonction_appelant' => 'Agent CCC', 'cooperative' => '', 'matricule' => '',
        ]))->assertCreated();

        $this->getJson(route('support.tickets.data'))
            ->assertOk()
            ->assertJsonPath('stats.cooperatives', $avant + 2);

        $this->get(route('support.tickets.visualization'))->assertSee('id="stat-cooperatives"', false);
    }

    /** @return array<string, array{string}> */
    public function motifsAjoutes(): array
    {
        return [
            'Réclamation Achat' => ['Réclamation Achat'],
            'Assistance' => ['Assistance'],
            'Échec de connexion' => ['Échec de connexion'],
        ];
    }

    /** @dataProvider motifsAjoutes */
    public function test_les_nouveaux_motifs_sont_proposes_et_acceptes(string $motif): void
    {
        $this->actingAs($this->userWithRole('DEVELOPER'));

        $this->get(route('support.tickets.visualization'))->assertSee('<option value="' . e($motif) . '">', false);

        $this->postJson(route('support.tickets.store'), $this->donnees(['motif_appel' => $motif]))
            ->assertCreated()
            ->assertJsonPath('ticket.motif_appel', $motif);
    }

    public function test_l_ancien_motif_probleme_de_connexion_n_est_plus_propose(): void
    {
        $this->actingAs($this->userWithRole('DEVELOPER'));

        $this->get(route('support.tickets.visualization'))->assertDontSee('<option value="Problème de connexion">', false);

        $this->postJson(route('support.tickets.store'), $this->donnees(['motif_appel' => 'Problème de connexion']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['motif_appel']);
    }

    public function test_un_matricule_inconnu_est_refuse(): void
    {
        $this->actingAs($this->userWithRole('DEVELOPER'));

        $this->postJson(route('support.tickets.store'), $this->donnees([
            'cooperative' => '',
            'matricule' => 'SC000000',
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['matricule' => 'Ce matricule ne correspond à aucune coopérative.']);
    }

    public function test_un_developpeur_enregistre_un_ticket(): void
    {
        $agent = $this->userWithRole('DEVELOPER');
        $this->actingAs($agent);

        $response = $this->postJson(route('support.tickets.store'), $this->donnees([
            'localite' => '',
            'attachments' => [UploadedFile::fake()->image('capture.png')],
        ]));

        $response->assertCreated()->assertJsonPath('ticket.cooperative', 'COOP TEST SUPPORT');

        $ticket = SupportTicket::with('attachments')->findOrFail($response->json('ticket.id'));
        $this->assertSame((string) $agent->id, trim((string) $ticket->support_user_id));
        $this->assertSame('0777157765', $ticket->phone_number, 'les espaces du numéro sont retirés');
        $this->assertSame(125, $ticket->call_duration);
        $this->assertSame('done', $ticket->status);
        $this->assertNull($ticket->localite, 'un champ vide est enregistré NULL, comme sur le mobile');
        $this->assertNotNull($ticket->synced_at);
        $this->assertStringStartsWith('TKT-', $ticket->ticket_number);

        $this->assertCount(1, $ticket->attachments);
        $this->assertSame('capture.png', $ticket->attachments->first()->file_name);
        Storage::disk('public')->assertExists($ticket->attachments->first()->file_path);
    }

    public function test_l_agent_enregistre_est_celui_connecte_pas_celui_envoye(): void
    {
        $agent = $this->userWithRole('DEVELOPER');
        $autre = User::factory()->create();
        $this->actingAs($agent);

        $id = $this->postJson(route('support.tickets.store'), $this->donnees([
            'support_user_id' => (string) $autre->id,
        ]))->assertCreated()->json('ticket.id');

        $this->assertSame((string) $agent->id, trim((string) SupportTicket::findOrFail($id)->support_user_id));
    }

    public function test_les_champs_obligatoires_et_les_listes_fermees_sont_verifies(): void
    {
        $this->actingAs($this->userWithRole('DEVELOPER'));

        $this->postJson(route('support.tickets.store'), $this->donnees([
            'phone_number' => '',
            'motif_appel' => 'Motif inventé',
            'fonction_appelant' => 'Ministre',
            'cooperative' => 'Coopérative inconnue',
            'call_time' => now()->addDay()->format('Y-m-d\TH:i'),
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['phone_number', 'motif_appel', 'fonction_appelant', 'cooperative', 'call_time']);

        $this->assertSame(0, SupportTicket::where('notes', 'Chargement bloqué au scan.')->count());
    }

    public function test_un_fichier_non_autorise_est_refuse(): void
    {
        $this->actingAs($this->userWithRole('DEVELOPER'));

        $this->postJson(route('support.tickets.store'), $this->donnees([
            'attachments' => [UploadedFile::fake()->create('script.exe', 10, 'application/octet-stream')],
        ]))->assertStatus(422)->assertJsonValidationErrors(['attachments.0']);
    }

    public function test_un_appel_manque_s_enregistre_sans_duree(): void
    {
        $this->actingAs($this->userWithRole('DEVELOPER'));

        $id = $this->postJson(route('support.tickets.store'), $this->donnees([
            'call_type' => 'missed',
            'call_duration' => '',
        ]))->assertCreated()->json('ticket.id');

        $ticket = SupportTicket::findOrFail($id);
        $this->assertSame('missed', $ticket->call_type);
        $this->assertNull($ticket->call_duration);
    }

    public function test_un_numero_international_saisi_avec_espaces_est_accepte_et_colle(): void
    {
        $this->actingAs($this->userWithRole('DEVELOPER'));

        $id = $this->postJson(route('support.tickets.store'), $this->donnees([
            'phone_number' => '+225 07 00 00 00 01',
        ]))->assertCreated()->json('ticket.id');

        $this->assertSame('+2250700000001', SupportTicket::findOrFail($id)->phone_number);
    }

    public function test_un_numero_avec_des_lettres_est_refuse(): void
    {
        $this->actingAs($this->userWithRole('DEVELOPER'));

        $this->postJson(route('support.tickets.store'), $this->donnees(['phone_number' => '07ABC12345']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['phone_number']);
    }

    public function test_un_ticket_en_attente_sans_cooperative_ni_delegation_est_accepte(): void
    {
        $this->actingAs($this->userWithRole('DEVELOPER'));

        $id = $this->postJson(route('support.tickets.store'), $this->donnees([
            'status' => 'pending',
            'fonction_appelant' => 'Agent CCC',
            'cooperative' => '',
            'matricule' => '',
            'delegation_regionale' => '',
            'domaine_resolution' => '',
        ]))->assertCreated()->json('ticket.id');

        $ticket = SupportTicket::findOrFail($id);
        $this->assertSame('pending', $ticket->status);
        $this->assertNull($ticket->cooperative);
        $this->assertNull($ticket->delegation_regionale);
        $this->assertNull($ticket->domaine_resolution);
    }

    public function test_les_valeurs_hors_liste_et_trop_longues_sont_refusees(): void
    {
        $this->actingAs($this->userWithRole('DEVELOPER'));

        $this->postJson(route('support.tickets.store'), $this->donnees([
            'canal_contact' => 'Fax',
            'domaine_resolution' => 'Eric',
            'delegation_regionale' => 'DELEGATION INCONNUE',
            'call_type' => 'transfere',
            'status' => 'annule',
            'call_duration' => -5,
            'notes' => str_repeat('x', 5001),
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'canal_contact', 'domaine_resolution', 'delegation_regionale',
                'call_type', 'status', 'call_duration', 'notes',
            ]);
    }

    public function test_plus_de_cinq_pieces_jointes_sont_refusees(): void
    {
        $this->actingAs($this->userWithRole('DEVELOPER'));

        $fichiers = [];
        for ($i = 1; $i <= 6; $i++) {
            $fichiers[] = UploadedFile::fake()->image("capture-{$i}.png");
        }

        $this->postJson(route('support.tickets.store'), $this->donnees(['attachments' => $fichiers]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['attachments']);
    }

    public function test_une_piece_jointe_de_plus_de_10_mo_est_refusee(): void
    {
        $this->actingAs($this->userWithRole('DEVELOPER'));

        $this->postJson(route('support.tickets.store'), $this->donnees([
            'attachments' => [UploadedFile::fake()->create('scan.pdf', 10241, 'application/pdf')],
        ]))->assertStatus(422)->assertJsonValidationErrors(['attachments.0']);
    }

    public function test_si_une_piece_jointe_echoue_ni_le_ticket_ni_les_fichiers_ne_restent(): void
    {
        $agent = $this->userWithRole('DEVELOPER');
        $avant = SupportTicket::count();

        // Le 2e fichier échoue à l'écriture, alors que le 1er est déjà sur le disque
        // et sa ligne ticket_attachments déjà insérée.
        $enPanne = Mockery::mock(UploadedFile::fake()->image('b.png'))->makePartial();
        $enPanne->shouldReceive('storeAs')->andThrow(new RuntimeException('panne simulée'));

        try {
            app(EnregistrerTicketSupport::class)->handle($agent, collect($this->donnees())->except('attachments')->all(), [
                UploadedFile::fake()->image('a.png'),
                $enPanne,
            ]);
            $this->fail('La panne aurait dû remonter.');
        } catch (RuntimeException $e) {
            $this->assertSame('panne simulée', $e->getMessage());
        }

        $this->assertSame($avant, SupportTicket::count(), 'le ticket est annulé avec la transaction');
        $this->assertSame(0, TicketAttachment::where('file_name', 'a.png')->count(), 'la ligne de la 1re pièce jointe aussi');
        $this->assertSame([], Storage::disk('public')->allFiles('support-tickets'), 'les fichiers déjà écrits sont supprimés');
    }

    public function test_un_autre_profil_ne_peut_pas_enregistrer(): void
    {
        $this->actingAs(User::factory()->create());

        $this->postJson(route('support.tickets.store'), $this->donnees())->assertForbidden();
    }

    public function test_un_visiteur_non_connecte_ne_peut_pas_enregistrer(): void
    {
        $this->postJson(route('support.tickets.store'), $this->donnees())->assertUnauthorized();
    }

    public function test_un_autre_profil_ne_voit_pas_la_page_du_formulaire(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('support.tickets.visualization'))->assertForbidden();
    }

    public function test_le_ticket_saisi_apparait_dans_les_donnees_et_le_detail_de_la_page(): void
    {
        $this->actingAs($this->userWithRole('DEVELOPER'));

        $id = $this->postJson(route('support.tickets.store'), $this->donnees())->assertCreated()->json('ticket.id');

        $donnees = $this->getJson(route('support.tickets.data'))->assertOk();
        $this->assertContains($id, collect($donnees->json('tickets'))->pluck('id')->all());

        $this->getJson(route('support.tickets.show', $id))
            ->assertOk()
            ->assertJsonPath('motif_appel', 'Anomalies Chargement');
    }
}
