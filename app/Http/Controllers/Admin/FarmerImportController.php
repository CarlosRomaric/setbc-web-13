<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\FarmerImportJob;
use App\Models\Farmer;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;


class FarmerImportController extends Controller
{

    public $data;
    public $headers;
    public $currentItem;
    public $inserted = [];
    public $errors = [];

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
     * @throws ValidationException|Throwable
     */
    public function create(Request $request)
    {
        $this->validate($request, [
            'description' => 'required',
            'csv' => 'required|file',
        ]);

        $file = $request->file('csv');

        $file = $file->store('csv', ['disk' => 'public']);

        dispatch(new FarmerImportJob(storage_path('app/public/' . $file), $request->get('description')))->onQueue('import');

        return back()->with([
            'status' => 'success',
            'message' => 'Importation en cours, vous recevrez le rapport par email une fois l\'importation terminée.'
        ]);
    }

}
