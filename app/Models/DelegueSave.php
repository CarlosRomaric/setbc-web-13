<?php

namespace App\Models;
use Log;
use App\Http\Clients\PushClient;

class DelegueSave extends Model
{

    public static function post($token, $delegue_save, $pos_id)
    {
    	$url = config('panelys-push.host')."/api/initDelgCreation";

        $curl = curl_init($url);
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        $headers = array(
        	"Authorization: Bearer $token",
        	"Content-Type: application/json",
        );
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);

        $data = '{
            "lastname": "'.$delegue_save->lastname.'",
            "firstname": "'.$delegue_save->firstname.'",
            "username": "'.$delegue_save->username.'",
            "contact": "'.$delegue_save->phone.'",
            "address": "'.$delegue_save->address.'",
            "birthdate": "'.$delegue_save->birthdate.'",
            "birthplace": "'.$delegue_save->birthplace.'",
            "city": "'.$delegue_save->city.'",
            "email": "'.$delegue_save->email.'",
            "posId": "'.$pos_id.'"
        }';
        Log::info($data);
        curl_setopt($curl, CURLOPT_POSTFIELDS, $data);

        //for debug only!
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);
        $resp = curl_exec($curl);
        Log::info(json_encode($resp));
        curl_close($curl);

        return json_decode($resp);
    }

    public static function retry($data)
    {
        $push_client = new PushClient();
        $result = $push_client->delegueSave($data);
        return $result;
    }


    /**
     * La cooperative qui a depose la demande.
     *
     * ⚠️ CETTE RELATION S'APPELAIT « agribusienss() », ET NE POUVAIT RIEN RAMENER.
     *
     * Sans cle etrangere explicite, belongsTo la deduit du NOM DE LA METHODE :
     * « agribusienss » donnait « agribusienss_id », une colonne qui n'existe pas.
     * La relation rendait donc toujours null, en silence. Elle n'avait aucun
     * appelant — c'est ce qui a permis au defaut de passer inapercu.
     *
     * La cle est desormais nommee explicitement : le nom de la methode ne decide
     * plus de la colonne lue.
     */
    public function agribusiness()
    {
        return $this->belongsTo(Agribusiness::class, 'agribusiness_id');
    }

    /**
     * ========================================================================
     *  LA COOPERATIVE EST-ELLE AGREEE PAR LE CONSEIL ?
     * ========================================================================
     *
     * Affiche dans la colonne « Agrement » de l'ecran des demandes de creation
     * de delegues : une cooperative non agreee ne devrait pas voir ses delegues
     * crees, et le savoir AVANT de traiter la demande evite le travail inutile.
     *
     * ------------------------------------------------------------------------
     *  LE SEUL CRITERE EST LA DATE, ET IL VIENT DU MODELE CCC
     * ------------------------------------------------------------------------
     *
     * On delegue a CccAgrementState::estUnAgrementAccorde(), et on ne reecrit
     * surtout pas la regle ici. Elle est plus subtile qu'un test de nullite :
     *
     *   - ce n'est NI validation_agrement NI control_agrem, malgre leurs noms.
     *     Le premier vaut 1 des le depot de la demande (1 933 lignes sur 1 933
     *     en campagne 2026, dont 13 reellement agreees) ; les deux sont remis a
     *     -1 a la cloture d'une campagne, alors que la date, elle, survit ;
     *   - un plancher au 31/08/2026 ecarte les dates sentinelles de SYDORE.
     *
     * Deux copies d'une regle pareille finiraient par diverger, et c'est celle
     * qu'on oublie de mettre a jour qui ment.
     *
     * ------------------------------------------------------------------------
     *  TROIS SITUATIONS A NE PAS CONFONDRE
     * ------------------------------------------------------------------------
     *
     * « Pas encore agreee » et « inconnue de l'import » se ressemblent a
     * l'ecran et n'appellent pas la meme action : la premiere attend le Conseil,
     * la seconde signale que la cooperative n'apparait pas dans le miroir — un
     * import en panne, ou une reference qui ne correspond a rien.
     *
     * ⚠️ D'OU VIENNENT ccc_etat ET ccc_date_agrement
     *
     * De deux sous-requetes posees par DelegueSaveTable, PAS d'une relation :
     * l'ecran est une liste, et une requete par ligne serait un N+1 sur toute la
     * page. ccc_etat sert de temoin de PRESENCE — une ligne sans agrement et une
     * ligne absente rendent toutes deux une date nulle, seul l'etat les separe.
     *
     * @return array{libelle:string, ton:string, detail:string}
     *         ton : ok | attente | neutre
     */
    public function etatAgrement(): array
    {
        if (! config('ccc.campagne')) {
            return [
                'libelle' => 'Campagne CCC non configuree',
                'ton' => 'neutre',
                'detail' => "Aucune campagne n'est renseignee dans la configuration : l'agrement ne peut etre rapproche.",
            ];
        }

        if (! $this->agribusiness_id) {
            return [
                'libelle' => 'Sans cooperative',
                'ton' => 'neutre',
                'detail' => "La demande n'est rattachee a aucune cooperative.",
            ];
        }

        if ($this->ccc_etat === null) {
            return [
                'libelle' => "Inconnue de l'import CCC",
                'ton' => 'neutre',
                'detail' => "Cette cooperative n'apparait pas dans le miroir des agrements pour la campagne "
                    . "configuree. A verifier : import en panne, ou reference qui ne correspond a rien chez le Conseil.",
            ];
        }

        if (CccAgrementState::estUnAgrementAccorde($this->ccc_date_agrement)) {
            return [
                'libelle' => 'Agreee le ' . date('d-m-Y', strtotime((string) $this->ccc_date_agrement)),
                'ton' => 'ok',
                'detail' => "Le Conseil a accorde l'agrement. Les delegues de cette cooperative peuvent etre crees.",
            ];
        }

        return [
            'libelle' => 'Pas encore agreee',
            'ton' => 'attente',
            'detail' => "La demande est connue du Conseil mais l'agrement n'est pas accorde. "
                . "Creer un delegue maintenant serait premature.",
        ];
    }

}
