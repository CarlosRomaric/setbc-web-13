<?php

namespace App\Jobs;

use App\Support\CampagnePeriode;
use App\Models\User;
use App\Models\Farmer;
use App\Models\FarmerSync;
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

class FarmerPreRegisterExcelJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $email, $userId;
    public $year;
    public $filename;
    public $queryFarmerPreRegister;
    public $startDate;
    public $endDate;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryFarmerPreRegister, $email, $filename, $startDate = null, $endDate = null)
    {
        $this->queryFarmerPreRegister = $queryFarmerPreRegister;
        $this->email = $email;
        $this->filename = $filename;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->userId = $queryFarmerPreRegister['userId'] ?? null;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        // ⚠️ ON REFUSE L'ADRESSE AVANT DE TRAVAILLER, PAS APRÈS.
        //
        // L'envoi est la toute DERNIÈRE ligne de cette méthode. Une adresse
        // invalide faisait donc échouer le job après avoir parcouru les
        // producteurs et construit le classeur entier : tout le travail était
        // fait, et jeté. Le contrôle est désormais aussi dans le formulaire
        // (FarmerPreRegisterExcel), mais un job peut être rejoué depuis la file
        // avec une charge utile ancienne — ce garde-ci est celui qui tient.
        if (!filter_var((string) $this->email, FILTER_VALIDATE_EMAIL)) {
            Log::error('Extraction des pré-enregistrés : adresse email invalide, extraction abandonnée', [
                'email' => $this->email,
                'fichier' => $this->filename,
                'user_id' => $this->userId,
            ]);

            return;
        }

        $data = [];
        
        $farmerQuery = $this->query();
        
        // Filtre par date si les dates sont spécifiées
        // ⚠️ BORNES AU FORMAT ISO 8601, AVEC UN « T », BORNES COMPRISES.
        // Une borne « 2026-03-31 23:59:59 » (avec une espace) est lue par SQL Server
        // SELON LA LANGUE DE LA SESSION : en français, jour-mois-année, d'où
        // SQLSTATE[22007] en QA/PROD alors que MySQL l'accepte en local. Une date
        // seule (« 2026-03-31 ») valait minuit et faisait perdre tout le dernier
        // jour. CampagnePeriode pose « 2026-03-01T00:00:00 » et « 2026-03-31T23:59:59 ».
        CampagnePeriode::sansCampagne($this->startDate ?: null, $this->endDate ?: null)->appliquerA($farmerQuery, 'created_at');

        // Utilisation de lazy() pour une meilleure gestion de la mémoire pour de grandes quantités de données
        $farmerQuery->with(['agribusiness', 'agribusiness.delegation'])->lazy(500)->each(function ($row) use (&$data) {
            $lastSync = FarmerSync::where('farmer_id', $row->id)->latest()->first();
            $user = User::find($this->userId);
            
            if (in_array($user->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG'])) {
                $data[] = [
                    'Matricule' =>   $row->identifier,
                    'Numéro de pièce d\'identité' => $row->numPieceIdentite,
                    'Nom' => $row->lastname,
                    'Prénom' =>  $row->firstname,
                    'Date de naissance' => $row->birthday ? date('d/m/Y', strtotime($row->birthday)) : 'N/A',
                    'Lieu de naissance' => $row->birth_place ?? 'N/A',
                    'Téléphone' => $this->telephone($row->phone),
                    'Téléphone Secondaire' => $this->telephone($row->other_phone),
                    'Email' => $row->email,
                    'Lieu de résidence' => $row->residence ?? 'N/A',
                    'Delegation Regionale' => $row->agribusiness->delegation->delegation_name ?? 'N/A',
                    'Departement' => $row->departement ?? 'N/A',
                    'Délégué' => $lastSync ? $lastSync->user->firstname . ' ' . $lastSync->user->lastname : 'N/A',

                ];
            } else {
                $data[] = [
                    'Matricule' =>   $row->identifier,
                    'Numéro de pièce d\'identité' => $row->numPieceIdentite,
                    'Nom' => $row->lastname,
                    'Prénom' =>  $row->firstname,
                    'Date de naissance' => $row->birthday ? date('d/m/Y', strtotime($row->birthday)) : 'N/A',
                    'Lieu de naissance' => $row->birth_place ?? 'N/A',
                    'Téléphone' => $this->telephone($row->phone),
                    'Téléphone Secondaire' => $this->telephone($row->other_phone),
                    'Email' => $row->email,
                    'Lieu de résidence' => $row->residence ?? 'N/A',
                    'Delegation Regionale' => $row->agribusiness->delegation->delegation_name ?? 'N/A',
                    'Departement' => $row->departement ?? 'N/A',
                    'Délégué' => $lastSync ? $lastSync->user->firstname . ' ' . $lastSync->user->lastname : 'N/A',
                    'Coopérative' => $row->agribusiness->name ?? 'N/A',
                ];
            }
        });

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

    /**
     * « 0709902004 » -> « 07 09 90 20 04 », ou « N/A » s'il n'y a pas de numéro.
     *
     * ⚠️ La colonne est souvent NULL : `other_phone` n'est pas obligatoire, et
     * `phone` non plus sur un pré-enregistré. L'ancienne écriture passait ce null
     * directement à str_split(), ce qui déclenche une dépréciation sur PHP 8.1 —
     * bruyante dans les journaux, et convertie en exception par certains
     * gestionnaires d'erreurs. Le « ?? 'N/A' » qui suivait ne servait à rien :
     * implode() ne rend jamais null, il rendait la chaîne vide.
     */
    private function telephone($numero): string
    {
        $numero = trim((string) $numero);

        return $numero === '' ? 'N/A' : implode(' ', str_split($numero, 2));
    }

    public function query(): Builder
    {
        $user = User::find($this->userId);
        $baseQuery = Farmer::where('kyc', '=', '-2')
            ->with(['agribusiness'])
            ->select('farmers.*');

        // Appliquer les filtres en fonction du type d'utilisateur
        if ($user->type == "DELEGATION") {
            $baseQuery->whereHas('agribusiness', function ($query) use ($user) {
                $query->where('delegation_id', $user->delegation_id);
            });
        } elseif (in_array($user->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG'])) {
            $baseQuery->where('agribusiness_id', $user->agribusiness_id);
        }
        // Les types CONSEIL et AUTRES n'ont pas de restriction, on ne fait rien de plus

        return $baseQuery;
    }


    /**
     * Un échec ne doit plus jamais rester silencieux.
     *
     * Ce job n'en avait pas : entre octobre 2025 et juillet 2026, 34 extractions
     * ont échoué sans que personne — ni le demandeur, ni l'équipe — n'en sache
     * rien. La fenêtre annonçait « votre fichier vous sera envoyé par email »,
     * et c'était le dernier signe de vie.
     *
     * ⚠️ On ne prévient le demandeur QUE si son adresse est délivrable. Quand
     * c'est justement elle qui est en cause, lui écrire échouerait à son tour :
     * il ne reste alors que la trace, et c'est déjà infiniment mieux que rien.
     */
    public function failed(\Throwable $erreur): void
    {
        Log::error("Extraction des pré-enregistrés en échec pour {$this->email}", [
            'fichier' => $this->filename,
            'periode' => [$this->startDate, $this->endDate],
            'user_id' => $this->userId,
            'erreur' => $erreur->getMessage(),
        ]);

        if (!filter_var((string) $this->email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        try {
            Mail::raw(
                "Bonjour,\n\n"
                    . "Votre extraction « {$this->filename} » n'a pas pu être générée.\n\n"
                    . "Réessayez sur une période plus courte. Si le problème persiste, "
                    . "signalez-le en précisant la période demandée.\n\n"
                    . "SETBC",
                function ($message) {
                    $message->to($this->email)->subject("SETBC | Votre extraction n'a pas abouti");
                }
            );
        } catch (\Throwable $envoiEnEchec) {
            Log::error("Impossible de prévenir {$this->email} de l'échec de son extraction", [
                'erreur' => $envoiEnEchec->getMessage(),
            ]);
        }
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