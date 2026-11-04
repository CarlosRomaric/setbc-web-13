<?php

namespace App\Http\Livewire\Reclamation;

use Log;
use Livewire\Component;
use App\Models\Purchase;
use App\Models\Delegation;
use App\Models\Reclamation;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\Mail;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Models\Reclamation as ModelsReclamation;

class ReclamationComponent extends ModalComponent
{
    use LivewireAlert, WithFileUploads;



    public $purchaseId;
    public $fullname, $email, $contact;
    public $purchase, $reference, $dateTransaction, $delegue, $producteur, $montant, $poids;
    public $typeReclamation, $description, $pieceJointe;
    public string $motif = 'Réclamation Achat';
    public $cooperative, $contactDelegue, $contactProducteur, $matriculeProducteur, $matriculeDelegue, $matriculeCoop;
    public $delegationRegional, $departement, $typeAchat, $modeAchat, $produit;
    public $loading = false;

    protected $rules = [
        'fullname'        => ['required', 'string', 'max:255', 'regex:/^[\p{L}\s\'\-]+$/u'],
        'email'           => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z0-9._\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}$/'],
        'contact'         => ['required', 'string', 'max:20', 'regex:/^(01|05|07)[\s]?\d{2}[\s]?\d{2}[\s]?\d{2}[\s]?\d{2}$/'],
        'description'     => 'required',
        'typeReclamation' => 'required',
        'pieceJointe'     => 'nullable|file|mimes:jpg,png,pdf|max:2048',
    ];

    public function messages()
    {
        return [
            'fullname.regex'  => 'Le nom ne doit contenir que des lettres, espaces, tirets ou apostrophes',
            'contact.regex'   => 'Le numéro de téléphone doit commencer par 01, 05 ou 07 et contenir 10 chiffres',
            'email.regex'     => 'L\'adresse email doit être au format valide (ex: nom.prenom@domaine.com)',
            'required'        => "Veuillez remplir ce champ",
        ];
    }

    public function exported() {}

    public function mount()
    {
        $this->purchase = Purchase::where('id', '=', $this->purchaseId)->first();
        $this->reference = $this->purchase->reference;
        $directionRegional = Delegation::where('id', '=', $this->purchase->user->agribusiness->delegation_id)->first();
        $this->delegationRegional = $directionRegional->delegation_name;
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
        $this->modeAchat = $this->purchase->origin;
        $this->cooperative = $this->purchase->user->agribusiness->name;
        $this->matriculeCoop = $this->purchase->user->agribusiness->reference;
        $this->contactDelegue = $this->purchase->user->phone;
        $this->matriculeDelegue = $this->purchase->user->reference;
        $this->contactProducteur = $this->purchase->farmer->phone;
        $this->matriculeProducteur = $this->purchase->farmer->identifier;
        $this->produit = $this->purchase->year->speculation->speculation_name;

        switch ($this->purchase->status) {
            case ('PAYE'):
                if (!empty($this->purchase->depotventes->toArray())) {
                    $this->typeAchat = 'DEPOT VENTE';
                } else {
                    $this->typeAchat = ' VENTE DIRECTE';
                }

                break;

            case ('IMPAYE'):
                if (!empty($this->purchase->depotventes->toArray())) {
                    $this->typeAchat = 'DEPOT VENTE';
                } else {
                    $this->typeAchat = ' VENTE DIRECTE';
                }
                break;

            case ('NULL'):
                $this->typeAchat = 'DEPOT VENTE';
                break;

            default:
                # code...
                break;
        }
    }

    public function save()
    {
        $this->loading = true;
        $this->validate();
        $data = [
            'objet' => $this->typeReclamation,
            'motif' => $this->motif,
            'matriculeCoop' => $this->matriculeCoop,
            'cooperative' => $this->cooperative,
            'delegationRegional' => $this->delegationRegional,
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
            'modeAchat' => $this->modeAchat,
            'typeAchat' => $this->typeAchat,
            'dateTransaction' => date('d-m-Y H:i:s', strtotime($this->purchase->created_at)),
            'description' => $this->description,
            'produit' => $this->produit
        ];

        if ($this->pieceJointe) {
            $stored = $this->pieceJointe->store('pj', 'public');
            $file = storage_path() . '/app/public/' . $stored;
            $data['attachmentPath'] = $stored;
        } else {
            $file = null;
        }

        // $rec_model = ModelsReclamation::create([

        //     'reference' => $this->reference,
        //     'transaction_date' => $this->purchase->created_at,
        //     'delegue' => $this->delegue,
        //     'producteur' => $this->producteur,
        //     'montant' => $this->montant,
        //     'poids' => $this->poids,
        //     'nom_prenoms' => $this->fullname,
        //     'email' => $this->email,
        //     'contact' => $this->contact,
        //     'type_reclamation' => $this->typeReclamation,
        //     'piece_jointe' => $file,
        //     'description' => $this->description,
        //     'purchase_id' => $this->purchase->id,
        //     'user_id' => $this->purchase->user->id,
        //     'year_id' => $this->purchase->year->id,

        // ]);


        $emails = ['c.nguetta@push-ci.com', 'i.fleifel@push-ci.com', 'a.nadou@push-ci.com', 'e.botcheme@push-ci.com', 'agbozia@push-ci.com', 'r.gnaba@push-ci.com', 's.ehui@push-ci.com', 'd.korahi@push-ci.com', 'o.koffi@push-ci.com'];

        try {
            $reclamation = new Reclamation();
            $firstPrefix = random_int(100, 999);
            $secondPrefix = random_int(100, 999);
            $reclamation->canal = 'Historique des achats';
            $reclamation->reference = "REC-{$firstPrefix}-{$secondPrefix}";
            $reclamation->initiator = $this->fullname;
            $reclamation->email = $this->email;
            $reclamation->phone = $this->contact;
            $reclamation->reclamation_type = $this->typeReclamation;
            $reclamation->motif = $this->motif;
            $reclamation->description = $this->description;
            $reclamation->attachment = (empty($this->pieceJointe)) ? '' : $this->pieceJointe->getClientOriginalName();

            $reclamation->message_content = json_encode($data);
            $reclamation->statut = 'En attente';
            $reclamation->agribusiness_id = $this->purchase->user->agribusiness->id;
            if(auth()->user()->type=="ADG")
            {
                $reclamation->user_id = auth()->user()->id;
            }
            else
            {
                $reclamation->user_id = null;
            }
            $reclamation->save();

            //$data['reference'] = $reclamation->reference;

            $data['dateReclamation'] = date("d/m/Y H:i:s", strtotime($reclamation->created_at));

            $emailInitiator = $this->email;

            Mail::send('backend.reclamation.accusee-reception', ["data" => $data], function ($message) use ($data, $emailInitiator) {
                $message->to($emailInitiator, '')
                    ->subject('SETBC_RECLAMATION ACCUSÉ DE RECEPTION : ' . $data["objet"]);
            });

            Mail::send('backend.reclamation.mail', ["data" => $data], function ($message) use ($data, $emails, $file, $reclamation) {
                $message->to($emails, '')->subject('SETBC_RECLAMATION HISTORIQUE DES ACHATS ' . $reclamation->reference . ' : ' . $data["objet"]);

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
        return view('livewire.reclamation.reclamation-component');
    }
}
