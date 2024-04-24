<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use App\Models\RechargeRequest;
use Log;
class DelegueController extends Controller
{

    /**
     * @return Application|Factory|View
     * @throws AuthorizationException
     */
    public function index(Request $request)
    {
        Log::info("APMMMM");
        $this->authorize('DELEGUE LISTE');
        $recharge_request = [];

        if(isset($request->recharge_request))
        {
            $recharge_request = RechargeRequest::find($request->recharge_request);
            //dump($recharge_request);
        }

        return view('backend.delegue.index')->with([
            'recharge_request'=>$recharge_request
        ]);
    }

    public function operations(){
      
        return view('backend.delegue.operation');
    }
}
