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
    public function getResponse(Request $request)
    {
        $client = new Client();
        $question = $request->input('question');
        $knowledge = $request->input('knowledge');

        $prompt = "return json only. always reply in french, Question: \"$question\"\nKnowledge base:\n$knowledge\nResponse: Always only return a JSON object with keys \"question\" and \"solution\".";
        
        $response = $client->post('https://api.openai.com/v1/chat/completions', [
            'headers' => [
                'Authorization' => 'Bearer ' . '',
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
        $purchases = Purchase::with('purchaseItems')->whereIn('user_id',$users)->get()->toArray();
  


        $client = new Client();

        $prompt = "analyse the following data to find if they are aligned or not ". json_encode($data) . " and here's the detailed transactions: ". json_encode($purchases) ."just return the final result do not show a detailed response";
        
        $response = $client->post('https://api.openai.com/v1/chat/completions', [
            'headers' => [
                'Authorization' => 'Bearer ' . '',
                'Content-Type' => 'application/json',
            ],
            'json' => [
                'model' => 'gpt-3.5-turbo',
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