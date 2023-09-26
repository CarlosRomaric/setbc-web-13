<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Delegation;
use Illuminate\Http\Request;

class SimboxController extends Controller
{
    public function index(Delegation $delegation){
        $data= [
            'delegation'=>$delegation
        ];
        
        return view('backend.simbox.index')->with($data);
    }
}
