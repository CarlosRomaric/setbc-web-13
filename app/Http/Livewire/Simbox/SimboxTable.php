<?php

namespace App\Http\Livewire\Simbox;

use App\Models\Lot;
use App\Models\Simbox;
use App\Models\Delegation;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class SimboxTable extends DataTableComponent
{
   use LivewireAlert;
   use \Illuminate\Foundation\Auth\Access\AuthorizesRequests;
   protected $delegation;

   protected $listeners = ['refreshList' => 'query'];

   public array $bulkActions = [
    //'exportSelected' => 'Exporter en EXCEL',
    //
   ];

   protected string $tableName = 'simbox';


   public function exportSelected()
   {
       return Excel::download(new ExportExcel($this->query()->get()), 'document-'.date('d-m-Y-H-m').'.xlsx');
   }

   /**
    * ⚠️ **LA PORTE EST ICI AUSSI, PAS SEULEMENT DANS LE CONTRÔLEUR.**
    *
    * Un composant Livewire est joignable par sa propre route interne, avec son
    * nom pour seule clé : gardé uniquement dans SimboxController, ce tableau
    * resterait atteignable par tout utilisateur connecté. Un masquage de lien
    * n'est pas un contrôle d'accès, et une page gardée dont les composants ne le
    * sont pas non plus.
    */
   public function mount(Delegation $delegation){
    $this->authorize(\Database\Seeders\BoCccPermissionSeeder::SIMBOX_LISTE);

    $this->delegation = $delegation;
    session()->put('delegation_id',$this->delegation->id);
   }

   public function filters():array 
    {
        return [
            'start_date'=>Filter::make('Date de début')
                                ->date([
                                    
                                ]),
            'end_date'=>Filter::make('Date de fin')
                              ->date([
                                
                            ])
        ];
    }

   public function columns(): array
   {
        return [
            Column::make('numéro ', 'number_simbox')
            ->format(function($value, $column, $row){
                return view('backend.user.phone-splitter', compact('row'));
            }),
            
        ];
   }

   public function query():Builder
   {
    return Simbox::query()
                ->orderByDesc('created_at')
                ->where('delegation_id','=',session()->get('delegation_id'))
                ->when($this->getFilter('search'), function($query, $search){
                })->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
   }
}
