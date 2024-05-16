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
        //         'Authorization' => 'Bearer eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9.eyJhdWQiOiI5YTYyODM2MS1iMzJiLTRlMjMtYTk4Ni1hYmM3NjI0NzE0MDkiLCJqdGkiOiIwZmM3OGVjMDQ4ZjI2ODQ0ZmQ0NDVkMjI2OTgyNDI2NWExZjY5MzUyMTJiMDY2MzQxMzI0N2Q2NTIxMGViNGNlNjA4ODI2YmQ2YmQ5ZTQzMyIsImlhdCI6MTY5ODQyMzcyNi4yMzA2NDMsIm5iZiI6MTY5ODQyMzcyNi4yMzA2NDQsImV4cCI6MTczMDA0NjEyNi4xOTI4OCwic3ViIjoiMmQ0MmVmMjUtNzE0ZS00M2RhLThhMjctNjMxNGEyYmZhMDE1Iiwic2NvcGVzIjpbIioiXX0.DtcQGbgSGlZoYJ-QvaTWLkMpApLwdLRSzVRA58fHtK94zgSU7lDx9bFoZupwdErMDY2xsABQgWqiJ5uar2FhRzrPwSNgRKgavBh0N72dx9Dq9v9NP--KqebTpiXR4VV_ZJ_Hzvwl3co-SRP7R-j8KHzfhRQI-aFL_uGr8-6CqszKHUUeG1m-fFC3a-Aus4_YwPAOCSty3PGAa_9LZ8lwiRwB8aY2kO6N1n4-fvtnXMSAu1MjBft3BeT8PIygp2OQy76OQQYJ4oybvAw4w3Yu6g4es5LAMciyVHGUpylApQP0WfsY-_6yazjQMXo5QkUM_oe5_TrYA7AwOLIeHaBt44b4p3GaOgYVHkr6Ov8JzVaJgDdOiN4-7jw1HjN2_uZNzKNJANs5RW8oEGfwe9QriuCeUrZrP3zA4BvpjtMZg_FdDWKHeqDXM-gG5Oy4Y2TbljJ-Fn6Fm-duXUu-cuclZ2YO2mt04V85x0ms8jv6FazZ5TMb2jL6Xbp2IpWK-6N-Ewq1yrJfPovkraGOfBWxkeAM2j2_zLFdZSPj4_BCx8T-XaFqcxdHT75ZvMWEE7-3iNesABeUOUjED6N-zkm69xX5_SHaE_ImbXIKzbep1djupAg24FTWCBUmHz6LzHuwT10wGBOZo8G1TzV0W_MkVtpNszgJceePHWXkw7-F_5U'
        //     ])->get("https://sms.lorbouor.org/api/v1/balance");
        try {
            $response = Http::acceptJson()
                ->withHeaders([
                    'Authorization' => 'Bearer eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9.eyJhdWQiOiI5YTYyODM2MS1iMzJiLTRlMjMtYTk4Ni1hYmM3NjI0NzE0MDkiLCJqdGkiOiIwZmM3OGVjMDQ4ZjI2ODQ0ZmQ0NDVkMjI2OTgyNDI2NWExZjY5MzUyMTJiMDY2MzQxMzI0N2Q2NTIxMGViNGNlNjA4ODI2YmQ2YmQ5ZTQzMyIsImlhdCI6MTY5ODQyMzcyNi4yMzA2NDMsIm5iZiI6MTY5ODQyMzcyNi4yMzA2NDQsImV4cCI6MTczMDA0NjEyNi4xOTI4OCwic3ViIjoiMmQ0MmVmMjUtNzE0ZS00M2RhLThhMjctNjMxNGEyYmZhMDE1Iiwic2NvcGVzIjpbIioiXX0.DtcQGbgSGlZoYJ-QvaTWLkMpApLwdLRSzVRA58fHtK94zgSU7lDx9bFoZupwdErMDY2xsABQgWqiJ5uar2FhRzrPwSNgRKgavBh0N72dx9Dq9v9NP--KqebTpiXR4VV_ZJ_Hzvwl3co-SRP7R-j8KHzfhRQI-aFL_uGr8-6CqszKHUUeG1m-fFC3a-Aus4_YwPAOCSty3PGAa_9LZ8lwiRwB8aY2kO6N1n4-fvtnXMSAu1MjBft3BeT8PIygp2OQy76OQQYJ4oybvAw4w3Yu6g4es5LAMciyVHGUpylApQP0WfsY-_6yazjQMXo5QkUM_oe5_TrYA7AwOLIeHaBt44b4p3GaOgYVHkr6Ov8JzVaJgDdOiN4-7jw1HjN2_uZNzKNJANs5RW8oEGfwe9QriuCeUrZrP3zA4BvpjtMZg_FdDWKHeqDXM-gG5Oy4Y2TbljJ-Fn6Fm-duXUu-cuclZ2YO2mt04V85x0ms8jv6FazZ5TMb2jL6Xbp2IpWK-6N-Ewq1yrJfPovkraGOfBWxkeAM2j2_zLFdZSPj4_BCx8T-XaFqcxdHT75ZvMWEE7-3iNesABeUOUjED6N-zkm69xX5_SHaE_ImbXIKzbep1djupAg24FTWCBUmHz6LzHuwT10wGBOZo8G1TzV0W_MkVtpNszgJceePHWXkw7-F_5U'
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
                'Authorization' => 'Bearer eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9.eyJhdWQiOiI5YTYyODM2MS1iMzJiLTRlMjMtYTk4Ni1hYmM3NjI0NzE0MDkiLCJqdGkiOiIwZmM3OGVjMDQ4ZjI2ODQ0ZmQ0NDVkMjI2OTgyNDI2NWExZjY5MzUyMTJiMDY2MzQxMzI0N2Q2NTIxMGViNGNlNjA4ODI2YmQ2YmQ5ZTQzMyIsImlhdCI6MTY5ODQyMzcyNi4yMzA2NDMsIm5iZiI6MTY5ODQyMzcyNi4yMzA2NDQsImV4cCI6MTczMDA0NjEyNi4xOTI4OCwic3ViIjoiMmQ0MmVmMjUtNzE0ZS00M2RhLThhMjctNjMxNGEyYmZhMDE1Iiwic2NvcGVzIjpbIioiXX0.DtcQGbgSGlZoYJ-QvaTWLkMpApLwdLRSzVRA58fHtK94zgSU7lDx9bFoZupwdErMDY2xsABQgWqiJ5uar2FhRzrPwSNgRKgavBh0N72dx9Dq9v9NP--KqebTpiXR4VV_ZJ_Hzvwl3co-SRP7R-j8KHzfhRQI-aFL_uGr8-6CqszKHUUeG1m-fFC3a-Aus4_YwPAOCSty3PGAa_9LZ8lwiRwB8aY2kO6N1n4-fvtnXMSAu1MjBft3BeT8PIygp2OQy76OQQYJ4oybvAw4w3Yu6g4es5LAMciyVHGUpylApQP0WfsY-_6yazjQMXo5QkUM_oe5_TrYA7AwOLIeHaBt44b4p3GaOgYVHkr6Ov8JzVaJgDdOiN4-7jw1HjN2_uZNzKNJANs5RW8oEGfwe9QriuCeUrZrP3zA4BvpjtMZg_FdDWKHeqDXM-gG5Oy4Y2TbljJ-Fn6Fm-duXUu-cuclZ2YO2mt04V85x0ms8jv6FazZ5TMb2jL6Xbp2IpWK-6N-Ewq1yrJfPovkraGOfBWxkeAM2j2_zLFdZSPj4_BCx8T-XaFqcxdHT75ZvMWEE7-3iNesABeUOUjED6N-zkm69xX5_SHaE_ImbXIKzbep1djupAg24FTWCBUmHz6LzHuwT10wGBOZo8G1TzV0W_MkVtpNszgJceePHWXkw7-F_5U'
            ])->get("https://sms.lorbouor.org/api/v1/balance");
    }

    public function send($contacts, $content)
    {
        Log::info("inside send sms");
        Log::info($contacts);
        Log::info($content);
        return Http::acceptJson()
            ->withHeaders([
                'Authorization' => 'Bearer eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9.eyJhdWQiOiI5YTYyODM2MS1iMzJiLTRlMjMtYTk4Ni1hYmM3NjI0NzE0MDkiLCJqdGkiOiIwZmM3OGVjMDQ4ZjI2ODQ0ZmQ0NDVkMjI2OTgyNDI2NWExZjY5MzUyMTJiMDY2MzQxMzI0N2Q2NTIxMGViNGNlNjA4ODI2YmQ2YmQ5ZTQzMyIsImlhdCI6MTY5ODQyMzcyNi4yMzA2NDMsIm5iZiI6MTY5ODQyMzcyNi4yMzA2NDQsImV4cCI6MTczMDA0NjEyNi4xOTI4OCwic3ViIjoiMmQ0MmVmMjUtNzE0ZS00M2RhLThhMjctNjMxNGEyYmZhMDE1Iiwic2NvcGVzIjpbIioiXX0.DtcQGbgSGlZoYJ-QvaTWLkMpApLwdLRSzVRA58fHtK94zgSU7lDx9bFoZupwdErMDY2xsABQgWqiJ5uar2FhRzrPwSNgRKgavBh0N72dx9Dq9v9NP--KqebTpiXR4VV_ZJ_Hzvwl3co-SRP7R-j8KHzfhRQI-aFL_uGr8-6CqszKHUUeG1m-fFC3a-Aus4_YwPAOCSty3PGAa_9LZ8lwiRwB8aY2kO6N1n4-fvtnXMSAu1MjBft3BeT8PIygp2OQy76OQQYJ4oybvAw4w3Yu6g4es5LAMciyVHGUpylApQP0WfsY-_6yazjQMXo5QkUM_oe5_TrYA7AwOLIeHaBt44b4p3GaOgYVHkr6Ov8JzVaJgDdOiN4-7jw1HjN2_uZNzKNJANs5RW8oEGfwe9QriuCeUrZrP3zA4BvpjtMZg_FdDWKHeqDXM-gG5Oy4Y2TbljJ-Fn6Fm-duXUu-cuclZ2YO2mt04V85x0ms8jv6FazZ5TMb2jL6Xbp2IpWK-6N-Ewq1yrJfPovkraGOfBWxkeAM2j2_zLFdZSPj4_BCx8T-XaFqcxdHT75ZvMWEE7-3iNesABeUOUjED6N-zkm69xX5_SHaE_ImbXIKzbep1djupAg24FTWCBUmHz6LzHuwT10wGBOZo8G1TzV0W_MkVtpNszgJceePHWXkw7-F_5U'
            ])->post("https://sms.lorbouor.org/api/v1/send-message", [
                'content' => $content,
                'phone_number' => $contacts,
            ]);
    }

    public function sendInJob($contacts, $content)
    {
        return Http::acceptJson()
            ->withHeaders([
                'Authorization' => 'Bearer eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9.eyJhdWQiOiI5YTYyODM2MS1iMzJiLTRlMjMtYTk4Ni1hYmM3NjI0NzE0MDkiLCJqdGkiOiIwZmM3OGVjMDQ4ZjI2ODQ0ZmQ0NDVkMjI2OTgyNDI2NWExZjY5MzUyMTJiMDY2MzQxMzI0N2Q2NTIxMGViNGNlNjA4ODI2YmQ2YmQ5ZTQzMyIsImlhdCI6MTY5ODQyMzcyNi4yMzA2NDMsIm5iZiI6MTY5ODQyMzcyNi4yMzA2NDQsImV4cCI6MTczMDA0NjEyNi4xOTI4OCwic3ViIjoiMmQ0MmVmMjUtNzE0ZS00M2RhLThhMjctNjMxNGEyYmZhMDE1Iiwic2NvcGVzIjpbIioiXX0.DtcQGbgSGlZoYJ-QvaTWLkMpApLwdLRSzVRA58fHtK94zgSU7lDx9bFoZupwdErMDY2xsABQgWqiJ5uar2FhRzrPwSNgRKgavBh0N72dx9Dq9v9NP--KqebTpiXR4VV_ZJ_Hzvwl3co-SRP7R-j8KHzfhRQI-aFL_uGr8-6CqszKHUUeG1m-fFC3a-Aus4_YwPAOCSty3PGAa_9LZ8lwiRwB8aY2kO6N1n4-fvtnXMSAu1MjBft3BeT8PIygp2OQy76OQQYJ4oybvAw4w3Yu6g4es5LAMciyVHGUpylApQP0WfsY-_6yazjQMXo5QkUM_oe5_TrYA7AwOLIeHaBt44b4p3GaOgYVHkr6Ov8JzVaJgDdOiN4-7jw1HjN2_uZNzKNJANs5RW8oEGfwe9QriuCeUrZrP3zA4BvpjtMZg_FdDWKHeqDXM-gG5Oy4Y2TbljJ-Fn6Fm-duXUu-cuclZ2YO2mt04V85x0ms8jv6FazZ5TMb2jL6Xbp2IpWK-6N-Ewq1yrJfPovkraGOfBWxkeAM2j2_zLFdZSPj4_BCx8T-XaFqcxdHT75ZvMWEE7-3iNesABeUOUjED6N-zkm69xX5_SHaE_ImbXIKzbep1djupAg24FTWCBUmHz6LzHuwT10wGBOZo8G1TzV0W_MkVtpNszgJceePHWXkw7-F_5U'
            ])->post("https://sms.lorbouor.org/api/v1/in-background", [
                'content' => $content,
                'phone_number' => $contacts,
            ]);
    }
}