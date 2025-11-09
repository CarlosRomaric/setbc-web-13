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
        //         'Authorization' => 'Bearer eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9.eyJhdWQiOiI5YTYyODM2MS1iMzJiLTRlMjMtYTk4Ni1hYmM3NjI0NzE0MDkiLCJqdGkiOiIwODRiMjQyYTc5MjI4OWY3MTU4ZjMwMzQ5OGQ2ZjcxMmRkYjU1Mzc2MWRjYzFlZjY4YzZjMTQ5ZmQxYmQ2OTJlYjA1OGNlMGRlZmY1ZTc5OSIsImlhdCI6MTczMTA1ODg1My45NTc3MzksIm5iZiI6MTczMTA1ODg1My45NTc3NDMsImV4cCI6MTc2MjU5NDg1My45MDA5NjcsInN1YiI6Ijc0N2MxYjVlLTFiZWEtNDFiNS05Y2YzLTY0NTM3ZTJlMjlmOCIsInNjb3BlcyI6WyIqIl19.clNKhBUgjrMYIrxh-9loWWXOeZek3x93cHORilvH2nNTu_YCBUNGwp8_BYJzJ0d9F3Kug02mK27zifYterZ0T3aTSL-t0Wa35eVqdriSnjMLO3jfyw0-jwCJJEx2hhSb6a_DrATYah8DeQpg8noRpYLCnQpu_JIdgizx5LedVpCjU1lmIZgguxqJtV8w-Al3meWae0UecIK4KgYXk-UmuZg0OtxlRiwNLawj16R75DURDEMHxk1P5DbUbUr5M_4POpQKzhk8hmO0pblePgQh9V92BRzsyjYWEn7Nd4w-dKfOtGv9UtGGv9b48_2k-wN0cPxXjw5B1EDQnvWy3clP_lEsZYci3owp2DiTPafjYcyyPiyxBvGTdL_Cwe3cx2DyYfhvMOXJsin9S_yFJyTUcVte4PvqQsFWLTUs8fz6nb70NYNAzl0mEhoQBga_oPQpdiHIvmK5EW1BKXGylXhCq7XL67LF97YshGbr8pYNYd0uRAuhfog0emsuGDBvaEiOJVbXF4kWRYXxTBeqfrYKlAyp8TLFddXdN1_rpsLK-m5yZqMQExvqtj41MLezqMogBhXofXs-dsxROKl8CK_dQMh5Xaqs0pEuI7Lq2Pxv5_hdKfmES_VR3rG4sFFhqLXFWU2HxagS1wVedebk7Wz-BrSJ2T00F-ZPhXmNx_o3c0A'
        //     ])->get("https://sms.lorbouor.org/api/v1/balance");
        try {
            $response = Http::acceptJson()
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
                'Authorization' => 'Bearer eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9.eyJhdWQiOiI5YTYyODM2MS1iMzJiLTRlMjMtYTk4Ni1hYmM3NjI0NzE0MDkiLCJqdGkiOiIwODRiMjQyYTc5MjI4OWY3MTU4ZjMwMzQ5OGQ2ZjcxMmRkYjU1Mzc2MWRjYzFlZjY4YzZjMTQ5ZmQxYmQ2OTJlYjA1OGNlMGRlZmY1ZTc5OSIsImlhdCI6MTczMTA1ODg1My45NTc3MzksIm5iZiI6MTczMTA1ODg1My45NTc3NDMsImV4cCI6MTc2MjU5NDg1My45MDA5NjcsInN1YiI6Ijc0N2MxYjVlLTFiZWEtNDFiNS05Y2YzLTY0NTM3ZTJlMjlmOCIsInNjb3BlcyI6WyIqIl19.clNKhBUgjrMYIrxh-9loWWXOeZek3x93cHORilvH2nNTu_YCBUNGwp8_BYJzJ0d9F3Kug02mK27zifYterZ0T3aTSL-t0Wa35eVqdriSnjMLO3jfyw0-jwCJJEx2hhSb6a_DrATYah8DeQpg8noRpYLCnQpu_JIdgizx5LedVpCjU1lmIZgguxqJtV8w-Al3meWae0UecIK4KgYXk-UmuZg0OtxlRiwNLawj16R75DURDEMHxk1P5DbUbUr5M_4POpQKzhk8hmO0pblePgQh9V92BRzsyjYWEn7Nd4w-dKfOtGv9UtGGv9b48_2k-wN0cPxXjw5B1EDQnvWy3clP_lEsZYci3owp2DiTPafjYcyyPiyxBvGTdL_Cwe3cx2DyYfhvMOXJsin9S_yFJyTUcVte4PvqQsFWLTUs8fz6nb70NYNAzl0mEhoQBga_oPQpdiHIvmK5EW1BKXGylXhCq7XL67LF97YshGbr8pYNYd0uRAuhfog0emsuGDBvaEiOJVbXF4kWRYXxTBeqfrYKlAyp8TLFddXdN1_rpsLK-m5yZqMQExvqtj41MLezqMogBhXofXs-dsxROKl8CK_dQMh5Xaqs0pEuI7Lq2Pxv5_hdKfmES_VR3rG4sFFhqLXFWU2HxagS1wVedebk7Wz-BrSJ2T00F-ZPhXmNx_o3c0A'
            ])->get("https://sms.lorbouor.org/api/v1/balance");
    }

    public function send($contacts, $content)
    {
        Log::info("inside send sms");
        Log::info($contacts);
        Log::info($content);
        return Http::acceptJson()
            ->withHeaders([
                'Authorization' => 'Bearer eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9.eyJhdWQiOiI5YTYyODM2MS1iMzJiLTRlMjMtYTk4Ni1hYmM3NjI0NzE0MDkiLCJqdGkiOiIwODRiMjQyYTc5MjI4OWY3MTU4ZjMwMzQ5OGQ2ZjcxMmRkYjU1Mzc2MWRjYzFlZjY4YzZjMTQ5ZmQxYmQ2OTJlYjA1OGNlMGRlZmY1ZTc5OSIsImlhdCI6MTczMTA1ODg1My45NTc3MzksIm5iZiI6MTczMTA1ODg1My45NTc3NDMsImV4cCI6MTc2MjU5NDg1My45MDA5NjcsInN1YiI6Ijc0N2MxYjVlLTFiZWEtNDFiNS05Y2YzLTY0NTM3ZTJlMjlmOCIsInNjb3BlcyI6WyIqIl19.clNKhBUgjrMYIrxh-9loWWXOeZek3x93cHORilvH2nNTu_YCBUNGwp8_BYJzJ0d9F3Kug02mK27zifYterZ0T3aTSL-t0Wa35eVqdriSnjMLO3jfyw0-jwCJJEx2hhSb6a_DrATYah8DeQpg8noRpYLCnQpu_JIdgizx5LedVpCjU1lmIZgguxqJtV8w-Al3meWae0UecIK4KgYXk-UmuZg0OtxlRiwNLawj16R75DURDEMHxk1P5DbUbUr5M_4POpQKzhk8hmO0pblePgQh9V92BRzsyjYWEn7Nd4w-dKfOtGv9UtGGv9b48_2k-wN0cPxXjw5B1EDQnvWy3clP_lEsZYci3owp2DiTPafjYcyyPiyxBvGTdL_Cwe3cx2DyYfhvMOXJsin9S_yFJyTUcVte4PvqQsFWLTUs8fz6nb70NYNAzl0mEhoQBga_oPQpdiHIvmK5EW1BKXGylXhCq7XL67LF97YshGbr8pYNYd0uRAuhfog0emsuGDBvaEiOJVbXF4kWRYXxTBeqfrYKlAyp8TLFddXdN1_rpsLK-m5yZqMQExvqtj41MLezqMogBhXofXs-dsxROKl8CK_dQMh5Xaqs0pEuI7Lq2Pxv5_hdKfmES_VR3rG4sFFhqLXFWU2HxagS1wVedebk7Wz-BrSJ2T00F-ZPhXmNx_o3c0A'
            ])->post("https://sms.lorbouor.org/api/v1/send-message", [
                'content' => $content,
                'phone_number' => $contacts,
            ]);
    }

    public function sendInJob($contacts, $content)
    {
        return Http::acceptJson()
            ->withHeaders([
                'Authorization' => 'Bearer eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9.eyJhdWQiOiI5YTYyODM2MS1iMzJiLTRlMjMtYTk4Ni1hYmM3NjI0NzE0MDkiLCJqdGkiOiIwODRiMjQyYTc5MjI4OWY3MTU4ZjMwMzQ5OGQ2ZjcxMmRkYjU1Mzc2MWRjYzFlZjY4YzZjMTQ5ZmQxYmQ2OTJlYjA1OGNlMGRlZmY1ZTc5OSIsImlhdCI6MTczMTA1ODg1My45NTc3MzksIm5iZiI6MTczMTA1ODg1My45NTc3NDMsImV4cCI6MTc2MjU5NDg1My45MDA5NjcsInN1YiI6Ijc0N2MxYjVlLTFiZWEtNDFiNS05Y2YzLTY0NTM3ZTJlMjlmOCIsInNjb3BlcyI6WyIqIl19.clNKhBUgjrMYIrxh-9loWWXOeZek3x93cHORilvH2nNTu_YCBUNGwp8_BYJzJ0d9F3Kug02mK27zifYterZ0T3aTSL-t0Wa35eVqdriSnjMLO3jfyw0-jwCJJEx2hhSb6a_DrATYah8DeQpg8noRpYLCnQpu_JIdgizx5LedVpCjU1lmIZgguxqJtV8w-Al3meWae0UecIK4KgYXk-UmuZg0OtxlRiwNLawj16R75DURDEMHxk1P5DbUbUr5M_4POpQKzhk8hmO0pblePgQh9V92BRzsyjYWEn7Nd4w-dKfOtGv9UtGGv9b48_2k-wN0cPxXjw5B1EDQnvWy3clP_lEsZYci3owp2DiTPafjYcyyPiyxBvGTdL_Cwe3cx2DyYfhvMOXJsin9S_yFJyTUcVte4PvqQsFWLTUs8fz6nb70NYNAzl0mEhoQBga_oPQpdiHIvmK5EW1BKXGylXhCq7XL67LF97YshGbr8pYNYd0uRAuhfog0emsuGDBvaEiOJVbXF4kWRYXxTBeqfrYKlAyp8TLFddXdN1_rpsLK-m5yZqMQExvqtj41MLezqMogBhXofXs-dsxROKl8CK_dQMh5Xaqs0pEuI7Lq2Pxv5_hdKfmES_VR3rG4sFFhqLXFWU2HxagS1wVedebk7Wz-BrSJ2T00F-ZPhXmNx_o3c0A'
            ])->post("https://sms.lorbouor.org/api/v1/in-background", [
                'content' => $content,
                'phone_number' => $contacts,
            ]);
    }
}