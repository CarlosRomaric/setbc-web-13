<?php

namespace App\Nova\Filters;

use Illuminate\Http\Request;
use Laravel\Nova\Filters\Filter;

class DepartementFilter extends Filter
{
    /**
     * The filter's component.
     *
     * @var string
     */
    public $component = 'select-filter';

    /**
     * Apply the filter to the given query.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @param  mixed  $value
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function apply(Request $request, $query, $value)
    {
        return $query->where('departement', $value);
    }

    /**
     * Get the filter's available options.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function options(Request $request)
    {
        return [
            'Abidjan' => 'ABIDJAN',
            'Bouaké' => 'BOUAKE',
            'Yamoussoukro' => 'YAMOUSSOUKRO',
            'San-Pédro' => 'SAN_PEDRO',
            'Korhogo' => 'KORHOGO',
            'Daloa' => 'DALOA',
            'Man' => 'MAN',
            'Divo' => 'DIVO',
            'Gagnoa' => 'GAGNOA',
            'Soubré' => 'SOUBRE',
        ];
    }
}
