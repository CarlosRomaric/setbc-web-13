<?php

namespace App\Http\Livewire\User;

use Log;
use App\Models\User;
use Livewire\Component;
use App\Models\Reclamation;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\Mail;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class UserReclamation extends ModalComponent
{
    use LivewireAlert, WithFileUploads;

    public $user, $userId, $matriculeUser, $userFullname, $contactUser, $cooperative, $matriculeCooperative, $delegation;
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
        $this->user = User::where('id', '=', $this->userId)->first();
        $this->matriculeUser = $this->user->reference;
        $this->userFullname = $this->user->lastname . ' ' . $this->user->firstname;
        $this->contactUser = $this->user->phone;
        $this->cooperative = $this->user->agribusiness->name;
        $this->matriculeCooperative = $this->user->agribusiness->reference;
        $this->delegation = $this->user->agribusiness->delegation->delegation_name;
    }

    public function save()
    {
        $this->validate();
        $this->loading = true;

        $data = [
            'objet' => $this->typeReclamation,
            'matriculeUser' => $this->matriculeUser,
            'userFullname' => $this->userFullname,
            'contactUser' => str_replace(' ', '', $this->contactUser),
            'cooperative' => $this->cooperative,
            'matriculeCooperative' => $this->matriculeCooperative,
            'fullname' => $this->fullname,
            'email' => $this->email,
            'contact' => str_replace(' ', '', $this->contact),
            'description' => $this->description,
            'pieceJointe' => $this->pieceJointe,
            'delegation'  => $this->delegation
        ];

        if ($this->pieceJointe) {
            $stored  = $this->pieceJointe->store('pj', 'public');
            $file = storage_path('app/public/' . $stored);
        } else {
            $file = null;
        }

        $emails = ['c.nguetta@push-ci.com', 'i.fleifel@push-ci.com', 'a.nadou@push-ci.com', 'e.botcheme@push-ci.com', 'agbozia@push-ci.com', 'r.gnaba@push-ci.com', 's.ehui@push-ci.com', 'd.korahi@push-ci.com', 'o.koffi@push-ci.com'];

        try {

            //enregistrement de la reclamationdans la table reclamation
            $reclamation = new Reclamation();
            $firstPrefix = random_int(100, 999);
            $secondPrefix = random_int(100, 999);
            $reclamation->canal = 'Administration';
            $reclamation->reference = "REC-{$firstPrefix}-{$secondPrefix}";
            $reclamation->initiator = $this->fullname;
            $reclamation->email = $this->email;
            $reclamation->phone = $this->contact;
            $reclamation->reclamation_type = $this->typeReclamation;
            $reclamation->description = $this->description;
            $reclamation->attachment = (empty($this->pieceJointe)) ? '' : $this->pieceJointe->getClientOriginalName();

            $reclamation->message_content = json_encode($data);
            $reclamation->statut = 'En attente';
            $reclamation->agribusiness_id = $this->user->agribusiness->id;
            $reclamation->save();

            $data['reference'] = $reclamation->reference;

            $data['dateReclamation'] = date("d/m/Y H:i:s", strtotime($reclamation->created_at));

            $emailInitiator = $this->email;


            $emailInitiator = $this->email;

            Mail::send('backend.reclamation.accusee-reception', ["data" => $data], function ($message) use ($data, $emailInitiator) {
                $message->to($emailInitiator, '')
                    ->subject('SETBC_RECLAMATION ACCUSÉ DE RECEPTION : ' . $data["objet"]);
            });

            Mail::send('backend.reclamation.user-mail', ["data" => $data], function ($message) use ($data, $emails, $file) {
                $message->to($emails, '')
                    ->subject('SETBC_RECLAMATION UTILISATEUR ' . $data['reference'] . ' : ' . $data["objet"]);
                Log::info("attachement location");
                Log::info($file);
                if (file_exists($file)) {
                    Log::info("image link: " . public_path() . "/pj/" . $file);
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
            dd($e);
            $this->alert('error', 'Échec de l\'envoi de la réclamation. Veuillez réessayer.');
        } finally {
            $this->loading = false;
            $this->reset(['fullname', 'email', 'contact', 'typeReclamation', 'description', 'pieceJointe']);
        }

        $this->closeModal();
    }

    public function render()
    {
        return view('livewire.user.user-reclamation');
    }
}
