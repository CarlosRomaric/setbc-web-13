<?php

namespace Tests\Feature\Exports;

use App\Jobs\DepotVenteDataJob;
use App\Jobs\ExportAdgDataJob;
use App\Jobs\ExportAgribusinessSignDataJob;
use App\Jobs\ExportAlertDataJob;
use App\Jobs\ExportBuyerDataJob;
use App\Jobs\ExportCertificationDataJob;
use App\Jobs\ExportDelegueSaveJobData;
use App\Jobs\ExportExcel\DelegueExcelJob;
use App\Jobs\ExportMagasinierJobData;
use App\Jobs\ExportOperationDelegateDataJob;
use App\Jobs\ExportPaiementFailedDataJob;
use App\Jobs\ExportPurchaseContentiouseDataJob;
use App\Jobs\ExportRechargeRequestDataJob;
use App\Jobs\ExportRechargementPosDataJob;
use App\Jobs\ExportStorageDataJob;
use App\Jobs\FarmerPreRegisterExcelJob;
use App\Jobs\PurchaseFarmerDataJob;
use App\Jobs\ReclamationDataJob;
use App\Models\Farmer;
use App\Models\Speculation;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * ============================================================================
 *  LES BORNES DE PÉRIODE DES EXTRACTIONS, TELLES QU'ELLES PARTENT AU MOTEUR
 * ============================================================================
 *
 * ----------------------------------------------------------------------------
 *  LES DEUX DÉFAUTS
 * ----------------------------------------------------------------------------
 *
 * 1. UNE ESPACE ENTRE LA DATE ET L'HEURE. Onze jobs posaient
 *    « created_at <= '2026-03-31 23:59:59' ». SQL Server convertit ce texte
 *    SELON LA LANGUE DE LA SESSION : en français (QA/PROD), jour-mois-année,
 *    d'où SQLSTATE[22007] — le défaut qui avait déjà fait tomber les cartes du
 *    tableau de bord (voir Dashboard\BornesChargementSqlServerTest). MySQL,
 *    en local, accepte sans broncher.
 *
 * 2. UNE DATE SEULE COMME BORNE HAUTE. Six autres posaient
 *    « created_at BETWEEN '2026-03-01' AND '2026-03-31' ». La date seule vaut
 *    minuit : tout le 31 manquait au fichier.
 *
 * Tous passent désormais par CampagnePeriode::appliquerA(), qui pose
 * « 2026-03-01T00:00:00 » et « 2026-03-31T23:59:59 » : le format ISO 8601 avec
 * un « T » est le seul que Microsoft garantit indépendant de la langue.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI ON ÉCOUTE LES REQUÊTES
 * ----------------------------------------------------------------------------
 *
 * Le défaut n° 1 est INVISIBLE sur MySQL : un test sur le contenu du fichier
 * serait vert avant comme après. On teste donc la CAUSE — la forme exacte des
 * paramètres envoyés au moteur — avec DB::listen. Si quelqu'un remet une
 * espace, ce test devient rouge ici, en local, au lieu d'attendre la recette.
 *
 * Mail::fake() : les jobs envoient leur fichier par Mail::send([], [], …),
 * que le faux facteur ignore. Le job s'exécute donc en entier, sans mail.
 */
class ExportPeriodeBornesTest extends TestCase
{
    use DatabaseTransactions;

    private const DEBUT = '2026-03-01';
    private const FIN = '2026-03-31';

    private User $conseil;
    private Farmer $producteur;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        // CONSEIL = profil NATIONAL : aucun périmètre ne vient court-circuiter
        // la requête avant que les bornes soient posées.
        $this->conseil = User::factory()->create(['type' => 'CONSEIL']);
        $this->producteur = Farmer::factory()->create();

        // DelegueExcelJob cherche la campagne en cours du Cacao : sans cette
        // spéculation, il planterait avant d'arriver aux bornes.
        Speculation::factory()->cacao()->create();
    }

    /**
     * Les critères « tableau » : on y met TOUTES les clés que les différents
     * jobs lisent, pour qu'aucun ne plante sur une clé absente.
     */
    private function criteres(): array
    {
        return [
            'userId' => $this->conseil->id,
            'user_id' => $this->conseil->id,
            'agribusiness_id' => null,
            'farmer_id' => $this->producteur->id,
            'ids' => [],
            'search' => null,
            'selectedStatus' => 'tout',
            'start_date' => null,
            'end_date' => null,
        ];
    }

    /** Les jobs dont la fenêtre exige une période. */
    public function jobs(): array
    {
        return [
            'dépôts-ventes' => [DepotVenteDataJob::class],
            'ADG' => [ExportAdgDataJob::class],
            'coopératives signataires' => [ExportAgribusinessSignDataJob::class],
            'alertes' => [ExportAlertDataJob::class],
            'acheteurs' => [ExportBuyerDataJob::class],
            'certifications' => [ExportCertificationDataJob::class],
            'délégués en attente' => [ExportDelegueSaveJobData::class],
            'délégués' => [DelegueExcelJob::class],
            'magasiniers' => [ExportMagasinierJobData::class],
            'opérations des délégués' => [ExportOperationDelegateDataJob::class],
            'paiements échoués' => [ExportPaiementFailedDataJob::class],
            'achats contentieux' => [ExportPurchaseContentiouseDataJob::class],
            'demandes de rechargement' => [ExportRechargeRequestDataJob::class],
            'magasins' => [ExportStorageDataJob::class],
            'producteurs pré-enregistrés' => [FarmerPreRegisterExcelJob::class],
            'achats d\'un producteur' => [PurchaseFarmerDataJob::class],
            'réclamations' => [ReclamationDataJob::class],
        ];
    }

    private function construire(string $classe, array $criteres, ?string $debut, ?string $fin)
    {
        // DelegueExcelJob reçoit la campagne AVANT les dates.
        if ($classe === DelegueExcelJob::class) {
            return new $classe($criteres, 'agent@setbc.ci', 'fichier', null, $debut, $fin);
        }

        return new $classe($criteres, 'agent@setbc.ci', 'fichier', $debut, $fin);
    }

    /** Les paramètres de type date (avec ou sans heure) envoyés au moteur. */
    private function datesEnvoyees(callable $appel): array
    {
        $dates = [];

        DB::listen(function ($requete) use (&$dates) {
            foreach ($requete->bindings as $valeur) {
                if (is_string($valeur) && preg_match('/^\d{4}-\d{2}-\d{2}/', $valeur)) {
                    $dates[] = $valeur;
                }
            }
        });

        $appel();

        return $dates;
    }

    /**
     * @dataProvider jobs
     */
    public function test_les_bornes_partent_au_format_iso_avec_un_t(string $classe): void
    {
        $job = $this->construire($classe, $this->criteres(), self::DEBUT, self::FIN);

        $dates = $this->datesEnvoyees(fn () => $job->handle());

        // ⚠️ L'assertion porte sur la FORME de la borne, pas sur le résultat :
        // en local, une borne avec espace rendrait exactement les mêmes lignes.
        $this->assertContains(self::DEBUT . 'T00:00:00', $dates, "{$classe} : borne basse absente ou mal formée.");
        $this->assertContains(self::FIN . 'T23:59:59', $dates, "{$classe} : borne haute absente ou mal formée — le dernier jour serait perdu.");

        foreach ($dates as $date) {
            $this->assertDoesNotMatchRegularExpression(
                '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}/',
                $date,
                "{$classe} envoie « {$date} » : une espace entre date et heure casse SQL Server en français."
            );
        }
    }

    /** Sans période, aucune borne n'est posée et le job ne plante pas. */
    public function test_sans_periode_le_job_ne_pose_aucune_borne(): void
    {
        $job = $this->construire(ExportStorageDataJob::class, $this->criteres(), null, null);

        $dates = $this->datesEnvoyees(fn () => $job->handle());

        $this->assertSame([], $dates);
    }

    /**
     * ⚠️ RechargementPos : la période de la FENÊTRE passe avant le filtre du
     * TABLEAU. L'ordre était inversé, et un filtre resté posé sur le tableau
     * écrasait la période que la fenêtre venait d'exiger.
     */
    public function test_rechargement_pos_la_periode_de_la_fenetre_l_emporte(): void
    {
        $criteres = array_merge($this->criteres(), ['start_date' => '2025-01-01', 'end_date' => '2025-12-31']);
        $job = new ExportRechargementPosDataJob($criteres, 'agent@setbc.ci', 'fichier', self::DEBUT, self::FIN);

        $dates = $this->datesEnvoyees(fn () => $job->handle());

        $this->assertContains(self::DEBUT, $dates);
        $this->assertContains(self::FIN, $dates);
        $this->assertNotContains('2025-01-01', $dates, 'Le filtre du tableau a écrasé la période de la fenêtre.');
    }

    /**
     * GARDE SUR LE CODE : aucun job ne doit réintroduire une borne fragile.
     *
     * Le test ci-dessus ne couvre que les jobs listés ; celui-ci balaie TOUT
     * app/Jobs, y compris un job écrit demain.
     */
    public function test_aucun_job_ne_pose_de_borne_avec_une_espace_ou_un_between_sur_created_at(): void
    {
        $fautifs = [];

        $fichiers = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Jobs')));

        foreach ($fichiers as $fichier) {
            if ($fichier->getExtension() !== 'php') {
                continue;
            }

            // SendYearExcel n'est lancé par aucun écran (son dispatch est en
            // commentaire dans Year\YearExporter) : hors périmètre.
            if ($fichier->getFilename() === 'SendYearExcel.php') {
                continue;
            }

            $code = file_get_contents($fichier->getPathname());

            if (preg_match("/\\. ?' (00:00:00|23:59:59)'/", $code)
                || preg_match("/whereBetween\\('created_at'/", $code)) {
                $fautifs[] = $fichier->getFilename();
            }
        }

        $this->assertSame([], $fautifs, 'Bornes fragiles (espace ou whereBetween sur created_at) dans : ' . implode(', ', $fautifs));
    }
}
