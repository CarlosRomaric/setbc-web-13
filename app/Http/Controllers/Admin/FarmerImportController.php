<?php

namespace App\Http\Controllers\Admin;

use App\Excel\FarmerImport;
use App\Http\Controllers\Controller;
use App\Models\Farmer;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

class FarmerImportController extends Controller
{

    /**
     * @return Application|Factory|View
     * @throws AuthorizationException
     */
    public function index()
    {
        $this->authorize('PRODUCTEUR IMPORTATION');

        $farmers = Farmer::query()
            ->groupBy('delegation')
            ->select('delegation', DB::raw('count(*) as total'))
            ->orderBy('delegation')
            ->get();

        return view('backend.farmer-import.index', compact('farmers'));
    }


    /**
     * @param Request $request
     * @return RedirectResponse
     * @throws ValidationException
     */
    public function create(Request $request)
    {
        $this->validate($request, [
            'file' => 'required|file'
        ]);

        Excel::queueImport(new FarmerImport, $request->file('file'));

        return back()->with([
            'status' => 'success',
            'message' => 'Importation en cours.'
        ]);
    }

}
