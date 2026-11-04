<?php

namespace Tests\Feature\Exports;

use App\Http\Livewire\Adg\AdgExcel;
use App\Http\Livewire\Agribusiness\AgribusinessActiveExcel;
use App\Http\Livewire\Agribusiness\AgribusinessExcel;
use App\Http\Livewire\AgribusinessSign\AgribusinessSignExcel;
use App\Http\Livewire\Alert\AlertExcel;
use App\Http\Livewire\Buyer\BuyerExcel;
use App\Http\Livewire\Certification\CertificationExcel;
use App\Http\Livewire\Chargement\ChargementExcel;
use App\Http\Livewire\ChargementItem\ChargementItemExcel;
use App\Http\Livewire\Delegation\DelegationExcel;
use App\Http\Livewire\Delegue\DelegueExcel;
use App\Http\Livewire\DelegueSave\DelegueSaveExcel;
use App\Http\Livewire\DepotVente\DepotVenteExcel;
use App\Http\Livewire\Farmer\FarmerExcel;
use App\Http\Livewire\Farmer\PurchaseExcel as FarmerPurchaseExcel;
use App\Http\Livewire\FarmerImpacted\FarmerImpactedExcel;
use App\Http\Livewire\FarmerPreRegister\FarmerPreRegisterExcel;
use App\Http\Livewire\Magasinier\MagasinierExcel;
use App\Http\Livewire\OperationDelegate\OperationDelegateExcel;
use App\Http\Livewire\PaiementFailed\PaiementFailedExcel;
use App\Http\Livewire\Pisteur\PisteurExcel;
use App\Http\Livewire\Purchase\PurchaseExcel;
use App\Http\Livewire\Purchase\PurchaseUserExcel;
use App\Http\Livewire\RechargeRequest\RechargeRequestExcel;
use App\Http\Livewire\Rechargement\RechargementExportExcel;
use App\Http\Livewire\Rechargement\RechargementPosExcel;
use App\Http\Livewire\Reclamation\ReclamationExcel;
use App\Http\Livewire\Storage\StorageExcel;
use App\Http\Livewire\User\UserExcel;
use App\Http\Livewire\Year\PurchaseExcel as YearPurchaseExcel;
use App\Http\Livewire\Year\YearExcel;
use App\Models\Farmer;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  TOUTES LES FENÊTRES D'EXTRACTION VÉRIFIENT L'ADRESSE AVANT LE JOB
 * ============================================================================
 *
 * ----------------------------------------------------------------------------
 *  L'INCIDENT
 * ----------------------------------------------------------------------------
 *
 * En PROD, des extractions échouaient dans Horizon avec
 * Swift_RfcComplianceException : « zongo445yahoo.fr », « coopcagct »,
 * « lgbianey@gmail/com »… Les fenêtres ne refusaient que le champ VIDE ; le job
 * partait, écrivait son classeur, puis Swiftmailer rejetait l'adresse. Le mail
 * d'échec, adressé au même endroit, échouait lui aussi : l'utilisateur ne
 * recevait rien.
 *
 * Les quatre fenêtres d'achats avaient été corrigées en premier (voir
 * tests/Feature/Purchase/PurchaseExportEmailValidationTest.php). Ce test couvre
 * TOUTES les fenêtres, qui passent désormais par le même contrôle :
 * App\Http\Livewire\Concerns\ValidatesExportEmail.
 *
 * ----------------------------------------------------------------------------
 *  CE QUE CE TEST GARDE
 * ----------------------------------------------------------------------------
 *
 * Pour chaque fenêtre, une adresse mal formée ne met AUCUN job en file, et un
 * message s'affiche.
 *
 * ⚠️ POURQUOI ON NE PRÉPARE AUCUNE DONNÉE
 *
 * Le contrôle de l'adresse est la PREMIÈRE étape de chaque exportSelected() :
 * une adresse refusée arrête tout avant les dates, les comptages et le job. On
 * vérifie donc la seule chose qui compte ici — rien n'est mis en file —, avec
 * Queue::assertNothingPushed(), qui ne dépend pas du nom de chaque job.
 *
 * Que le contrôle laisse passer les BONNES adresses, et que c'est l'adresse
 * nettoyée qui part dans le job, est vérifié par le test des fenêtres d'achats :
 * il va jusqu'au job, ce qui demande des données propres à chaque fenêtre.
 */
class ExportEmailValidationTest extends TestCase
{
    use DatabaseTransactions;

    private User $conseil;

    protected function setUp(): void
    {
        parent::setUp();

        // CONSEIL = profil NATIONAL : il ouvre toutes les fenêtres sans périmètre.
        $this->conseil = User::factory()->create(['type' => 'CONSEIL']);
    }

    /**
     * Toutes les fenêtres d'export Excel, avec les paramètres de montage dont
     * certaines ont besoin.
     *
     * ⚠️ Une fenêtre ajoutée plus tard doit être inscrite ici : une seule qui
     * laisserait passer une adresse fautive suffit à reproduire l'incident.
     */
    public function fenetres(): array
    {
        return [
            'ADG' => [AdgExcel::class, []],
            'coopératives actives' => [AgribusinessActiveExcel::class, []],
            'coopératives' => [AgribusinessExcel::class, []],
            'coopératives signataires' => [AgribusinessSignExcel::class, []],
            'alertes' => [AlertExcel::class, []],
            'acheteurs' => [BuyerExcel::class, []],
            'certifications' => [CertificationExcel::class, []],
            'chargements' => [ChargementExcel::class, []],
            'lignes de chargement' => [ChargementItemExcel::class, []],
            'délégations' => [DelegationExcel::class, []],
            'délégués' => [DelegueExcel::class, []],
            'délégués en attente' => [DelegueSaveExcel::class, []],
            'dépôts-ventes' => [DepotVenteExcel::class, []],
            'producteurs' => [FarmerExcel::class, []],
            'producteurs impactés' => [FarmerImpactedExcel::class, []],
            'producteurs pré-enregistrés' => [FarmerPreRegisterExcel::class, []],
            'magasiniers' => [MagasinierExcel::class, []],
            'opérations des délégués' => [OperationDelegateExcel::class, []],
            'paiements échoués' => [PaiementFailedExcel::class, []],
            'pisteurs' => [PisteurExcel::class, []],
            'demandes de rechargement' => [RechargeRequestExcel::class, []],
            'rechargements' => [RechargementExportExcel::class, []],
            'rechargements POS' => [RechargementPosExcel::class, []],
            'réclamations' => [ReclamationExcel::class, []],
            'magasins' => [StorageExcel::class, []],
            'utilisateurs' => [UserExcel::class, []],
            'campagnes' => [YearExcel::class, []],
            'historique des achats' => [PurchaseExcel::class, []],
            'achats d\'un utilisateur' => [PurchaseUserExcel::class, []],
            'achats d\'une campagne' => [YearPurchaseExcel::class, []],
            // Cette fenêtre affiche son producteur : le test lui en fournit un.
            'achats d\'un producteur' => [FarmerPurchaseExcel::class, []],
        ];
    }

    /**
     * Des adresses à refuser : les trois premières sont celles des échecs
     * Horizon, à l'identique.
     */
    public function adressesInvalides(): array
    {
        return [
            'arobase oubliée (Horizon)' => ['zongo445yahoo.fr'],
            'ni arobase ni domaine (Horizon)' => ['coopcagct'],
            'barre oblique au lieu du point (Horizon)' => ['lgbianey@gmail/com'],
            'point-virgule' => ['banysalimata1@gmail.;com'],
            'sans extension (refusée par filter)' => ['banysalimata1@gmail'],
            'que des espaces' => ['   '],
        ];
    }

    /** Toutes les combinaisons fenêtre × adresse invalide. */
    public function fenetresEtAdressesInvalides(): array
    {
        $cas = [];

        foreach ($this->fenetres() as $nomFenetre => [$classe, $parametres]) {
            foreach ($this->adressesInvalides() as $nomAdresse => [$adresse]) {
                $cas["{$nomFenetre} — {$nomAdresse}"] = [$classe, $parametres, $adresse];
            }
        }

        return $cas;
    }

    /**
     * @dataProvider fenetresEtAdressesInvalides
     */
    public function test_une_adresse_mal_formee_n_est_jamais_mise_en_file(string $classe, array $parametres, string $adresse): void
    {
        Queue::fake();

        // La fenêtre « achats d'un producteur » charge son producteur au montage
        // et affiche son nom : sans producteur réel, elle planterait avant
        // même d'arriver à l'adresse.
        if ($classe === FarmerPurchaseExcel::class) {
            $parametres = ['queryPurchase' => ['farmer_id' => Farmer::factory()->create()->id]];
        }

        $composant = Livewire::actingAs($this->conseil)
            ->test($classe, $parametres)
            ->set('email', $adresse)
            ->call('exportSelected');

        Queue::assertNothingPushed();
        $this->assertSame(
            'Veuillez renseigner une adresse email valide',
            $composant->get('emailError'),
            "L'adresse « {$adresse} » est refusée sans que l'utilisateur en soit informé."
        );
    }

    /**
     * ⚠️ LE MESSAGE EST DANS LA FENÊTRE, PAS SEULEMENT DANS L'ALERTE.
     *
     * Dix vues n'affichaient pas $emailError : seule l'alerte SweetAlert
     * prévenait l'utilisateur, et elle ne s'affiche pas quand son CDN est
     * bloqué (réseau d'entreprise). La fenêtre restait alors ouverte, sans un
     * mot. On vérifie ici le HTML rendu, pour chaque fenêtre.
     *
     * PurchaseUserExcel est absente : sa vue n'a même pas de champ email
     * (aucune vue ne l'ouvre, c'est du code mort).
     *
     * @dataProvider fenetres
     */
    public function test_le_refus_est_affiche_dans_la_fenetre(string $classe, array $parametres): void
    {
        if ($classe === PurchaseUserExcel::class) {
            $this->markTestSkipped('Vue sans champ email : code mort.');
        }

        Queue::fake();

        if ($classe === FarmerPurchaseExcel::class) {
            $parametres = ['queryPurchase' => ['farmer_id' => Farmer::factory()->create()->id]];
        }

        Livewire::actingAs($this->conseil)
            ->test($classe, $parametres)
            ->set('email', 'coopcagct')
            ->call('exportSelected')
            ->assertSee('Veuillez renseigner une adresse email valide');
    }
}
