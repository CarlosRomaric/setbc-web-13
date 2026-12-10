<?php

namespace App\Models;

use App\Constants\RedisConstant;
use App\Enums\RedisKey;
use App\Http\Clients\PushClient;
use App\Traits\RedisTrait;
use App\Traits\TokenTreatment;
use Illuminate\Support\Facades\Redis;
use Log;
use DateTimeInterface;
use Illuminate\Support\Str;
use App\Models\OperationsDelegate;
use Laravel\Passport\HasApiTokens;
use Illuminate\Support\Facades\Http;
use Illuminate\Notifications\Notifiable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Carbon\Carbon;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, UserRoleTrait, RetrievingByTypeTrait, RedisTrait, TokenTreatment;

    /**
     * ============================================================================
     *  LES TYPES DE COMPTE QUI N'EXISTENT QUE RATTACHÉS À UNE COOPÉRATIVE
     * ============================================================================
     *
     * Un compte de l'un de ces types SANS `agribusiness_id` est un compte cassé :
     * son écran des producteurs et ses extractions se ferment sur une liste vide
     * (voir FarmerListService::contraindreLesUtilisateurs()). Au 28/10/2026, les
     * seuls comptes de ces types sans coopérative en PROD étaient des victimes du
     * défaut de Nova décrit sur le champ « Agribusiness » de App\Nova\User.
     *
     * ⚠️ POURQUOI ICI, ET PAS DANS NOVA. C'est une règle de l'application, pas de
     * l'outil d'administration : le jour où un formulaire Livewire ou l'API doit
     * la faire respecter, c'est ici qu'on la cherchera.
     *
     * ⚠️ CE N'EST PAS LA LISTE DES PROFILS QUI ADMINISTRENT UNE COOPÉRATIVE. Des
     * jobs d'export testent `['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG']`
     * pour décider qui voit TOUTE la coopérative ; DELEGUE et MAGASINIER y sont
     * volontairement absents. Remplacer ces tableaux par celui-ci élargirait en
     * silence ce que voient un délégué ou un magasinier.
     *
     * ⚠️ Ne PAS y ajouter DELEGATION ni CONSEIL : ce sont des profils régionaux et
     * nationaux, sans coopérative par construction.
     */
    public const TYPES_RATTACHES_A_UNE_COOPERATIVE = [
        'COOPERATIVE',
        'COOPERATIVE-SUPERVISEUR',
        'ADG',
        'DELEGUE',
        'MAGASINIER',
    ];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var string[]
     */
    protected $fillable = [
        'reference',
        'lastname',
        'firstname',
        'username',
        'username_panelys',
        'email',
        'phone',
        'other_phone',
        'type',
        'password',
        'agribusiness_id',
        'buyer_id',
        'departement',
        'is_active',
        'last_password_change_date'
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_confirmed_at',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'created_at' => 'datetime:Y-m-d H:i:s',
        'updated_at' => 'datetime:Y-m-d H:i:s',
        // Second facteur Nova (pentest V3 / V8) : chiffrés avec APP_KEY.
        'two_factor_secret' => 'encrypted',
        'two_factor_recovery_codes' => 'encrypted:array',
        'two_factor_confirmed_at' => 'datetime',
    ];

    /**
     * Get the user's full name.
     *
     * @return string
     */
    public function getNameAttribute()
    {
        return trim($this->firstname . ' ' . $this->lastname);
    }

    public function setLastPasswordChangeDateAttribute($date)
    {

        if (config('database.default') == 'mysql') {
            $this->attributes['last_password_change_date'] = Carbon::parse($date)->format('Y-m-d H:i:s');
        } else {
            $this->attributes['last_password_change_date'] = Carbon::parse($date)->format('Ymd H:i:s');
        }
        //$this->attributes['last_password_change_date'] = Carbon::parse($date)->format('Ymd H:i:s');
    }

    public function getLastPasswordChangeDateAttribute($date)
    {
        if (config('database.default') == 'mysql') {
            return Carbon::parse($date)->format('Y-m-d H:i:s');
        } else {
            return Carbon::parse($date)->format('Ymd H:i:s');
        }
    }

    public function setCreatedAtAttribute($date)
    {
        if (config('database.default') == 'mysql') {
            $this->attributes['created_at'] = Carbon::parse($date)->format('Y-m-d H:i:s');
        } else {
            $this->attributes['created_at'] = Carbon::parse($date)->format('Ymd H:i:s');
        }
    }

    public function getCreatedAtAttribute($date)
    {
        if (config('database.default') == 'mysql') {
            return Carbon::parse($date)->format('Y-m-d H:i:s');
        } else {
            return Carbon::parse($date)->format('Ymd H:i:s');
        }
    }

    public function setUpdatedAtAttribute($date)
    {
        if (config('database.default') == 'mysql') {
            $this->attributes['updated_at'] = Carbon::parse($date)->format('Y-m-d H:i:s');
        } else {
            $this->attributes['updated_at'] = Carbon::parse($date)->format('Ymd H:i:s');
        }
    }

    public function getUpdatedAtAttribute($date)
    {
        if (config('database.default') == 'mysql') {
            return Carbon::parse($date)->format('Y-m-d H:i:s');
        } else {
            return Carbon::parse($date)->format('Ymd H:i:s');
        }
    }

    public function disable()
    {
        $this->is_active = 0;
        $this->save();
    }

    public function enable()
    {
        $this->is_active = 1;
        $this->save();
    }



    public function getIsActiveAttribute($field)
    {
        return (int) $field;
    }

    protected function serializeDate(DateTimeInterface $date)
    {
        if (config('database.default') == 'mysql') {
            return $date->format('Y-m-d H:i:s');
        } else {
            return $date->format('Ymd H:i:s');
        }
    }

    /**
     * @var string
     */
    protected $keyType = 'string';

    /**
     * @var int
     */
    protected $perPage = 10;

    /**
     * @var bool
     */
    public $incrementing = false;

    public static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (is_null($model->id)) {
                $model->id = Str::uuid();
            }
        });
    }
    public function initiatedOperations()
    {
        return $this->hasMany(OperationsDelegate::class, 'initiator_id');
    }

    // Relation pour les opérations dont l'utilisateur est le délégué
    public function delegatedOperations()
    {
        return $this->hasMany(OperationsDelegate::class, 'delegue_id');
    }

    public function roles()
    {
        return $this->belongsToMany(Role::class, 'role_user');
    }

    public function paiementFaileds()
    {
        return $this->hasMany(PaiementFailed::class);
    }

    public function impayePaiementFaileds()
    {
        return $this->hasMany(PaiementFailed::class)->where('status', 'IMPAYE');
    }

    public function pendingPurchases()
    {
        return $this->hasMany(PurchaseSms::class)->where('status', 'EN ATTENTE');
    }

    public function storages()
    {
        return $this->belongsToMany(Storage::class, 'storage_user')->withTimestamps();
    }

    public function recharge_requests()
    {
        return $this->hasMany(RechargeRequest::class);
    }

    public function agribusiness()
    {
        return $this->belongsTo(Agribusiness::class);
    }

    public function delegation()
    {
        return $this->belongsTo(Delegation::class);
    }

    public function buyer()
    {
        return $this->belongsTo(Buyer::class);
    }

    public function purchases()
    {
        return $this->hasMany(Purchase::class);
    }

    public function userStorages()
    {
        return $this->hasMany(UserStorage::class);
    }

    public function quantityBuyed()
    {
        return $this->purchases()
            ->get()
            ->reduce(function ($total, $purchase) {
                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                    return $t + $item->weight;
                }, 0));
            }, 0);
    }

    public function isActive()
    {
        return $this->is_active;
    }

    public function getToken(): object|bool|array|string
    {
        $redisData = $this->getEncryptDataInRedis(RedisConstant::PUSH_ACCESS_TOKEN_KEY);

        if ($redisData != null) {
            return $redisData;
        }

        $username = '';
        $password = '';

        if (!is_null($this->agribusiness_id) || !is_null($this->buyer_id) || $this->type == 'CONSEIL') {
            $username = config('panelys-push.username');
            $password = config('panelys-push.password');
        }

        if ($username == '' || $password == '')
            return false;

        $url = config('panelys-push.host') . "/api/users/signin";

        $curl = curl_init($url);
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);

        $headers = array(
            "Content-Type: application/json",
        );
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);

        $data = <<<DATA
        {
        "username": "$username",
        "password": "$password"
        }
        DATA;

        Log::info(json_encode($data));

        curl_setopt($curl, CURLOPT_POSTFIELDS, $data);

        //for debug only!
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);

        $resp = curl_exec($curl);
        Log::info($resp);
        curl_close($curl);

        return $this->treatBearerToken($resp);
    }

    /**
     * Le jeton OAuth Passport de la requête en cours (posé par le garde « api »).
     *
     * ⚠️ token() ci-dessous ne le rend PAS : elle masque celle de Passport
     * (HasApiTokens::token) et renvoie le jeton de l'API Push. D'où ce nom
     * distinct — utilisé par le serveur MCP (McpAuthenticate).
     */
    public function passportToken()
    {
        return $this->accessToken;
    }

    public function token()
    {
        $redisData = $this->getEncryptDataInRedis(RedisConstant::PUSH_ACCESS_TOKEN_KEY);

        if ($redisData != null) {
            return $redisData;
        }

        $username = config('panelys-push.username');
        $password = config('panelys-push.password');

        if ($username == '' || $password == '')
            return false;

        $url = config('panelys-push.host') . "/api/users/signin";

        $curl = curl_init($url);
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);

        $headers = array(
            "Content-Type: application/json",
        );
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);

        $data = <<<DATA
        {
        "username": "$username",
        "password": "$password"
        }
        DATA;

        curl_setopt($curl, CURLOPT_POSTFIELDS, $data);

        //for debug only!
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);

        $resp = curl_exec($curl);
        curl_close($curl);

        return $this->treatBearerToken($resp);
    }


    public function getSolde(): ?object
    {
        // Add null check for agribusiness relationship
        if (!$this->agribusiness || !$this->agribusiness->pos_id) {
            return null;
        }

        $pushClient = new PushClient();
        $data = [
            "posId" => (string) $this->agribusiness->pos_id,
            "username" => ""
        ];

        return $pushClient->getSoldOfVirtualAccount($data);
    }

    public function RechargementS3AwsPanelys($data): ?object
    {
        \Log::info("User::RechargementS3AwsPanelys CALLED", [
            'user_id' => $this->id,
            'user_username' => $this->username,
            'agribusiness_id' => $this->agribusiness_id,
            'raw_data' => $data,
            'decoded_data' => json_decode($data),
            'timestamp' => now()->toDateTimeString()
        ]);

        $pushClient = new PushClient();
        $result = $pushClient->doCorporateProvision(get_object_vars(json_decode($data)), true);

        \Log::info("User::RechargementS3AwsPanelys RESULT", [
            'user_id' => $this->id,
            'user_username' => $this->username,
            'result' => $result,
            'timestamp' => now()->toDateTimeString()
        ]);

        return $result;
    }

    public function fee($amount, $number): ?object
    {
        $data = [
            "channelCode" => "C03",
            "accountNumber" => "$number",
            "serviceCode" => "S0040",
            "transactionAmount" => $amount
        ];
        $pushClient = new PushClient();
        return $pushClient->calculateFeesByAccount($data);
    }

    public function feeInverse($amount, $number): ?object
    {
        $data = [
            "channelCode" => "C03",
            "accountNumber" => "$number",
            "serviceCode" => "S0040",
            "transactionAmount" => $amount
        ];
        $pushClient = new PushClient();
        return $pushClient->calculateFeesInverseByAccount($data);
    }

    public function getSoldeByUser($sendErrorEmail = false): ?object
    {
        $pushClient = new PushClient();

        $data = [
            "username" => $this->username_panelys
        ];

        return $pushClient->getSoldOfVirtualAccount($data, $sendErrorEmail);
    }

    /**
     * Solde du compte agent propre de l'utilisateur. La réponse Panelys peut
     * contenir plusieurs comptes, et un username peut résoudre vers le compte
     * manager (coopérative) : on ne retient que le compte non-manager
     * correspondant à username_panelys.
     */
    public function getOwnSolde($sendErrorEmail = false): ?float
    {
        $object_solde = $this->getSoldeByUser($sendErrorEmail);

        if (isset($object_solde->object) && is_array($object_solde->object)) {
            foreach ($object_solde->object as $account) {
                if (isset($account->username) && $account->username === $this->username_panelys && empty($account->isManager)) {
                    return (float) ($account->balance ?? 0);
                }
            }
        }

        return null;
    }

    public function rechargementUser($users, $amount): ?object
    {
        $pushClient = new PushClient();

        $receiverNumber = $users->username_panelys;

        $object_solde = $this->getSolde();

        $posId = "";
        $senderNumber = "";

        if (isset($object_solde->object) && count($object_solde->object) > 0) {
            foreach ($object_solde->object as $data) {

                if ($data->isManager) {
                    $senderNumber = $data->username;
                    $posId = $data->posId;
                }
            }
        }

        $data = [
            "amount" => $amount,
            "posId" => $posId,
            "receiverNumber" => $receiverNumber,
            "senderNumber" => $senderNumber
        ];

        return $pushClient->virtualAccountTransferSupervisorToAgent($data, true);
    }


    public function DebitUser($token, $users, $amount): ?object
    {
        $pushClient = new PushClient();

        $senderNumber = $users->username_panelys;

        $object_solde = $this->getSolde();

        $posId = "";
        $receiverNumber = "";

        if (isset($object_solde->object) && count($object_solde->object) > 0) {
            foreach ($object_solde->object as $data) {

                if ($data->isManager) {
                    $receiverNumber = $data->username;
                    $posId = $data->posId;
                }
            }
        }

        $data = [
            "amount" => $amount,
            "posId" => $posId,
            "receiverNumber" => $receiverNumber,
            "senderNumber" => $senderNumber
        ];

        return $pushClient->virtualAccountTransferBetweenAgents($data, true);
    }


    /**
     * Met un identifiant PUSH au format attendu en base : « 225 » + les 10
     * chiffres du numéro ivoirien (ex. 0701020304 -> 2250701020304).
     *
     * PUSH ne renvoie pas toujours la même forme quand il valide un délégué :
     * parfois avec le 225, parfois sans. Or username_panelys est envoyé comme
     * senderNumber à chaque transfert : il doit donc toujours avoir la même forme.
     *
     * Règles :
     *   - on ne garde que les chiffres (« +225 07 01... » -> « 22507 01... ») ;
     *   - 10 chiffres : c'est un numéro national, on ajoute « 225 » devant ;
     *   - 13 chiffres commençant par 225 : déjà au bon format, on le garde ;
     *   - tout autre cas : on ne devine pas, on rend la valeur reçue telle
     *     quelle (mieux vaut une valeur à corriger qu'un numéro inventé).
     */
    public static function usernamePanelysAvecIndicatif(?string $username): ?string
    {
        if ($username === null) {
            return null;
        }

        $chiffres = preg_replace('/\D+/', '', $username);

        if (strlen($chiffres) === 10) {
            return '225' . $chiffres;
        }

        if (strlen($chiffres) === 13 && strpos($chiffres, '225') === 0) {
            return $chiffres;
        }

        return trim($username);
    }

    /**
     * Vrai si un compte porte déjà cet identifiant PUSH, sous l'une OU l'autre
     * de ses deux formes : « 2250701020304 » ou l'ancienne forme sans
     * indicatif « 0701020304 » (des comptes ont été enregistrés ainsi avant
     * la normalisation). Chercher une seule forme laisserait passer un doublon
     * ou ferait croire qu'un délégué déjà validé est encore en attente.
     *
     * @param string|null $type      limite la recherche à un type de compte
     *                               (ex. 'DELEGUE'). Utile pour l'affichage :
     *                               un numéro partagé avec une coopérative ne
     *                               doit pas faire croire qu'un délégué existe.
     * @param string|null $saufUserId ignore ce compte. Utile pour une mise à
     *                               jour : le compte qu'on corrige porte souvent
     *                               déjà l'ancienne forme du même numéro, et ce
     *                               n'est pas un doublon.
     */
    public static function existeAvecUsernamePanelys(
        ?string $username,
        ?string $type = null,
        ?string $saufUserId = null
    ): bool {
        if ($username === null || trim($username) === '') {
            return false;
        }

        $requete = self::whereIn('username_panelys', self::formesUsernamePanelys($username));

        if ($type !== null) {
            $requete->where('type', $type);
        }

        if ($saufUserId !== null) {
            $requete->where('id', '<>', $saufUserId);
        }

        return $requete->exists();
    }

    /**
     * Les formes sous lesquelles un identifiant PUSH peut se trouver en base :
     * avec indicatif (« 2250701020304 ») et, si on sait l'en déduire, sans
     * (« 0701020304 », la forme des comptes anciens et des demandes
     * delegue_saves). Toute valeur qui commence par 225 donne aussi sa forme
     * sans les 3 premiers chiffres : c'est l'ancienne règle de recherche, gardée
     * pour les numéros hors format (anciens numéros à 8 chiffres, par exemple).
     */
    public static function formesUsernamePanelys(string $username): array
    {
        $avecIndicatif = self::usernamePanelysAvecIndicatif($username);
        $formes = [$avecIndicatif];

        if (strpos($avecIndicatif, '225') === 0) {
            $formes[] = substr($avecIndicatif, 3);
        }

        return array_values(array_unique($formes));
    }

    public static function UserLimitWithCoopAdminProfile($username_panelys)
    {
        $usersCount = User::where('username_panelys', '=', $username_panelys)->where('type', '=', 'COOPERATIVE-SUPERVISEUR')->count();
        return $usersCount;
    }

    public static function getListOfBank($token)
    {
        $url = config('panelys-push.host') . "/api/param-noms/accounts/picture-type/big";
        $curl = curl_init();

        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curl, CURLOPT_CUSTOMREQUEST, "GET"); // Définir la méthode HTTP sur GET

        $headers = array(
            "Authorization: Bearer $token",
            "Content-Type: application/json",
        );
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);

        // Supprimer les options liées à la méthode POST
        // curl_setopt($curl, CURLOPT_POST, true);
        // curl_setopt($curl, CURLOPT_POSTFIELDS, $data);

        //for debug only!
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);

        $resp = curl_exec($curl);
        curl_close($curl);

        return json_decode($resp);
    }


    public function syncedFarmers()
    {
        return $this->belongsToMany(Farmer::class, 'farmer_syncs', 'user_id', 'farmer_id')
            ->withPivot('action', 'synced_at')
            ->withTimestamps();
    }

    public function monitoringActivities()
    {
        return $this->hasMany(MonitoringActivity::class, 'user_id')
            ->orderBy('created_at', 'desc');
    }

    /**
     * Génère un ID de délégué au format base36 sur 2 caractères
     *
     * @return string
     */
    public static function generateIdSetbcDelegue()
    {
        // Compter le nombre de délégués existants
        $count = self::where('type', 'DELEGUE')->count();
        
        // Convertir l'index suivant en base 36
        $base36 = strtoupper(base_convert($count + 1, 10, 36));
        
        // Formater sur 2 caractères avec des 0 à gauche
        return str_pad($base36, 2, '0', STR_PAD_LEFT);
    }
}
