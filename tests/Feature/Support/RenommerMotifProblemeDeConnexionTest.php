<?php

namespace Tests\Feature\Support;

use App\Models\SupportTicket;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * La migration de données renomme le motif « Problème de connexion » en
 * « Échec de connexion » sur les tickets existants, sans toucher aux autres.
 */
class RenommerMotifProblemeDeConnexionTest extends TestCase
{
    use DatabaseTransactions;

    private function ticket(string $motif): SupportTicket
    {
        return SupportTicket::create([
            'call_type' => 'incoming',
            'phone_number' => '0700000000',
            'call_time' => now()->subHour(),
            'motif_appel' => $motif,
            'status' => 'done',
        ]);
    }

    private function migrer(): void
    {
        require_once database_path('migrations/2026_11_19_200000_renommer_motif_probleme_de_connexion_support_tickets.php');

        (new \RenommerMotifProblemeDeConnexionSupportTickets())->up();
    }

    public function test_les_tickets_problème_de_connexion_passent_en_echec_de_connexion(): void
    {
        $actif = $this->ticket('Problème de connexion');
        $supprime = $this->ticket('Problème de connexion');
        $supprime->delete();
        $autre = $this->ticket('Anomalies Chargement');

        $this->migrer();

        $this->assertSame('Échec de connexion', $actif->fresh()->motif_appel);
        $this->assertSame('Échec de connexion', SupportTicket::withTrashed()->find($supprime->id)->motif_appel);
        $this->assertSame('Anomalies Chargement', $autre->fresh()->motif_appel);
        $this->assertSame(0, SupportTicket::withTrashed()->where('motif_appel', 'Problème de connexion')->count());
    }

    public function test_relancer_la_migration_ne_change_rien(): void
    {
        $ticket = $this->ticket('Problème de connexion');

        $this->migrer();
        $this->migrer();

        $this->assertSame('Échec de connexion', $ticket->fresh()->motif_appel);
    }
}
