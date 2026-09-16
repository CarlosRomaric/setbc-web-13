<?php


namespace App\Actions;


use App\Models\Year;

final class GetSelectedYear
{
    public function run()
    {
       
        if (session()->get('year_id') == 0 || is_null(session()->get('year_id'))) {
            return Year::query()
                ->enCours()
                ->whereHas('speculation', fn ($query) => $query->where('speculation_name', '=', 'Cacao'))
                ->first();
        }

        if(session()->get('speculation_id') == 'tout'){
            return Year::query()
                ->enCours()
                ->first();
        }
        
        return Year::find(session()->get('year_id'));
    }
}
