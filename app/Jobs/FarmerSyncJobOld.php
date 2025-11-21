<?php

namespace App\Jobs;

use App\Models\Farmer;
use App\Models\Delegation;
use App\Jobs\SendSmsJob;
use Illuminate\Support\Str;
use Illuminate\Bus\Queueable;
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
        $identifiers = collect($this->farmers)->pluck('identifier')->toArray();
        $phones = collect($this->farmers)->pluck('phone')->toArray();
        $otherPhones = collect($this->farmers)->pluck('other_phone')->filter()->toArray();

        // Vérification de l'unicité des numéros de téléphone
        $existingPhoneNumbers = Farmer::whereIn('phone', $phones)
            ->orWhereIn('other_phone', $phones)
            ->orWhereIn('phone', $otherPhones)
            ->orWhereIn('other_phone', $otherPhones)
            ->get()
            ->keyBy(fn($farmer) => $farmer->phone . '|' . $farmer->other_phone);

        $delegation = Delegation::where('id', $this->user->agribusiness->delegation_id)->first();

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

            // Exécution des opérations en base - chunk to avoid SQL Server 2100 parameter limit
            if (!empty($toInsert)) {
                foreach (array_chunk($toInsert, 100) as $chunk) {
                    DB::table('farmers')->insert($chunk);
                }
            }

            foreach ($toUpdate as $data) {
                Farmer::where('id', $data['id'])->update($data);
            }

            if (!empty($syncRecords)) {
                foreach (array_chunk($syncRecords, 400) as $chunk) {
                    DB::table('farmer_syncs')->insert($chunk);
                }
                Log::info("inside if stament of farmer sycRecords");
            }

            // Envoi des SMS pour les nouveaux farmers
            $this->sendRegistrationSms($newFarmers);
        });
    }

    protected function processFarmer(
        $farmerData,
        $existingPhoneNumbers,
        $delegation,
        &$toInsert,
        &$toUpdate,
        &$syncRecords,
        &$newFarmers
    ) {
        $phoneKey = $farmerData['phone'] . '|' . ($farmerData['other_phone'] ?? '');
        $otherPhoneKey = ($farmerData['other_phone'] ?? '') . '|' . $farmerData['phone'];

        try {
            // Vérifie si le numéro existe déjà
            if ($existingPhoneNumbers->has($phoneKey) || $existingPhoneNumbers->has($otherPhoneKey)) {
                Log::warning("Numéro de téléphone déjà existant pour le farmer: " . $farmerData['identifier']);
                return;
            }

            // Vérifie si l'identifiant existe déjà
            $existingFarmer = Farmer::where('identifier', $farmerData['identifier'])->first();

            if ($existingFarmer) {
                $toUpdate[] = [
                    'id' => $existingFarmer->id,
                    'numPieceIdentite' => $farmerData['numPieceIdentite'] ?? null,
                    'lastname' => $farmerData['lastname'],
                    'firstname' => $farmerData['firstname'],
                    'phone' => $farmerData['phone'],
                    'other_phone' => $farmerData['other_phone'],
                    'residence' => $farmerData['residence'],
                    'departement' => $this->user->departement,
                    'delegation' => $delegation ? $delegation->delegation_name : '',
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

                // Ajoute les nouveaux numéros à la liste des existants
                $existingPhoneNumbers->put($phoneKey, true);
            } else {
                $farmerId = $farmerData['identifier'];
                $farmer = [
                    'id' => $farmerId,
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
                    'delegation' => $delegation ? $delegation->delegation_name : '',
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
                    'farmer_id' => $farmerId,
                    'action' => 'created',
                    'synced_at' => now()
                ];

                // Ajoute les nouveaux numéros à la liste des existants
                $existingPhoneNumbers->put($phoneKey, true);
            }
        } catch (\Exception $e) {
            Log::error("Erreur sync farmer {$farmerData['identifier']} : " . $e->getMessage());
        }
    }

    public function sendRegistrationSms($newFarmers)
    {
        foreach ($newFarmers as $farmer) {
            try {
                $numbers = array_map(
                    fn($n) => preg_replace('/[^0-9]/', '', $n),
                    array_filter([$farmer['phone'], $farmer['other_phone'] ?? null, '0778546246'])
                );
                $addresses = array_unique($numbers);

                $content = "Bonjour {$farmer['firstname']}, votre enregistrement a été effectué avec succès. " .
                    "Coopérative: {$this->user->agribusiness->name}\n" .
                    "Délégué: {$this->user->firstname} {$this->user->lastname}\n" .
                    "Matricule: {$farmer['identifier']}\n";

                SendSmsJob::dispatch($addresses, $content)->onQueue('sms');
            } catch (\Exception $e) {
                Log::error("Erreur envoi SMS pour {$farmer['phone']} : " . $e->getMessage());
            }
        }
    }
}
