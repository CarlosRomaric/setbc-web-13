<?php

namespace App\Http\Controllers\Admin;

use App\Excel\FarmerImport;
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

        $farmerCSV    = file($request->file);
        $chunks       = array_chunk($farmerCSV,1000);
        $header       = [];

        $items = [];

        foreach ($chunks as $key => $chunk) {
            $data = array_map('str_getcsv', $chunk);
            if ($key == 0) {
                $header = $data[0];
                unset($data[0]);
            }

            array_push($items, $data);
        }

        FarmerImportJob::dispatch($items);

        return back()->with([
            'status' => 'success',
            'message' => 'Importation en cours, vous recevrez le rapport par email une fois l\'importation terminée.'
        ]);
    }

}
