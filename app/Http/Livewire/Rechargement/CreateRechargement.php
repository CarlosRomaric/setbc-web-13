<?php

namespace App\Http\Livewire\Rechargement;

use App\Http\Clients\PushClient;
use App\Models\Delegation;
use App\Services\Rechargement\AlerteRechargementNonTransmis;
use App\Services\Rechargement\ReponseBareme;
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

    /**
     * Le code de barème rendu par le dernier calcul de frais.
     *
     * ⚠️ DÉCLARÉE, ET CE N'EST PAS DU ZÈLE. Écrire dans une propriété Livewire
     * qui n'existe pas ne lève rien en PHP : elle est créée à la volée,
     * sérialisée vers le navigateur, et fait échouer la requête SUIVANTE avec
     * « PropertyNotFoundException ». Ce défaut a déjà atteint la QA sur ce même
     * composant.
     *
     * Null signifie « la passerelle n'a rendu aucun code » — et c'est
     * précisément le cas où la demande n'atteindra pas Panelys.
     */
    public $feesCode = null;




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
        $bareme = ReponseBareme::depuis($this->user->fee($amount, $this->number));

        if ($bareme->estExploitable()) {
            $this->feesCode = $bareme->feesCode();
            $this->fee = format_amount($bareme->frais());
            $this->amount = format_amount($amount + $bareme->frais());

            return;
        }

        $this->appliquerFraisNuls('fee', $amount, $bareme);
    }

    public function feeInverse()
    {
        $amount = str_replace(' ', '', $this->amount);
        $bareme = ReponseBareme::depuis($this->user->feeInverse($amount, $this->number));

        if ($bareme->estExploitable()) {
            $this->feesCode = $bareme->feesCode();
            $this->fee = format_amount($bareme->frais());
            $this->rechargement->amount = format_amount($amount - $bareme->frais());

            return;
        }

        $this->appliquerFraisNuls('feeInverse', $amount, $bareme);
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
    private function appliquerFraisNuls(string $appel, $montant, ReponseBareme $bareme): void
    {
        \Log::warning('CreateRechargement::' . $appel . ' — barème indisponible, frais retenus à 0', [
            'user_id' => optional($this->user)->id,
            'accountNumber' => $this->number,
            'montant' => $montant,
            'reponse' => $bareme->contenu(),
        ]);

        // ⚠️ ON EFFACE LE CODE DE BARÈME, ON NE LE LAISSE PAS TRAÎNER.
        // Un code resté d'un calcul PRÉCÉDENT ferait croire, à l'enregistrement,
        // que la demande va aboutir alors que le dernier calcul a échoué. Le
        // montant saisi change à chaque frappe : le code doit suivre le dernier
        // calcul, pas le meilleur.
        $this->feesCode = null;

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


        // ⚠️ $rib EST INITIALISÉ AVANT LA BOUCLE, ET C'EST NÉCESSAIRE.
        // Il n'était défini qu'À L'INTÉRIEUR du « if ». Quand aucune banque de
        // la liste ne correspondait — liste vide parce que la passerelle n'a pas
        // répondu, ou banque renommée chez Panelys — la variable n'existait pas
        // du tout. Le heredoc ci-dessous l'interpolait quand même : PHP émettait
        // un avertissement et écrivait une chaîne vide. La demande partait donc
        // avec un « libelle » vide, sans que rien ne le signale.
        $rib = '';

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

        // ====================================================================
        //  CE QUI EST RÉELLEMENT PARTI EST ÉCRIT EN BASE
        // ====================================================================
        //
        // Avant, le retour de l'appel n'était JAMAIS consulté : la variable
        // $query était affectée puis abandonnée, et l'alerte de succès
        // s'affichait quoi qu'il arrive. Une demande jamais transmise et une
        // demande transmise portaient la même ligne, le même « PENDING », et le
        // même message rassurant. Personne ne pouvait savoir laquelle relancer.
        //
        // ⚠️ POURQUOI LE CRITÈRE EST LE BARÈME ET NON LA RÉPONSE DE PUSH.
        // On sait, par constat de production, qu'une demande n'arrive chez
        // Panelys que si le calcul des frais a rendu un code de barème réel. On
        // ne sait PAS, en revanche, à quoi ressemble une réponse RÉUSSIE de
        // doCoopProvision — son contrat n'est documenté nulle part de notre
        // côté. Plutôt que d'inventer un critère sur l'appel qui engage de
        // l'argent, on s'appuie sur ce qui est établi et on CONSERVE la réponse
        // brute. Le jour où Panelys précise ce contrat, la correction tient en
        // une ligne, et l'historique sera déjà là pour la vérifier.
        $transmise = ! is_null($this->feesCode);

        $this->rechargement->push_fees_code = $this->feesCode;
        $this->rechargement->push_transmitted = $transmise;
        $this->rechargement->push_response = json_encode($query);
        $this->rechargement->push_attempts = 1;
        $this->rechargement->push_last_attempt_at = now();
        $this->rechargement->save();

        if (! $transmise) {
            \Log::warning('CreateRechargement::save — demande non transmise à PUSH', [
                'rechargement_id' => $this->rechargement->id,
                'reference' => $this->rechargement->reference,
                'user_id' => optional($this->user)->id,
                'reponse_push' => $query,
            ]);

            // ⚠️ L'ALERTE PART AVANT LE MESSAGE À L'ÉCRAN, ET C'EST L'ORDRE QUI
            // COMPTE. Le bandeau disparaît au bout de quelques secondes et la
            // fenêtre se referme ; l'email est la seule trace qui subsiste chez
            // le demandeur. S'il ne devait en rester qu'un, c'est lui.
            app(AlerteRechargementNonTransmis::class)->envoyer($this->rechargement);

            // ⚠️ ON NE DIT PLUS « ENVOYÉ AVEC SUCCÈS » QUAND RIEN N'EST PARTI.
            // La demande est bien ENREGISTRÉE — la pièce jointe, le montant et
            // la banque sont conservés, rien n'est à ressaisir — mais elle n'a
            // pas atteint Panelys. Le message le dit tel quel : c'est la seule
            // façon pour l'utilisateur de savoir qu'il a quelque chose à faire.
            $this->alert('warning', "Demande enregistrée, mais non transmise.", [
                'position' => 'top-end',
                'timer' => 8000,
                'toast' => true,
                'text' => "Relancez-la depuis l'historique des rechargements.",
                'width' => '400',
            ]);
        } else {
            $this->alert('success', 'Demande envoyé avec succès.', [
                'position' => 'top-end',
                'timer' => 3000,
                'toast' => true,
                'text' => '',
                'width' => '300',
            ]);
        }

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
