<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Models\Agribusiness;
use App\Actions\CreateZipFileFromQuery;
use App\Actions\CreateIncrementalZipFileFromQuery;
use Carbon\Carbon;

class CreatePurchaseItemZipByCooperative extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'zip:items
                            {--coop= : Specify the reference.}
                            {--since= : Only include items created since this datetime}
                            {--incremental : Use incremental mode (append to existing file)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Zip the purchase items of the cooperative in order to synchronize them';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $agribusiness = Agribusiness::where('reference', $this->option('coop'))->first();

        if (is_null($agribusiness)) {
            $this->error("Agribusiness is not found!");
            return 1;
        }

        $since = $this->option('since');
        $incremental = $this->option('incremental');

        $this->info("Processing purchases for: {$agribusiness->name}");

        $this->lireSansBloquerLesEcritures();

        // Le socle : les sacs de cette coopérative (et, en incrémental, ceux
        // créés depuis la dernière passe). Il sert deux fois : au comptage, sans
        // aucune des jointures d'enrichissement, puis à l'extraction.
        $socle = DB::table('purchase_items')
            ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->where('users.agribusiness_id', $agribusiness->id)
            ->where('users.type', 'delegue');

        // Add time filter if specified
        if ($since) {
            $socle->where('purchase_items.created_at', '>=', $since);
            $this->info("Filtering items created since: {$since}");
        }

        $itemCount = (clone $socle)->count();

        if ($itemCount === 0) {
            $this->warn("No purchase items found for {$agribusiness->name}");
            return 0;
        }

        /**
         * ⚠️ LE POIDS TOTAL PAR CODE N'EST PLUS UN GROUP BY DE TOUTE LA TABLE.
         *
         * L'ancienne écriture joignait « (SELECT code, SUM(weight) FROM
         * purchase_items GROUP BY code) » : un balayage complet des ~3 millions
         * de sacs, refait POUR CHAQUE coopérative, à chaque passage de dix
         * minutes — et exécuté deux fois (comptage puis extraction). Sans
         * lecture en instantané sur SQL Server, ce balayage s'escaladait en
         * verrou partagé de table et bloquait l'enregistrement des achats du
         * mobile pendant toute sa durée : c'est la cause des saturations FPM
         * des 18 et 24 septembre 2026.
         *
         * Le sens est conservé : total_weight reste la somme des poids de TOUS
         * les sacs portant ce code, quelle que soit la coopérative. Seul le
         * périmètre agrégé change : uniquement les codes présents dans le
         * socle, atteints par l'index sur purchase_items.code.
         */
        $codesDuSocle = (clone $socle)->select('purchase_items.code');

        $poidsParCode = DB::table('purchase_items as pw_items')
            ->select('pw_items.code')
            ->selectRaw('SUM(pw_items.weight) as total_weight')
            ->whereIn('pw_items.code', $codesDuSocle)
            ->groupBy('pw_items.code');

        $query = (clone $socle)
            ->select(
                'purchase_items.code',
                'purchase_items.weight',
                'pw.total_weight',
                'purchase_items.purchase_id',
                'purchases.year_id',
                'purchases.type',
                // Certification déclarée par le mobile à l'achat (texte libre :
                // RAINFOREST, ORDINAIRE…), null pour les anciens achats sans valeur.
                'purchases.certifications as certification',
                'years.name as year_name',
                'speculations.speculation_name',
                DB::raw("CASE WHEN ci.id IS NOT NULL THEN N'chargé' ELSE N'non chargé' END AS chargement_status")
            )
            ->leftJoin('years', 'purchases.year_id', '=', 'years.id')
            ->leftJoin('speculations', 'years.speculation_id', '=', 'speculations.id')
            ->leftJoin('sealeds as s_charge', 's_charge.code', '=', 'purchase_items.code')
            ->leftJoin('chargement_items as ci', 'ci.sealed_id', '=', 's_charge.id')
            ->leftJoinSub($poidsParCode, 'pw', 'pw.code', '=', 'purchase_items.code');

        $purchaseItemWeights = $query->cursor();

        // Use incremental or full mode
        if ($incremental) {
            $stats = (new CreateIncrementalZipFileFromQuery())->run(
                $purchaseItemWeights,
                $agribusiness->reference,
                "zip-files/purchases",
                true // Enable deduplication
            );

            $this->info($agribusiness->name . " Purchases - Incremental Update:");
            $this->info("  - Added: {$stats['added']} new items");
            $this->info("  - Skipped: {$stats['skipped']} duplicates");
            $this->info("  - Total items in file: {$stats['total_items']}");
        } else {
            (new CreateZipFileFromQuery())->run($purchaseItemWeights, $agribusiness->reference, "zip-files/purchases");
            $this->info($agribusiness->name . " Purchases Zipped File was created Successfully (Full rewrite: {$itemCount} items)");
        }

        return 0;
    }

    /**
     * Lecture sans verrou partagé (SQL Server uniquement).
     *
     * Cette commande ne fait que LIRE, pour produire un fichier que le mobile
     * télécharge. La base de production n'a pas READ_COMMITTED_SNAPSHOT : en
     * READ COMMITTED classique, chaque lecture longue pose des verrous partagés
     * qui font attendre les INSERT des achats — et chaque achat en attente
     * immobilise un processus PHP-FPM jusqu'à saturer le pool.
     *
     * Une lecture non validée (« dirty read ») est acceptable ici : au pire un
     * sac d'une transaction ensuite annulée entre dans un fichier, que la
     * reconstruction quotidienne de 02:00 remet d'équerre.
     *
     * Posé au niveau de la session : il couvre aussi les jointures sur sealeds
     * et chargement_items, et reste actif pour les appels suivants de
     * zip:purchasesAll, qui enchaîne les coopératives dans le même processus.
     */
    private function lireSansBloquerLesEcritures(): void
    {
        if (DB::connection()->getDriverName() === 'sqlsrv') {
            DB::statement('SET TRANSACTION ISOLATION LEVEL READ UNCOMMITTED');
        }
    }
}
