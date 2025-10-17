<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class PosAlertActivityController extends Controller
{
    public function index()
    {
        $this->authorize('SETBC POS ALERT ACTIVITY');

        return view('backend.pos-alert-activity.index');
    }
}
