<?php

namespace Tests\Feature\Rechargement;

use App\Mail\RechargementNonTransmisMail;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Rechargement;
use App\Models\User;
use App\Services\Rechargement\AlerteRechargementNonTransmis;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * ============================================================================
 *  QUI EST PRÉVENU QU'UNE DEMANDE N'EST PAS PARTIE ?
 * ============================================================================
 *
 * Une demande non transmise ne se voit nulle part une fois la fenêtre fermée.
 * Cet email est donc le SEUL lien entre l'incident et la personne qui peut y
 * remédier : s'il se trompe de destinataire, ou s'il ne part pas, la demande
 * dort dans l'historique et l'argent n'arrive jamais.
 *
 * ⚠️ CE QUE CE TEST PROTÈGE SURTOUT : LA CASCADE N'EST PAS UN CUMUL.
 * On écrit au demandeur. À défaut seulement, aux responsables de la
 * coopérative. À défaut seulement, à la coopérative. Un rechargement est une
 * opération financière : élargir la diffusion parce qu'une adresse manque
 * reviendrait à communiquer un montant à des gens qui n'ont pas à le connaître.
 *
 * Aucun email ne part réellement : Mail::fake() intercepte tout.
 */
class AlerteRechargementNonTransmisTest extends TestCase
{
    use DatabaseTransactions;

    private Agribusiness $cooperative;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $delegation = Delegation::factory()->create();
        $this->cooperative = Agribusiness::factory()->forDelegation($delegation)->create([
            'pos_id' => '3942',
            'email' => 'contact@dorkaha.ci',
        ]);
    }

    /** Le demandeur a une adresse : c'est lui, et lui seul, qui est prévenu. */
    public function test_le_demandeur_est_prevenu(): void
    {
        $demandeur = $this->responsable('moussa@dorkaha.ci');
        $rechargement = $this->demandeDe($demandeur);

        (new AlerteRechargementNonTransmis())->envoyer($rechargement);

        Mail::assertSent(RechargementNonTransmisMail::class, function ($mail) {
            return $mail->hasTo('moussa@dorkaha.ci');
        });
    }

    /**
     * ⚠️ LE CAS QUI DIT QUE LA CASCADE N'EST PAS UN CUMUL.
     *
     * Un autre responsable existe dans la coopérative, mais le demandeur a bien
     * une adresse : l'autre ne doit PAS recevoir le montant de ce rechargement.
     */
    public function test_les_autres_responsables_ne_sont_pas_mis_en_copie(): void
    {
        $demandeur = $this->responsable('moussa@dorkaha.ci');
        $this->responsable('autre.responsable@dorkaha.ci');

        (new AlerteRechargementNonTransmis())->envoyer($this->demandeDe($demandeur));

        Mail::assertSent(RechargementNonTransmisMail::class, function ($mail) {
            return $mail->hasTo('moussa@dorkaha.ci')
                && ! $mail->hasTo('autre.responsable@dorkaha.ci');
        });
    }

    /**
     * Le demandeur n'a pas d'adresse : on remonte aux responsables de la
     * coopérative — les profils COOPERATIVE et COOPERATIVE-SUPERVISEUR.
     */
    public function test_a_defaut_les_responsables_de_la_cooperative_sont_prevenus(): void
    {
        $demandeur = $this->responsable(null);
        $this->responsable('responsable@dorkaha.ci');
        $this->responsable('superviseur@dorkaha.ci', 'COOPERATIVE-SUPERVISEUR');

        (new AlerteRechargementNonTransmis())->envoyer($this->demandeDe($demandeur));

        Mail::assertSent(RechargementNonTransmisMail::class, function ($mail) {
            return $mail->hasTo('responsable@dorkaha.ci')
                && $mail->hasTo('superviseur@dorkaha.ci');
        });
    }

    /**
     * ⚠️ « COOPERATIVE-SUPERVISEUR » N'EST PAS UN DÉTAIL.
     *
     * C'est le profil des coopératives à plusieurs responsables. L'oublier
     * priverait d'alerte les structures les plus grosses — celles dont les
     * rechargements pèsent le plus lourd.
     */
    public function test_un_profil_sans_responsabilite_nest_jamais_prevenu(): void
    {
        $demandeur = $this->responsable(null);
        $this->responsable('magasinier@dorkaha.ci', 'MAGASINIER');

        (new AlerteRechargementNonTransmis())->envoyer($this->demandeDe($demandeur));

        // Aucun responsable joignable : on retombe sur l'adresse de la
        // coopérative, et surtout pas sur le magasinier.
        Mail::assertSent(RechargementNonTransmisMail::class, function ($mail) {
            return $mail->hasTo('contact@dorkaha.ci')
                && ! $mail->hasTo('magasinier@dorkaha.ci');
        });
    }

    /**
     * Une adresse malformée est écartée, pas transmise au transport.
     *
     * ⚠️ POURQUOI C'EST CRITIQUE : la colonne « email » est saisie à la main
     * depuis l'administration. Une adresse invalide passée au transport lève
     * une exception qui emporte TOUS les destinataires du même envoi, y compris
     * ceux dont l'adresse était bonne.
     */
    public function test_une_adresse_malformee_est_ecartee(): void
    {
        $demandeur = $this->responsable('pas-une-adresse');

        (new AlerteRechargementNonTransmis())->envoyer($this->demandeDe($demandeur));

        Mail::assertSent(RechargementNonTransmisMail::class, function ($mail) {
            return $mail->hasTo('contact@dorkaha.ci');
        });
    }

    /** Aucune adresse nulle part : rien n'est envoyé, et surtout rien ne casse. */
    public function test_sans_aucune_adresse_rien_nest_envoye_et_rien_ne_casse(): void
    {
        $this->cooperative->update(['email' => null]);
        $demandeur = $this->responsable(null);

        (new AlerteRechargementNonTransmis())->envoyer($this->demandeDe($demandeur));

        Mail::assertNothingSent();
    }

    /** L'email porte la référence : c'est elle qui permet de retrouver la demande à relancer. */
    public function test_le_message_porte_la_reference_de_la_demande(): void
    {
        $demandeur = $this->responsable('moussa@dorkaha.ci');
        $rechargement = $this->demandeDe($demandeur);

        (new AlerteRechargementNonTransmis())->envoyer($rechargement);

        Mail::assertSent(RechargementNonTransmisMail::class, function ($mail) use ($rechargement) {
            return $mail->rechargement->reference === $rechargement->reference;
        });
    }

    private function responsable(?string $email, string $type = 'COOPERATIVE'): User
    {
        return User::factory()->coop($this->cooperative)->create([
            'email' => $email,
            'type' => $type,
        ]);
    }

    private function demandeDe(User $demandeur): Rechargement
    {
        return Rechargement::create([
            'reference' => '1759512345',
            'user_id' => $demandeur->id,
            'autor' => $demandeur->firstname . ' ' . $demandeur->lastname,
            'date' => now()->format('Y-m-d'),
            'title' => 'Approvisionnement bancaire',
            'amount' => 4000000,
            'supply_amount' => 4000000,
            'bank' => 'ECOBANK',
            'pj' => 'pj/justificatif.jpg',
            'status' => 'PENDING',
            'type' => 'BANQUE',
            'visible' => 1,
            'push_transmitted' => false,
        ]);
    }
}
