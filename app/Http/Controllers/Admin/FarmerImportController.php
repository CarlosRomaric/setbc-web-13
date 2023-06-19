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
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Log;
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
        Log::info("inside create function");
        Log::info($request->all());

        $this->validate($request, [
            'description' => 'required',
            'csv' => 'required|file',
        ]);

        $csv    = file($request->csv);
        $chunks = array_chunk($csv,1000);
        $header = [];
        $batch  = Bus::batch([])->dispatch();

        foreach ($chunks as $key => $chunk) {
            Log::info($key);
            $data = array_map('str_getcsv', $chunk);

            if ($key == 0) {
                $header = $data[0];
                unset($data[0]);
            }

            FarmerImportJob::dispatch($data, $request->get('description'))->onQueue('default');

        }

        //return $batch;
        //FarmerImportJob::dispatch(file($request->file), $request->get('description'));

        return back()->with([
            'status' => 'success',
            'message' => 'Importation en cours, vous recevrez le rapport par email une fois l\'importation terminée.'
        ]);
    }

}
