<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\Year;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Mail;
use Illuminate\Database\Eloquent\Builder;

class ExportYearDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryYear;
    public $email;
    public $filename;
    public $userId;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($email, $filename, $userId)
    {

        $this->email = $email;
        $this->filename = $filename;
        $this->userId = $userId;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    /*
    public function handle()
    {
        $user = User::find($this->userId);
        $data = [];

        $this->query()->chunk(100, function ($yearsChunk) use (&$data, $user) {
            foreach ($yearsChunk as $row) {
                $state = match ($row->state) {
                    1 => 'En cours',
                    3 => 'Clôturé',
                    default => "En attende d'activation"
                };

                $start = date('d-m-Y', strtotime($row->year_start_at));
                $end = date('d-m-Y', strtotime($row->year_end_at));

                $dataQuantityAttentue = 0;

                if ($user->isAdmin() || $user->isDeveloper() || $user->isPanelysAgent()) {
                    foreach ($row->quotaFarmers()->get() as $quota_farmer) {
                        $dataQuantityAttentue += $quota_farmer->quota;
                    }
                } elseif (!is_null($user->agribusiness)) {
                    foreach ($user->agribusiness->farmers()->get() as $farmer) {
                        $dataQuantityAttentue += $farmer->QuotaFarmers->where('year_id', $row->id)->first()->quota ?? 0;
                    }
                }

                if ($user->isAdmin() || $user->isDeveloper() || $user->isPanelysAgent()) {
                    $dataQuantityAchete = $row->purchases->reduce(function ($total, $purchase) {
                        return $total + $purchase->purchaseItems->sum('weight');
                    }, 0);
                } elseif ($user->type == 'DELEGATION') {
                    $dataQuantityAchete = $user->delegation->agribusiness->reduce(function ($total, $agribusiness) use ($row) {
                        return $total + $agribusiness->users->reduce(function ($total, $users) use ($row) {
                            return $total + $users->purchases()->where('year_id', $row->id)->get()->reduce(function ($total, $purchase) {
                                return $total + $purchase->purchaseItems->sum('weight');
                            }, 0);
                        }, 0);
                    }, 0);
                } else {
                    $dataQuantityAchete = $user->agribusiness->users->reduce(function ($total, $users) use ($row) {
                        return $total + $users->purchases()->where('year_id', $row->id)->get()->reduce(function ($total, $purchase) {
                            return $total + $purchase->purchaseItems->sum('weight');
                        }, 0);
                    }, 0);
                }

                $data[] = [
                    'Produit' => $row->speculation->speculation_name ?? '',
                    'Campagne' => $row->name . ' ' . $row->type . ' - ' . $state,
                    'Période' => 'Du ' . $start . ' - Au ' . $end,
                    'Quantité attendue (KG)' => format_double($dataQuantityAttentue),
                    'Quantitée achetée (KG)' => format_double($dataQuantityAchete),
                    'Prix bord champ' => $row->price,
                ];
            }
        });

        if (empty($data)) {
            $data[] = [
                'Produit' => '',
                'Campagne' => '',
                'Période' => '',
                'Quantité attendue (KG)' => '',
                'Quantitée achetée (KG)' => '',
                'Prix bord champ' => ''
            ];
        }

        $filePath = Excel::raw(new ExportExcel($data), \Maatwebsite\Excel\Excel::XLSX);

        Mail::send([], [], function ($message) use ($filePath) {
            $message->to([$this->email])
                ->subject('SETBC | Extraction en excel Cooperative')
                ->attachData($filePath, $this->filename . '.xlsx', [
                    'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ]);
        });
    }
    */

    public function handle()
    {
        $user = User::with([
            'agribusiness.farmers.QuotaFarmers',
            'agribusiness.users.purchases.purchaseItems',
            'delegation.agribusiness.users.purchases.purchaseItems'
        ])->find($this->userId);

        // Préparation éventuelle hors boucle
        $agribusinessFarmers = $user->agribusiness?->farmers ?? collect();
        $agribusinessUsers = $user->agribusiness?->users ?? collect();
        $delegationAgribusinesses = $user->delegation?->agribusiness ?? collect();

        $data = [];

        $this->query()
            ->with([
                'speculation',
                'quotaFarmers',
                'purchases.purchaseItems',
            ])
            ->chunk(100, function ($yearsChunk) use (&$data, $user, $agribusinessFarmers, $agribusinessUsers, $delegationAgribusinesses) {
                foreach ($yearsChunk as $row) {
                    $state = match ($row->state) {
                        1 => 'En cours',
                        3 => 'Clôturé',
                        default => "En attende d'activation"
                    };

                    $start = date('d-m-Y', strtotime($row->year_start_at));
                    $end = date('d-m-Y', strtotime($row->year_end_at));

                    // 💡 Quantité attendue
                    $dataQuantityAttentue = match (true) {
                        $user->isAdmin(), $user->isDeveloper(), $user->isPanelysAgent() =>
                        $row->quotaFarmers->sum('quota'),

                        $user->agribusiness !== null =>
                        $agribusinessFarmers
                            ->flatMap(fn($farmer) => $farmer->QuotaFarmers->where('year_id', $row->id))
                            ->sum('quota'),

                        default => 0,
                    };

                    // 💡 Quantité achetée
                    $dataQuantityAchete = match (true) {
                        $user->isAdmin(), $user->isDeveloper(), $user->isPanelysAgent() =>
                        $row->purchases->sum(fn($purchase) =>
                        $purchase->purchaseItems->sum('weight')),

                        $user->type === 'DELEGATION' =>
                        $delegationAgribusinesses->flatMap(
                            fn($agribusiness) =>
                            $agribusiness->users->flatMap(
                                fn($u) =>
                                $u->purchases->where('year_id', $row->id)->flatMap(
                                    fn($p) =>
                                    $p->purchaseItems
                                )
                            )
                        )->sum('weight'),

                        $user->agribusiness !== null =>
                        $agribusinessUsers->flatMap(
                            fn($u) =>
                            $u->purchases->where('year_id', $row->id)->flatMap(
                                fn($p) =>
                                $p->purchaseItems
                            )
                        )->sum('weight'),

                        default => 0,
                    };

                    $data[] = [
                        'Produit' => $row->speculation->speculation_name ?? '',
                        'Campagne' => $row->name . ' ' . $row->type . ' - ' . $state,
                        'Période' => 'Du ' . $start . ' - Au ' . $end,
                        'Quantité attendue (KG)' => format_double($dataQuantityAttentue),
                        'Quantitée achetée (KG)' => format_double($dataQuantityAchete),
                        'Prix bord champ' => $row->price,
                    ];
                }
            });

        // Garde au moins une ligne vide s'il n'y a pas de données
        if (empty($data)) {
            $data[] = [
                'Produit' => '',
                'Campagne' => '',
                'Période' => '',
                'Quantité attendue (KG)' => '',
                'Quantitée achetée (KG)' => '',
                'Prix bord champ' => ''
            ];
        }

        // Génère le fichier Excel en mémoire
        $filePath = Excel::raw(new ExportExcel($data), \Maatwebsite\Excel\Excel::XLSX);

        // Envoie par mail
        Mail::send([], [], function ($message) use ($filePath) {
            $message->to([$this->email])
                ->subject('SETBC | Extraction en excel Cooperative')
                ->attachData($filePath, $this->filename . '.xlsx', [
                    'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ]);
        });
    }



    public function query(): Builder
    {
        return Year::query();
    }
}
