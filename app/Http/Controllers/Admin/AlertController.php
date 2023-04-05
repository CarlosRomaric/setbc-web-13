<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Alert;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;


class AlertController extends Controller
{

    /**
     * @return Application|Factory|View
     * @throws AuthorizationException
     */
    public function index()
    {
        return view('backend.alert.index');
    }

    public function activation()
    {
        return view('backend.alert.activation');
    }


    public function treaty(Alert $alert)
    {

        $alert->state = $_GET['state'];
        $alert->update();

        return back();
    }

}
