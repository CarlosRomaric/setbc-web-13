<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Farmer;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

class FarmerController extends Controller
{

    /**
     * @return Application|Factory|View
     * @throws AuthorizationException
     */
    public function index()
    {
        $this->authorize('PRODUCTEUR LISTE');
        return view('backend.farmer.index');
    }

    /**
     * @param Farmer $farmer
     * @return Application|Factory|View
     * @throws AuthorizationException
     */
    public function show(Farmer $farmer)
    {
        $this->authorize('PRODUCTEUR DETAIL');
        //dd($farmer);
        return view('backend.farmer.show', compact('farmer'));
    }

    public function import2(Request $request)
    {

        $file = fopen(public_path('/csv/' . $request->get('file_name') . '.csv'), 'r');

        $i = 1;

        while (($line = fgetcsv($file)) !== FALSE) {
            //$line is an array of the csv elements
            $data = explode(';', str_replace("'", "\'", $line[0]));
            if ($data[0] != 'identifier' && !is_null($data[0])) {
                Farmer::updateOrCreate(['identifier' => $data[0]], [
                    'identifier'        => $data[0],
                    'civility'          => $data[1],
                    'lastname'          => $data[2],
                    'firstname'         => $data[3],
                    'phone'             => $data[4],
                    'other_phone'       => $data[5],
                    'birthday'          => $data[6] ?: null,
                    'residence'         => $data[7],
                    'sub_prefecture'    => $data[8],
                    'departement'       => $data[9],
                    'delegation'        => $data[10],
                ]);
            }
            $i++;
        }
        fclose($file);

        return "Farmers file has successfully imported.";
    }

    public function import(Request $request)
    {
        $file = fopen(public_path('/csv/' . $request->get('file_name') . '.csv'), 'r');
        $i = 1;

        while (($line = fgetcsv($file)) !== FALSE) {
            // $line is an array of the csv elements

            $data = $line;

            $prefix = [
                ['01', '02', '03', '40', '41', '42', '43', '50', '51', '52', '53', '60', '61', '63', '70', '71', '72', '73', '80', '81', '82', '83', '90', '91', '92', '93'],
                ['07', '08', '09', '47', '48', '49', '57', '58', '59', '67', '68', '69', '77', '78', '79', '87', '88', '89', '97', '98', '99'],
                ['04', '05', '06', '45', '44', '46', '54', '55', '56', '64', '65', '66', '74', '75', '76', '84', '85', '86', '94', '95', '96'],
            ];

            if (strlen(trim($data[4])) < 10 && strlen($data[4]) > 2) {

                $start = $data[4][0] . $data[4][1];

                if (in_array($start, $prefix[0])) {

                    $data[4] = '01' . $data[4];
                } elseif (in_array($start, $prefix[1])) {

                    $data[4] = '07' . $data[4];
                } elseif (in_array($start, $prefix[2])) {

                    $data[4] = '05' . $data[4];
                }
            }

            if (strlen(trim($data[5])) < 10 && strlen($data[5]) > 2) {

                $start = $data[5][0] . $data[5][1];

                if (in_array($start, $prefix[0])) {

                    $data[5] = '01' . $data[5];
                } elseif (in_array($start, $prefix[1])) {

                    $data[5] = '07' . $data[5];
                } elseif (in_array($start, $prefix[2])) {

                    $data[5] = '05' . $data[5];
                }
            }

            $count = Farmer::where('phone', '=', trim($data[4]))->count();

            if ($count == 0) {

                Farmer::updateOrCreate(['identifier' => $data[0]], [
                    'identifier'        => $data[0],
                    'civility'          => $data[1],
                    'lastname'          => $data[2],
                    'firstname'         => $data[3],
                    'phone'             => trim($data[4]),
                    'other_phone'       => trim($data[5]),
                    'birthday'          => date('Y-m-d', strtotime($data[6])),
                    'residence'         => $data[7],
                    'sub_prefecture'    => $data[8],
                    'departement'       => $data[9],
                    'delegation'        => $data[10],
                ]);
            }

            $i++;
        }

        fclose($file);

        return "Farmers file has successfully imported.";
    }



    public function zip(Request $request)
    {
        if (isset($request['delegation'])) {

            Artisan::call("zip:farmer", [
                "--departement" => $request['delegation']
            ]);
        } else {
            return response()->json([
                'code' => 400,
                'message' => 'delegation is missing'
            ]);
        }
    }

    public function farmerPreRegister()
    {
        return view('backend.farmer-pre-register.index');
    }


    public function farmerImpacted()
    {
        return view('backend.farmer-impacted.index');
    }
}
