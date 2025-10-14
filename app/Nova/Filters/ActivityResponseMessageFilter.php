<?php

namespace App\Nova\Filters;

use Illuminate\Http\Request;
use Laravel\Nova\Filters\Filter;

class ActivityResponseMessageFilter extends Filter
{
    /**
     * The filter's component.
     *
     * @var string
     */
    public $component = 'select-filter';

    /**
     * The displayable name of the filter.
     *
     * @var string
     */
    public $name = 'Response Message';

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
        $driver = config('database.default');
        $connection = config("database.connections.{$driver}.driver");

        if ($connection === 'sqlsrv') {
            // SQL Server syntax using JSON_VALUE
            return $query->whereRaw("JSON_VALUE(activity_output, '$.response_data.message') = ?", [$value]);
        } else {
            // MySQL syntax
            return $query->where('activity_output->response_data->message', $value);
        }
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
            'Ce producteur n\'existe pas' => 'Ce producteur n\'existe pas',
            'Scellé non trouvé' => 'Scellé non trouvé',
            'Achat enregistré avec succès' => 'Achat enregistré avec succès',
            'Paiement effectué avec succès' => 'Paiement effectué avec succès',
        ];
    }
}
