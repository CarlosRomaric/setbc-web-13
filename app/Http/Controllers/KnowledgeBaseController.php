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
        // Texte brut seulement : la page /support l'affiche sans l'interpréter.
        $data = $request->validate([
            'question' => 'required|string|max:1000',
            'solution' => 'required|string|max:5000',
        ]);
    
        // Generate a UUID for the new entry
    
        // Create a new knowledge entry
        $knowledge = new Knowledge();

        $knowledge->question = $data['question'];
        $knowledge->solution = $data['solution'];
        $knowledge->save();
    
        return response()->json(['message' => 'Knowledge base entry saved successfully'], 201);
    }

    public function index()
    {
        $knowledgeBase = Knowledge::all();
        return response()->json($knowledgeBase);
    }
}