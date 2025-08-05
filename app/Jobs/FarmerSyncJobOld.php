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

        $existingFarmers = Farmer::whereIn('identifier', $identifiers)
            ->orWhereIn('phone', $phones)
            ->get()
            ->keyBy(fn($farmer) => $farmer->identifier . '|' . $farmer->phone);

        $delegation = Delegation::where('id', $this->user->agribusiness->delegation_id)->first();

        DB::transaction(function () use ($existingFarmers, $delegation) {
            $newFarmers = [];
            $toInsert = [];
            $toUpdate = [];
            $syncRecords = [];

            foreach ($this->farmers as $farmerData) {
                $this->processFarmer(
                    $farmerData,
                    $existingFarmers,
                    $delegation,
                    $toInsert,
                    $toUpdate,
                    $syncRecords,
                    $newFarmers
                );
            }

            // Exécution des opérations en base
            if (!empty($toInsert)) {
                DB::table('farmers')->insert($toInsert);
            }

            foreach ($toUpdate as $data) {
                Farmer::where('id', $data['id'])->update($data);
            }

            if (!empty($syncRecords)) {
                DB::table('farmer_syncs')->insert($syncRecords);
                Log::info("inside if stament of farmer sycRecords");
            }

            // Envoi des SMS pour les nouveaux farmers
            $this->sendRegistrationSms($newFarmers);
        });
    }

    protected function processFarmer(
        $farmerData,
        $existingFarmers,
        $delegation,
        &$toInsert,
        &$toUpdate,
        &$syncRecords,
        &$newFarmers
    ) {
        $key = $farmerData['identifier'] . '|' . $farmerData['phone'];

        try {
            if ($existingFarmers->has($key)) {
                $farmer = $existingFarmers[$key];
                $toUpdate[] = [
                    'id' => $farmer->id,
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
                    'farmer_id' => $farmer->id,
                    'action' => 'updated',
                    'synced_at' => now()
                ];
            } else {
                //                $farmerId = Str::uuid();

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
            }
        } catch (\Exception $e) {
            Log::error("Erreur sync farmer {$farmerData['identifier']} : " . $e->getMessage());
        }
    }

    public function sendRegistrationSms($newFarmers)
    {
        foreach ($newFarmers as $farmer) {
            try {
                // Détermine les numéros à utiliser selon l'environnement

                $numbers = array_map(
                    fn($n) => preg_replace('/[^0-9]/', '', $n),
                    array_filter([$farmer['phone'], $farmer['other_phone'] ?? null, '0778546246'])
                );
                $addresses = array_unique($numbers);

                $content = "Bonjour {$farmer['firstname']}, votre enregistrement a été effectué avec succès. " .
                    "Coopérative: {$this->user->agribusiness->name}\n" .
                    "Délégué: {$this->user->firstname} {$this->user->lastname}\n" .
                    "Matricule: {$farmer['identifier']}\n";

                // Envoi du SMS via le job dédié
                SendSmsJob::dispatch($addresses, $content)->onQueue('sms');
            } catch (\Exception $e) {
                Log::error("Erreur envoi SMS pour {$farmer['phone']} : " . $e->getMessage());
            }
        }
    }
}
