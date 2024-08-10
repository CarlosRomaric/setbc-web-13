<?php

// app/Http/Controllers/OpenAIController.php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use GuzzleHttp\Client;
use App\Models\Analytics;
use App\Models\Purchase;
use App\Models\User;
use Log;
class OpenAIController extends Controller
{
    protected $token = '';

    public function getResponse(Request $request)
    {
        $client = new Client();
        $question = $request->input('question');
        $knowledge = $request->input('knowledge');

        $prompt = "return json only. always reply in french, Question: \"$question\"\nKnowledge base:\n$knowledge\nResponse: Always only return a JSON object with keys \"question\" and \"solution\".";
        
        $response = $client->post('https://api.openai.com/v1/chat/completions', [
            'headers' => [
                'Authorization' => 'Bearer ' . $this->token,
                'Content-Type' => 'application/json',
            ],
            'json' => [
                'model' => 'gpt-3.5-turbo',
                'messages' => [
                    ['role' => 'system', 'content' => 'You are a helpful assistant.'],
                    ['role' => 'user', 'content' => $prompt],
                ],
                'max_tokens' => 150,
                'temperature' => 0.7,
            ],
        ]);

        $body = $response->getBody();
        $responseBody = json_decode($body, true);

        return response()->json($responseBody);
    }

    public function destroy($id)
    {
        $knowledgeBase = json_decode(Storage::get($this->knowledgeBasePath), true);

        // Remove the entry with the specified ID
        $knowledgeBase = array_filter($knowledgeBase, function ($item) use ($id) {
            return $item['id'] != $id;
        });

        // Save the updated knowledge base
        Storage::put($this->knowledgeBasePath, json_encode(array_values($knowledgeBase), JSON_PRETTY_PRINT));

        return response()->json(['message' => 'Knowledge base entry deleted successfully'], 200);
    }


    public function getResult(Request $request)
    {
        $analytics = Analytics::find($request->resourceId);
        $data = [];

        $data['rechargement_bank'] = $analytics->rechargementBank;
        $data['rechargement_pos'] = $analytics->rechargementPos;
        $data['solde_cooperative'] = $analytics->soldeCooperative;
        $data['solde_delegue'] = $analytics->soldeDelegues;
        $data['amount_push'] = $analytics->montantPush;
        $data['amount_cash'] = $analytics->montantEspece;
        
        $users = User::where('agribusiness_id',$analytics->id)->where('type','delegue')->pluck('id')->toArray();
        $purchases = Purchase::with('purchaseItems')->whereIn('user_id',$users)->get();
  





        $formatted_purchases = [];
        
        foreach($purchases as $purchase)
        {
            $obj = [];
            $obj['reference']=$purchase->reference;
            $obj['farmer_id']=$purchase->farmer_id;
            $obj['user_id']=$purchase->user_id;
            $obj['amount_push']=$purchase->amount_push;
            $obj['status']=$purchase->status;
            $obj['cash_amount']=$purchase->cash_amount;

            $items = [];

            if(isset($purchas->purchase_items))
            {
                foreach($purchase->purchase_items as $pitem)
                {
                    $item_obj = [];
                    $item_obj['code'] = $pitem->code;
                    $item_obj['weight'] = $pitem->weight;
                    $item_obj['amount'] = $pitem->amount;
                    array_push($items,$item_obj);
                }
    
            }

            $obj['purchase_items'] = $items;


            array_push($formatted_purchases, $obj);
            
        }


        $client = new Client();

        $data_json = json_encode($data, JSON_PRETTY_PRINT);
        $formatted_purchases_json = json_encode($formatted_purchases, JSON_PRETTY_PRINT);

       $prompt = <<<EOD
            You are tasked with analyzing financial data to determine if the values are aligned based on the provided formula and identifying any duplicate purchases. Follow these steps:

            1. **Alignment Check:** Use the formula below to check if the data is aligned:
            \[
            \text{alignment\_check} = \text{data['montant\_recharge\_bank']} + \text{data['montant\_recharge\_pos']} - (\text{data['solde\_cooperative']} + \text{data['solde\_delegue']} + \text{data['montant\_push']} - \text{data['offset']})
            \]

            2. **Duplicate Purchase Check:** Examine the purchase items to identify any duplicates based on their purchase codes, do not return details.

            3. **Summary:** Provide a concise overall analysis of the data alignment and any duplicate purchases found. Do not include detailed transactions in the analysis. The summary should be presented clearly and accurately.

            4. **Response Format:** The response must be in French and should include the overall analysis in a structured format, without displaying the detailed transactions.

            Here is the data for analysis:
            - **Data Set:** {$data_json}
            - **Detailed Transactions:** {$formatted_purchases_json}

            Please proceed with the analysis and provide the summary in French.
            EOD;
        

        $response = $client->post('https://api.openai.com/v1/chat/completions', [
            'headers' => [
                'Authorization' => 'Bearer ' . $this->token,
                'Content-Type' => 'application/json',
            ],
            'json' => [
                'model' => 'gpt-4o',
                'messages' => [
                    ['role' => 'system', 'content' => 'You are a helpful assistant.'],
                    ['role' => 'user', 'content' => $prompt],
                ],
                'max_tokens' => 1024,
                'temperature' => 0.7,
            ],
        ]);

        $body = $response->getBody();
        $responseBody = json_decode($body, true);

        $responseBody = $responseBody['choices'][0]['message']['content'];

        return response()->json($responseBody);
    
    }

}