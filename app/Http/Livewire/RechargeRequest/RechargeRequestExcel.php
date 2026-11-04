<?php

namespace App\Http\Livewire\RechargeRequest;

use Livewire\Component;
use App\Models\RechargeRequest;
use LivewireUI\Modal\ModalComponent;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use App\Jobs\ExportRechargeRequestDataJob;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Illuminate\Support\Facades\Auth;
use App\Http\Livewire\Concerns\ValidatesExportEmail;

class RechargeRequestExcel extends ModalComponent
{
    use LivewireAlert;
    use ValidatesExportEmail;
    public $email, $queryRechargeRequest;
    public $startDate, $endDate;
    public $emailError = '';
    public $dateError = '';

    public function rules()
    {
        $rules = [
            'email' => 'required|email',
            'startDate' => 'nullable|date',
            'endDate' => 'nullable|date',
        ];

        return $rules;
    }



    public function exportSelected()
    {
        $this->emailError = '';
        $this->dateError  = '';

        // ⚠️ Adresse nettoyée puis vérifiée AVANT la mise en file : une adresse
        // mal formée ne se révélait qu'à l'envoi du mail, et l'utilisateur ne
        // recevait rien. Explication complète dans Concerns\ValidatesExportEmail.
        if (! $this->emailExportValide()) {
            return;
        }

        if (empty($this->startDate) || empty($this->endDate)) {
            $this->dateError = 'Veuillez sélectionner une période complète (date de début et date de fin)';
            $this->alert('error', 'Veuillez sélectionner une période complète');
            return;
        }

        if ($this->startDate > $this->endDate) {
            $this->dateError = 'La date de début doit être antérieure ou égale à la date de fin';
            $this->alert('error', 'La date de début doit être antérieure ou égale à la date de fin');
            return;
        }

        ExportRechargeRequestDataJob::dispatch($this->queryRechargeRequest, $this->email, 'document-liste-des-demandes-recharge-' . date('d-m-Y-H-i'), $this->startDate, $this->endDate);
        $this->closeModal();
        $this->alert('success', 'Votre fichier est en cours de préparation, il vous sera envoyé par email une fois le fichier prêt');
    }

    public function getDataForExcel()
    {
        $data = [];



        return $data;
    }

    public function query(): Builder
    {
        $customQuery = RechargeRequest::query()
            ->orderByDesc('created_at')
            ->with('user')
            ->where('status','=','0');

        if(!auth()->user()->isAdmin() && !auth()->user()->isDeveloper() && !auth()->user()->isPanelysAgent()) {
            $customQuery = $customQuery->whereHas('user', function ($query) {
                $query->where(!is_null(auth()->user()->agribusiness_id) ? 'agribusiness_id' : 'buyer_id', '=', !is_null(auth()->user()->agribusiness_id) ? auth()->user()->agribusiness_id : auth()->user()->buyer_id);
            });
        }


        if ($this->date_debut && $this->date_fin) {
            $customQuery->whereBetween('created_at', [$this->date_debut, $this->date_fin]);
        } elseif ($this->date_debut) {
            $customQuery->where('created_at', '>=', $this->date_debut);
        } elseif ($this->date_fin) {
            $customQuery->where('created_at', '<=', $this->date_fin);
        }

        return $customQuery;

    }

    public function render()
    {
        return view('livewire.recharge-request.recharge-request-excel');
    }
}
