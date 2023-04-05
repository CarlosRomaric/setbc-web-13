<?php

namespace App\Http\Controllers\Tools;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class AuthentificationLogController extends Controller
{
    public function index()
    {
        return view('tools.logs.authentification');
    }
}
