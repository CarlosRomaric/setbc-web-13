<?php

namespace App\Jobs;

use App\Models\Farmer;
use App\Models\Delegation;
use Illuminate\Support\Str;
use Illuminate\Bus\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Contracts\Queue\ShouldBeUnique;

class FarmerSyncJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $farmers;
    protected $user;


    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(array $farmers, $user)
    {
        $this->farmers = $farmers;
        $this->user = $user;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $identifiers = collect($this->farmers)->pluck('identifier')->toArray();
        $phones = collect($this->farmers)->pluck('phone')->toArray();

        $existingFarmers = Farmer::whereIn('identifier', $identifiers)
            ->orWhereIn('phone', $phones)
            ->get()
            ->keyBy(fn($farmer) => $farmer->identifier . '|' . $farmer->phone);

        $delegation = Delegation::where('id', $this->user->agribusiness->delegation_id)->first();

        $toInsert = [];
        $toUpdate = [];
        $syncRecords = [];

        foreach ($this->farmers as $farmerData) {
            $key = $farmerData['identifier'] . '|' . $farmerData['phone'];

            try {


                if (!$delegation) {
                    $delegation = '';
                }

                if ($existingFarmers->has($key)) {
                    $farmer = $existingFarmers[$key];
                    $toUpdate[] = [
                        'id' => $farmer->id,
                        'lastname' => $farmerData['lastname'],
                        'firstname' => $farmerData['firstname'],
                        'phone' => $farmerData['phone'],
                        'other_phone' => $farmerData['other_phone'] ?? null,
                        'residence' => $farmerData['residence'],
                        'departement' => $this->user->departement,
                        'delegation' => (!empty($delegation)) ? $delegation->delegation_name : '',
                        'agribusiness_id' => $this->user->agribusiness_id,
                        'kyc' => "-2",
                        'birth_place' => $this->user->id,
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
                    $farmerId = Str::uuid();
                    $toInsert[] = [
                        'id' => $farmerId,
                        'identifier' => $farmerData['identifier'],
                        'lastname' => $farmerData['lastname'],
                        'firstname' => $farmerData['firstname'],
                        'phone' => $farmerData['phone'],
                        'other_phone' => $farmerData['other_phone'] ?? null,
                        'residence' => $farmerData['residence'],
                        'departement' => $this->user->departement,
                        'delegation' => (!empty($delegation)) ? $delegation->delegation_name : '',
                        'agribusiness_id' => $this->user->agribusiness_id,
                        'kyc' => "-2",
                        'birth_place' => $this->user->id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];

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

        DB::transaction(function () use ($toInsert, $toUpdate, $syncRecords) {
            if (!empty($toInsert)) {
                DB::table('farmers')->insert($toInsert);
            }

            foreach ($toUpdate as $data) {
                Farmer::where('id', $data['id'])->update($data);
            }

            if (!empty($syncRecords)) {
                DB::table('farmer_syncs')->insert($syncRecords);
            }
        });
    }
}
