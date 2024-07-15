<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Farmer;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class UpdateKYCStatus extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'kyc:update';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Update KYC status for farmers from a CSV file';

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
        $filePath = storage_path('t_customers.csv');
        if (!file_exists($filePath)) {
            $this->error("File not found: $filePath");
            return 1;
        }

        $csvData = array_map('str_getcsv', file($filePath));
        $fail = 0;

        foreach ($csvData as $key => $row) {
            $row = explode(';', $row[0]);
            
            $validator = Validator::make($row, [
                '1' => 'required|string',
            ]);

            if ($validator->fails()) {
                Log::error('Invalid data in row: ' . implode(';', $row));
                continue;
            }

            try {
                $phone = str_replace('+225', '', $row[1]);
                $farmer = Farmer::where('phone', $phone)->first();
                
                if ($farmer) {
                    $farmer->kyc = 0;
                    $farmer->save();
                    $this->info("Updated KYC for phone: $phone");
                } else {
                    Log::warning("Farmer not found for phone: $phone");
                }
            } catch (\Exception $e) {
                $fail++;
                Log::error('Failed to update KYC for row: ' . implode(';', $row) . ' Error: ' . $e->getMessage());
            }
        }

        $this->info('KYC update completed.');
        if ($fail > 0) {
            $this->warn("$fail records failed to update.");
        }

        return 0;
    }
}