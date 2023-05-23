<?php

namespace App\Http\Livewire\Plot;

use App\Models\QuotaFarmer;
use App\Models\Farmer;
use App\Models\Speculation;
use App\Models\Year;
use App\Models\Plot;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class EditPlot extends ModalComponent
{
    use LivewireAlert;

    public $plot;
    public $farmer;
    public $loading = false;

    protected $rules = [
        'plot.area' => 'required|numeric',
        'plot.latitude' => 'nullable|numeric',
        'plot.longitude' => 'nullable|numeric',
        'plot.created_year' => 'nullable|string',
        // 'plot.farmer_id' => 'required|string',
        'plot.speculation_id' => 'required|string',
    ];

    public function mount(Plot $plot)
    {
        $this->plot = $plot;
    }

    public function update()
    {
        $this->loading = true;
        $this->validate();

        $this->plot->update();

        $quota_farmer = new QuotaFarmer;
        $plots = 0;
    	$year = Year::where('state',1)->first();

        foreach($this->plot->farmer->plot as $plot):
            $plots += $plot->area;
        endforeach;

        $quota_farmer->quota = $year->yield * $plots * 1.05;
        $quota_farmer->farmer_id = $this->plot->farmer->id;
        $quota_farmer->year_id = $year->id;

        $quota_farmer->save();

        //$this->reset();
        $this->closeModal();

        $this->alert('success', 'Modification reussie.', [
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
        return view('livewire.plot.edit-plot', [
            'speculations' => Speculation::orderBy('name')->get(),
            'farmers' => Farmer::retrievingByType()
                ->orderBy('lastname')
                ->orderBy('firstname')
                ->get()
        ]);
    }

}
