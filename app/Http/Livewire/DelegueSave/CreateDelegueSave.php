<?php

namespace App\Http\Livewire\DelegueSave;

use App\Models\Agribusiness;
use App\Models\DelegueSave;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;
use Log;

class CreateDelegueSave extends ModalComponent
{
    use LivewireAlert;

    public $delegue_save;
	public $agribusiness_id;
    public $loading = false;

    protected function rules(){

            return [
                'delegue_save.reference' => [
                                            'required',
                                            'string',
                                            function($attribute, $value, $fail){
                                                $matriculeDelegate = User::where('reference',$value)
                                                                          ->exists();
                                                $matriculeDelegateSave = DelegueSave::where('reference',$value)
                                                                                    ->where('status','<>','3')
                                                                                    ->exists(); 
                                                               
                                                if($matriculeDelegate || $matriculeDelegateSave){
                                                    $fail('Le matricule saisi existe déjà dans notre système');
                                                }
                                            }
                                            ],
                'delegue_save.lastname' => 'required|string',
                'delegue_save.firstname' => 'required|string',
                'delegue_save.phone' => [
                    'required', 
                    function ($attribute, $value, $fail) {
                    //suppression des espaces dans la bd
                     
                    $value = str_replace(' ', '', $value);
                    if(strlen($value < 11)){
                        $fail('le numéro saisi  est incorrecte');
                    }
                     // Vérification dans la table "delegue_saves"
                    $resultDelegueSaves = DelegueSave::where('phone', $value)
                        ->exists();

                    // Vérification dans la table "users"
                    $resultUsers = User::where('phone', $value)
                        ->exists();
                        
                   // verification si le numero existe déjà dans PUSH
                    $result = checkCustomerExistsPush($value);

                    if ($resultDelegueSaves || $resultUsers || $result) {
                        $fail('le numéro saisi  existe déja dans notre système');
                    }

                    // if ($resultDelegueSaves || $resultUsers) {
                    //     $fail('le numéro saisi  existe déja dans notre système');
                    // }
                }],
                'delegue_save.agribusiness_id' => 'required|string',
                'delegue_save.username' => 'required|string',
                'delegue_save.birthdate' => 'string',
                'delegue_save.user_id' => 'required|string',
            ];
    }



    public function mount()
    {
        $this->delegue_save = new DelegueSave();
    }

    public function save()
    {
        $this->delegue_save->user_id = auth()->user()->id;
        $this->delegue_save->phone = str_replace(' ','',$this->delegue_save->phone);
        
        $this->delegue_save->username = $this->delegue_save->phone;
        $this->delegue_save->email = $this->delegue_save->phone;
        $this->delegue_save->status = 1;

        //$result = checkCustomerExistsPush($this->delegue_save->phone);
        //Log::info($result);
        // if($result)
        // {
        //     return $this->alert('error', '"Le numéro de téléphone ('.$this->delegue_save->phone.') existe déjà dans Push."', [
        //         'position' => 'top-end',
        //         'timer' => 1,
        //         'toast' => true,
        //         'text' => '',
        //         'width' => '300',
        //     ]);
        // }

    	if (is_null($this->agribusiness_id)) {
	        $this->delegue_save->agribusiness_id = auth()->user()->agribusiness_id;
        } else {
	        $this->delegue_save->agribusiness_id = $this->agribusiness_id;
        }

        $agribusiness = Agribusiness::find($this->delegue_save->agribusiness_id);
        $this->loading = true;
        $this->validate();
        $this->delegue_save->city = $agribusiness->city;
        $this->delegue_save->email = $this->delegue_save->phone.'@setbc.ci';
        $this->delegue_save->save();

        //$agribusiness = Agribusiness::find($delegue_save->agribusiness_id);
        DelegueSave::post(auth()->user()->token(),$this->delegue_save,$agribusiness->pos_id);

        Mail::send('backend.user.createDelegue', ['data' => $this->delegue_save->toArray()], function($message) {
            $message->to([
                'e.botcheme@panelys.com',
                'i.fleifel@panelys.com',
                'a.nadou@panelys.com'
            ])->subject('Demande Création de compte admin delegue');
        });

        // DelegueSave::post(auth()->user()->token(),$this->delegue_save,$agribusiness->pos_id);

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

    	return redirect()->to('/demandes-creations-delegues');
    }

    public function render()
    {
   		$agribusinesses = Agribusiness::all();
        return view('livewire.delegue-save.create-delegue-save', compact('agribusinesses'));
    }
}
