<?php

namespace App\Http\Livewire\Reclamation;

use App\Models\Depotvente;
use App\Models\Reclamation;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class ReclamationDepotVente extends ModalComponent
{
    use LivewireAlert, WithFileUploads;

    public $depotventeId;
    public $fullname, $email, $contact;
    public $depotvente, $reference, $dateTransaction, $dateEcheance;
    public $delegue, $producteur, $montant, $poids, $produit;
    public $cooperative, $matriculeCoop, $departement, $delegationRegional;
    public $contactDelegue, $contactProducteur, $matriculeProducteur, $matriculeDelegue;
    public $typeReclamation, $description, $pieceJointe;
    public string $motif = 'Réclamation Achat';
    public $loading = false;

    public function rules()
    {
        return [
            'fullname'        => ['required', 'string', 'max:255', 'regex:/^[\p{L}\s\'\-]+$/u'],
            'email'           => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z0-9._\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}$/'],
            'contact'         => ['required', 'string', 'max:20', 'regex:/^(01|05|07)[\s]?\d{2}[\s]?\d{2}[\s]?\d{2}[\s]?\d{2}$/'],
            'description'     => 'required',
            'typeReclamation' => 'required',
            'pieceJointe'     => 'nullable|file|mimes:jpg,png,pdf|max:2048',
        ];
    }

    public function messages()
    {
        return [
            'fullname.regex' => 'Le nom ne doit contenir que des lettres, espaces, tirets ou apostrophes',
            'contact.regex'  => 'Le numéro de téléphone doit commencer par 01, 05 ou 07 et contenir 10 chiffres',
            'email.regex'    => 'L\'adresse email doit être au format valide (ex: nom.prenom@domaine.com)',
            'required'       => 'Veuillez remplir ce champ',
        ];
    }

    public function mount()
    {
        $this->depotvente = Depotvente::with([
            'purchase.purchaseItems',
            'purchase.user.agribusiness.delegation',
            'purchase.year.speculation',
            'farmer',
        ])->findOrFail($this->depotventeId);

        $purchase     = $this->depotvente->purchase;
        $agribusiness = $purchase->user->agribusiness;

        $this->reference          = $purchase->reference;
        $this->dateTransaction    = date('d-m-Y H:i:s', strtotime($purchase->created_at));
        $this->dateEcheance       = date('d-m-Y', strtotime($this->depotvente->due_date));
        $this->delegue            = $purchase->user->lastname . ' ' . $purchase->user->firstname;
        $this->producteur         = $this->depotvente->farmer->lastname . ' ' . $this->depotvente->farmer->firstname;
        $this->montant            = format_amount($purchase->purchaseItems->reduce(fn ($t, $i) => $t + $i->amount, 0));
        $this->poids              = $purchase->purchaseItems->reduce(fn ($t, $i) => $t + $i->weight, 0);
        $this->produit            = $purchase->year->speculation->speculation_name;
        $this->cooperative        = $agribusiness->name;
        $this->matriculeCoop      = $agribusiness->reference;
        $this->departement        = $agribusiness->departement;
        $this->delegationRegional = optional($agribusiness->delegation)->delegation_name ?? '';
        $this->contactDelegue     = $purchase->user->phone;
        $this->matriculeDelegue   = $purchase->user->reference;
        $this->contactProducteur  = $this->depotvente->farmer->phone;
        $this->matriculeProducteur = $this->depotvente->farmer->identifier;
    }

    public function save()
    {
        $this->loading = true;
        $this->validate();

        $data = [
            'objet'               => $this->typeReclamation,
            'motif'               => $this->motif,
            'cooperative'         => $this->cooperative,
            'matriculeCoop'       => $this->matriculeCoop,
            'delegationRegional'  => $this->delegationRegional,
            'departement'         => $this->departement,
            'fullname'            => $this->fullname,
            'contact'             => $this->contact,
            'email'               => $this->email,
            'reference'           => $this->reference,
            'dateTransaction'     => $this->dateTransaction,
            'dateEcheance'        => $this->dateEcheance,
            'delegue'             => $this->delegue,
            'matriculeDelegue'    => $this->matriculeDelegue,
            'contactDelegue'      => $this->contactDelegue,
            'producteur'          => $this->producteur,
            'matriculeProducteur' => $this->matriculeProducteur,
            'contactProducteur'   => $this->contactProducteur,
            'montant'             => $this->montant,
            'poids'               => $this->poids,
            'produit'             => $this->produit,
            'description'         => $this->description,
        ];

        $file = null;
        if ($this->pieceJointe) {
            $stored = $this->pieceJointe->store('pj', 'public');
            $file   = storage_path('app/public/' . $stored);
            $data['attachmentPath'] = $stored;
        }

        $emails = [
            'c.nguetta@push-ci.com',
            'i.fleifel@push-ci.com',
            'a.nadou@push-ci.com',
            'e.botcheme@push-ci.com',
            'agbozia@push-ci.com',
            'r.gnaba@push-ci.com',
            's.ehui@push-ci.com',
            'd.korahi@push-ci.com',
            'o.koffi@push-ci.com',
        ];

        try {
            $reclamation                   = new Reclamation();
            $reclamation->canal            = 'Dépôt Vente';
            $reclamation->reference        = 'REC-' . random_int(100, 999) . '-' . random_int(100, 999);
            $reclamation->initiator        = $this->fullname;
            $reclamation->email            = $this->email;
            $reclamation->phone            = $this->contact;
            $reclamation->reclamation_type = $this->typeReclamation;
            $reclamation->motif            = $this->motif;
            $reclamation->description      = $this->description;
            $reclamation->attachment       = $this->pieceJointe ? $this->pieceJointe->getClientOriginalName() : '';
            $reclamation->message_content  = json_encode($data);
            $reclamation->statut           = 'En attente';
            $reclamation->agribusiness_id  = $this->depotvente->purchase->user->agribusiness->id;
            $reclamation->save();

            $data['dateReclamation'] = now()->format('d/m/Y H:i:s');

            $emailInitiator = $this->email;

            Mail::send('backend.reclamation.accusee-reception', ['data' => $data], function ($message) use ($data, $emailInitiator) {
                $message->to($emailInitiator)
                    ->subject('SETBC_RECLAMATION ACCUSÉ DE RECEPTION : ' . $data['objet']);
            });

            Mail::send('backend.reclamation.depot-vente-mail', ['data' => $data], function ($message) use ($data, $emails, $file, $reclamation) {
                $message->to($emails)
                    ->subject('SETBC_RECLAMATION DÉPÔT VENTE ' . $reclamation->reference . ' : ' . $data['objet']);
                if ($file && file_exists($file)) {
                    $message->attach($file);
                }
            });

            $this->alert('success', 'Votre réclamation a été soumise. Elle sera traitée dans les meilleurs délais. Le support SETBC vous contactera si nécessaire.', [
                'position' => 'center',
                'timer'    => 14000,
                'height'   => '400',
                'width'    => '700',
            ]);
        } catch (\Exception $e) {
            Log::error('ReclamationDepotVente::save() — ' . $e->getMessage());
            $this->alert('error', 'Échec de l\'envoi de la réclamation. Veuillez réessayer.');
        } finally {
            $this->loading = false;
            $this->reset(['fullname', 'email', 'contact', 'typeReclamation', 'description', 'pieceJointe']);
        }

        $this->closeModal();
    }

    public function render()
    {
        return view('livewire.reclamation.reclamation-depot-vente');
    }
}
