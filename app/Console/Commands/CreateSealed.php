<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Carbon\Carbon;
use App\Models\Departement;
use App\Models\Delegation;
use App\Models\SealedBadge;
use App\Models\Sealed;
use App\Models\Lot;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Log;

class CreateSealed extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sealed:create
                            {--delegation= : The delegation identifier (e.g., DR-SAN-PEDRO)}
                            {--year= : Year code in format YYYY (e.g., 2526 for 2025/26)}
                            {--start= : Starting sequence number}
                            {--end= : Ending sequence number}
                            {--progress-key= : Cache key for progress tracking}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create Sealeds with specified parameters';

    /**
     * Progress tracking key
     */
    protected $progressKey = null;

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
        $delegationId = $this->option('delegation');
        $year = $this->option('year');
        $startNumber = $this->option('start');
        $endNumber = $this->option('end');
        $this->progressKey = $this->option('progress-key');

        // Validate required parameters
        if (!$delegationId || !$year || !$startNumber || !$endNumber) {
            $this->updateProgress('error', 'Paramètres manquants. Usage: sealed:create --delegation=XX --year=XXXX --start=XXXXXX --end=XXXXXX');
            $this->error('Missing required parameters.');
            $this->info('Usage: php artisan sealed:create --delegation=DR-SAN-PEDRO --year=2526 --start=1 --end=100000');
            return 1;
        }

        // Validate year format (4 digits)
        if (!preg_match('/^\d{4}$/', $year)) {
            $this->updateProgress('error', 'Le format de l\'année doit être de 4 chiffres (ex: 2526 pour 2025/26)');
            $this->error('Year format must be 4 digits (e.g., 2526 for 2025/26)');
            return 1;
        }

        // Find delegation
        $delegation = Delegation::where('identifier', $delegationId)->first();
        if (!$delegation) {
            $this->updateProgress('error', "Délégation non trouvée: {$delegationId}");
            $this->error("Delegation not found: {$delegationId}");
            return 1;
        }

        $deptCode = str_pad($delegation->identifier, 2, '0', STR_PAD_LEFT);

        $startNumber = (int) $startNumber;
        $endNumber = (int) $endNumber;

        // Validate range
        if ($startNumber <= 0 || $endNumber <= 0 || $startNumber > $endNumber) {
            $this->updateProgress('error', 'Plage de séquence invalide. Le début doit être inférieur à la fin.');
            $this->error('Invalid sequence range. Start must be less than end.');
            return 1;
        }

        if ($endNumber > 99999999) {
            $this->updateProgress('error', 'Le numéro de séquence ne peut pas dépasser 99999999');
            $this->error('Sequence number cannot exceed 99999999');
            return 1;
        }

        // Check for overlapping sealeds
        $this->updateProgress('checking', 'Vérification des chevauchements avec les scellés existants...');
        $this->info('Checking for overlapping sealeds...');

        $overlaps = $this->checkOverlaps($deptCode, $year, $startNumber, $endNumber);
        if (!empty($overlaps)) {
            $overlapMsg = "Des scellés existent déjà dans la plage spécifiée:\n";
            foreach ($overlaps as $overlap) {
                $overlapMsg .= "  - Code: {$overlap['code']} (séquence: {$overlap['seq']})\n";
            }
            $this->updateProgress('error', $overlapMsg);
            $this->error('Overlapping sealeds found:');
            foreach ($overlaps as $overlap) {
                $this->error("  - Code: {$overlap['code']} (sequence: {$overlap['seq']})");
            }
            return 1;
        }

        $this->info("No overlaps found. Proceeding with creation...");
        $this->updateProgress('starting', 'Aucun chevauchement trouvé. Démarrage de la création...');

        // Scellés de la plage déjà créés à l'usage (voir SealedUsage) : ils ne
        // sont pas réinsérés mais rattachés au lot, en gardant leur statut USED.
        $adoptables = $this->adoptableCodes($deptCode, $year, $startNumber, $endNumber);
        $adoptedByBadge = [];
        $adopted = 0;

        // Create lot
        $lot = new Lot();
        $lot->number = Lot::count() + 1;
        $lot->num = $lot->number;
        $lot->type = 'BARCODE';
        $lot->delegation_id = $delegation->id;
        $lot->save();
        $lot_id = $lot->id;

        $prefix = $deptCode . $year;
        $totalToCreate = $endNumber - $startNumber + 1;

        $this->info("Creating sealed codes from {$prefix}" . str_pad($startNumber, 8, "0", STR_PAD_LEFT) . " to {$prefix}" . str_pad($endNumber, 8, "0", STR_PAD_LEFT));
        $this->info("Delegation: {$delegation->delegation_name}");
        $this->info("Department code: {$deptCode}");
        $this->info("Year code: {$year}");
        $this->info("Total codes to create: {$totalToCreate}");

        $this->updateProgress('creating', "Création de {$totalToCreate} scellés pour {$delegation->delegation_name}...", [
            'total' => $totalToCreate,
            'current' => 0,
            'percent' => 0,
            'delegation' => $delegation->delegation_name,
            'prefix' => $prefix,
        ]);

        $sealed_badge_id = null;
        $created = 0;
        $batchSize = 100;
        $sealedsBatch = [];

        DB::beginTransaction();

        try {
            for ($i = $startNumber; $i <= $endNumber; $i++) {
                // Create new badge every 100 codes
                if (($i - $startNumber) % 100 == 0) {
                    // Insert previous batch if exists
                    if (!empty($sealedsBatch)) {
                        Sealed::insert($sealedsBatch);
                        $sealedsBatch = [];
                    }

                    $sealed_badge = new SealedBadge;
                    $sealed_badge->created_at = Carbon::now();
                    $sealed_badge->updated_at = Carbon::now();
                    $sealed_badge->save();
                    $sealed_badge_id = $sealed_badge->id;
                }

                $paddedNumber = str_pad($i, 8, "0", STR_PAD_LEFT);
                $code = $prefix . $paddedNumber;

                if (isset($adoptables[$code])) {
                    // L'id du carnet est un objet Uuid (voir App\Models\Model) : inutilisable tel quel comme clé.
                    $adoptedByBadge[(string) $sealed_badge_id][] = $code;
                    $adopted++;
                } else {
                    $sealedsBatch[] = [
                        'id' => \Illuminate\Support\Str::uuid()->toString(),
                        'code' => $code,
                        'sealed_badge_id' => $sealed_badge_id,
                        'statut' => 'NO USED',
                        'lot_id' => $lot_id,
                        'created_at' => Carbon::now(),
                        'updated_at' => Carbon::now(),
                    ];

                    $created++;
                }

                $done = $created + $adopted;

                // Update progress every 1000 codes
                if ($done % 1000 == 0 || $i == $endNumber) {
                    $percent = round(($done / $totalToCreate) * 100, 1);
                    $this->info("Progress: {$done}/{$totalToCreate} ({$percent}%) - Last code: {$code}");
                    $this->updateProgress('creating', "Création en cours: {$done}/{$totalToCreate} ({$percent}%)", [
                        'total' => $totalToCreate,
                        'current' => $done,
                        'percent' => $percent,
                        'last_code' => $code,
                        'delegation' => $delegation->delegation_name,
                    ]);
                }
            }

            // Insert remaining batch
            if (!empty($sealedsBatch)) {
                Sealed::insert($sealedsBatch);
            }

            // Au plus 100 codes par carnet : on reste loin de la limite de
            // 2 100 paramètres de SQL Server.
            foreach ($adoptedByBadge as $badgeId => $codes) {
                Sealed::whereIn('code', $codes)
                    ->whereNotNull('auto_created_at')
                    ->whereNull('lot_id')
                    ->update(['lot_id' => $lot_id, 'sealed_badge_id' => $badgeId]);
            }

            DB::commit();

            $this->info("Successfully created {$created} sealed codes");
            if ($adopted > 0) {
                $this->info("Attached {$adopted} sealed codes already created on use");
            }
            $this->updateProgress('completed', "Création terminée! {$created} scellés créés, {$adopted} scellés créés à l'usage rattachés au lot.", [
                'total' => $totalToCreate,
                'current' => $created + $adopted,
                'percent' => 100,
                'delegation' => $delegation->delegation_name,
                'lot_id' => $lot_id,
                'lot_number' => $lot->number,
            ]);

            return 0;

        } catch (\Exception $e) {
            DB::rollBack();
            $errorMsg = "Erreur lors de la création: " . $e->getMessage();
            $this->error($errorMsg);
            $this->updateProgress('error', $errorMsg);
            Log::error('Sealed creation failed: ' . $e->getMessage());
            return 1;
        }
    }

    /**
     * Check for overlapping sealeds in the specified range
     *
     * Les scellés créés à l'usage et encore sans lot ne comptent pas : ils
     * attendent justement ce lot. Un scellé d'un lot existant, lui, bloque.
     */
    protected function checkOverlaps($deptCode, $year, $startNumber, $endNumber)
    {
        $prefix = $deptCode . $year;
        $overlaps = [];

        // Check if any codes in the range already exist
        $startCode = $prefix . str_pad($startNumber, 8, "0", STR_PAD_LEFT);
        $endCode = $prefix . str_pad($endNumber, 8, "0", STR_PAD_LEFT);

        $existingCodes = Sealed::where('code', '>=', $startCode)
            ->where('code', '<=', $endCode)
            ->where(function ($query) {
                $query->whereNull('auto_created_at')->orWhereNotNull('lot_id');
            })
            ->limit(10)
            ->pluck('code')
            ->toArray();

        foreach ($existingCodes as $code) {
            $seq = (int) substr($code, 6, 8);
            $overlaps[] = [
                'code' => $code,
                'seq' => $seq,
            ];
        }

        return $overlaps;
    }

    /**
     * Codes de la plage créés à l'usage et encore sans lot, en clés de tableau
     * pour un test d'appartenance en O(1) dans la boucle de création.
     */
    protected function adoptableCodes($deptCode, $year, $startNumber, $endNumber): array
    {
        $prefix = $deptCode . $year;

        return Sealed::where('code', '>=', $prefix . str_pad($startNumber, 8, "0", STR_PAD_LEFT))
            ->where('code', '<=', $prefix . str_pad($endNumber, 8, "0", STR_PAD_LEFT))
            ->whereNotNull('auto_created_at')
            ->whereNull('lot_id')
            ->pluck('code')
            ->flip()
            ->all();
    }

    /**
     * Update progress in cache for real-time tracking
     */
    protected function updateProgress($status, $message, $data = [])
    {
        if (!$this->progressKey) {
            return;
        }

        $progress = array_merge([
            'status' => $status,
            'message' => $message,
            'timestamp' => now()->toIso8601String(),
        ], $data);

        Cache::put($this->progressKey, $progress, now()->addHours(1));
    }
}
