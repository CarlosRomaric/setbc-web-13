<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:api');
    }
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        //
    }

    /**
     * Get stock Total
     * @return \Illuminate\Http\Response
     */
    public function getStockTotal($year){

        return $year->purchases->reduce(function ($total, $purchase) {
            return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                return $t + $item->weight;
            }, 0));
        }, 0);
        
    }
    
}
