<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use App\Models\Buyer;

class BuyerController extends Controller
{

    /**
     * @return Application|Factory|View
     * @throws AuthorizationException
     */
    public function index()
    {
        $this->authorize('ACHETEUR LISTE');

        return view('backend.buyer.index');
    }

    public function status(Buyer $buyer)
    {
        $buyer->status = $buyer->status == 0 ? 1 : 0;
        $buyer->update();

        return redirect()->back();
    }

}
