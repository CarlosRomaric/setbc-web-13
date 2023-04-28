<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\FarmerImportJob;
use App\Models\Delegation;
use App\Models\Farmer;
use App\Utilities\IvoryCoastNewNumberingPlan;
use Exception;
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

        FarmerImportJob::dispatch($items[0]);

        return back()->with([
            'status' => 'success',
            'message' => 'Importation en cours, vous recevrez le rapport par email une fois l\'importation terminée.'
        ]);
    }

    public function store($items)
    {
        try {

            foreach ($items as $key => $item) {

                $this->currentItem = explode(";", $item[0]);
                $item = explode(";", $item[0]);

                if (!in_array($item[7], $this->inserted) && count(array_filter($this->errors, fn ($error) => $error['matricule'] === $item[7])) < 1) {

                    $firstName = $item[0];
                    $lastName = $item[1];
                    $phone = (new IvoryCoastNewNumberingPlan())->convertNumber($item[2]);
                    $birthDay = $item[3];
                    $residence = $item[4];
                    $username = $item[5];
                    $gender = $item[6];
                    $matricule = $item[7];
                    $matriculeFixed = $item[8];
                    $locality = $item[9];

                    $delegation = Delegation::query()->where('identifier', '=', substr($item[13], 0, 2))->first();
                    $department = $item[14];

                    Farmer::updateOrCreate(['identifier' => $matricule], [
                        'identifier'             => $matricule,
                        'matricule_fixed'        => $matriculeFixed,
                        'civility'               => $gender,
                        'firstname'              => $firstName,
                        'lastname'               => $lastName,
                        'phone'                  => $phone,
                        'other_phone'            => null,
                        'birthday'               => $birthDay ? date('Y-m-d', strtotime($birthDay)) : null,
                        'residence'              => $residence,
                        'sub_prefecture'         => null,
                        'departement'            => $department,
                        'delegation'             => $delegation ? $delegation->delegation_name : null,
                    ]);

                    array_push($this->inserted, $matricule);
                }
            }

        } catch (Exception $e) {

            array_push($this->errors, [
                'matricule' => $this->currentItem[7],
                'message' => $e->getMessage()
            ]);

            $this->store($items);
        }
    }

}
