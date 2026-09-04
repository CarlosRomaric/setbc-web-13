<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\Farmer;
use App\Models\Purchase;
use Illuminate\Bus\Queueable;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use App\Http\Livewire\ExportExcel\SafeExportExcel;

use Illuminate\Contracts\Queue\ShouldBeUnique;

class FarmerImpactedExcelJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $email, $userId, $yearId, $filename;
    public $queryFarmerImpacted;
    public $startDate;
    public $endDate;
    
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryFarmerImpacted, $email, $yearId, $filename, $startDate = null, $endDate = null)
    {
        $this->queryFarmerImpacted = $queryFarmerImpacted;
        $this->email = $email;
        $this->yearId = $yearId;
        $this->filename = $filename;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->userId = $queryFarmerImpacted['userId'] ?? null;
    }


    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $data = [];
        
        // ⚠️ LA PÉRIODE EST APPLIQUÉE DANS query(), SUR LA DATE D'ACHAT.
        //
        // Elle était posée ici sur « farmers.created_at », c'est-à-dire la date
        // d'INSCRIPTION du producteur. Demander « les producteurs actifs du
        // 1er au 7 mars » rendait donc ceux INSCRITS cette semaine-là, achats
        // de la campagne confondus — deux questions différentes, une seule
        // réponse, et aucune façon de s'en apercevoir en lisant le fichier.
        $farmerQuery = $this->query();
        // Utilisation de lazy() pour une meilleure gestion de la mémoire pour de grandes quantités de données
        $farmerQuery->with('agribusiness')->lazy(500)->each(function ($row) use (&$data) {
            $user = User::find($this->userId);

            if (in_array($user->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG'])) {
                $data[] = [
                    'Matricule' =>   $row->identifier,
                    'Numéro de pièce d\'identité' => $row->numPieceIdentite ?? 'N/A',
                    'Nom' => $row->lastname,
                    'Prénom' =>  $row->firstname,
                    'Téléphone' => implode(' ', str_split($row->phone, 2)) ?? 'N/A',
                    'Téléphone Secondaire' => implode(' ', str_split($row->other_phone, 2)) ?? 'N/A',
                    'Email' => $row->email ?? 'N/A',
                    'Date de naissance' => $row->birthday ? date('d/m/Y', strtotime($row->birthday)) : 'N/A',
                    'Lieu de naissance' => $row->birth_place ?? 'N/A',
                    'Département' => $row->departement ?? 'N/A',
                    'Delegation Regionale' => $row->agribusiness->delegation->delegation_name ?? 'N/A',
                    'Résidence' => $row->residence ?? 'N/A',
                    'Délégation' => $row->delegation_name ?? 'N/A',

                ];
            } else {
                $data[] = [
                    'Matricule' =>   $row->identifier,
                    'Nom' => $row->lastname,
                    'Prénom' =>  $row->firstname,
                    'Téléphone' => implode(' ', str_split($row->phone, 2)) ?? 'N/A',
                    'Téléphone Secondaire' => implode(' ', str_split($row->other_phone, 2)) ?? 'N/A',
                    'Date de naissance' => $row->birthday ? date('d/m/Y', strtotime($row->birthday)) : 'N/A',
                    'Lieu de naissance' => $row->birth_place ?? 'N/A',
                    'Email' => $row->email ?? 'N/A',
                    'Département' => $row->departement ?? 'N/A',
                    'Delegation Regionale' => $row->agribusiness->delegation->delegation_name ?? 'N/A',
                    'Résidence' => $row->residence ?? 'N/A',
                    'Délégation' => $row->delegation_name ?? 'N/A',
                    'Coopérative' => $row->agribusiness && $row->agribusiness->name ? $row->agribusiness->name : 'N/A',
                ];
            }
        });

        if (empty($data)) {
            // S'il n'y a pas de données, envoyer un email d'information
            Mail::raw('Aucun producteur impacté n’a été trouvé pour les critères sélectionnés.', function ($message) {
                $message->to($this->email)
                    ->subject('SNT | Aucune donnée à exporter');
            });
            return; // Arrêter l'exécution du job
        }

        $filePath =  Excel::raw(new SafeExportExcel($data), \Maatwebsite\Excel\Excel::XLSX);

        Mail::send([], [], function ($message) use ($filePath) {
            $message->to([
                $this->email
            ])->subject('SNT | Extraction en excel')
                ->attachData($filePath, $this->filename . '.xlsx', [
                    'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ]);
        });
    }

    /**
     * ⚠️ LE FICHIER DOIT DIRE LA MÊME CHOSE QUE L'ÉCRAN.
     *
     * Cette requête recopiait la fenêtre de dates du composant — et donc son
     * défaut : des producteurs sans le moindre achat sur la campagne, et les
     * achats du jour absents. Elle ignorait en plus la recherche et les lignes
     * cochées, si bien qu'une sélection de douze lignes produisait un fichier
     * de tout le périmètre.
     *
     * Un export qui déborde ne se voit pas : le fichier arrive, il est lisible,
     * et personne ne recompte.
     */
    public function query(): Builder
    {
        $user = User::find($this->userId);

        // La période choisie dans la fenêtre d'export l'emporte ; à défaut, on
        // reprend celle posée sur l'écran.
        $debut = $this->startDate ?: ($this->queryFarmerImpacted['start_date'] ?? null);
        $fin = $this->endDate ?: ($this->queryFarmerImpacted['end_date'] ?? null);

        // Les producteurs ayant acheté SUR LA CAMPAGNE. La période borne la date
        // d'ACHAT, pas la date d'inscription du producteur.
        $achatsDeLaCampagne = Purchase::query()
            ->select('farmer_id')
            ->where('year_id', $this->yearId)
            ->when($debut, function ($query, $valeur) {
                $query->whereDate('created_at', '>=', $valeur);
            })
            ->when($fin, function ($query, $valeur) {
                $query->whereDate('created_at', '<=', $valeur);
            })
            ->distinct();

        $dernierAchat = Purchase::query()
            ->selectRaw('MAX(created_at)')
            ->whereColumn('purchases.farmer_id', 'farmers.id')
            ->where('purchases.year_id', $this->yearId);

        $baseQuery = Farmer::query()
            ->with('agribusiness')
            ->leftJoin('delegations', 'farmers.delegation', '=', 'delegations.delegation_name')
            ->whereIn('farmers.id', $achatsDeLaCampagne)
            ->select([
                'farmers.*',
                'delegations.delegation_name as delegation_name'
            ])
            ->selectSub($dernierAchat, 'dernier_achat_at')
            ->orderBy('farmers.created_at', 'desc');

        if ($user->type == "DELEGATION") {
            $baseQuery->whereHas('agribusiness', function ($query) use ($user) {
                $query->where('delegation_id', $user->delegation_id);
            });
        } elseif (in_array($user->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG'])) {
            $baseQuery->where('agribusiness_id', $user->agribusiness_id);
        }

        // ⚠️ LES LIGNES COCHÉES. « Exporter en EXCEL » est une action de masse
        // sur SÉLECTION : si l'utilisateur en a coché, le fichier s'y tient.
        $selection = $this->queryFarmerImpacted['selected'] ?? [];

        if (! empty($selection)) {
            $baseQuery->whereIn('farmers.id', $selection);
        }

        // Et la recherche saisie à l'écran, aux mêmes colonnes.
        $recherche = $this->queryFarmerImpacted['search'] ?? null;

        if ($recherche) {
            $baseQuery->where(function ($query) use ($recherche) {
                $query->where('farmers.identifier', 'like', '%' . $recherche . '%')
                    ->orWhere('farmers.phone', 'like', '%' . $recherche . '%')
                    ->orWhere('farmers.lastname', 'like', '%' . $recherche . '%')
                    ->orWhere('farmers.firstname', 'like', '%' . $recherche . '%')
                    ->orWhere('farmers.residence', 'like', '%' . $recherche . '%')
                    ->orWhere('delegations.delegation_name', 'like', '%' . $recherche . '%');
            });
        }

        return $baseQuery;
    }

    private function sendEmail($filePath, $filename)
    {
        Mail::send([], [], function ($message) use ($filePath, $filename) {
            $message->to($this->email)
                ->subject('SNT | Exportation en Excel')
                ->attachData($filePath, $filename, [
                    'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ]);
        });
    }
}