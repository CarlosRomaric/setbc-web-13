<?php

namespace App\Http\Livewire\Plot;

use App\Models\Culture;
use App\Models\Farmer;
use App\Models\QuotaFarmer;
use App\Models\Year;
use App\Models\Plot;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class CreatePlot extends ModalComponent
{
    use LivewireAlert;

    public $plot;
    public $farmer;
    public $loading = false;
    protected $rules = [
        'plot.area' => 'required|string',
        'plot.latitude' => 'nullable|string',
        'plot.longitude' => 'nullable|string',
        'plot.created_year' => 'nullable|string',
        'plot.farmer_id' => 'required|string',
        'plot.culture_id' => 'required|string',
    ];

    public function mount(Farmer $farmer)
    {
        $this->plot = $plot ?? new Plot();
        $this->farmer = $farmer ?? new Farmer();
    }

    public function save()
    {   

        if(!is_null($this->farmer->id)){

            $this->plot->farmer_id = $this->farmer->id;
        }
        $this->loading = true;
        $this->validate();

    
        $this->plot->save();
    
    
        $quota_farmer = new QuotaFarmer;
        $plots = 0;
    	$year = Year::where('state',1)->first();

        foreach($this->farmer->plot as $plot):
            $plots += $plot->area;
        endforeach;

        $quota_farmer->quota = $year->yield * $plots * 1.05;
        $quota_farmer->farmer_id = $this->farmer->id;
        $quota_farmer->year_id = $year->id;

        $quota_farmer->save();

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
    
    	header("Refresh:0");
    }

    public function render()
    {
        return view('livewire.plot.create-plot', [
            'cultures' => Culture::orderBy('name')->get(),
            'farmers' => Farmer::retrievingByType()
                ->orderBy('lastname')
                ->orderBy('firstname')
                ->get()
        ]);
    }
}
