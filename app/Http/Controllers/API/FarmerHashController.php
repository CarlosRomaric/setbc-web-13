<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class FarmerHashController extends Controller
{

    /**
     * FarmerController constructor.
     */
    public function __construct()
    {
        //$this->middleware('auth:api');
    }

    public function index(Request $request)
    {

    }

    public function verify(Request $request, $hash)
    {

    }

}
