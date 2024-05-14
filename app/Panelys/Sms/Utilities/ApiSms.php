<?php

namespace Panelys\Sms\Utilities;

class ApiSms {

    protected $base_url = 'https://sms.lorbouor.org/api/v1';

    private $token = 'eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9.eyJhdWQiOiI5YTYyODM2MS1iMzJiLTRlMjMtYTk4Ni1hYmM3NjI0NzE0MDkiLCJqdGkiOiIzYmViYTk0YjU3NzE4NWE2NzQzNTkwYWUxZTYzN2UwYzdiMWNjZDU3ODRjZjUwZjJkZGM4NGI3MzQwYjRlYTY4NmE5NDVmMWFhOTUzOGEwNiIsImlhdCI6MTcxMDk1NjgwMC40MTM3NDEsIm5iZiI6MTcxMDk1NjgwMC40MTM3NDUsImV4cCI6MTc0MjQ5MjgwMC4zNzU5ODksInN1YiI6ImUxNTViNDEwLWQ3OGUtNDNlMC1iZmQ3LWQ4MzgxNDUwNTdlNiIsInNjb3BlcyI6WyIqIl19.OdlVc3VbJ1kQG9Xokax4qi6cwv8FT9EjP5Hm2NVeL2F19QTMs7Jql3DsKAYAQqviGPtrWL-DkjNerXleTbI2nsgkYkYmKzVoq8efoZp698D9MBOaZEf4rEDIGX1a1f_Ce80_JgT2Nnp15WUtzznuPhCz3bQbyRPR9W6iWwXHXhcTHE3iXyhIvLSweQcXwRDZyCIVbFESr6ouWq9hM-C7jpnFasAXMN_8Di60qH8H_cBojii6VakpsTjHGDH-6zoZBvyYgAIco0sEvzWU8TQDN18LiwJF4vEfH2C6b8_PlY-jee8wRIkDavrigf93Kw6YWsBcPxvsA6OC8Td8r70Fl5RT9RNQeQnEXZR7jy0h75sE7-YOCnQu-FFGP3oKyAR8ENqtfxVQDnWlKnaQ12ukuGI1pf_blLela7ik_RaAjFDMhaAghh4ECahvfLcwzZW9KF7QwhIVmgNA4jFkIEddz-E8PT1WiR9qlnrKoCN0WdAZ0lppVnujyTlxj__Jdb969y0PWa94OvOUpTwMw5lspnD2dxlby6sX0CAUYs6PbP_vKZmezq-Bpo7UjmFtw9UnI2-Fp_O4mv8enR6NZ46P32RMPVy2kMp3FjravYdMkdTfgc_cg8ed7DIYmym5O33_skdSSY7b7mNKUaALoIvu23hZT331eXCynk-tp_j2vrs';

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