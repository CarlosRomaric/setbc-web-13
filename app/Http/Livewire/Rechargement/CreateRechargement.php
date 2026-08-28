<?php

namespace App\Http\Livewire\Rechargement;

use App\Http\Clients\PushClient;
use App\Models\Delegation;
use App\Models\Rechargement;
use Livewire\WithFileUploads;
use Aws\S3\Exception\S3Exception;
use Aws\S3\S3Client;
use Illuminate\Support\Facades\Mail;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Exception;
use Log;
class CreateRechargement extends ModalComponent
{
    use LivewireAlert, WithFileUploads;

    public $rechargement;
    public $pj;
    public $user;
    public $number;
    public $fee;
    public $amount;
    public $delegation;
    public $locality;
    public $token;
    public $banks;
    public $banque;
    public $loading = false;




    protected $rules = [
        'rechargement.autor' => 'required|string',
        'rechargement.reference' => 'required|string',
        'rechargement.status' => 'required|string',
        'rechargement.title' => 'required|string',
        'rechargement.amount' => 'required|numeric',
        'rechargement.date' => 'required|date',
        'rechargement.locality' => 'required',
        'rechargement.bank' => 'required',
        'pj' => 'required',
        'delegation' => 'required'
    ];

    public function mount()
    {
        $this->rechargement = new Rechargement();
        $this->user = auth()->user();

        $this->number = $this->user->getSolde()->object[0]->number ?? '';
        $this->rechargement->date = date('Y-m-d H:i:s');
        $this->rechargement->autor = auth()->user()->firstname . ' ' . auth()->user()->lastname;
        $this->delegation = auth()->user()->agribusiness->delegation->delegation_name;

        //dd($this->bank, 'test');
    }

    public function fee()
    {
        $amount = str_replace(' ', '', $this->rechargement->amount);
        $fee = $this->user->fee($amount, $this->number);

        if (isset($fee->object)) {
            $this->feeError = null;
            $this->fee = format_amount($fee->object->fees);
            $this->amount = format_amount($amount + $fee->object->fees);

            return;
        }

        $this->appliquerFraisNuls('fee', $amount, $fee);
    }

    public function feeInverse()
    {
        $amount = str_replace(' ', '', $this->amount);
        $fee = $this->user->feeInverse($amount, $this->number);

        if (isset($fee->object)) {
            $this->feeError = null;
            $this->fee = format_amount($fee->object->fees);
            $this->rechargement->amount = format_amount($amount - $fee->object->fees);

            return;
        }

        $this->appliquerFraisNuls('feeInverse', $amount, $fee);
    }

    /**
     * ========================================================================
     *  QUAND LA PASSERELLE NE RÉPOND PAS : FRAIS NULS
     * ========================================================================
     *
     * Aucun frais n'est applicable au rechargement par banque : le montant
     * déposé et le montant rechargé sont le même. Les deux champs qui les
     * distinguaient — « Frais » et « Montant hors Frais » — ne sont donc plus
     * affichés, et l'utilisateur ne saisit plus que le montant du dépôt.
     *
     * Conséquence directe : la valeur enregistrée ne peut plus dépendre d'un
     * appel réseau qui aboutit. Si la passerelle ne rend pas de barème, on
     * retient zéro et le montant du dépôt passe tel quel. Le formulaire ne peut
     * donc plus se bloquer sur un champ que personne ne voit.
     *
     * ⚠️ CE REPLI EST UNE DÉCISION MÉTIER, PAS UN RATTRAPAGE TECHNIQUE.
     * Le jour où des frais redeviennent applicables, la passerelle les rendra
     * et ils seront honorés — le repli ne s'applique QUE lorsqu'elle se tait.
     * Mais s'ils redevenaient non nuls PENDANT une panne de la passerelle, une
     * demande serait enregistrée sans eux. D'où la trace ci-dessous : elle
     * nomme le montant retenu, pour que le cas soit reconstituable.
     *
     * ⚠️ CE CAS ÉTAIT AUPARAVANT TOTALEMENT SILENCIEUX. Le
     * « if (isset($fee->object)) » n'avait pas de branche « sinon » : quand la
     * passerelle refusait la demande sans lever d'exception — donc sans passer
     * par le log du client HTTP — il ne se passait RIEN. Ni valeur, ni trace,
     * ni message.
     */
    private function appliquerFraisNuls(string $appel, $montant, $reponse): void
    {
        \Log::warning('CreateRechargement::' . $appel . ' — barème indisponible, frais retenus à 0', [
            'user_id' => optional($this->user)->id,
            'accountNumber' => $this->number,
            'montant' => $montant,
            'reponse' => $reponse,
        ]);

        $this->fee = format_amount(0);
        $this->amount = format_amount($montant);
        $this->rechargement->amount = format_amount($montant);
    }

    public function updatedAmount()
    {
        $this->feeInverse();
    }

    public function updatedRechargementAmount()
    {
        $this->fee();
    }




    public function listOfBank()
    {
        $pushClient = new PushClient();

        $listOfBanks = $pushClient->listOfBanks();

        if (!is_null($listOfBanks) && $listOfBanks->object != null) {
            return $listOfBanks->object;
        }

        return [];
    }



    public function save()
    {

        $this->loading = true;

        // ⚠️ FILET DE SÉCURITÉ, ET IL EST NÉCESSAIRE.
        //
        // « rechargement.amount » n'a plus de champ à l'écran : il est calculé.
        // Or c'est LUI qui porte la règle « required|numeric » et c'est LUI qui
        // est enregistré — pas le montant du dépôt que l'utilisateur saisit.
        //
        // Il peut donc être encore vide ici : l'utilisateur a validé avant que
        // le calcul ne réponde, ou le calcul n'a jamais été déclenché. Sans ce
        // filet, la validation dirait « le champ montant est obligatoire », en
        // désignant un champ que personne ne voit et que personne ne peut
        // remplir — une impasse sans explication.
        //
        // Les frais étant nuls, le montant du dépôt fait foi.
        if (empty($this->rechargement->amount) && ! empty($this->amount)) {
            $this->rechargement->amount = $this->amount;
        }

        $this->rechargement->amount = str_replace(' ', '', $this->rechargement->amount);
        $this->rechargement->supply_amount = str_replace(' ', '', $this->amount);
        $this->rechargement->reference = (string) time();
        $this->rechargement->status = 'PENDING';
        $this->rechargement->visible = 1;
        $this->rechargement->type = 'BANQUE';

        $this->validate();

        $path = storage_path('app/public/');

        if (!is_null($this->pj) && $this->pj->getSize() > 20000000) {

            $this->alert('error', 'Fichier trop lourd la taille maximale est de 2M.', [
                'position' => 'top-end',
                'timer' => 3000,
                'toast' => true,
                'text' => '',
                'width' => '300',
            ]);

            return false;
        }

        if ($this->pj != false) {

            $this->rechargement->pj = $this->pj->store('pj', 'public');
            $file = $path . $this->rechargement->pj;

        } else {

            $this->alert('error', 'Veuillez charger la pièce jointe', [
                'position' => 'top-end',
                'timer' => 3000,
                'toast' => true,
                'text' => '',
                'width' => '300',
            ]);

            return false;
        }

        $this->rechargement->user_id = $this->user->id;
        //dd($this->rechargement);
        $this->rechargement->save();

        $data = [
            "objet" => 'Demande de rechargement',
            "pj" => $this->rechargement->pj,
            "amount" => $this->rechargement->amount,
            "agribusiness_name" => $this->user->agribusiness->name,
            "sigle" => $this->user->agribusiness->sigle,
            // "file" => env('APP_URL').$this->rechargement->pj
            "delegation" => $this->delegation,
            "locality" => $this->rechargement->locality,

        ];



        $env = env('APP_ENV', 'production');


        $emails = config('emails')[$env];

        Mail::send('backend.rechargement.mail', ["data" => $data], function ($message) use ($data, $emails) {
            $message->to($emails, '')->subject($data["objet"]);
            $message->attach(public_path() . "/storage/" . $this->rechargement->pj);
        });


        $S3Aws = $this->S3Aws($file);

        $posId = $this->user->agribusiness->pos_id;
        $senderNumber = $this->user->username_panelys;
        $refpartner = $this->rechargement->reference;
        //$uridocument = $uri = $S3Aws['@metadata']['effectiveUri'];
        $uridocument = $this->rechargement->pj;

        $comment = $this->rechargement->title;

        $amount = str_replace(' ', '', $this->amount);


        $bankAppro = $this->rechargement->bank;
        foreach ($this->banks as $bank) {
            if ($bank['name'] == $this->rechargement->bank) {
                $bankAppro = $bank['name'];
                $rib = $bank['rib'];
            }
        }

        $data = <<<DATA
         {"posId":"$posId",
         "senderNumber":"$senderNumber",
         "refpartner":"$refpartner",
         "uridocument":"$uridocument",
         "channel":"PROVISIONNING_CHANNEL_BANK",
         "channelOption":"$bankAppro",
         "libelle":"$rib",
         "comment":"$comment",
         "amount":"$amount",
         "origin":"SETBC"
         }
         DATA;

        $query = $this->user->RechargementS3AwsPanelys($data);

        $this->alert('success', 'Demande envoyé avec succès.', [
            'position' => 'top-end',
            'timer' => 3000,
            'toast' => true,
            'text' => '',
            'width' => '300',
        ]);

        $this->reset();
        $this->closeModal();
        sleep(5);
        $this->loading = false;
        $this->emit('refreshList');


        return redirect()->to('/rechargements/historique');
    }

    public function S3Aws($file)
    {

        $bucketName = 'gelico-qa-s3-bucket';
        $IAM_KEY = 'AKIAUFBAR4KXUBL2CJ4V';
        $IAM_SECRET = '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';
        $keyName = 'file_' . time();

        try {

            $s3 = S3Client::factory(
                array(
                    'credentials' => array(
                        'key' => $IAM_KEY,
                        'secret' => $IAM_SECRET
                    ),
                    'version' => 'latest',
                    'region' => 'us-east-1'
                )
            );

        } catch (Exception $e) {

            die("Error: " . $e->getMessage());
        }

        $pathInS3 = 'https://s3.us-east-1.amazonaws.com/' . $bucketName . '/' . $keyName;

        try {

            return $s3->putObject(
                array(
                    'Bucket' => $bucketName,
                    'Key' => $keyName,
                    'SourceFile' => $file,
                    'StorageClass' => 'REDUCED_REDUNDANCY',
                )
            );

        } catch (S3Exception $e) {
            dd('Error:' . $e->getMessage());
        } catch (Exception $e) {
            dd('Error:' . $e->getMessage());
        }
    }

    public function render()
    {
        $delegations = Delegation::all();
        $this->banks = $this->listOfBank();
        $data = [
            'delegations' => $delegations,
            'banks' => $this->banks
        ];
        return view('livewire.rechargement.create-rechargement')->with($data);
    }
}
