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
        //         'Authorization' => 'Bearer eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9.eyJhdWQiOiI5YTYyODM2MS1iMzJiLTRlMjMtYTk4Ni1hYmM3NjI0NzE0MDkiLCJqdGkiOiJmNTE4OTM4NTE3M2IzOWIwZTZjNmM2NGYyODI3ZTA4NzE1Njc4ZmQxM2MzNmJiNjkyYmIxZTNmMzBiOGY1MWQ0NTllMzY1YzZhZDNiMjI0MiIsImlhdCI6MTc2MjcwODU3Mi45MTczMzMsIm5iZiI6MTc2MjcwODU3Mi45MTczMzQsImV4cCI6MTc5NDI0NDU3Mi44OTM0MDcsInN1YiI6Ijc0N2MxYjVlLTFiZWEtNDFiNS05Y2YzLTY0NTM3ZTJlMjlmOCIsInNjb3BlcyI6WyIqIl19.U0B7nCRNtAvbewCvUQ79xuu-FO4oAN0HwRHCWLQLBFBEuN6itA087OnUHfNGo00zJPzZ3LJUtYMe4boPNPXcYuIteQ0DNyr83Wo8fjDVLu9in6mE0RttHvItSE8CNO6heAaVWP9kFIEFd5RNn5bP_AiUUEi_KKtM5G8Jlv3uUkiPABqynIcpVmIP-z62B_DJYj1KWJIeDw2oEW5DEmGdc-eTMTDG7FfgxXAmAtGfMPDgN92tpN-vwnwRzT_aInBHJDkl41F30Luk5FCICu22K52V9y5KpSEQALvrBBAj7nrHu87Qu_uWoN3JS2gDstN2Z_GNZDHq5GVRfcfRcMrebmQ3O0WH_0emRMNrIiGDN_nblebKuRZ78X73rjor6Qz9wqr3a2vf1NfaG1POwAkAImtWtgUsQJWoQbf8r_h1fPHgwWRMYnT2yiNUZvmghW18RJHG-v8NOCkpQWszz-MVz-FtxycZbpx3nPc_PUsr9SrDzJH-Q8BUvKmYI9MljKV8o019xCR7Qlb-2sueP2CcGQWT5E3Ab5TjSvlIUBcVddIN1m8je7cwcqdnnu6eP5J0kplBtuGSWutzcibc2-YfSrPNmrrdoyh9vw5jzxWnO9-_AH1j4tHiMVMmFKX3KYb39hlZ3daq5pd4RmHwZmtBtQWRTb1GCvRCE4kzmnRtrm8'
        //     ])->get("https://sms.lorbouor.org/api/v1/balance");
        try {
            $response = Http::acceptJson()->timeout(5)
                ->withHeaders([
                    'Authorization' => 'Bearer eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9.eyJhdWQiOiI5YTYyODM2MS1iMzJiLTRlMjMtYTk4Ni1hYmM3NjI0NzE0MDkiLCJqdGkiOiJmNTE4OTM4NTE3M2IzOWIwZTZjNmM2NGYyODI3ZTA4NzE1Njc4ZmQxM2MzNmJiNjkyYmIxZTNmMzBiOGY1MWQ0NTllMzY1YzZhZDNiMjI0MiIsImlhdCI6MTc2MjcwODU3Mi45MTczMzMsIm5iZiI6MTc2MjcwODU3Mi45MTczMzQsImV4cCI6MTc5NDI0NDU3Mi44OTM0MDcsInN1YiI6Ijc0N2MxYjVlLTFiZWEtNDFiNS05Y2YzLTY0NTM3ZTJlMjlmOCIsInNjb3BlcyI6WyIqIl19.U0B7nCRNtAvbewCvUQ79xuu-FO4oAN0HwRHCWLQLBFBEuN6itA087OnUHfNGo00zJPzZ3LJUtYMe4boPNPXcYuIteQ0DNyr83Wo8fjDVLu9in6mE0RttHvItSE8CNO6heAaVWP9kFIEFd5RNn5bP_AiUUEi_KKtM5G8Jlv3uUkiPABqynIcpVmIP-z62B_DJYj1KWJIeDw2oEW5DEmGdc-eTMTDG7FfgxXAmAtGfMPDgN92tpN-vwnwRzT_aInBHJDkl41F30Luk5FCICu22K52V9y5KpSEQALvrBBAj7nrHu87Qu_uWoN3JS2gDstN2Z_GNZDHq5GVRfcfRcMrebmQ3O0WH_0emRMNrIiGDN_nblebKuRZ78X73rjor6Qz9wqr3a2vf1NfaG1POwAkAImtWtgUsQJWoQbf8r_h1fPHgwWRMYnT2yiNUZvmghW18RJHG-v8NOCkpQWszz-MVz-FtxycZbpx3nPc_PUsr9SrDzJH-Q8BUvKmYI9MljKV8o019xCR7Qlb-2sueP2CcGQWT5E3Ab5TjSvlIUBcVddIN1m8je7cwcqdnnu6eP5J0kplBtuGSWutzcibc2-YfSrPNmrrdoyh9vw5jzxWnO9-_AH1j4tHiMVMmFKX3KYb39hlZ3daq5pd4RmHwZmtBtQWRTb1GCvRCE4kzmnRtrm8'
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
                'Authorization' => 'Bearer eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9.eyJhdWQiOiI5YTYyODM2MS1iMzJiLTRlMjMtYTk4Ni1hYmM3NjI0NzE0MDkiLCJqdGkiOiJmNTE4OTM4NTE3M2IzOWIwZTZjNmM2NGYyODI3ZTA4NzE1Njc4ZmQxM2MzNmJiNjkyYmIxZTNmMzBiOGY1MWQ0NTllMzY1YzZhZDNiMjI0MiIsImlhdCI6MTc2MjcwODU3Mi45MTczMzMsIm5iZiI6MTc2MjcwODU3Mi45MTczMzQsImV4cCI6MTc5NDI0NDU3Mi44OTM0MDcsInN1YiI6Ijc0N2MxYjVlLTFiZWEtNDFiNS05Y2YzLTY0NTM3ZTJlMjlmOCIsInNjb3BlcyI6WyIqIl19.U0B7nCRNtAvbewCvUQ79xuu-FO4oAN0HwRHCWLQLBFBEuN6itA087OnUHfNGo00zJPzZ3LJUtYMe4boPNPXcYuIteQ0DNyr83Wo8fjDVLu9in6mE0RttHvItSE8CNO6heAaVWP9kFIEFd5RNn5bP_AiUUEi_KKtM5G8Jlv3uUkiPABqynIcpVmIP-z62B_DJYj1KWJIeDw2oEW5DEmGdc-eTMTDG7FfgxXAmAtGfMPDgN92tpN-vwnwRzT_aInBHJDkl41F30Luk5FCICu22K52V9y5KpSEQALvrBBAj7nrHu87Qu_uWoN3JS2gDstN2Z_GNZDHq5GVRfcfRcMrebmQ3O0WH_0emRMNrIiGDN_nblebKuRZ78X73rjor6Qz9wqr3a2vf1NfaG1POwAkAImtWtgUsQJWoQbf8r_h1fPHgwWRMYnT2yiNUZvmghW18RJHG-v8NOCkpQWszz-MVz-FtxycZbpx3nPc_PUsr9SrDzJH-Q8BUvKmYI9MljKV8o019xCR7Qlb-2sueP2CcGQWT5E3Ab5TjSvlIUBcVddIN1m8je7cwcqdnnu6eP5J0kplBtuGSWutzcibc2-YfSrPNmrrdoyh9vw5jzxWnO9-_AH1j4tHiMVMmFKX3KYb39hlZ3daq5pd4RmHwZmtBtQWRTb1GCvRCE4kzmnRtrm8'
            ])->get("https://sms.lorbouor.org/api/v1/balance");
    }

    public function send($contacts, $content)
    {
        Log::info("inside send sms");
        Log::info($contacts);
        Log::info($content);
        return Http::acceptJson()
            ->withHeaders([
                'Authorization' => 'Bearer eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9.eyJhdWQiOiI5YTYyODM2MS1iMzJiLTRlMjMtYTk4Ni1hYmM3NjI0NzE0MDkiLCJqdGkiOiJmNTE4OTM4NTE3M2IzOWIwZTZjNmM2NGYyODI3ZTA4NzE1Njc4ZmQxM2MzNmJiNjkyYmIxZTNmMzBiOGY1MWQ0NTllMzY1YzZhZDNiMjI0MiIsImlhdCI6MTc2MjcwODU3Mi45MTczMzMsIm5iZiI6MTc2MjcwODU3Mi45MTczMzQsImV4cCI6MTc5NDI0NDU3Mi44OTM0MDcsInN1YiI6Ijc0N2MxYjVlLTFiZWEtNDFiNS05Y2YzLTY0NTM3ZTJlMjlmOCIsInNjb3BlcyI6WyIqIl19.U0B7nCRNtAvbewCvUQ79xuu-FO4oAN0HwRHCWLQLBFBEuN6itA087OnUHfNGo00zJPzZ3LJUtYMe4boPNPXcYuIteQ0DNyr83Wo8fjDVLu9in6mE0RttHvItSE8CNO6heAaVWP9kFIEFd5RNn5bP_AiUUEi_KKtM5G8Jlv3uUkiPABqynIcpVmIP-z62B_DJYj1KWJIeDw2oEW5DEmGdc-eTMTDG7FfgxXAmAtGfMPDgN92tpN-vwnwRzT_aInBHJDkl41F30Luk5FCICu22K52V9y5KpSEQALvrBBAj7nrHu87Qu_uWoN3JS2gDstN2Z_GNZDHq5GVRfcfRcMrebmQ3O0WH_0emRMNrIiGDN_nblebKuRZ78X73rjor6Qz9wqr3a2vf1NfaG1POwAkAImtWtgUsQJWoQbf8r_h1fPHgwWRMYnT2yiNUZvmghW18RJHG-v8NOCkpQWszz-MVz-FtxycZbpx3nPc_PUsr9SrDzJH-Q8BUvKmYI9MljKV8o019xCR7Qlb-2sueP2CcGQWT5E3Ab5TjSvlIUBcVddIN1m8je7cwcqdnnu6eP5J0kplBtuGSWutzcibc2-YfSrPNmrrdoyh9vw5jzxWnO9-_AH1j4tHiMVMmFKX3KYb39hlZ3daq5pd4RmHwZmtBtQWRTb1GCvRCE4kzmnRtrm8'
            ])->post("https://sms.lorbouor.org/api/v1/send-message", [
                'content' => $content,
                'phone_number' => $contacts,
            ]);
    }

    public function sendInJob($contacts, $content)
    {
        return Http::acceptJson()
            ->withHeaders([
                'Authorization' => 'Bearer eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9.eyJhdWQiOiI5YTYyODM2MS1iMzJiLTRlMjMtYTk4Ni1hYmM3NjI0NzE0MDkiLCJqdGkiOiJmNTE4OTM4NTE3M2IzOWIwZTZjNmM2NGYyODI3ZTA4NzE1Njc4ZmQxM2MzNmJiNjkyYmIxZTNmMzBiOGY1MWQ0NTllMzY1YzZhZDNiMjI0MiIsImlhdCI6MTc2MjcwODU3Mi45MTczMzMsIm5iZiI6MTc2MjcwODU3Mi45MTczMzQsImV4cCI6MTc5NDI0NDU3Mi44OTM0MDcsInN1YiI6Ijc0N2MxYjVlLTFiZWEtNDFiNS05Y2YzLTY0NTM3ZTJlMjlmOCIsInNjb3BlcyI6WyIqIl19.U0B7nCRNtAvbewCvUQ79xuu-FO4oAN0HwRHCWLQLBFBEuN6itA087OnUHfNGo00zJPzZ3LJUtYMe4boPNPXcYuIteQ0DNyr83Wo8fjDVLu9in6mE0RttHvItSE8CNO6heAaVWP9kFIEFd5RNn5bP_AiUUEi_KKtM5G8Jlv3uUkiPABqynIcpVmIP-z62B_DJYj1KWJIeDw2oEW5DEmGdc-eTMTDG7FfgxXAmAtGfMPDgN92tpN-vwnwRzT_aInBHJDkl41F30Luk5FCICu22K52V9y5KpSEQALvrBBAj7nrHu87Qu_uWoN3JS2gDstN2Z_GNZDHq5GVRfcfRcMrebmQ3O0WH_0emRMNrIiGDN_nblebKuRZ78X73rjor6Qz9wqr3a2vf1NfaG1POwAkAImtWtgUsQJWoQbf8r_h1fPHgwWRMYnT2yiNUZvmghW18RJHG-v8NOCkpQWszz-MVz-FtxycZbpx3nPc_PUsr9SrDzJH-Q8BUvKmYI9MljKV8o019xCR7Qlb-2sueP2CcGQWT5E3Ab5TjSvlIUBcVddIN1m8je7cwcqdnnu6eP5J0kplBtuGSWutzcibc2-YfSrPNmrrdoyh9vw5jzxWnO9-_AH1j4tHiMVMmFKX3KYb39hlZ3daq5pd4RmHwZmtBtQWRTb1GCvRCE4kzmnRtrm8'
            ])->post("https://sms.lorbouor.org/api/v1/in-background", [
                'content' => $content,
                'phone_number' => $contacts,
            ]);
    }
}