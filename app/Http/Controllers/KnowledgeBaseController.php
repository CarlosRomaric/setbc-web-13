<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Models\Knowledge;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class KnowledgeBaseController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->all();
    
        // Generate a UUID for the new entry
    
        // Create a new knowledge entry
        $knowledge = new Knowledge();
        $ai_response = json_decode($data['solution'],true);

        $knowledge->question = $ai_response['question'];
        $knowledge->solution = $ai_response['solution'];
        $knowledge->save();
    
        return response()->json(['message' => 'Knowledge base entry saved successfully'], 201);
    }

    public function index()
    {
        $knowledgeBase = Knowledge::all();
        return response()->json($knowledgeBase);
    }
}