<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class CertificationController extends Controller
{

    /**
     * @return Application|Factory|View
     * @throws AuthorizationException
     */
    public function index()
    {
    
        $this->authorize('CERTIFICATION LISTE');

        return view('backend.certifications.index');
    }
}
