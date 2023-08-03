<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Passport\HasApiTokens;
use Rappasoft\LaravelAuthenticationLog\Traits\AuthenticationLoggable;
use Log;
use Illuminate\Support\Facades\Http;


class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, UserRoleTrait, AuthenticationLoggable, RetrievingByTypeTrait;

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

    protected function serializeDate(DateTimeInterface $date)
    {
        return $date->format('Y-m-d H:i:s');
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

    public function roles()
    {
        return $this->belongsToMany(Role::class, 'role_user')->withTimestamps();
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

    public function getToken()
    {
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

        curl_setopt($curl, CURLOPT_POSTFIELDS, $data);

        //for debug only!
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);

        $resp = curl_exec($curl);
        curl_close($curl);

        return json_decode($resp)->access_token ?? false;
    }

    public function token()
    {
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
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);

        $resp = curl_exec($curl);
        curl_close($curl);

        return json_decode($resp)->access_token ?? false;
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
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);

        $resp = curl_exec($curl);
        curl_close($curl);

        return json_decode($resp);
    }

    public function checkCustomer($number)
    {

        $username = config('panelys-push.username');
        $password = config('panelys-push.password');


        $url = config('panelys-push.host')."/api/users/signin";

        $headers = [
        "Content-Type"=>"application/json",
        ];
        $data = [
            "username"=>"$username",
            "password"=>"$password"
        ];

        $resp = Http::withHeaders($headers)->post($url, $data);

        $token = json_decode($resp)->access_token;

        $number = "+225".$number;
        $url = "https://partnerapiqa.panelys.com/api/checkCustomer/".$number;
        $token = $this->getToken();
        $headers = [
            "Authorization"=> "Bearer ".$token,
            "Content-Type"=> "application/json",
        ];

        $response = Http::withHeaders($headers)->get($url);

        if ($response->successful()) {
            $body = $response->body(); // Get the response body as a string
            // Process the $body as needed
            dd($body);
            return $body;
        } else {
            $errorCode = $response->status(); // Get the HTTP status code
            $errorMessage = $response->body(); // Get the error message
            // Handle the error appropriately
            return response()->json(['error' => $errorMessage], $errorCode);
        }


    }

    public function RechargementS3AwsPanelys($data)
    {
    	$url = config('panelys-push.host')."/api/partner/doCoopProvision";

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
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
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
      curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
      curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);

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
      curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
      curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);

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
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);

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
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);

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
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);

        $resp = curl_exec($curl);
        curl_close($curl);

        return json_decode($resp);
    }

    public static function UserLimitWithCoopAdminProfile($username_panelys)
    {
       $usersCount = User::where('username_panelys','=',$username_panelys)->where('type','=','COOPERATIVE-SUPERVISEUR')->count();
       return $usersCount;
    }

}
