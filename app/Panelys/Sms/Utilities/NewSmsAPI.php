<?php

namespace Panelys\Sms\Utilities;

class NewSmsAPI {

    protected $base_url = 'https://sms.lorbouor.org/api/v1';

    private $token = 'eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9.eyJhdWQiOiI5YTYyODM2MS1iMzJiLTRlMjMtYTk4Ni1hYmM3NjI0NzE0MDkiLCJqdGkiOiIyYTcyYzY2NTA3ZjI1NzAxN2EwNGYxMGY4NzhhOWFjMzcxNmQ3MzU3YjA1NTRmY2JkOWZjYzA1NWRlMmRjNTIxNmU3NDhlZWJjZTFlNDhmNCIsImlhdCI6MTY5NzQ4NTYzMC4yNzQzNzgsIm5iZiI6MTY5NzQ4NTYzMC4yNzQzODIsImV4cCI6MTcyOTEwODAzMC4yMzEyNDksInN1YiI6ImQxZGRhNjZlLTU5ZWUtNDAzYi05YmY2LTkxYTg4YTliOGQyNCIsInNjb3BlcyI6WyIqIl19.5XWo4JoNnTQpBdmjvGThwAkUtluC8raQfjrU2rsqyXU9jTX8W9PZNEXDp7zdXI7v6X3_KGURVLkatjsJWtwlxSJIyR8qRxZg-eMHS8elRIdSAdSjk-UcFqkt97rPu4TIszS-8svevCsU-j-kl_ssJxPWau6Ns72pDEJXStdh17KaAXgDfaBY49ZmLfxR2LIqLimxncMiP7BVeNwHvXmi8iqkybTUeWd1_dRjqVguH-sfPMJrlAmWfQOhOreK3yst-LQirUwPz04kqv7c3JggqFWWiKwBuK6RzX2QFAE3WYoSpLxh9IaXT-enfCULZDAK2NY8042Qn69nTNquP8puC1tprvB0pg2cE9qEpTBrOjk0s9F0ovq6o68Xf5jZkPMqVP0JdoDrMH-4pfO_-taOUImxuYwYmZvx85ZOyypJh9pDq4De0jxn-PXlpRIutUGARx9Za2q55jpKuTkqVl3qu04_w9-J6PqDPGrTbvahlu516aXYIeOI6sq7M6qletq_C5xAwjMksgzHa-Sakuv_Ub_a6RXv0bCT3oKIZ7s06SDeN4ZZJqYHvVG34oTfrIR3xwk-N9Vd2-JUYiTKxkkzDj3mlDngIobqwYOgxAvadvXd2DR2fEkaet4ZDyuHLuhKOhM_QAkYdI7EbIHc94cih5SfreSwY2Kizh7vfrQCpOw';

    public function __construct($token) {
        $this->token = $token;
    }

    public function getBalance() {
        $url = $this->base_url.'/balance';
        $headers = [
            'Authorization: Bearer ' . $this->token,
            'Content-type: application/json',
            'Accept: application/json'
        ];

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

        $response = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($status == 200) {
            $data = json_decode($response, true);
            return $data['balance'];
        } elseif ($status == 401) {
            return "Non authentifié";
        } else {
            return "Erreur inconnue";
        }
    }

    public function sendSMS($phoneNumbers, $content) {
        $url = $this->base_url.'/send-message';
        $headers = [
            'Authorization: Bearer ' . $this->token,
            'Content-type: application/json',
            'Accept: application/json'
        ];

        $data = [
            'phone_number' => $phoneNumbers,
            'content' => $content
        ];

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);

        $response = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($status == 200) {
            return "L'opération a bien été traitée.";
        } elseif ($status == 400) {
            $data = json_decode($response, true);
            return $data['message'];
        } elseif ($status == 401) {
            return "Unauthenticated";
        } else {
            return "Erreur inconnue";
        }
    }

    public function sendSMSInBackground($phoneNumbers, $content) {
        $url = $this->base_url.'/send-message/in-background';
        $headers = [
            'Authorization: Bearer ' . $this->token,
            'Content-type: application/json',
            'Accept: application/json'
        ];

        $data = [
            'phone_number' => $phoneNumbers,
            'content' => $content
        ];

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);

        $response = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($status == 200) {
            return "L'opération a bien été traitée.";
        } elseif ($status == 400) {
            $data = json_decode($response, true);
            return $data['message'];
        } elseif ($status == 401) {
            return "Unauthenticated";
        } else {
            return "Erreur inconnue";
        }
    }

}