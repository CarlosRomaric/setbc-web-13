<?php

use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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

        $resp = Http::withHeaders($headers)->post($url, $data);
        //dd($resp);
        $token = json_decode($resp)->access_token;


        $number = "+225" . $number;
        $url = config('panelys-push.host') . "/api/checkCustomer/" . $number;
        $headers = [
            "Authorization" => "Bearer " . $token,
            "Content-Type" => "application/json",
        ];

        $response = Http::withHeaders($headers)->get($url);

        if ($response->successful()) {
            $body = $response->body(); // Get the response body as a string
            // Process the $body as needed
            return json_decode($body)->object;
        } else {
            $errorCode = $response->status(); // Get the HTTP status code
            $errorMessage = $response->body(); // Get the error message
            // Handle the error appropriately
            return false;
        }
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
