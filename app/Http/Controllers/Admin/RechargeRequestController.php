<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RechargeRequest;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use App\Utilities\OSms;


class RechargeRequestController extends Controller
{

    /**
     * @return Application|Factory|View
     * @throws AuthorizationException
     */
    public function index()
    {
        return view('backend.recharge-request.index');
    }


    public function treaty(RechargeRequest $recharge_request)
    {
    
        $recharge_request->status = $_GET['state'];
        $recharge_request->update();
    
    	$status = $recharge_request->status==3 ? 'rejetée' : 'validée';
    
    	$sms = new OSms();
        $sms->getTokenFromConsumerKey();
        $sms->sendSms('tel:+225'.$recharge_request->user->phone,'tel:+225'.$recharge_request->user->phone, "Votre demande de rechargement de $recharge_request->amount FCFA a été $status");
   		

        return back();
    }

    public function show(RechargeRequest $recharge_request)
    {
        return view('backend.recharge-request.show', compact('recharge_request'));
    }

}
