<?php

namespace App\Http\Livewire\Reclamation;

use App\Models\Purchase;
use Livewire\Component;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Illuminate\Support\Facades\Mail;
use Livewire\WithFileUploads;
use Log;

class ReclamationComponent extends ModalComponent
{
    use LivewireAlert, WithFileUploads;



    public $purchaseId;
    public $fullname, $email, $contact;
    public $purchase, $reference, $dateTransaction, $delegue, $producteur, $montant, $poids;
    public $typeReclamation, $description, $pieceJointe;
    public $cooperative, $contactDelegue, $contactProducteur, $matriculeProducteur, $matriculeDelegue, $matriculeCoop;
    public $departement;
    public $loading = false;

    protected $rules = [
        'fullname' => 'required',
        'email' => 'required|email',
        'contact' => 'required',
        'description' => 'required',
        'typeReclamation' => 'required',
        'pieceJointe' => 'nullable|file|mimes:jpg,png,pdf|max:2048',
    ];

    public function mount()
    {
        $this->purchase = Purchase::where('id', '=', $this->purchaseId)->first();
        $this->reference = $this->purchase->reference;
        $this->departement = $this->purchase->user->agribusiness->departement;
        $this->dateTransaction = date('d-m-Y H:i:s', strtotime($this->purchase->created_at));
        $this->delegue = $this->purchase->user->lastname . ' ' . $this->purchase->user->firstname;
        $this->producteur = $this->purchase->farmer->lastname . ' ' . $this->purchase->farmer->firstname;
        $this->montant = format_amount($this->purchase->purchaseItems->reduce(function ($total, $item) {
            return $total + $item->amount;
        }, 0));
        $this->poids = $this->purchase->purchaseItems->reduce(function ($total, $item) {
            return $total + $item->weight;
        }, 0);
        $this->cooperative = $this->purchase->user->agribusiness->name;
        $this->matriculeCoop = $this->purchase->user->agribusiness->reference;
        $this->contactDelegue = $this->purchase->user->phone;
        $this->matriculeDelegue = $this->purchase->user->reference;
        $this->contactProducteur = $this->purchase->farmer->phone;
        $this->matriculeProducteur = $this->purchase->farmer->identifier;
    }

    public function save()
    {
        $this->loading = true;
        $this->validate();
        $data = [
            'objet' => $this->typeReclamation,
            'matriculeCoop' => $this->matriculeCoop,
            'cooperative' => $this->cooperative,
            'departement' => $this->departement,
            'matriculeDelegue' => $this->matriculeDelegue,
            'contactDelegue' => $this->contactDelegue,
            'matriculeProducteur' => $this->matriculeProducteur,
            'contactProducteur' => $this->contactProducteur,
            'fullname' => $this->fullname,
            'contact' => $this->contact,
            'email' => $this->email,
            'pieceJointe' => $this->pieceJointe,
            'reference' => $this->reference,
            'delegue' => $this->delegue,
            'producteur' => $this->producteur,
            'montant' => $this->montant,
            'poids' => $this->poids,
            'dateTransaction' => date('d-m-Y H:i:s', strtotime($this->purchase->created_at)),
            'description' => $this->description,
        ];

        $stored = $this->pieceJointe->store('pj', 'public');
        $file = storage_path() . '/app/public/' . $stored;



        $emails = ['c.nguetta@push-ci.com', 'i.fleifel@push-ci.com', 'a.nadou@push-ci.com', 'e.botcheme@push-ci.com', 'agbozia@push-ci.com', 'r.gnaba@push-ci.com', 's.ehui@push-ci.com'];

        try {
            Mail::send('backend.reclamation.mail', ["data" => $data], function ($message) use ($data, $file, $emails) {
                $message->to($emails, '')->subject($data["objet"]);

                // Vérifie si une pièce jointe a été téléchargée avant de l'ajouter.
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
            $this->alert('error', 'Échec de l\'envoi de la réclamation. Veuillez réessayer.');
        } finally {
            $this->loading = false;
            $this->reset(['fullname', 'email', 'contact', 'typeReclamation', 'description', 'pieceJointe']);
        }


        $this->closeModal();

    }


    public function render()
    {
        return view('livewire.reclamation.reclamation-component');
    }
}
