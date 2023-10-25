<?php

namespace App\Http\Livewire\Lot;

use App\Models\Lot;
use App\Models\Sealed;
use App\Models\SealedBadge;
use App\Models\Departement;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;
use Carbon\Carbon;

class CreateLot extends ModalComponent
{
    use LivewireAlert;

    public $lot;
    public $type;
    public $loading = false;

    protected $rules = [
        'lot.number' => 'required|numeric|max:1000000',
        'lot.departement_id' => 'required|numeric',
        'type' => 'required',
    ];

    public function mount()
    {
        $this->lot = new Lot();
    }

    public function save()
    {   
        $this->loading = true;
        $this->validate();

        $departement_code = sprintf('%02d',$this->lot->departement->code_ccc);
        $this->lot->user_id = auth()->user()->id;


        $count = Sealed::where('code','like',substr($this->lot->departement->code_ccc, 0, 2).'%')->count()+1;

        $current_year = date('y');
        $current_month = date('m');
        $this->lot->num = 'CCC-'.$departement_code.'-'.$current_year.'-'.sprintf('%04d',Lot::all()->count() + 1);
        $this->lot->type = $this->type;
        $this->lot->save();
        $lot_id = $this->lot->id;


        for ($i = 1; $i <= $this->lot->number; $i++) {

        	if ($i % 101 == 0 || $i == 1) {
            	$sealed_badge = new SealedBadge;
                $sealed_badge->created_at = Carbon::parse(Carbon::now())->format('Y-m-d H:i:s');
                $sealed_badge->updated_at = Carbon::parse(Carbon::now())->format('Y-m-d H:i:s');
            	$sealed_badge->save();
	            $sealed_badge_id = $sealed_badge->id;
            }

            $increment = sprintf('%06d', $count);
            // $ss = substr(($current_year + $departement_code) * 5,-2);
            $sealed = new Sealed;
            $short = $departement_code.$current_month.$current_year.$increment;
            $ss = Sealed::ssKey($short);
            $sealed->code = $departement_code.$current_month.$current_year.$increment.$ss;
            

            while(Sealed::where('code',$sealed->code)->count()>0){
                $count++;
                $increment = sprintf('%06d', $count);
                $short = $departement_code.$current_month.$current_year.$increment;
                $ss = Sealed::ssKey($short);
                $sealed->code = $departement_code.$current_month.$current_year.$increment.$ss;
            }

            $sealed->sealed_badge_id = $sealed_badge_id;
            $sealed->statut = 'NO USED';
            $sealed->lot_id = $lot_id;
            $sealed->save();
            $count++;
        }

        $departmentId = $this->lot->departement_id;

        Lot::send_sealeds($this->lot, $this->type);

        $this->reset();
        $this->closeModal();

        $this->alert('success', 'Enregistrement reussi.', [
            'position' => 'top-end',
            'timer' => 3000,
            'toast' => true,
            'text' => '',
            'width' => '300',
        ]);
        sleep(5);
        $this->loading = false;
        $this->emit('refreshList');
    }

    public function render()
    {
        return view('livewire.lot.create-lot', [
            'departements' => Departement::orderBy('name')->get(),
        ]);
    }
}
