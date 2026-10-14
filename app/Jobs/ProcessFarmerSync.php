<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Models\Farmer;
use App\Models\Delegation;
use App\Models\FarmerSyncJob;
use Log;

class ProcessFarmerSync implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 3600; // 1 hour timeout per chunk
    public $tries = 3;

    protected $filePath;
    protected $offset;
    protected $limit;
    protected $syncJobId;

    /**
     * Create a new job instance.
     *
     * @param string $filePath
     * @param int $offset
     * @param int $limit
     * @param int $syncJobId
     */
    public function __construct($filePath, $offset, $limit, $syncJobId)
    {
        $this->filePath = $filePath;
        $this->offset = $offset;
        $this->limit = $limit;
        $this->syncJobId = $syncJobId;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $syncJob = FarmerSyncJob::find($this->syncJobId);

        if (!$syncJob) {
            Log::error("Sync job {$this->syncJobId} not found");
            return;
        }

        try {
            $delegations = Delegation::all()->pluck('delegation_name', 'identifier')->toArray();

            if (!file_exists($this->filePath)) {
                throw new \Exception("File not found: {$this->filePath}");
            }

            $file = fopen($this->filePath, 'r');
            if ($file === false) {
                throw new \Exception("Unable to open file: {$this->filePath}");
            }

            // Get the header row
            $header = fgetcsv($file, 1000, ';');
            if ($header === false) {
                fclose($file);
                throw new \Exception("Unable to read header row");
            }

            // Skip to the offset position
            $currentLine = 0;
            while ($currentLine < $this->offset && fgetcsv($file, 1000, ';') !== false) {
                $currentLine++;
            }

            $processed = 0;
            $successful = 0;
            $failed = 0;
            $errors = [];

            // Process the specified number of rows
            while ($processed < $this->limit && ($data = fgetcsv($file, 1000, ';')) !== false) {
                $row = array_combine($header, $data);
                if ($row === false) {
                    $failed++;
                    $errors[] = "Error combining header and data at line " . ($this->offset + $processed);
                    $processed++;
                    continue;
                }

                $rowObject = (object) $row;

                try {
                    $this->processFarmerRow($rowObject, $delegations);
                    $successful++;
                } catch (\Illuminate\Database\QueryException $e) {
                    $failed++;
                    $errors[] = "DB Error at line " . ($this->offset + $processed) . ": " . $e->getMessage();
                } catch (\Carbon\Exceptions\InvalidFormatException $e) {
                    $failed++;
                    $errors[] = "Date format error at line " . ($this->offset + $processed) . ": " . $rowObject->birth_date;
                } catch (\Exception $e) {
                    $failed++;
                    $errors[] = "Error at line " . ($this->offset + $processed) . ": " . $e->getMessage();
                }

                $processed++;
            }

            fclose($file);

            // Update sync job progress
            $syncJob->increment('processed_rows', $successful);
            $syncJob->increment('failed_rows', $failed);

            if (!empty($errors)) {
                $currentErrors = $syncJob->errors ? json_decode($syncJob->errors, true) : [];
                $currentErrors = array_merge($currentErrors, array_slice($errors, 0, 100)); // Limit errors stored
                $syncJob->errors = json_encode($currentErrors);
                $syncJob->save();
            }

            // Check if this was the last chunk
            if ($syncJob->processed_rows + $syncJob->failed_rows >= $syncJob->total_rows) {
                $syncJob->status = 'completed';
                $syncJob->completed_at = now();
                $syncJob->save();
            }

            Log::info("Processed chunk: offset={$this->offset}, limit={$this->limit}, successful={$successful}, failed={$failed}");

        } catch (\Exception $e) {
            Log::error("Error processing farmer sync chunk: " . $e->getMessage());
            $syncJob->status = 'failed';
            $syncJob->errors = json_encode(['error' => $e->getMessage()]);
            $syncJob->save();
            throw $e;
        }
    }

    /**
     * Process a single farmer row
     *
     * @param object $rowObject
     * @param array $delegations
     * @return void
     */
    protected function processFarmerRow($rowObject, $delegations)
    {
        $farmer = Farmer::where('identifier', $rowObject->matricule)->first();

        if ($farmer === null) {
            $farmer = new Farmer();
            $farmer->identifier = $rowObject->matricule;
            $farmer->lastname = $rowObject->lastname;
            $farmer->firstname = $rowObject->firstname;
            $farmer->phone = preg_replace('/^\+225/', '', $rowObject->mobile_phone);

            // Skip if phone starts with 99
            if (substr($farmer->phone, 0, 2) == '99') {
                Log::info("Skipped farmer with phone starting with 99: " . json_encode($farmer->toArray()));
                return;
            }

            $farmer->civility = $rowObject->person_gender_code;

            if ($rowObject->birth_date != '1') {
                if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $rowObject->birth_date)) {
                    $dateParts = explode('/', $rowObject->birth_date);
                    $farmer->birthday = $dateParts[2] . '-' . $dateParts[1] . '-' . $dateParts[0];
                } else {
                    $farmer->birthday = $rowObject->birth_date;
                }
            }

            $farmer->residence = $rowObject->residence;

            $delegationKey = substr($rowObject->matricule, 0, 2);
            if ($delegationKey == 15) {
                $delegationKey = 10;
            }
            $farmer->delegation = $delegations[$delegationKey] ?? null;
            $farmer->departement = $delegations[$delegationKey] ?? null;

            if (!is_null($rowObject->customer_group_id)) {
                $farmer->kyc = $rowObject->customer_group_id == 1 ? 1 : 0;
            } else {
                if ($rowObject->is_verified == 0) {
                    $farmer->kyc = 0;
                } elseif ($rowObject->is_verified == 1) {
                    $farmer->kyc = 1;
                } elseif (is_null($rowObject->is_verified)) {
                    $farmer->kyc = -1;
                }
            }

            $farmer->save();
        } else {
            if (!is_null($rowObject->customer_group_id)) {
                $farmer->kyc = $rowObject->customer_group_id == 1 ? 1 : 0;
            } else {
                if ($rowObject->is_verified == 0) {
                    $farmer->kyc = 0;
                } elseif ($rowObject->is_verified == 1) {
                    $farmer->kyc = 1;
                } elseif (is_null($rowObject->is_verified)) {
                    $farmer->kyc = -1;
                }
            }

            $farmer->save();
        }
    }

    /**
     * Handle a job failure.
     *
     * @param  \Throwable  $exception
     * @return void
     */
    public function failed(\Throwable $exception)
    {
        $syncJob = FarmerSyncJob::find($this->syncJobId);
        if ($syncJob) {
            $syncJob->status = 'failed';
            $syncJob->errors = json_encode(['error' => $exception->getMessage()]);
            $syncJob->save();
        }
    }
}
