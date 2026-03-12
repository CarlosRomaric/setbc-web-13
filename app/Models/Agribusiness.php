<?php

namespace App\Models;

use App\Http\Clients\PushClient;
use DB;

class Agribusiness extends Model
{

    public function agribusinessSealeds()
    {
        return $this->hasMany(AgribusinessSealed::class);
    }

    public function deleguePurchases()
    {
        return $this->hasManyThrough(Purchase::class, User::class)
                    ->where('users.type', 'DELEGUE');
    }

    public function chargements()
    {
        return $this->hasManyThrough(
            Chargement::class,
            User::class,
            'agribusiness_id', // Foreign key on users table
            'user_id',          // Foreign key on chargements table
            'id',               // Local key on agribusinesses table
            'id'                // Local key on users table
        );
    }

    public static function agribusinessBuyQuery($agribusinessId)
    {
        $speculationId = session()->get('speculation_id');

        // When "TOUT" is selected, sum across all active years (Cacao + Café)
        if ($speculationId === 'tout') {
            $yearIds = Year::where('state', 1)->pluck('id')->toArray();

            if (empty($yearIds)) {
                return 0;
            }

            return DB::table('agribusinesses')
                ->join('users', 'users.agribusiness_id', '=', 'agribusinesses.id')
                ->join('purchases', 'purchases.user_id', '=', 'users.id')
                ->join('purchase_items', 'purchase_items.purchase_id', '=', 'purchases.id')
                ->where('agribusinesses.id', $agribusinessId)
                ->whereIn('purchases.year_id', $yearIds)
                ->sum('purchase_items.weight');
        }

        // Specific speculation selected (or null → default to Cacao)
        $yearId = session()->get('year_id') === 0 || is_null(session()->get('year_id'))
            ? Year::where([
                ['state', 1],
                ['speculation_id', Speculation::where('speculation_name', 'Cacao')->value('id')]
            ])->value('id')
            : session()->get('year_id');

        if (!$yearId) {
            return 0;
        }

        return DB::table('agribusinesses')
            ->join('users', 'users.agribusiness_id', '=', 'agribusinesses.id')
            ->join('purchases', 'purchases.user_id', '=', 'users.id')
            ->join('purchase_items', 'purchase_items.purchase_id', '=', 'purchases.id')
            ->where('agribusinesses.id', $agribusinessId)
            ->where('purchases.year_id', $yearId)
            ->sum('purchase_items.weight');
    }


    public function delegation()
    {
        return $this->belongsTo(Delegation::class);
    }

    public function lots()
    {
        return $this->hasMany(Lot::class);
    }


    public function getStatusAttribute($status)
    {
        return (int) $status;
    }

    public function getSmsAmountAttribute($field)
    {
        return (int) $field;
    }


    public function getToken()
    {
        $username = config('panelys-push.username');
        $password = config('panelys-push.password');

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

        return json_decode($resp)->access_token ?? false;
    }

    public function getSolde(): ?object
    {
        $pushClient = new PushClient();
        $data = [
            "posId" => (string) $this->pos_id,
            "username" => ""
        ];

        return $pushClient->getSoldOfVirtualAccount($data);
    }

    public function storages()
    {
        return $this->hasMany(Storage::class);
    }

    public function farmers()
    {
        return $this->hasMany(Farmer::class);
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function agribusinessAmount()
    {
        $token = User::getToken()->access_token;
    }

    public function depotventes()
    {
        return $this->hasMany(Depotvente::class);
    }

    public function reclamations()
    {
        return $this->hasMany(Reclamation::class);
    }

    public function monitoringActivities()
    {
        return $this->hasManyThrough(
            MonitoringActivity::class,
            User::class,
            'agribusiness_id', // Foreign key on users table
            'user_id',          // Foreign key on monitoring_activities table
            'id',               // Local key on agribusinesses table
            'id'                // Local key on users table
        );
    }

    /**
     * Génère un ID de coopérative au format base36 sur 3 caractères
     *
     * @return string
     */
    public static function generateIdSetbcCoop()
    {
        // Compter le nombre de coopératives existantes
        $count = self::count();
        
        // Convertir l'index suivant en base 36
        $base36 = strtoupper(base_convert($count + 1, 10, 36));
        
        // Formater sur 3 caractères avec des 0 à gauche
        return str_pad($base36, 3, '0', STR_PAD_LEFT);
    }

}
