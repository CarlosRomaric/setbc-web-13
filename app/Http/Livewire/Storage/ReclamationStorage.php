<?php

namespace App\Http\Livewire\Storage;

use Log;

use App\Models\Storage;
use Livewire\Component;
use App\Models\Reclamation;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\Mail;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class ReclamationStorage extends ModalComponent
{
    use LivewireAlert, WithFileUploads;

    public $storage, $storageId;
    public $nameStorage, $villageStorage, $departement, $cooperative, $matriculeCooperative;
    public $fullname, $email, $contact, $typeReclamation, $description, $pieceJointe;
    public $loading = false;

    protected $rules = [
        'fullname' => 'required',
        'email' => 'required|email',
        'contact' => 'required',
        'description' => 'required',
        'typeReclamation' => 'required',
        'pieceJointe' => 'nullable|file|mimes:jpg,png,pdf|max:2048',
    ];

    public function messages()
    {
        return [
            'required' => "Veuillez remplir ce champ",
        ];
    }

    public function mount()
    {

        $this->storage = Storage::where('id', '=', $this->storageId)->first();
        $this->nameStorage = $this->storage->name;
        $this->villageStorage = $this->storage->town;
        $this->cooperative = $this->storage->agribusiness->name;
        $this->matriculeCooperative = $this->storage->agribusiness->reference;
        $this->departement = $this->storage->agribusiness->departement;
    }

    public function save()
    {
        $this->validate();
        $this->loading = true;

        $data = [
            'objet' => $this->typeReclamation,
            'nameStorage' => $this->nameStorage,
            'villageStorage' => $this->villageStorage,
            'cooperative' => $this->cooperative,
            'matriculeCooperative' => $this->matriculeCooperative,
            'departement' => $this->departement,
            'fullname' => $this->fullname,
            'email' => $this->email,
            'contact' => $this->contact,
            'description' => $this->description,
            'pieceJointe' => $this->pieceJointe,
        ];

        if ($this->pieceJointe) {
            $data['pieceJointe'] = $this->pieceJointe->store('pj', 'public');
            $filename = $this->pieceJointe->getClientOriginalName();
            $file = storage_path('app/public/' . $data['pieceJointe']);
        } else {
            $file = null;
        }

        $emails = ['c.nguetta@push-ci.com', 'i.fleifel@push-ci.com', 'a.nadou@push-ci.com', 'e.botcheme@push-ci.com', 'agbozia@push-ci.com', 'r.gnaba@push-ci.com', 's.ehui@push-ci.com', 'd.korahi@push-ci.com', 'o.koffi@push-ci.com'];
        //$emails = ['c.nguetta@push-ci.com'];

        try {
            //enregistrement de la reclamationdans la table reclamation
            $reclamation = new Reclamation();
            $firstPrefix = random_int(100, 999);
            $secondPrefix = random_int(100, 999);
            $reclamation->canal = 'Magasin';
            $reclamation->reference = "REC-{$firstPrefix}-{$secondPrefix}";
            $reclamation->initiator = $this->fullname;
            $reclamation->email = $this->email;
            $reclamation->phone = $this->contact;
            $reclamation->reclamation_type = $this->typeReclamation;
            $reclamation->description = $this->description;
            $reclamation->attachment = (empty($this->pieceJointe)) ? '' : $this->pieceJointe->getClientOriginalName();

            $reclamation->message_content = json_encode($data);
            $reclamation->statut = 'En attente';
            $reclamation->agribusiness_id = $this->storage->agribusiness->id;
            $reclamation->save();
            $data['reference'] = $reclamation->reference;
            $data['dateReclamation'] = date('d/m/Y', strtotime($reclamation->created_at));
            $emailInitiator = $this->email;

            Mail::send('backend.reclamation.accusee-reception', ["data" => $data], function ($message) use ($data, $emailInitiator) {
                $message->to($emailInitiator, '')
                    ->subject('SETBC_RECLAMATION ACCUSÉ DE RECEPTION : ' . $data["objet"]);
            });

            Mail::send('backend.reclamation.storage-mail', ["data" => $data], function ($message) use ($data, $emails, $file) {
                $message->to($emails, '')
                    ->subject('SETBC_RECLAMATION MAGASIN ' . $data['reference'] . ' : ' . $data["objet"]);
                Log::info("attachement location");
                Log::info($file);
                if (file_exists($file)) {
                    Log::info("image link: " . public_path() . "/storage/" . $file);
                    $message->attach($file);
                }
            });




            $this->alert('success', 'Votre réclamation a été soumise. Elle sera traitée dans les meilleurs délais. Le support SETBC vous contactera si nécessaire.', [
                'position' => 'top-end',
                'timer' => 14000,
                'position' => 'center',
                'height' => '400',
                'width' => '700'
            ]);
        } catch (\Exception $e) {
            //dd($e);
            $this->alert('error', 'Échec de l\'envoi de la réclamation. Veuillez réessayer.');
        } finally {
            $this->loading = false;
            $this->reset(['fullname', 'email', 'contact', 'typeReclamation', 'description', 'pieceJointe']);
        }

        $this->closeModal();
    }

    public function render()
    {
        return view('livewire.storage.reclamation-storage');
    }
}
