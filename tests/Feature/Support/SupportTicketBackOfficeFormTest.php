<?php

namespace Tests\Feature\Support;

use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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
        $this->coop = Agribusiness::factory()->forDelegation($this->delegation)->create(['name' => 'COOP TEST SUPPORT']);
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
            'matricule' => 'M-001',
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
            ->assertSee('data-delegation="DUEKOUE TEST"', false);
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

    public function test_un_autre_profil_ne_peut_pas_enregistrer(): void
    {
        $this->actingAs(User::factory()->create());

        $this->postJson(route('support.tickets.store'), $this->donnees())->assertForbidden();
    }

    public function test_un_visiteur_non_connecte_ne_peut_pas_enregistrer(): void
    {
        $this->postJson(route('support.tickets.store'), $this->donnees())->assertUnauthorized();
    }
}
