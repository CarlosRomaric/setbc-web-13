<?php


namespace Panelys\Sms;
use Log;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\NetworkException;
use Illuminate\Http\Client\TimeoutException;


class Sms
{
    public function balance()
    {
        // return Http::acceptJson()
        //     ->withHeaders([
        //         'Authorization' => 'Bearer eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9.eyJhdWQiOiI5YTYyODM2MS1iMzJiLTRlMjMtYTk4Ni1hYmM3NjI0NzE0MDkiLCJqdGkiOiI3NjA4NzVhZjViZjhiYmMyYTIwMDMxZTIxODAxNjdjMjY1Mzk1Mjk3MjIyNDk0Zjg1YThmOTc5MWYzOWFjZWRiNWIwMTI1YzgzYWJiOGU1YiIsImlhdCI6MTczMDg1MTk3OS42Njg2ODgsIm5iZiI6MTczMDg1MTk3OS42Njg2OTIsImV4cCI6MTc2MjM4Nzk3OS41NzM5NjksInN1YiI6IjE5MDcwY2Q3LTI5M2YtNDVjNC05OWZlLWNiMjg2NDliMTgwMiIsInNjb3BlcyI6WyIqIl19.bExCsoAF7QtiaVuM0T9resfFJSN2C0MhsohSihsoephK_oTR3aAZutBBdhe2HOhBmEMTuonVkT3mXP-mo51Tqyi8KNDETLHjre6wgSyaibzSWuDSkimRGlWzlNylizOo_h2EYjXiDrUs4q7fRujuVrkFOJdN_yob0KoCQoPIjDGwnRW1XzUyIABU0P03lbfx8IX6SFbBVVoORPoIXUoEFaBV9N2uzf84-6OSVEAu2phjT-kIiXahepU0BZx2lAWabSYY71QZefTECCfnkV0xRwNqaSOx9KVAroOmR7qSz8S99_NMfVclrBWNgJCIwR9A70zTQ6QHGMYH49AvuG-NGNXeyqYCi2H7RY0-TW4JwOJGA4Ewb94cDlbofFznKra92VmefJR180ptjBZtc4T56hetmFhLpmQ0AeNbq97anqQpxHztRg0hL8ZWdYoDTHJWEUWV7x3RWKY2-TarWQ7NCCnvHMuEDIzLkGJc_r36yi7ubl-RSFyndlGhv-_Qjn_4YSCDyg849It4XYxqRHYkt62a-L5Ix1LLmYlfrx0VsnnMQ0X2CEdSwDz0CwstBkxe4N9bg2yGjF2twd7UUiyppDg13a2TSPoR2mJs2k9TAk3DXhWpyQtHPG6DlKygcrzPxPGdSy3X8qJ0hJjwrn5UdOwrKesFVB-KrEj8SP_cHfU'
        //     ])->get("https://sms.lorbouor.org/api/v1/balance");
        try {
            $response = Http::acceptJson()
                ->withHeaders([
                    'Authorization' => 'Bearer eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9.eyJhdWQiOiI5YTYyODM2MS1iMzJiLTRlMjMtYTk4Ni1hYmM3NjI0NzE0MDkiLCJqdGkiOiI3NjA4NzVhZjViZjhiYmMyYTIwMDMxZTIxODAxNjdjMjY1Mzk1Mjk3MjIyNDk0Zjg1YThmOTc5MWYzOWFjZWRiNWIwMTI1YzgzYWJiOGU1YiIsImlhdCI6MTczMDg1MTk3OS42Njg2ODgsIm5iZiI6MTczMDg1MTk3OS42Njg2OTIsImV4cCI6MTc2MjM4Nzk3OS41NzM5NjksInN1YiI6IjE5MDcwY2Q3LTI5M2YtNDVjNC05OWZlLWNiMjg2NDliMTgwMiIsInNjb3BlcyI6WyIqIl19.bExCsoAF7QtiaVuM0T9resfFJSN2C0MhsohSihsoephK_oTR3aAZutBBdhe2HOhBmEMTuonVkT3mXP-mo51Tqyi8KNDETLHjre6wgSyaibzSWuDSkimRGlWzlNylizOo_h2EYjXiDrUs4q7fRujuVrkFOJdN_yob0KoCQoPIjDGwnRW1XzUyIABU0P03lbfx8IX6SFbBVVoORPoIXUoEFaBV9N2uzf84-6OSVEAu2phjT-kIiXahepU0BZx2lAWabSYY71QZefTECCfnkV0xRwNqaSOx9KVAroOmR7qSz8S99_NMfVclrBWNgJCIwR9A70zTQ6QHGMYH49AvuG-NGNXeyqYCi2H7RY0-TW4JwOJGA4Ewb94cDlbofFznKra92VmefJR180ptjBZtc4T56hetmFhLpmQ0AeNbq97anqQpxHztRg0hL8ZWdYoDTHJWEUWV7x3RWKY2-TarWQ7NCCnvHMuEDIzLkGJc_r36yi7ubl-RSFyndlGhv-_Qjn_4YSCDyg849It4XYxqRHYkt62a-L5Ix1LLmYlfrx0VsnnMQ0X2CEdSwDz0CwstBkxe4N9bg2yGjF2twd7UUiyppDg13a2TSPoR2mJs2k9TAk3DXhWpyQtHPG6DlKygcrzPxPGdSy3X8qJ0hJjwrn5UdOwrKesFVB-KrEj8SP_cHfU'
                ])->get("https://sms.lorbouor.org/api/v1/balance");
        
            if ($response->successful()) {
                // Traitez la réponse réussie ici
                $balance = $response->json();
                return $balance; // ou affichez le résultat comme vous le souhaitez
            } else {
                // Traitez la réponse non réussie ici
                return "Erreur: La requête a échoué avec le code de statut " . $response->status();
            }
        } catch (RequestException $e) {
            // Gérer les exceptions
            return "Erreur: Impossible de joindre l'API. " . $e->getMessage();
        } 
        catch (\Exception $e) {
            // Gérer toute autre exception
            $data['message'] = "Erreur: Une erreur inattendue s'est produite. " . $e->getMessage();
            $data['status']='connexion failed';
            return $data;
        }
    }

    public static function balance_static()
    {
        return Http::acceptJson()
            ->withHeaders([
                'Authorization' => 'Bearer eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9.eyJhdWQiOiI5YTYyODM2MS1iMzJiLTRlMjMtYTk4Ni1hYmM3NjI0NzE0MDkiLCJqdGkiOiI3NjA4NzVhZjViZjhiYmMyYTIwMDMxZTIxODAxNjdjMjY1Mzk1Mjk3MjIyNDk0Zjg1YThmOTc5MWYzOWFjZWRiNWIwMTI1YzgzYWJiOGU1YiIsImlhdCI6MTczMDg1MTk3OS42Njg2ODgsIm5iZiI6MTczMDg1MTk3OS42Njg2OTIsImV4cCI6MTc2MjM4Nzk3OS41NzM5NjksInN1YiI6IjE5MDcwY2Q3LTI5M2YtNDVjNC05OWZlLWNiMjg2NDliMTgwMiIsInNjb3BlcyI6WyIqIl19.bExCsoAF7QtiaVuM0T9resfFJSN2C0MhsohSihsoephK_oTR3aAZutBBdhe2HOhBmEMTuonVkT3mXP-mo51Tqyi8KNDETLHjre6wgSyaibzSWuDSkimRGlWzlNylizOo_h2EYjXiDrUs4q7fRujuVrkFOJdN_yob0KoCQoPIjDGwnRW1XzUyIABU0P03lbfx8IX6SFbBVVoORPoIXUoEFaBV9N2uzf84-6OSVEAu2phjT-kIiXahepU0BZx2lAWabSYY71QZefTECCfnkV0xRwNqaSOx9KVAroOmR7qSz8S99_NMfVclrBWNgJCIwR9A70zTQ6QHGMYH49AvuG-NGNXeyqYCi2H7RY0-TW4JwOJGA4Ewb94cDlbofFznKra92VmefJR180ptjBZtc4T56hetmFhLpmQ0AeNbq97anqQpxHztRg0hL8ZWdYoDTHJWEUWV7x3RWKY2-TarWQ7NCCnvHMuEDIzLkGJc_r36yi7ubl-RSFyndlGhv-_Qjn_4YSCDyg849It4XYxqRHYkt62a-L5Ix1LLmYlfrx0VsnnMQ0X2CEdSwDz0CwstBkxe4N9bg2yGjF2twd7UUiyppDg13a2TSPoR2mJs2k9TAk3DXhWpyQtHPG6DlKygcrzPxPGdSy3X8qJ0hJjwrn5UdOwrKesFVB-KrEj8SP_cHfU'
            ])->get("https://sms.lorbouor.org/api/v1/balance");
    }

    public function send($contacts, $content)
    {
        Log::info("inside send sms");
        Log::info($contacts);
        Log::info($content);
        return Http::acceptJson()
            ->withHeaders([
                'Authorization' => 'Bearer eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9.eyJhdWQiOiI5YTYyODM2MS1iMzJiLTRlMjMtYTk4Ni1hYmM3NjI0NzE0MDkiLCJqdGkiOiI3NjA4NzVhZjViZjhiYmMyYTIwMDMxZTIxODAxNjdjMjY1Mzk1Mjk3MjIyNDk0Zjg1YThmOTc5MWYzOWFjZWRiNWIwMTI1YzgzYWJiOGU1YiIsImlhdCI6MTczMDg1MTk3OS42Njg2ODgsIm5iZiI6MTczMDg1MTk3OS42Njg2OTIsImV4cCI6MTc2MjM4Nzk3OS41NzM5NjksInN1YiI6IjE5MDcwY2Q3LTI5M2YtNDVjNC05OWZlLWNiMjg2NDliMTgwMiIsInNjb3BlcyI6WyIqIl19.bExCsoAF7QtiaVuM0T9resfFJSN2C0MhsohSihsoephK_oTR3aAZutBBdhe2HOhBmEMTuonVkT3mXP-mo51Tqyi8KNDETLHjre6wgSyaibzSWuDSkimRGlWzlNylizOo_h2EYjXiDrUs4q7fRujuVrkFOJdN_yob0KoCQoPIjDGwnRW1XzUyIABU0P03lbfx8IX6SFbBVVoORPoIXUoEFaBV9N2uzf84-6OSVEAu2phjT-kIiXahepU0BZx2lAWabSYY71QZefTECCfnkV0xRwNqaSOx9KVAroOmR7qSz8S99_NMfVclrBWNgJCIwR9A70zTQ6QHGMYH49AvuG-NGNXeyqYCi2H7RY0-TW4JwOJGA4Ewb94cDlbofFznKra92VmefJR180ptjBZtc4T56hetmFhLpmQ0AeNbq97anqQpxHztRg0hL8ZWdYoDTHJWEUWV7x3RWKY2-TarWQ7NCCnvHMuEDIzLkGJc_r36yi7ubl-RSFyndlGhv-_Qjn_4YSCDyg849It4XYxqRHYkt62a-L5Ix1LLmYlfrx0VsnnMQ0X2CEdSwDz0CwstBkxe4N9bg2yGjF2twd7UUiyppDg13a2TSPoR2mJs2k9TAk3DXhWpyQtHPG6DlKygcrzPxPGdSy3X8qJ0hJjwrn5UdOwrKesFVB-KrEj8SP_cHfU'
            ])->post("https://sms.lorbouor.org/api/v1/send-message", [
                'content' => $content,
                'phone_number' => $contacts,
            ]);
    }

    public function sendInJob($contacts, $content)
    {
        return Http::acceptJson()
            ->withHeaders([
                'Authorization' => 'Bearer eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9.eyJhdWQiOiI5YTYyODM2MS1iMzJiLTRlMjMtYTk4Ni1hYmM3NjI0NzE0MDkiLCJqdGkiOiI3NjA4NzVhZjViZjhiYmMyYTIwMDMxZTIxODAxNjdjMjY1Mzk1Mjk3MjIyNDk0Zjg1YThmOTc5MWYzOWFjZWRiNWIwMTI1YzgzYWJiOGU1YiIsImlhdCI6MTczMDg1MTk3OS42Njg2ODgsIm5iZiI6MTczMDg1MTk3OS42Njg2OTIsImV4cCI6MTc2MjM4Nzk3OS41NzM5NjksInN1YiI6IjE5MDcwY2Q3LTI5M2YtNDVjNC05OWZlLWNiMjg2NDliMTgwMiIsInNjb3BlcyI6WyIqIl19.bExCsoAF7QtiaVuM0T9resfFJSN2C0MhsohSihsoephK_oTR3aAZutBBdhe2HOhBmEMTuonVkT3mXP-mo51Tqyi8KNDETLHjre6wgSyaibzSWuDSkimRGlWzlNylizOo_h2EYjXiDrUs4q7fRujuVrkFOJdN_yob0KoCQoPIjDGwnRW1XzUyIABU0P03lbfx8IX6SFbBVVoORPoIXUoEFaBV9N2uzf84-6OSVEAu2phjT-kIiXahepU0BZx2lAWabSYY71QZefTECCfnkV0xRwNqaSOx9KVAroOmR7qSz8S99_NMfVclrBWNgJCIwR9A70zTQ6QHGMYH49AvuG-NGNXeyqYCi2H7RY0-TW4JwOJGA4Ewb94cDlbofFznKra92VmefJR180ptjBZtc4T56hetmFhLpmQ0AeNbq97anqQpxHztRg0hL8ZWdYoDTHJWEUWV7x3RWKY2-TarWQ7NCCnvHMuEDIzLkGJc_r36yi7ubl-RSFyndlGhv-_Qjn_4YSCDyg849It4XYxqRHYkt62a-L5Ix1LLmYlfrx0VsnnMQ0X2CEdSwDz0CwstBkxe4N9bg2yGjF2twd7UUiyppDg13a2TSPoR2mJs2k9TAk3DXhWpyQtHPG6DlKygcrzPxPGdSy3X8qJ0hJjwrn5UdOwrKesFVB-KrEj8SP_cHfU'
            ])->post("https://sms.lorbouor.org/api/v1/in-background", [
                'content' => $content,
                'phone_number' => $contacts,
            ]);
    }
}