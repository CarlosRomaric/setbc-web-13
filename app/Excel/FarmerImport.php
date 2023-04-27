<?php


namespace App\Excel;


use App\Mail\FarmerImportedMail;
use App\Models\Delegation;
use App\Models\Farmer;
use App\Utilities\IvoryCoastNewNumberingPlan;
use Exception;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Events\AfterImport;
use Maatwebsite\Excel\Events\ImportFailed;

class FarmerImport implements ToCollection, WithChunkReading, ShouldQueue
{

    public $inserted = [];
    public $errors = [];

    public function chunkSize(): int
    {
        return 100;
    }

    public function collection(Collection $collection)
    {
        $this->store($collection);
    }

    private function store($collection)
    {
        foreach ($collection as $key => $item) {

            if ($key != 0) {

                Log::debug(json_encode($collection));

                if (!in_array($item[7], $this->inserted) && count(array_filter($this->errors, fn ($error) => $error['matricule'] === $item[7])) < 1) {
                    try {

                        $firstName = $item[0];
                        $lastName = $item[1];
                        $phone = (new IvoryCoastNewNumberingPlan())->convertNumber($item[2]);
                        $birthDay = $item[3];
                        $residence = $item[4];
                        $username = $item[5];
                        $gender = $item[6];
                        $matricule = $item[7];
                        $matriculeFixed = $item[8];
                        $locality = $item[9];

                        $delegation = Delegation::query()->where('identifier', '=', substr($item[13], 0, 2))->first();
                        $department = $item[14];

                        Farmer::updateOrCreate(['identifier' => $matricule], [
                            'identifier'        => $matricule,
                            'civility'          => $gender,
                            'firstname'         => $firstName,
                            'lastname'          => $lastName,
                            'phone'             => $phone,
                            'other_phone'       => null,
                            'birthday'          => $birthDay ? date('Y-m-d', strtotime($birthDay)) : null,
                            'residence'         => $residence,
                            'sub_prefecture'    => null,
                            'departement'       => $department,
                            'delegation'        => $delegation ? $delegation->delegation_name : null,
                        ]);

                        array_push($this->inserted, $matricule);

                    } catch (Exception $e) {
                        array_push($this->errors, [
                            'matricule' => $item[7],
                            'message' => $e->getMessage()
                        ]);

                        $this->store($collection);
                    }
                }
            }
        }
    }

    public function registerEvents(): array
    {
        return [
            ImportFailed::class => function(ImportFailed $event) {
                Mail::to('ekjd06@yahoo.fr')
                    ->cc('diabate.ci@gmail.com')
                    ->send(new FarmerImportedMail($this->inserted, $this->errors));
            },
            AfterImport::class => function(AfterImport $event) {
                Mail::to('ekjd06@yahoo.fr')
                    ->cc('diabate.ci@gmail.com')
                    ->send(new FarmerImportedMail($this->inserted, $this->errors));
            }
        ];
    }
}
