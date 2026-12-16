<?php

namespace Tests\Feature\Exports;

use App\Http\Livewire\Alert\AlertActivationExcel;
use App\Http\Livewire\Concerns\ValidatesExportEmail;
use App\Http\Livewire\PurchaseContentiouse\PurchaseContentiouseExcel;
use App\Http\Livewire\Speculation\SpeculationExcel;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE CONTRÔLE D'ADRESSE DES EXPORTS, VU DE PRÈS
 * ============================================================================
 *
 * ExportEmailValidationTest prouve que CHAQUE fenêtre refuse une adresse
 * fautive. Ce test-ci regarde le contrôle lui-même (le trait
 * ValidatesExportEmail), sur ce que l'autre ne couvre pas :
 *
 * 1. Il ne doit pas bloquer les BONNES adresses — un contrôle trop sévère
 *    empêcherait des utilisateurs légitimes d'extraire.
 * 2. Une adresse acceptée ici doit être acceptée par Swiftmailer à l'envoi.
 *    C'est toute la raison d'être du correctif : on le vérifie avec le vrai
 *    Swiftmailer, pas en le supposant.
 * 3. Un champ jamais touché (null) est refusé sans planter.
 * 4. Les fenêtres qui n'utilisent PAS le trait (elles passent par
 *    $this->validate() et « required|email ») refusent elles aussi les
 *    adresses des échecs Horizon.
 *
 * ⚠️ POURQUOI UN FAUX COMPOSANT
 *
 * Pour tester le trait seul, on le pose sur une petite classe qui imite une
 * fenêtre d'export : les propriétés $email et $emailError, et une méthode
 * alert() qui note ce qu'on lui demande d'afficher au lieu de l'afficher.
 */
class ValidatesExportEmailTraitTest extends TestCase
{
    use DatabaseTransactions;

    /** Une « fenêtre » minimale portant le trait. */
    private function fenetre($email)
    {
        return new class ($email) {
            use ValidatesExportEmail;

            public $email;
            public $emailError = '';
            public $alertes = [];

            public function __construct($email)
            {
                $this->email = $email;
            }

            // Imite LivewireAlert::alert() : on retient l'alerte demandée.
            public function alert($type, $message)
            {
                $this->alertes[] = [$type, $message];
            }

            // emailExportValide() est « protected » : on l'expose pour le test.
            public function verifier(): bool
            {
                return $this->emailExportValide();
            }
        };
    }

    /**
     * Des adresses réelles d'utilisateurs, sous des formes courantes.
     *
     * ⚠️ Les formes « inhabituelles mais correctes » (un « + », un tiret, un
     * sous-domaine, des majuscules, un domaine .ci) sont celles qu'un contrôle
     * maison trop strict refuse à tort.
     */
    public function adressesValides(): array
    {
        return [
            'simple' => ['zongo445@yahoo.fr'],
            'avec un point' => ['lg.bianey@gmail.com'],
            'avec un plus' => ['coop+export@gmail.com'],
            'avec un tiret et des chiffres' => ['coop-cagct-2026@outlook.com'],
            'sous-domaine' => ['agent@mail.conseil-cafe-cacao.ci'],
            'majuscules' => ['Agent.Cooperative@Gmail.COM'],
            'domaine .ci' => ['contact@setbc.ci'],
            'tiret bas' => ['jean_kouame@yahoo.fr'],
        ];
    }

    /**
     * Des adresses que Swiftmailer REFUSE à l'envoi : les trois premières sont
     * celles des échecs Horizon.
     */
    public function adressesRefuseesParSwiftmailer(): array
    {
        return [
            'zongo445yahoo.fr' => ['zongo445yahoo.fr'],
            'coopcagct' => ['coopcagct'],
            'lgbianey@gmail/com' => ['lgbianey@gmail/com'],
            'point-virgule' => ['banysalimata1@gmail.;com'],
            'deux arobases' => ['a@@gmail.com'],
            'espace au milieu' => ['bany salimata@gmail.com'],
            'deux adresses' => ['a@example.com;b@example.com'],
            'virgule' => ['a@example,com'],
            'point final' => ['a@example.com.'],
            'deux points de suite' => ['a..b@example.com'],
        ];
    }

    /**
     * @dataProvider adressesValides
     */
    public function test_une_bonne_adresse_est_acceptee_sans_message(string $adresse): void
    {
        $fenetre = $this->fenetre($adresse);

        $this->assertTrue($fenetre->verifier(), "« {$adresse} » est refusée à tort.");
        $this->assertSame('', $fenetre->emailError);
        $this->assertSame([], $fenetre->alertes);
    }

    /**
     * ⚠️ LA GARANTIE DU CORRECTIF : ce qui passe ici passe aussi à l'envoi.
     *
     * On construit un vrai message Swiftmailer : setTo() lève
     * Swift_RfcComplianceException sur une adresse non conforme — exactement
     * l'erreur vue dans Horizon.
     *
     * @dataProvider adressesValides
     */
    public function test_une_adresse_acceptee_est_aussi_acceptee_par_swiftmailer(string $adresse): void
    {
        $this->assertTrue($this->fenetre($adresse)->verifier());

        // Laravel 9 : Symfony Mailer remplace Swiftmailer ; même validateur RFC (egulias).
        $message = (new \Symfony\Component\Mime\Email())->to($adresse);

        $this->assertSame($adresse, $message->getTo()[0]->getAddress());
    }

    /**
     * L'autre sens : ce que Swiftmailer refuserait, le contrôle le refuse
     * avant, avec un message à l'écran.
     *
     * @dataProvider adressesRefuseesParSwiftmailer
     */
    public function test_ce_que_swiftmailer_refuse_est_refuse_avant_la_file(string $adresse): void
    {
        // D'abord, s'assurer que l'adresse est VRAIMENT refusée par
        // Swiftmailer : sinon le cas ne prouverait rien.
        try {
            (new \Symfony\Component\Mime\Email())->to($adresse);
            $this->fail("Symfony Mailer accepte « {$adresse} » : ce cas ne prouve rien.");
        } catch (\Symfony\Component\Mime\Exception\RfcComplianceException $e) {
            // Attendu.
        }

        $fenetre = $this->fenetre($adresse);

        $this->assertFalse($fenetre->verifier());
        $this->assertSame('Veuillez renseigner une adresse email valide', $fenetre->emailError);
        $this->assertSame([['error', 'Veuillez renseigner une adresse email valide']], $fenetre->alertes);
    }

    public function test_les_espaces_d_un_copier_coller_sont_retires(): void
    {
        // Espace, tabulation, retour à la ligne : ce que ramène un copier-coller
        // depuis un mail ou un tableur.
        $fenetre = $this->fenetre(" \t agent@setbc.ci \n");

        $this->assertTrue($fenetre->verifier());
        $this->assertSame('agent@setbc.ci', $fenetre->email);
    }

    /** Un champ jamais touché vaut null : refusé, sans erreur PHP. */
    public function test_un_champ_jamais_rempli_est_refuse_sans_planter(): void
    {
        $fenetre = $this->fenetre(null);

        $this->assertFalse($fenetre->verifier());
        $this->assertSame('', $fenetre->email);
        $this->assertSame('Veuillez renseigner une adresse email valide', $fenetre->emailError);
    }

    /**
     * Les fenêtres d'export qui n'utilisent pas le trait : elles
     * appellent $this->validate() avec « required|email », qui est déjà le
     * contrôle RFC de Swiftmailer.
     */
    public function fenetresHorsTrait(): array
    {
        $cas = [];
        $fenetres = [
            'alertes d\'activation' => AlertActivationExcel::class,
            'achats contentieux' => PurchaseContentiouseExcel::class,
            // ⚠️ SpeculationExcel est ABSENTE : sa méthode render() désigne une
            // vue qui n'existe pas (« speculation-excelspeculation.speculation-excel »),
            // la fenêtre plante dès son ouverture. Défaut préexistant, signalé à
            // part ; elle valide pourtant bien avec « required|email ».
        ];

        foreach ($fenetres as $nom => $classe) {
            foreach (['zongo445yahoo.fr', 'coopcagct', 'lgbianey@gmail/com'] as $adresse) {
                $cas["{$nom} — {$adresse}"] = [$classe, $adresse];
            }
        }

        return $cas;
    }

    /**
     * @dataProvider fenetresHorsTrait
     */
    public function test_les_fenetres_hors_trait_refusent_aussi_les_adresses_d_horizon(string $classe, string $adresse): void
    {
        Queue::fake();

        Livewire::actingAs(User::factory()->create(['type' => 'CONSEIL']))
            ->test($classe)
            ->set('email', $adresse)
            ->call('exportSelected')
            ->assertHasErrors(['email']);

        Queue::assertNothingPushed();
    }
}
