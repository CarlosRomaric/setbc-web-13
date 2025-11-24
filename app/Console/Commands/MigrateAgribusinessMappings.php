<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\AgribusinessDelegationMapping;

class MigrateAgribusinessMappings extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'agribusiness:migrate-mappings
                            {--force : Force migration even if data already exists}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Migrate agribusiness delegation mappings from SealedArchiveController to database';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $this->info('Starting migration of agribusiness delegation mappings...');

        // Check if data already exists
        $existingCount = AgribusinessDelegationMapping::count();
        if ($existingCount > 0 && !$this->option('force')) {
            if (!$this->confirm("Database already contains {$existingCount} mappings. Do you want to replace them?")) {
                $this->info('Migration cancelled.');
                return 0;
            }
        }

        // Hardcoded data extracted from SealedArchiveController (as of 2025-11-24)
        $duekoue = [
            'A01100308', 'A01101208', 'A01101303', 'A01101308',
            'SC080019', 'SC080107', 'SC080243', 'SC080282', 'SC080407', 'SC080653',
            'SC080668', 'SC080671', 'SC080706', 'SC080762', 'SC080778', 'SC080798',
            'SC080847', 'SC080861', 'SC080872', 'SC080899', 'SC080943', 'SC080993',
            'SC080995', 'SC080998', 'SC081011', 'SC081021', 'SC081022', 'SC081036',
            'SC081095', 'SC081109', 'SC081207', 'SC081220', 'SC081222', 'SC081396',
            'SC081417', 'SC081427', 'SC081428', 'SC081430', 'SC081464', 'SC081506',
            'SC081530', 'SC081539', 'SC081557', 'SC081665', 'SC081669', 'SC081682',
            'SC081718', 'SC081723', 'SC081862', 'SC081882', 'SC081885', 'SC081929',
            'SC081947', 'SC081953', 'SC082124', 'SC082125', 'SC082126', 'SC082141',
            'SC082142', 'SC082143', 'SC082150', 'SC082350', 'SC082353', 'SC082359'
        ];

        $agboville = [
            'SC040018', 'SC040083', 'SC040184', 'SC040067', 'SC040242',
            'SC040321', 'SC040015', 'SC040311', 'SC040216', 'SC040023',
            'SC040177', 'SC040047', 'SC040181', 'SC040157', 'SC040318',
            'SC040187', 'SC040163', 'SC040269', 'SC040063'
        ];

        $soubre = [
            'SC120089', 'SC120095', 'SC120104'
        ];

        $this->info('Data to migrate:');
        $this->line('  - Duekoué: ' . count($duekoue) . ' agribusinesses');
        $this->line('  - Agboville: ' . count($agboville) . ' agribusinesses');
        $this->line('  - Soubré: ' . count($soubre) . ' agribusinesses');

        // Clear existing data
        $this->info('Clearing existing mappings...');
        AgribusinessDelegationMapping::truncate();

        // Insert data
        $bar = $this->output->createProgressBar(count($duekoue) + count($agboville) + count($soubre));
        $bar->start();

        // Duekoué
        foreach ($duekoue as $reference) {
            AgribusinessDelegationMapping::create([
                'agribusiness_reference' => $reference,
                'delegation_group' => 'duekoue',
            ]);
            $bar->advance();
        }

        // Agboville
        foreach ($agboville as $reference) {
            AgribusinessDelegationMapping::create([
                'agribusiness_reference' => $reference,
                'delegation_group' => 'agboville',
            ]);
            $bar->advance();
        }

        // Soubré
        foreach ($soubre as $reference) {
            AgribusinessDelegationMapping::create([
                'agribusiness_reference' => $reference,
                'delegation_group' => 'soubre',
            ]);
            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);

        // Verify
        $this->info('Verifying migration...');
        $duekoueCount = AgribusinessDelegationMapping::where('delegation_group', 'duekoue')->count();
        $agbovilleCount = AgribusinessDelegationMapping::where('delegation_group', 'agboville')->count();
        $soubreCount = AgribusinessDelegationMapping::where('delegation_group', 'soubre')->count();

        $this->table(
            ['Delegation', 'Count'],
            [
                ['Duekoué', $duekoueCount],
                ['Agboville', $agbovilleCount],
                ['Soubré', $soubreCount],
                ['TOTAL', $duekoueCount + $agbovilleCount + $soubreCount],
            ]
        );

        $this->info('Migration completed successfully!');

        return 0;
    }
}
