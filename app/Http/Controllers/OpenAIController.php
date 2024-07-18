<?php

// app/Http/Controllers/OpenAIController.php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use GuzzleHttp\Client;

class OpenAIController extends Controller
{
    public function getResponse(Request $request)
    {
        $client = new Client();
        $question = $request->input('question');
        $knowledge = $request->input('knowledge');

        $prompt = "always reply in french, Question: $question\nKnowledge base:\n$knowledge\nResponse:";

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
}