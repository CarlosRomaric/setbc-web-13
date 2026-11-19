<?php

namespace App\Models;

use App\Http\Clients\PushClient;
use DB;

class Agribusiness extends Model
{

    public function sealedFormatAuthorizations()
    {
        return $this->hasMany(SealedFormatAuthorization::class);
    }

    public function agribusinessSealeds()
    {
        return $this->hasMany(AgribusinessSealed::class);
    }

    /**
     * La fiche d'inscription de la coopérative.
     *
     * ⚠️ Le lien ne passe PAS par un id. Les deux tables se rejoignent par le
     * matricule de la coopérative, qui ne porte pas le même nom de chaque côté :
     *
     *   agribusinesses.reference  =  agribusiness_signs.matricule
     *
     * C'est cette fiche qui garde les informations du PCA (président du conseil
     * d'administration), dont son numéro de téléphone.
     */
    public function agribusinessSign()
    {
        return $this->hasOne(AgribusinessSign::class, 'matricule', 'reference');
    }

    /**
     * Le numéro de téléphone du PCA de la coopérative, ou null s'il est inconnu.
     *
     * C'est ce numéro que l'interface présente comme le « Numéro PUSH
     * Coopérative » : c'est lui qui reçoit les opérations PUSH de la coopérative.
     *
     * Il vaut null pour une coopérative sans fiche d'inscription rattachée — les
     * plus anciennes, créées avant le parcours d'inscription en ligne, ou celles
     * dont le matricule ne correspond à aucune fiche.
     */
    public function pcaPhone(): ?string
    {
        $phone = optional($this->agribusinessSign)->phone_pca;

        return filled($phone) ? $phone : null;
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
            $yearIds = Year::enCours()->pluck('id')->toArray();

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


    /**
     * Coopératives actives (au moins un achat) sur les campagnes en cours
     * (state = 1) de la spéculation sélectionnée, éventuellement bornées par une
     * période sur la date d'achat. Chaque coopérative apparaît une seule fois,
     * avec la référence et la date de son premier achat.
     *
     * Requête optimisée : le premier achat par coopérative est calculé en un seul
     * passage (ROW_NUMBER) puis joint (INNER JOIN → filtre « actif » implicite),
     * au lieu de sous-requêtes corrélées par ligne. Portable MySQL 8+ / SQL Server.
     *
     * @param  \App\Models\User  $user          Utilisateur connecté (périmètre par rôle).
     * @param  string|null       $speculationId 'tout', un id de spéculation, ou null.
     * @param  string|null       $startDate     Borne basse (Y-m-d) sur la date d'achat.
     * @param  string|null       $endDate       Borne haute (Y-m-d) sur la date d'achat.
     */
    public static function activeInCurrentCampaignsQuery($user, $speculationId, $startDate = null, $endDate = null): \Illuminate\Database\Eloquent\Builder
    {
        if (is_null($speculationId)) {
            $speculationId = optional(Speculation::first())->id;
        }

        // Campagnes en cours (state = 1) filtrées par la spéculation ; « tout » = toutes.
        $yearIds = Year::enCours()
            ->when($speculationId !== 'tout', function ($q) use ($speculationId) {
                $q->where('speculation_id', $speculationId);
            })
            ->pluck('id')
            ->toArray();

        // Achats classés par coopérative (1 passage) : rn = 1 → premier achat.
        $ranked = DB::table('purchases as p')
            ->join('users as u', 'u.id', '=', 'p.user_id')
            ->whereIn('p.year_id', $yearIds)
            ->when($startDate, function ($q) use ($startDate) {
                $q->where('p.created_at', '>=', $startDate . ' 00:00:00');
            })
            ->when($endDate, function ($q) use ($endDate) {
                $q->where('p.created_at', '<=', $endDate . ' 23:59:59');
            })
            ->select([
                'u.agribusiness_id',
                'p.reference as first_purchase_reference',
                'p.created_at as first_purchase_date',
                DB::raw('ROW_NUMBER() OVER (PARTITION BY u.agribusiness_id ORDER BY p.created_at ASC) as rn'),
            ]);

        $firstPurchase = DB::query()
            ->fromSub($ranked, 't')
            ->where('t.rn', 1)
            ->select('t.agribusiness_id', 't.first_purchase_reference', 't.first_purchase_date');

        $query = static::query()
            ->joinSub($firstPurchase, 'fp', 'fp.agribusiness_id', '=', 'agribusinesses.id')
            ->leftJoin('delegations', 'delegations.id', '=', 'agribusinesses.delegation_id')
            ->select([
                'agribusinesses.id',
                'agribusinesses.reference',
                'agribusinesses.sigle',
                'agribusinesses.name',
                'delegations.delegation_name as delegation_name',
                'fp.first_purchase_reference',
                'fp.first_purchase_date',
            ])
            ->orderBy('agribusinesses.name');

        // Périmètre par rôle.
        if ($user->isAdmin() || $user->isDeveloper() || $user->isPanelysAgent()) {
            // toutes les coopératives
        } elseif ($user->type === 'DELEGATION') {
            $query->where('agribusinesses.delegation_id', $user->delegation_id);
        } elseif (!is_null($user->agribusiness)) {
            $query->where('agribusinesses.id', $user->agribusiness->id);
        } else {
            $query->whereRaw('1 = 0');
        }

        return $query;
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

    /**
     * Activités de monitoring de la coopérative, par la colonne
     * monitoring_activities.agribusiness_id (posée à l'écriture depuis la
     * coopérative de l'utilisateur, voir MonitoringService) et son index.
     *
     * Ne PAS repasser par « users » (hasManyThrough / whereHas('user')) : la
     * jointure empêche SQL Server d'utiliser l'index et lui fait parcourir
     * toute la table.
     */
    public function monitoringActivities()
    {
        return $this->hasMany(MonitoringActivity::class, 'agribusiness_id', 'id');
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
