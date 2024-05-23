<?php

namespace App\Models;

use App\Enums\RedisKey;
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
    ];

    public function setLastPasswordChangeDateAttribute($date)
    {

        if(config('database.default') == 'mysql')
        {
            $this->attributes['last_password_change_date'] = Carbon::parse($date)->format('Y-m-d H:i:s');
        }else{
            $this->attributes['last_password_change_date'] = Carbon::parse($date)->format('Ymd H:i:s');
        }
        //$this->attributes['last_password_change_date'] = Carbon::parse($date)->format('Ymd H:i:s');
    }

    public function getLastPasswordChangeDateAttribute($date)
    {
        if(config('database.default') == 'mysql')
        {
            return Carbon::parse($date)->format('Y-m-d H:i:s');
        }else{
            return Carbon::parse($date)->format('Ymd H:i:s');
        }
    }

    public function setCreatedAtAttribute($date)
    {
        if(config('database.default') == 'mysql')
        {
            $this->attributes['created_at'] = Carbon::parse($date)->format('Y-m-d H:i:s');
        }
        else{
             $this->attributes['created_at'] = Carbon::parse($date)->format('Ymd H:i:s');
        }
    }

    public function getCreatedAtAttribute($date)
    {
        if(config('database.default') == 'mysql')
        {
            return Carbon::parse($date)->format('Y-m-d H:i:s');
        }else{
            return Carbon::parse($date)->format('Ymd H:i:s');
        }
    }

    public function setUpdatedAtAttribute($date)
    {
        if(config('database.default') == 'mysql')
        {
            $this->attributes['updated_at'] = Carbon::parse($date)->format('Y-m-d H:i:s');
        }else{
            $this->attributes['updated_at'] = Carbon::parse($date)->format('Ymd H:i:s');
        }
    }

    public function getUpdatedAtAttribute($date)
    {
        if(config('database.default') == 'mysql')
        {
            return Carbon::parse($date)->format('Y-m-d H:i:s');
        }else{
            return Carbon::parse($date)->format('Ymd H:i:s');
        }
    }



    public function getIsActiveAttribute($field)
    {
        return (int) $field;
    }

    protected function serializeDate(DateTimeInterface $date)
    {
        if(config('database.default') == 'mysql')
        {
            return $date->format('Y-m-d H:i:s');
        }else{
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

        static::creating(function($model)
        {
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
        return $this->hasMany(PurchaseSms::class)->where('status','EN ATTENTE');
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
        $redisData = $this->getEncryptDataInRedis(RedisKey::PANELYS_ACCESS_TOKEN->value);

        if ($redisData != null) {
            return $redisData;
        }

        $username = '';
        $password = '';

    	if(!is_null($this->agribusiness_id) || !is_null($this->buyer_id) || $this->type=='CONSEIL'){
            $username = config('panelys-push.username');
            $password = config('panelys-push.password');
        }

    	if ($username == '' || $password == '')
        	return false;

        $url = config('panelys-push.host')."/api/users/signin";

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

    public function token()
    {
        $redisData = $this->getEncryptDataInRedis(RedisKey::PANELYS_ACCESS_TOKEN->value);

        if ($redisData != null) {
            return $redisData;
        }

       $username = config('panelys-push.username');
       $password = config('panelys-push.password');

    	if ($username == '' || $password == '')
        	return false;

        $url = config('panelys-push.host')."/api/users/signin";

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


    public function getSolde($token)
    {
    	$url = config('panelys-push.host')."/api/partner/getVirtualAccountSold";

        $curl = curl_init($url);
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);

        $headers = array(
        "Authorization: Bearer $token",
        "Content-Type: application/json",
        );
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);

        $data = '{"posId":'.$this->agribusiness->pos_id.',"username":""}';

        curl_setopt($curl, CURLOPT_POSTFIELDS, $data);

        //for debug only!
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);

        $resp = curl_exec($curl);
        curl_close($curl);

        return json_decode($resp);
    }

    public function RechargementS3AwsPanelys($data)
    {
    	//$url = config('panelys-push.host')."/api/partner/doCoopProvision";
    	$url = "https://partnerapi.panelyscash.com/api/partner/doCoopProvision";

    	$token = $this->getToken();

        $curl = curl_init($url);
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);

        $headers = array(
        "Authorization: Bearer ".$token,
        "Content-Type: application/json",
        );
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);

        curl_setopt($curl, CURLOPT_POSTFIELDS, $data);
        //for debug only!
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);
        Log::info(json_encode($data));
        $resp = curl_exec($curl);
        Log::info(json_encode($resp));
        curl_close($curl);

        return json_decode($resp);
    }

    public function fee($token, $amount, $number)
    {
      $url = config('panelys-push.host')."/api/calculateFeesByAccount";

      $curl = curl_init($url);
      curl_setopt($curl, CURLOPT_URL, $url);
      curl_setopt($curl, CURLOPT_POST, true);
      curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);

      $headers = array(
        "Authorization: Bearer $token",
        "Content-Type: application/json",
      );
      curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);

      $data = <<<DATA
      {
        "channelCode": "C03",
        "accountNumber": "$number",
        "serviceCode": "S0040",
        "transactionAmount": $amount
      }
      DATA;

      curl_setopt($curl, CURLOPT_POSTFIELDS, $data);

      //for debug only!
      curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 2);
      curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);

      $resp = curl_exec($curl);
      Log::info($resp);
      curl_close($curl);

      return json_decode($resp);
    }

    public function feeInverse($token, $amount, $number)
    {
      $url = config('panelys-push.host')."/api/calculateFeesByAccount";

      $curl = curl_init($url);
      curl_setopt($curl, CURLOPT_URL, $url);
      curl_setopt($curl, CURLOPT_POST, true);
      curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);

      $headers = array(
        "Authorization: Bearer $token",
        "Content-Type: application/json",
      );
      curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);

      $data = <<<DATA
      {
        "channelCode": "C03",
        "accountNumber": "$number",
        "serviceCode": "S0040",
        "transactionAmount": $amount
      }
      DATA;

      curl_setopt($curl, CURLOPT_POSTFIELDS, $data);

      //for debug only!
      curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 2);
      curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);

      $resp = curl_exec($curl);
      Log::info($resp);
      curl_close($curl);

      return json_decode($resp);
    }

    public function getSoldeByUser($token)
    {
    	$url = config('panelys-push.host')."/api/partner/getVirtualAccountSold";

        $curl = curl_init($url);
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);

        $headers = array(
        "Authorization: Bearer $token",
        "Content-Type: application/json",
        );
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);

        $data = '{"username":'.$this->username_panelys.'}';

        curl_setopt($curl, CURLOPT_POSTFIELDS, $data);

        //for debug only!
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);

        $resp = curl_exec($curl);
        curl_close($curl);

        return json_decode($resp);
    }

    public function rechargementUser($token, $users, $amount)
    {
    	$receiverNumber = $users->username_panelys;

        $object_solde = $this->getSolde($token);

        if (isset($object_solde->object) && count($object_solde->object) > 0) {
            foreach($object_solde->object as $data) {

                if ($data->isManager) {
                    $senderNumber = $data->username;
                    $posId = $data->posId;
                }
            }
        }

    	$url = config('panelys-push.host')."/api/partner/virtualAccountTransferSupervisorToAgent";

        $curl = curl_init($url);
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);

        $headers = array(
        "Authorization: Bearer $token",
        "Content-Type: application/json",
        );
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);

        $data = '{"amount":'.$amount.',"posId":'.$posId.',"receiverNumber":'.$receiverNumber.',"senderNumber":'.$senderNumber.'}';

        curl_setopt($curl, CURLOPT_POSTFIELDS, $data);

        //for debug only!
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);

        $resp = curl_exec($curl);
        curl_close($curl);

        return json_decode($resp);
    }


    public function DebitUser($token, $users, $amount)
    {
    	$senderNumber = $users->username_panelys;

        $object_solde = $this->getSolde($token);

        if (isset($object_solde->object) && count($object_solde->object) > 0) {
            foreach($object_solde->object as $data) {

                if ($data->isManager) {
                    $receiverNumber = $data->username;
                    $posId = $data->posId;
                }
            }
        }

    	$url = config('panelys-push.host')."/api/partner/virtualAccountTransferBetweenAgents";

        $curl = curl_init($url);
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);

        $headers = array(
        "Authorization: Bearer $token",
        "Content-Type: application/json",
        );
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);

        $data = '{"amount":'.$amount.',"posId":'.$posId.',"receiverNumber":'.$receiverNumber.',"senderNumber":'.$senderNumber.'}';

        curl_setopt($curl, CURLOPT_POSTFIELDS, $data);

        //for debug only!
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);

        $resp = curl_exec($curl);
        curl_close($curl);

        return json_decode($resp);
    }


    public static function UserLimitWithCoopAdminProfile($username_panelys)
    {
       $usersCount = User::where('username_panelys','=',$username_panelys)->where('type','=','COOPERATIVE-SUPERVISEUR')->count();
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

}
