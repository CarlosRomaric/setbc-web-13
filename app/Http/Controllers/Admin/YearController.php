<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use App\Models\Year;
use App\Models\YearStat;

class YearController extends Controller
{

    /**
     * @return Application|Factory|View
     * @throws AuthorizationException
     */
    public function index()
    {
        $this->authorize('CAMPAGNE LISTE');

        return view('backend.year.index');
    }

    public function enable(Year $year)
    {
        $this->authorize('ACTIVE CAMPAGNE');

		$year_close = Year::query()
            ->where('state', '=', 1)
            ->where('speculation_id', '=', $year->speculation_id)
            ->first();

        if (isset($year_close->id)) {
            $year_stat = new YearStat;
            $year_stat->year_id = $year_close->id;
            $year_stat->total_weight_purchase = $this->total_purchase_weight();
            $year_stat->total_purchase = $this->total_purchase();
            $year_stat->percent = $this->achat_attendue();
            $year_stat->save();

            $year_close->state = 3;
            $year_close->update();
        }

        $year->state = 1;
        $year->update();

        return back();
    }


    public function show($id)
    {
        $year = Year::find($id);
            view()->share('campagne', $year);
        $data = [
            'year'=>$year
        ];
        return view('backend.year.show', $data);
    }

    public function purchaseIndex($id)
    {
        $year = Year::find($id);
        view()->share('campagne', $year);
        $data = [
            'year'=>$year
        ];
        return view('backend.year.purchases.index', $data);   
    }

    public function depotventes($id)
    {
        $year = Year::find($id);
        view()->share('campagne', $year);
        $data = [
            'year'=>$year
        ];
        return view('backend.year.depotventes.depotVentesTable', $data);   
    }

}
