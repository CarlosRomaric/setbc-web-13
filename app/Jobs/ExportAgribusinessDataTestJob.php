<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\Stock;
use App\Models\Agribusiness;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Mail;

class ExportAgribusinessDataTestJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryAgribusiness;
    public $email;
    public $filename;
    public $userId;
    public $delegationCoop;


    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($userId, $email, $filename, $delegationCoop)
    {
        $this->userId = $userId;
        $this->email = $email;
        $this->filename = $filename;
        $this->delegationCoop = $delegationCoop;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $filePath = storage_path('app/exports/' . $this->filename . '.xlsx');

        // Utilisation de chunkById pour une meilleure performance
        $query = $this->query();

        // Export progressif vers un fichier
        Excel::store(new ExportExcel($this->generator($query)), $this->filename . '.xlsx', 'exports');

        // Envoi du fichier généré
        Mail::send([], [], function ($message) use ($filePath) {
            $message->to($this->email)
                ->subject('SETBC | Extraction en excel')
                ->attach($filePath, [
                    'as' => $this->filename . '.xlsx',
                    'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ]);
        });
    }

    public function generator($query)
    {
        // En-têtes une seule fois
        yield [
            'Identifiant',
            'Sigle',
            'Nom Coopérative',
            'Delegation régionale',
            'Département',
            'Contact',
            'Qté en stock (Kg)',
            'Qté achetée (Kg)'
        ];

        // Utilisation de cursor() pour une itération plus efficace
        foreach ($query->cursor() as $row) {
            yield $this->formatRow($row);
        }
    }


    protected function formatRow($row)
    {
        $numeroTelephone = $row->sender ?? $row->phone;
        $numeroTelephoneFormate = $this->formatPhoneNumber($numeroTelephone);

        return [
            'Identifiant' => $row->reference,
            'Sigle' => $row->sigle,
            'Nom Coopérative' => $row->name,
            'Delegation régionale' => $row->delegation->delegation_name,
            'Département' => $row->departement,
            'Contact' => $numeroTelephoneFormate,
            'Qté en stock (Kg)' => format_amount(Stock::agribusinessVerifiedStockQuery($row->id)),
            'Qté achetée (Kg)' => format_amount(Agribusiness::agribusinessBuyQuery($row->id)),
        ];
    }


    protected function formatPhoneNumber($number)
    {
        if (empty($number)) return '';

        $number = (string) $number;
        if (strlen($number) > 3) {
            $firstThree = substr($number, 0, 3);
            $rest = substr($number, 3);
            return $firstThree . ' ' . implode(' ', str_split($rest, 2));
        }
        return $number;
    }

    public function query(): Builder
    {
        $query = Agribusiness::query()
            ->with(['delegation' => function ($q) {
                $q->select('id', 'delegation_name');
            }])
            ->select([
                'id',
                'reference',
                'sigle',
                'name',
                'delegation_id',
                'departement',
                'sender',
                'phone'
            ])
            ->orderBy('id'); // Meilleur pour le chunking

        $user = User::find($this->userId, ['id', 'type', 'delegation_id', 'agribusiness_id']);

        if ($user->type == "CONSEIL" && !empty($this->delegationCoop)) {
            $query->where('delegation_id', $this->delegationCoop);
        } elseif ($user->type == "DELEGATION") {
            $query->where('delegation_id', $this->delegationCoop ?? $user->delegation_id);
        } elseif (in_array($user->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG'])) {
            $query->where('id', $user->agribusiness_id);
        }

        return $query;
    }
}
