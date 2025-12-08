<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\AgribusinessDelegationMapping;
use App\Models\AgribusinessSealedRange;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\DB;

class ImportSealedRanges extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sealed-ranges:import {file=coop_sealed_data.json}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Import sealed ranges from JSON file and create agribusiness delegation mappings if needed';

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
        $fileName = $this->argument('file');
        $filePath = base_path($fileName);

        // Check if file exists
        if (!File::exists($filePath)) {
            $this->error("File not found: {$filePath}");
            return 1;
        }

        $this->info("Reading file: {$fileName}");

        // Read and decode JSON file
        $jsonContent = File::get($filePath);
        $data = json_decode($jsonContent, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->error('Invalid JSON format: ' . json_last_error_msg());
            return 1;
        }

        if (!is_array($data) || empty($data)) {
            $this->error('JSON file is empty or invalid structure');
            return 1;
        }

        $this->info('Found ' . count($data) . ' agribusiness entries to process');
        $this->newLine();

        $stats = [
            'total' => count($data),
            'mappings_created' => 0,
            'mappings_existing' => 0,
            'ranges_created' => 0,
            'ranges_skipped' => 0,
            'errors' => 0,
        ];

        $progressBar = $this->output->createProgressBar(count($data));
        $progressBar->start();

        DB::beginTransaction();

        try {
            foreach ($data as $entry) {
                $reference = $entry['reference'] ?? null;
                $delegation = $entry['delegation'] ?? null;
                $ranges = $entry['ranges'] ?? [];

                if (!$reference || !$delegation) {
                    $stats['errors']++;
                    $progressBar->advance();
                    continue;
                }

                // Check if mapping exists
                $mapping = AgribusinessDelegationMapping::where('agribusiness_reference', $reference)
                    ->where('delegation_group', $delegation)
                    ->first();

                if (!$mapping) {
                    // Create new mapping
                    $mapping = AgribusinessDelegationMapping::create([
                        'agribusiness_reference' => $reference,
                        'delegation_group' => $delegation,
                    ]);
                    $stats['mappings_created']++;
                } else {
                    $stats['mappings_existing']++;
                }

                // Process ranges
                foreach ($ranges as $range) {
                    $startRange = $range['start_range'] ?? null;
                    $endRange = $range['end_range'] ?? null;

                    if (!$startRange || !$endRange) {
                        $stats['errors']++;
                        continue;
                    }

                    // Check if this exact range already exists
                    $existingRange = AgribusinessSealedRange::where('agribusiness_delegation_mapping_id', $mapping->id)
                        ->where('start_range', $startRange)
                        ->where('end_range', $endRange)
                        ->first();

                    if ($existingRange) {
                        $stats['ranges_skipped']++;
                        continue;
                    }

                    // Create new range
                    AgribusinessSealedRange::create([
                        'agribusiness_delegation_mapping_id' => $mapping->id,
                        'start_range' => $startRange,
                        'end_range' => $endRange,
                    ]);
                    $stats['ranges_created']++;
                }

                $progressBar->advance();
            }

            DB::commit();

            $progressBar->finish();
            $this->newLine(2);

            // Display results
            $this->info('Import completed successfully!');
            $this->newLine();
            $this->table(
                ['Metric', 'Count'],
                [
                    ['Total Entries Processed', $stats['total']],
                    ['Mappings Created', $stats['mappings_created']],
                    ['Mappings Already Existing', $stats['mappings_existing']],
                    ['Sealed Ranges Created', $stats['ranges_created']],
                    ['Sealed Ranges Skipped (duplicates)', $stats['ranges_skipped']],
                    ['Errors', $stats['errors']],
                ]
            );

            return 0;
        } catch (\Exception $e) {
            DB::rollBack();
            $progressBar->finish();
            $this->newLine(2);
            $this->error('Import failed: ' . $e->getMessage());
            $this->error('Stack trace: ' . $e->getTraceAsString());
            return 1;
        }
    }
}
