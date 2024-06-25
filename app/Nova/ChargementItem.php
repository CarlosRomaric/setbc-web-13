<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Number;
use Laravel\Nova\Fields\DateTime;
use Laravel\Nova\Fields\BelongsTo;
use Carbon\Carbon;

class ChargementItem extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var string
     */
    public static $model = \App\Models\ChargementItem::class;

    /**
     * The single value that should be used to represent the resource when being displayed.
     *
     * @var string
     */
    public static $title = 'id';

    /**
     * The columns that should be searched.
     *
     * @var array
     */
    public static $search = [
        'id',
    ];

    /**
     * Get the fields displayed by the resource.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */

     public static $group = 'Chargements';

    
    public function fields(Request $request)
    {
        return [
            ID::make('ID', 'id')->sortable(),
            
            BelongsTo::make('chargements'),
    
            Text::make('Storage ID', 'storage_id')
                ->sortable()
                ->rules('required', 'max:36', 'string'),
            
            BelongsTo::make('user'),
            
            BelongsTo::make('speculation'),
            
            Text::make('Sealed ID', 'sealed_id')
                ->sortable()
                ->rules('required', 'max:36', 'string'),
    
            Number::make('Weight', 'weight')
                ->sortable()
                ->rules('required', 'numeric'),
    
                Text::make('Created At', 'created_at')
                ->sortable()
                ->displayUsing(function ($createdAt) {
                    return Carbon::parse($createdAt)->format('d/m/Y H:i:s');
                }),
    
            Text::make('Updated At', 'updated_at')
                ->onlyOnDetail()
                ->sortable()
                ->nullable(),
        ];
    }

    /**
     * Get the cards available for the request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function cards(Request $request)
    {
        return [];
    }

    /**
     * Get the filters available for the resource.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function filters(Request $request)
    {
        return [];
    }

    /**
     * Get the lenses available for the resource.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function lenses(Request $request)
    {
        return [];
    }

    /**
     * Get the actions available for the resource.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function actions(Request $request)
    {
        return [];
    }
}
