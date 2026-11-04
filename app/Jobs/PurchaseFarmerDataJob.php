<?php

namespace App\Jobs;

use App\Support\CampagnePeriode;
use Carbon\Carbon;
use App\Models\User;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\Delegation;
use App\Models\Depotvente;
use Illuminate\Bus\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Illuminate\Contracts\Queue\ShouldBeUnique;

class PurchaseFarmerDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryPurchase;
    public $email;
    public $filename;
    public $user;
    public $farmer;
    public $startDate;
    public $endDate;
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryPurchase, $email, $filename, $startDate = null, $endDate = null)
    {
        $this->queryPurchase = $queryPurchase;
        $this->email = $email;
        $this->filename = $filename;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->user = User::find($this->queryPurchase['user_id']);
        $this->farmer = Farmer::find($this->queryPurchase['farmer_id']);
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $tempFilePath = storage_path('app/temp/' . $this->filename . '.xlsx');

        // Création du répertoire temp si inexistant
        if (!file_exists(dirname($tempFilePath))) {
            mkdir(dirname($tempFilePath), 0755, true);
        }

        // Génération des données avec les en-têtes
        $data = $this->generateData();


        // Export avec générateur pour économiser la mémoire
        Excel::store(
            new ExportExcel($data),
            'temp/' . $this->filename . '.xlsx'
        );

        // Envoi par email
        Mail::send([], [], function ($message) use ($tempFilePath) {
            $message->to($this->email)
                ->subject('SNT | Extraction en excel')
                ->attach($tempFilePath, [
                    'as' => $this->filename . '.xlsx',
                    'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ]);
        });

        if (file_exists($tempFilePath)) {
            unlink($tempFilePath);
        }
    }

    /**
     * Génère les données ligne par ligne (mémoire optimisée)
     */
    private function generateData()
    {
        // Retourne un tableau avec les en-têtes en premier
        return array_merge(
            [$this->getHeaders()],
            iterator_to_array($this->generateRows())
        );
    }

    private function getHeaders()
    {
        return [
            'Reférence',
            'Date',
            'Heure',
            'Quantité achetée (Kg)',
            'Spéculation',
            'Mode d\'achat',
            'Type d\'achat',
            'Statut',
            'Montant (FCFA)',
            'Montant réglé sur carte',
            'Montant réglé en Espèce (FCFA)',
            'Producteur',
            'Numéro de Téléphone Producteur',
            'Délégué',
            'Numéro de Téléphone Délégué',
            'Date d\'echeance'
        ];
    }

    private function generateRows()
    {
        foreach ($this->query()->with(['user', 'purchaseItems'])->lazy(500) as $row) {
            yield $this->formatRow($row);
        }
    }

    private function formatRow($row)
    {
        $status = $this->determineStatus($row);
        $typeAchat = $this->determinePurchaseType($row);
        $origin = $row->origin == 'ONLINE' ? 'EN LIGNE' : 'HORS LIGNE';
        $dueDate = $this->getDueDate($row);



        return [
            'Reférence' => $row->reference,
            'Date' =>  date("Y-m-d", strtotime($row->created_at)),
            'Heure' =>  date("H:i:s", strtotime($row->created_at)),
            'Quantité achetée (Kg)' => $row->purchaseItems->sum('weight'),
            'Spéculation' => optional(optional($row->year)->speculation)->speculation_name,
            'Mode d\'achat' => $origin,
            'Type d\'achat' => $typeAchat,
            'Statut' => $status,
            'Montant (FCFA)' => $this->format_amount($row->purchaseItems->sum('amount')),
            'Montant réglé sur carte' => $this->format_amount($row->amount_push),
            'Montant réglé en Espèce (FCFA)' => $this->calculateCashAmount($row),
            'Producteur' => $this->farmer->lastname . ' ' . $this->farmer->firstname,
            'Numéro de Téléphone Producteur' => $this->farmer->phone,
            'Délégué' => $row->user ? "{$row->user->lastname} {$row->user->firstname}" : "",
            'Numéro de Téléphone Délégué' => $row->user ? $row->user->phone : "",
            'Date d\'echeance' => $dueDate
        ];
    }

    private function determineStatus($row)
    {
        if ($row->status == 'PAYE') {
            return 'PAIEMENT EFFECTUÉ';
        }
        return !empty($row->depotventes->toArray())
            ? 'PAIEMENT NON EFFECTUÉ'
            : 'PAIEMENT EN ATTENTE';
    }




    private function determinePurchaseType($row)
    {
        return !empty($row->depotventes->toArray())
            ? 'DEPOT VENTE'
            : 'VENTE DIRECTE';
    }
    public function getDueDate($row)
    {
        return $row->depotventes->first()
            ? $row->depotventes->first()->due_date
            : '';
    }
    public function calculateCashAmount($row)
    {
        $totalAmount = $row->purchaseItems->sum('amount');
        $isDepotPaid = $row->depotventes->first() && $row->depotventes->first()->status == 0;

        return $isDepotPaid
            ? 0
            : $this->format_amount($totalAmount - $row->amount_push);
    }

    function format_amount($amount)
    {
        return number_format($amount, 0, '.', ' ');
    }


    function date_format_fr($date)
    {
        return $date;
        if (is_null($date)) {
            return null;
        }
        return Carbon::createFromFormat('Y-m-d H:i:s', $date)->format('d/m/Y H:i:s');
    }

    public function query(): Builder
    {
        $query = Purchase::query()
            ->orderByDesc('created_at')
            ->with('user', 'farmer', 'purchaseItems', 'year', 'year.speculation')
            ->where('farmer_id', '=', $this->farmer->id)
            ->whereHas('year', function ($query) {
                $query->where('state', '=', 1);
            });
            
        // Filtre par date si les dates sont spécifiées
        // ⚠️ BORNES AU FORMAT ISO 8601, AVEC UN « T », BORNES COMPRISES.
        // Une borne « 2026-03-31 23:59:59 » (avec une espace) est lue par SQL Server
        // SELON LA LANGUE DE LA SESSION : en français, jour-mois-année, d'où
        // SQLSTATE[22007] en QA/PROD alors que MySQL l'accepte en local. Une date
        // seule (« 2026-03-31 ») valait minuit et faisait perdre tout le dernier
        // jour. CampagnePeriode pose « 2026-03-01T00:00:00 » et « 2026-03-31T23:59:59 ».
        CampagnePeriode::sansCampagne($this->startDate ?: null, $this->endDate ?: null)->appliquerA($query, 'created_at');
        
        return $query;
    }
}
