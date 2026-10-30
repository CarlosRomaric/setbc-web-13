<?php

use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Facades\Http;
use App\Models\AgribusinessSign;
use App\Models\DelegueSave;
use App\Models\Agribusiness;
use App\Models\User;

if (!function_exists('date_format_fr')) {
    /**
     * @param $date
     * @return string
     */
    function date_format_fr($date)
    {
        if (is_null($date)) {
            return null;
        }
        return Carbon::createFromFormat('Ymd H:i:s', $date)->format('d/m/Y H:i:s');
    }
}

if (!function_exists('checkCustomerExistsPush')) {
    /**
     * @param $date
     * @return string
     */
    function checkCustomerExistsPush($number)
    {
        $number = str_replace(" ", "", $number);
        //check if phone number exists in agribusiness sign
        $agribusiness_sign = AgribusinessSign::wherePhone($number)->get()->first();
        if (!is_null($agribusiness_sign)) {
            return true;
        }

        $agribusiness_sign = AgribusinessSign::where('phone_pca', $number)->get()->first();
        if (!is_null($agribusiness_sign)) {
            return true;
        }

        //check if phone number exits in deleguate save
        $delegue_save = DelegueSave::wherePhone($number)->get()->first();
        if (!is_null($delegue_save)) {
            return true;
        }

        //check if phone number exits in agribuiness
        $agribusiness = Agribusiness::wherePhone($number)->get()->first();
        if (!is_null($agribusiness)) {
            return true;
        }

        //check if phone number exits in users
        $user = User::wherePhone($number)->get()->first();
        if (!is_null($user)) {
            return true;
        }

        $username = config('panelys-push.username');
        $password = config('panelys-push.password');


        $url = config('panelys-push.host') . "/api/users/signin";

        $headers = [
            "Content-Type" => "application/json",
        ];

        $data = [
            "username" => "$username",
            "password" => "$password"
        ];

        // ⚠️ PANELYS INJOIGNABLE = NUMÉRO CONSIDÉRÉ COMME INCONNU.
        //
        // Ce code lisait « access_token » sans vérifier que Panelys avait
        // répondu : une panne chez Panelys devenait une erreur PHP brute (HTTP
        // 500) dans TOUS les formulaires qui vérifient un numéro — à commencer
        // par l'inscription publique des coopératives, qui devenait impossible.
        //
        // On applique la règle que la fin de cette fonction appliquait déjà
        // quand checkCustomer échoue : on répond false. Les contrôles faits plus
        // haut dans NOS tables restent, eux, toujours exécutés. Et on journalise,
        // pour qu'une panne ne passe pas inaperçue.
        try {
            $resp = Http::withHeaders($headers)->post($url, $data);
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            \Log::warning('Panelys injoignable : numéro non vérifié chez Panelys', ['erreur' => $e->getMessage()]);
            return false;
        }

        $token = $resp->json('access_token');

        if (! $resp->successful() || empty($token)) {
            \Log::warning('Panelys : connexion refusée, numéro non vérifié chez Panelys', ['statut' => $resp->status()]);
            return false;
        }

        $number = "+225" . $number;
        $url = config('panelys-push.host') . "/api/checkCustomer/" . $number;
        $headers = [
            "Authorization" => "Bearer " . $token,
            "Content-Type" => "application/json",
        ];

        try {
            $response = Http::withHeaders($headers)->get($url);
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            \Log::warning('Panelys injoignable : numéro non vérifié chez Panelys', ['erreur' => $e->getMessage()]);
            return false;
        }

        if ($response->successful()) {
            // (bool) : une réponse sans champ « object » ne doit pas faire planter
            // l'appelant ; elle vaut « inconnu », comme une panne.
            return (bool) $response->json('object');
        } else {
            $errorCode = $response->status(); // Get the HTTP status code
            $errorMessage = $response->body(); // Get the error message
            // Handle the error appropriately
            return false;
        }
    }
}


if (!function_exists('asset_versionne')) {
    /**
     * L'URL d'une ressource, suivie de la date de modification DU FICHIER.
     *
     * ------------------------------------------------------------------------
     *  POURQUOI PAS config('app.asset_version')
     * ------------------------------------------------------------------------
     *
     * Parce qu'il vaut la chaîne vide. Le fichier de configuration prévoit bien
     * un identifiant aléatoire par défaut :
     *
     *     'asset_version' => env('ASSET_VERSION', Uuid::uuid4()->toString())
     *
     * mais ce défaut ne s'applique JAMAIS : « ASSET_VERSION= » est présent dans
     * le .env, donc env() renvoie la chaîne vide plutôt que de retomber sur le
     * défaut — un défaut ne sert que si la clé est absente, pas si elle est
     * vide. Le suffixe « ?asset_version= » est donc constant, et ne casse aucun
     * cache.
     *
     * ------------------------------------------------------------------------
     *  CE QUE FAIT CELLE-CI
     * ------------------------------------------------------------------------
     *
     * Elle date chaque ressource PAR ELLE-MÊME. L'URL change exactement quand le
     * fichier change : ni à chaque requête, ce qui empêcherait toute mise en
     * cache et coûterait de la bande passante, ni jamais.
     *
     * Le fichier absent est rendu sans suffixe plutôt que de faire échouer la
     * page : une ressource manquante est un problème, une page blanche en est un
     * plus grave.
     */
    function asset_versionne($chemin)
    {
        $fichier = public_path($chemin);

        if (!is_file($fichier)) {
            return asset($chemin);
        }

        return asset($chemin) . '?v=' . filemtime($fichier);
    }
}


if (!function_exists('formatNumberWithThousandSeparator')) {
    function formatNumberWithThousandSeparator($number)
    {
        return number_format($number, 2, ',', ' ');
    }
}

if (!function_exists('custom_date')) {
    /**
     * @param $date
     * @return string
     */
    function custom_date($date)
    {
        if (is_null($date)) {
            return null;
        }
        return Carbon::createFromFormat('Y-m-d', $date)->format('d/m/Y');
    }
}

if (!function_exists('is_date_valid')) {
    /**
     * @param $date
     * @return boolean
     */
    function is_date_valid($date)
    {
        try {
            Carbon::parse($date);
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }
}

if (! function_exists('remove_telephone_code')) {
    /**
     * @param $number
     * @return boolean
     */
    function remove_telephone_code($number)
    {
        foreach (['+225'] as $code) {
            if (strncmp($number, $code, strlen($code)) === 0) {
                return $this->str_replace_first($code, "", $number);
            }
        }
        return $number;
    }
}

if (!function_exists('format_phone')) {
    /**
     * Met un numéro de téléphone en forme lisible : 0576919999 -> « 05 76 91 99 99 ».
     *
     * On ne garde que les chiffres, on écarte un éventuel indicatif pays (225) en
     * ne conservant que les 10 derniers, puis on groupe par paires — la façon dont
     * un numéro ivoirien se lit et se dicte.
     *
     * Un numéro qui ne fait pas 10 chiffres est rendu TEL QUEL : mieux vaut
     * afficher une valeur inattendue que de la découper n'importe comment et
     * laisser croire qu'elle est valide.
     *
     * @param  string|null  $number
     * @return string
     */
    function format_phone($number)
    {
        $digits = preg_replace('/\D/', '', (string) $number);

        if (strlen($digits) > 10) {
            $digits = substr($digits, -10);
        }

        if (strlen($digits) !== 10) {
            return (string) $number;
        }

        return trim(chunk_split($digits, 2, ' '));
    }
}

if (!function_exists('format_amount')) {
    /**
     * @param $amount
     * @return string
     */
    function format_amount($amount)
    {
        return number_format((int)$amount, 0, '.', ' ');
        //return number_format((float) $amount, 0, '.', ' ');
    }
}

if (!function_exists('my_format_amount')) {
    /**
     * @param $amount
     * @return string
     */
    function my_format_amount($amount)
    {
        //return number_format($amount, 0, '.', ' ');
        return number_format((float) $amount, 0, '.', ' ');
    }
}

if (!function_exists('format_double')) {
    /**
     * @param $amount
     * @return string
     */
    function format_double($amount)
    {
        return $amount;
    }
}


if (!function_exists('date_format_fr')) {
    /**
     * @param $date
     * @return string
     */
    function date_format_fr($date)
    {
        if (is_null($date)) {
            return null;
        }
        return Carbon::createFromFormat('Y-m-d H:i:s', $date)->format('d/m/Y H:i:s');
    }
}

if (!function_exists('custom_date_format')) {
    /**
     * @param $from
     * @param $to
     * @param $date
     * @return string
     */
    function custom_date_format($from, $to, $date)
    {
        if (is_null($date)) {
            return null;
        }
        return Carbon::createFromFormat($from, $date)->format($to);
    }
}

if (!function_exists('sessionFlash')) {
    /**
     * @param $key
     * @param null $value
     * @return void
     */
    function sessionFlash($key, $value = null)
    {
        $key = is_array($key) ? $key : [$key => $value];

        foreach ($key as $k => $v) {
            session()->flash($k, $v);
        }
    }
}

if (!function_exists('storeBase64ToImage')) {
    function storeBase64ToImage($base64Image)
    {

        // data:image/jpeg;base64, data:image/png;base64, Si l'image debut avec ceci alors on a besoin du code en commentaire

        //$base64Image = request()->get('picture'); // your base64 encoded
        //@list($type, $fileData) = explode(';', $base64Image);
        //@list(, $fileData) = explode(',', $fileData);

        $imageName = Str::uuid()->toString();
        $imagePath = "images/{$imageName}.png";
        Storage::disk('public')->put($imagePath, base64_decode($base64Image));

        return $imagePath;
    }
}

if (!function_exists('formatPhoneNumber')) {
    function formatPhoneNumber($phoneNumber)
    {
        // Remove any non-numeric characters
        $cleaned = preg_replace('/[^0-9]/', '', $phoneNumber);

        // Remove country code if present
        if (strpos($cleaned, '00225') === 0) {
            $cleaned = substr($cleaned, 5);
        } elseif (strpos($cleaned, '225') === 0) {
            $cleaned = substr($cleaned, 3);
        } elseif (strpos($cleaned, '225') === 0) {
            $cleaned = substr($cleaned, 3);
        } elseif (strpos($cleaned, '00225') === 0) {
            $cleaned = substr($cleaned, 5);
        }

        // Ensure the remaining number is exactly 10 digits
        if (strlen($cleaned) == 10) {
            return sprintf(
                "%s %s %s %s %s",
                substr($cleaned, 0, 2),
                substr($cleaned, 2, 2),
                substr($cleaned, 4, 2),
                substr($cleaned, 6, 2),
                substr($cleaned, 8, 2)
            );
        }

        return $phoneNumber; // Return the original number if it doesn't have 10 digits
    }
}

if (!function_exists('format_date_two_lines')) {
    /**
     * ========================================================================
     *  UN HORODATAGE SUR DEUX LIGNES : LA DATE, PUIS L'HEURE EN DESSOUS
     * ========================================================================
     *
     *     12-08-2026
     *     14:32:07
     *
     * À UTILISER PARTOUT où une colonne ou une fiche affiche une date AVEC son
     * heure. Une seule fonction pour toute l'application : le jour où la couleur
     * de l'heure ou le format du jour change, un seul endroit bouge et tous les
     * écrans suivent. Vingt copies de la même expression, ce sont vingt
     * occasions de diverger.
     *
     * ------------------------------------------------------------------------
     *  COMMENT L'APPELER
     * ------------------------------------------------------------------------
     *
     * Dans une vue Blade — les accolades doubles suffisent, PAS besoin de {!! !!} :
     *
     *     {{ format_date_two_lines($purchase->created_at) }}
     *
     * Dans une colonne de tableau Livewire (rappasoft) :
     *
     *     Column::make('Date', 'created_at')
     *         ->format(fn ($value) => format_date_two_lines($value))
     *         ->asHtml()
     *         ->sortable(),
     *
     * Sans l'heure secondes, ou avec un autre format de jour :
     *
     *     format_date_two_lines($date, 'd/m/Y', 'H:i')
     *
     * ------------------------------------------------------------------------
     *  POURQUOI ÇA MARCHE SANS ÉCHAPPEMENT
     * ------------------------------------------------------------------------
     *
     * La fonction rend un objet HtmlString, et non une chaîne. Blade comme le
     * paquet de tableaux reconnaissent cet objet (il implémente Htmlable) et le
     * laissent passer tel quel au lieu de transformer les « < » en « &lt; ».
     * C'est ce qui évite d'avoir à écrire {!! !!} au point d'appel — et {!! !!}
     * pris comme habitude finit un jour par entourer une donnée saisie par un
     * utilisateur, ce qui est exactement une faille XSS.
     *
     * Le contenu, lui, reste échappé par e() ci-dessous : même si quelqu'un
     * passait un format contenant du HTML, rien ne serait interprété.
     *
     * ------------------------------------------------------------------------
     *  POURQUOI DES <div> ET PAS UN SIMPLE ESPACE
     * ------------------------------------------------------------------------
     *
     * Un <div> est un élément de type bloc : il occupe toute la largeur de la
     * case et pousse le suivant en dessous. Le retour à la ligne est donc
     * garanti. Un espace, lui, se replierait ou non selon la largeur de la
     * colonne — donc différemment d'une ligne à l'autre, et différemment d'un
     * écran à l'autre. Le « whitespace-nowrap » empêche en plus qu'une colonne
     * étroite coupe « 12-08-2026 » en deux morceaux.
     *
     * ------------------------------------------------------------------------
     *  LA COULEUR DE L'HEURE EST RÉGLABLE
     * ------------------------------------------------------------------------
     *
     * Le gris par défaut distingue l'heure de la date sur un fond clair. Mais
     * certaines cellules ont un fond SOMBRE — sur l'écran des paiements en
     * échec, une date de plus de six mois s'affiche en blanc sur un pavé rouge.
     * Y laisser le gris rendrait l'heure presque illisible, précisément sur les
     * lignes qu'on veut faire remarquer.
     *
     * @param  mixed   $value       la date : chaîne lue en base, objet Carbon, ou null
     * @param  string  $dateFormat  format de la 1re ligne (syntaxe de date())
     * @param  string  $timeFormat  format de la 2e ligne
     * @param  string  $classeHeure classes CSS de la 2e ligne
     * @return HtmlString  vide si la valeur est absente ou illisible
     */
    function format_date_two_lines($value, $dateFormat = 'd-m-Y', $timeFormat = 'H:i:s', $classeHeure = 'text-gray-500')
    {
        if (empty($value)) {
            return new HtmlString('');
        }

        if ($value instanceof DateTimeInterface) {
            // Carbon (et toute date déjà objet) sait se formater seule. Repasser
            // par une chaîne pour la relire ensuite ne ferait qu'ajouter une
            // occasion de perdre le fuseau horaire en chemin.
            $date = $value->format($dateFormat);
            $time = $value->format($timeFormat);
        } else {
            $moment = strtotime((string) $value);

            // strtotime() rend false quand elle ne comprend pas la valeur. Mieux
            // vaut une case vide qu'un « 01-01-1970 » — une date vide se voit et
            // fait poser une question, une date fausse se lit et fait décider.
            if ($moment === false) {
                return new HtmlString('');
            }

            // ⚠️ LE PIÈGE DE LA « DATE ZÉRO » MySQL.
            // Les anciennes colonnes de la base peuvent contenir
            // « 0000-00-00 00:00:00 ». strtotime() ne rend PAS false dessus : elle
            // rend un horodatage valide, celui du 30 novembre de l'an -1. La case
            // afficherait donc une date d'apparence sérieuse pour une donnée qui
            // n'existe pas. Aucune date métier de cette application n'est
            // antérieure à 1900 : en deçà, c'est une valeur abîmée, pas un fait.
            if ((int) date('Y', $moment) < 1900) {
                return new HtmlString('');
            }

            $date = date($dateFormat, $moment);
            $time = date($timeFormat, $moment);
        }

        return new HtmlString(
            '<div class="whitespace-nowrap">' . e($date) . '</div>'
            . '<div class="whitespace-nowrap ' . e($classeHeure) . '">' . e($time) . '</div>'
        );
    }
}

if (!function_exists('format_person_contact')) {
    /**
     * ========================================================================
     *  UNE PERSONNE ET SON CONTACT, SUR DEUX LIGNES
     * ========================================================================
     *
     *     KOUAME Yao
     *     05 76 91 99 99
     *
     * Pour les colonnes « Producteur/Contact » et « Délégué/Contact ». Le nom
     * dit DE QUI il s'agit, le numéro dit comment le joindre : les deux comptent,
     * et un numéro seul oblige à ouvrir la fiche pour savoir qui c'est.
     *
     * ------------------------------------------------------------------------
     *  CE QUE ÇA REMPLACE
     * ------------------------------------------------------------------------
     *
     * La mise en forme du numéro était recopiée à la main dans chaque colonne :
     * on retirait « 225 » en tête, puis on découpait la chaîne par paires. Ce
     * découpage s'appliquait à N'IMPORTE QUELLE longueur — un numéro abîmé de
     * sept chiffres ressortait donc groupé lui aussi, avec l'apparence d'un
     * numéro valide. format_phone() ne groupe QUE les numéros de dix chiffres et
     * rend les autres tels quels, ce qui laisse la donnée douteuse visible.
     *
     * ------------------------------------------------------------------------
     *  POURQUOI UNE CLASSE DE COULEUR EN PARAMÈTRE
     * ------------------------------------------------------------------------
     *
     * Sur l'écran des paiements en échec, le numéro du délégué est affiché en
     * rouge — c'est lui qu'on regarde quand un paiement n'est pas passé. La
     * couleur devait donc rester possible SUR LE NUMÉRO SEUL. La poser sur la
     * colonne entière, comme avant, teindrait aussi le nom et lui ferait dire
     * quelque chose qu'il ne dit pas.
     *
     * ------------------------------------------------------------------------
     *  LE NUMÉRO PEUT ÊTRE FOURNI À PART
     * ------------------------------------------------------------------------
     *
     * Sur l'écran des paiements en échec par campagne, le numéro à afficher
     * n'est PAS celui de la fiche : c'est « sender » / « receiver », le numéro
     * réellement composé lors du paiement raté. Les deux peuvent différer — et
     * quand ils diffèrent, c'est précisément l'explication de l'échec. Afficher
     * le numéro de la fiche masquerait la cause qu'on est venu chercher.
     *
     * Les deux moitiés sont indépendantes : un numéro qui ne correspond à aucune
     * fiche s'affiche seul (c'est un cas courant, la relation « farmer » de ces
     * écrans se fait PAR le numéro), et une fiche sans numéro affiche son nom
     * seul. Le tiret n'apparaît que si l'on n'a vraiment rien.
     *
     * @param  mixed        $personne         un Farmer ou un User (lastname, firstname, phone)
     * @param  string       $classeTelephone  classes CSS de la 2e ligne
     * @param  string|null  $telephone        numéro à afficher ; par défaut celui de la fiche
     * @return HtmlString  « — » si l'on n'a ni nom ni numéro
     */
    function format_person_contact($personne, $classeTelephone = 'text-gray-600', $telephone = null)
    {
        $nom = empty($personne)
            ? ''
            : trim(($personne->lastname ?? '') . ' ' . ($personne->firstname ?? ''));

        if ($telephone === null) {
            $telephone = empty($personne) ? '' : ($personne->phone ?? '');
        }

        $telephone = (string) $telephone;

        if ($nom === '' && $telephone === '') {
            // Une relation cassée ne doit pas faire tomber la page entière : la
            // case le dit, et les autres lignes du tableau restent lisibles.
            return new HtmlString('<div class="text-gray-400">&mdash;</div>');
        }

        $lignes = '';

        if ($nom !== '') {
            $lignes .= '<div class="font-bold whitespace-nowrap">' . e($nom) . '</div>';
        }

        if ($telephone !== '') {
            $lignes .= '<div class="' . e($classeTelephone) . ' whitespace-nowrap">'
                . e(format_phone($telephone))
                . '</div>';
        }

        return new HtmlString($lignes);
    }
}
