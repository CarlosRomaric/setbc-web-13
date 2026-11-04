<?php

namespace App\Jobs;

use App\Support\CampagnePeriode;
use App\Models\User;
use App\Models\Buyer;
use App\Models\Stock;
use App\Models\Agribusiness;
use Illuminate\Bus\Queueable;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Illuminate\Contracts\Queue\ShouldBeUnique;


class ExportBuyerDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;


    public $queryBuyer;
    public $email;
    public $filename;
    public $startDate;
    public $endDate;


    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryBuyer, $email, $filename, $startDate = null, $endDate = null)
    {
        $this->queryBuyer = $queryBuyer;
        $this->email = $email;
        $this->filename = $filename;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $data = [];

        // Récupérer les paramètres de la requête
        $agribusinessIds = $this->queryBuyer['ids'] ?? [];
        $search = $this->queryBuyer['search'] ?? null;
        $startDate = $this->startDate ?? $this->queryBuyer['start_date'] ?? null;
        $endDate = $this->endDate ?? $this->queryBuyer['end_date'] ?? null;
        $userId = $this->queryBuyer['userId'] ?? null;

        // Construire la requête
        $query = Agribusiness::query()
            ->with(['delegation', 'users'])
            ->where('reference', 'like', 'A%')
            ->orderBy('created_at', 'desc');
        
        if (!empty($agribusinessIds)) {
            $query->whereIn('id', $agribusinessIds);
        }
        
        if ($search) {
            $query->where(function ($query) use ($search) {
                // 1. Recherche exacte si l'utilisateur tape "A..."
                if (str_starts_with($search, 'A')) {
                    $query->where('reference', 'like', $search . '%');
                }
                // 2. Recherche standard avec préfixe A
                else {
                    $query->where('reference', 'like', 'A' . $search . '%');
                }

                // Recherche sur les autres champs
                $query->orWhere('phone', 'like', str_replace(' ', '', $search) . '%')
                    ->orWhere('name', 'like', '%' . $search . '%')
                    ->orWhere('sigle', 'like', '%' . $search . '%')
                    ->orWhere('city', 'like', '%' . $search . '%')
                    ->orWhere('departement', 'like', '%' . $search . '%')
                    ->orWhere('address', 'like', '%' . $search . '%')
                    ->orWhere('sms_amount', 'like', '%' . $search . '%')
                    ->orWhereHas('delegation', function ($q) use ($search) {
                        $q->where('delegation_name', 'like', '%' . $search . '%');
                    });
            });
        }

        // Filtrer par date si les dates sont spécifiées
        // ⚠️ BORNES AU FORMAT ISO 8601, AVEC UN « T », BORNES COMPRISES.
        // Une borne « 2026-03-31 23:59:59 » (avec une espace) est lue par SQL Server
        // SELON LA LANGUE DE LA SESSION : en français, jour-mois-année, d'où
        // SQLSTATE[22007] en QA/PROD alors que MySQL l'accepte en local. Une date
        // seule (« 2026-03-31 ») valait minuit et faisait perdre tout le dernier
        // jour. CampagnePeriode pose « 2026-03-01T00:00:00 » et « 2026-03-31T23:59:59 ».
        CampagnePeriode::sansCampagne($startDate ?: null, $endDate ?: null)->appliquerA($query, 'created_at');

        // Récupérer l'utilisateur pour les filtres de permissions
        if ($userId) {
            $user = User::find($userId);
            
            if ($user->type == "DELEGATION") {
                $query->where('delegation_id', '=', $user->delegation_id);
            } elseif (in_array($user->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG'])) {
                $query->where('id', '=', $user->agribusiness_id);
            }
        }

        // Utilisation de lazy() pour une meilleure gestion de la mémoire pour de grandes quantités de données
        $query->lazy(500)->each(function ($row) use (&$data) {
            if (isset($row->sender)) {
                $numeroTelephone = $row->sender; // Numéro de téléphone sans formatage

                // Extraire les 3 premiers chiffres
                $firstThreeDigits = substr($numeroTelephone, 0, 3);

                // Extraire les chiffres restants
                $remainingDigits = substr($numeroTelephone, 3);

                // Diviser la chaîne de caractères en groupes de trois chiffres
                $groupes = str_split($remainingDigits, 2);

                // Joindre les groupes avec des espaces
                $numeroTelephoneFormate = $firstThreeDigits . ' ' . implode(' ', $groupes);
            } else {
                $numeroTelephone = $row->phone;
                // Diviser la chaîne de caractères en groupes de deux chiffres
                $groupes = str_split($numeroTelephone, 2);

                // Joindre les groupes avec des espaces
                $numeroTelephoneFormate = implode(' ', $groupes);
            }
            $data[] = [
                'Identifiant' => $row->reference,
                'Sigle' => $row->sigle,
                'Nom Coopérative' => $row->name,
                'Delegation régionale' => $row->delegation->delegation_name,

                'Contact' => $numeroTelephoneFormate,
                'Qté en stock (Kg)' => '' . format_amount(Stock::agribusinessVerifiedStockQuery($row->id)) . '',
                'Qté achetée (Kg)' => '' . format_amount(Agribusiness::agribusinessBuyQuery($row->id)) . ' ',
            ];
        });

        // Si aucune donnée n'est trouvée, ajouter une ligne vide
        if (empty($data)) {
            $data[] = [
                'Identifiant' => '',
                'Sigle' => '',
                'Nom Coopérative' => '',
                'Delegation régionale' => '',
                'Contact' => '',
                'Qté en stock (Kg)' => '',
                'Qté achetée (Kg)' => '',
            ];
        }

        $filePath = Excel::raw(new ExportExcel($data), \Maatwebsite\Excel\Excel::XLSX);

        Mail::send([], [], function ($message) use ($filePath) {
            $message->to([
                $this->email
            ])->subject('SNT | Extraction en excel')
                ->attachData($filePath, $this->filename . '.xlsx', [
                    'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ]);
        });
    }


    public function query()
    {
        $user = User::find($this->userId);

        $query = Agribusiness::query()
            ->with(['delegation', 'users'])
            ->where('reference', 'like', 'A%') // <-- Ajout du filtre ici
            ->orderBy('created_at', 'desc');

        if ($user->type == "DELEGATION") {

            $query->where('delegation_id', '=', $user->delegation_id);
        } elseif (in_array($user->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG'])) {
            $query->where('id', '=', $user->agribusiness_id);
        }

        return $query;
    }
}
