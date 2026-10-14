<?php

namespace App\Jobs;

use App\Models\Farmer;
use App\Models\Delegation;
use Illuminate\Bus\Queueable;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

class FarmerSyncJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $farmers;
    protected $user;

    public function __construct(array $farmers, $user)
    {
        $this->farmers = $farmers;
        $this->user = $user;
    }

    public function handle()
    {
        $existingPhoneNumbers = $this->getAllExistingPhoneNumbers();
        $delegation = Delegation::where('id', $this->user->agribusiness->delegation_id)->first();
        if (!$delegation) {
            throw new \RuntimeException("Cooperative {$this->user->agribusiness_id} sans delegation regionale : synchronisation refusee");
        }

        DB::transaction(function () use ($existingPhoneNumbers, $delegation) {
            $newFarmers = [];
            $toInsert = [];
            $toUpdate = [];
            $syncRecords = [];

            foreach ($this->farmers as $farmerData) {
                $this->processFarmer(
                    $farmerData,
                    $existingPhoneNumbers,
                    $delegation,
                    $toInsert,
                    $toUpdate,
                    $syncRecords,
                    $newFarmers
                );
            }

            // Mass insert new farmers - chunk to avoid SQL Server 2100 parameter limit
            // Each farmer has 16 fields, so 2100 / 16 = 131 farmers max per batch
            if (!empty($toInsert)) {
                foreach (array_chunk($toInsert, 100) as $chunk) {
                    Farmer::insert($chunk);
                }
            }

            // Mass update existing farmers
            foreach ($toUpdate as $data) {
                Farmer::where('id', $data['id'])->update($data);
            }

            // Log sync operations - chunk to avoid SQL Server 2100 parameter limit
            // Each sync record has 5 fields, so 2100 / 5 = 420 records max per batch
            if (!empty($syncRecords)) {
                foreach (array_chunk($syncRecords, 400) as $chunk) {
                    DB::table('farmer_syncs')->insert($chunk);
                }
            }

            // Send SMS to new farmers
            $this->sendRegistrationSms($newFarmers);
        });
    }

    protected function getAllExistingPhoneNumbers(): array
    {
        $allPhones = array_merge(
            array_column($this->farmers, 'phone'),
            array_filter(array_column($this->farmers, 'other_phone'))
        );

        return Farmer::whereIn('phone', $allPhones)
            ->orWhereIn('other_phone', $allPhones)
            ->get()
            ->flatMap(fn($farmer) => [
                $farmer->phone,
                $farmer->other_phone
            ])
            ->filter()
            ->unique()
            ->values()
            ->toArray();
    }

    protected function processFarmer(
        $farmerData,
        &$existingPhoneNumbers,
        $delegation,
        &$toInsert,
        &$toUpdate,
        &$syncRecords,
        &$newFarmers
    ) {
        try {
            $currentNumbers = array_filter([
                $farmerData['phone'],
                $farmerData['other_phone'] ?? null
            ]);

            // Check for duplicate numbers
            if (count(array_intersect($existingPhoneNumbers, $currentNumbers)) > 0) {
                Log::warning("Le producteur existe déjà: " . $farmerData['identifier']);
                return;
            }

            $existingFarmer = Farmer::where('identifier', $farmerData['identifier'])->first();

            if ($existingFarmer) {
                $this->handleExistingFarmer(
                    $existingFarmer,
                    $farmerData,
                    $delegation,
                    $toUpdate,
                    $syncRecords
                );
            } else {
                $this->handleNewFarmer(
                    $farmerData,
                    $delegation,
                    $toInsert,
                    $syncRecords,
                    $newFarmers
                );
            }

            // Add new numbers to the existing list
            $existingPhoneNumbers = array_merge($existingPhoneNumbers, $currentNumbers);
            $existingPhoneNumbers = array_unique($existingPhoneNumbers);
        } catch (\Exception $e) {
            Log::error("Error syncing farmer {$farmerData['identifier']}: " . $e->getMessage());
        }
    }

    protected function handleExistingFarmer(
        $existingFarmer,
        $farmerData,
        $delegation,
        &$toUpdate,
        &$syncRecords
    ) {
        $toUpdate[] = [
            'id' => $existingFarmer->id,
            'numPieceIdentite' => $farmerData['numPieceIdentite'] ?? null,
            'lastname' => $farmerData['lastname'],
            'firstname' => $farmerData['firstname'],
            'phone' => $farmerData['phone'],
            'other_phone' => $farmerData['other_phone'] ?? null,
            'residence' => $farmerData['residence'],
            'departement' => $this->user->departement,
            'delegation' => $delegation->delegation_name,
            'agribusiness_id' => $this->user->agribusiness_id,
            'birth_place' => $farmerData['birth_place'],
            'birthday' => $farmerData['birthday'],
            'kyc' => "-2",
            'updated_at' => now(),
        ];

        $syncRecords[] = [
            'id' => Str::uuid(),
            'user_id' => $this->user->id,
            'farmer_id' => $existingFarmer->id,
            'action' => 'updated',
            'synced_at' => now()
        ];
    }

    protected function handleNewFarmer(
        $farmerData,
        $delegation,
        &$toInsert,
        &$syncRecords,
        &$newFarmers
    ) {
        $farmer = [
            'id' => $farmerData['identifier'],
            'identifier' => $farmerData['identifier'],
            'numPieceIdentite' => $farmerData['numPieceIdentite'] ?? null,
            'lastname' => $farmerData['lastname'],
            'firstname' => $farmerData['firstname'],
            'phone' => $farmerData['phone'],
            'other_phone' => $farmerData['other_phone'] ?? null,
            'residence' => $farmerData['residence'],
            'birthday' => $farmerData['birthday'],
            'birth_place' => $farmerData['birth_place'],
            'departement' => $this->user->departement,
            'delegation' => $delegation->delegation_name,
            'agribusiness_id' => $this->user->agribusiness_id,
            'kyc' => "-2",
            'created_at' => now(),
            'updated_at' => now(),
        ];

        $toInsert[] = $farmer;
        $newFarmers[] = $farmer;

        $syncRecords[] = [
            'id' => Str::uuid(),
            'user_id' => $this->user->id,
            'farmer_id' => $farmerData['identifier'],
            'action' => 'created',
            'synced_at' => now()
        ];
    }

    public function sendRegistrationSms($newFarmers)
    {
        foreach ($newFarmers as $farmer) {
            try {
                $numbers = array_map(
                    fn($n) => preg_replace('/[^0-9]/', '', $n),
                    array_filter([$farmer['phone'], $farmer['other_phone'] ?? null])
                );

                $content = "Bonjour {$farmer['firstname']}, votre enregistrement a été effectué avec succès. " .
                    "Coopérative: {$this->user->agribusiness->name}\n" .
                    "Délégué: {$this->user->firstname} {$this->user->lastname}\n" .
                    "Matricule: {$farmer['identifier']}\n";

                SendSmsJob::dispatch($numbers, $content)->onQueue('sms');
            } catch (\Exception $e) {
                Log::error("SMS sending failed for {$farmer['phone']}: " . $e->getMessage());
            }
        }
    }
}
