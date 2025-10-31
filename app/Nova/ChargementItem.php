<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Number;
use Laravel\Nova\Fields\DateTime;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Fields\HasMany;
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
     * The relationships that should be eager loaded on index queries.
     *
     * @var array
     */
    public static $with = ['chargements', 'storage', 'user', 'sealed'];

    /**
     * Build an "index" query for the given resource.
     *
     * @param  \Laravel\Nova\Http\Requests\NovaRequest  $request
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public static function indexQuery(NovaRequest $request, $query)
    {
        return $query;
    }

    /**
     * Apply the search query to the query.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @param  string  $search
     * @return \Illuminate\Database\Eloquent\Builder
     */
    protected static function applySearch($query, $search)
    {
        return $query->where(function ($query) use ($search) {
            $query->where('chargement_items.id', 'like', '%'.$search.'%')
                  ->orWhereHas('sealed', function ($query) use ($search) {
                      $query->where('code', 'like', '%'.$search.'%');
                  });
        });
    }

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

            BelongsTo::make('Storage'),

            BelongsTo::make('user'),

            BelongsTo::make('Sealed')->searchable()->nullable(),

            Text::make('Sealed Code', function() {
                return $this->sealed ? $this->sealed->code : '-';
            }),

            Text::make('Related Purchases', function() {
                if (!$this->sealed || !$this->sealed->code) {
                    return '<span style="color: gray;">No sealed code</span>';
                }

                // ChargementItem->sealed->code matches PurchaseItem->code
                $purchaseItems = \App\Models\PurchaseItem::where('code', $this->sealed->code)
                    ->with('purchase')
                    ->get();

                if ($purchaseItems->isEmpty()) {
                    return '<span style="color: orange;">⚠ No purchases found for code: ' . $this->sealed->code . '</span>';
                }

                // Get unique purchases and create links
                $uniquePurchases = $purchaseItems->pluck('purchase')->unique('id')->filter();

                $purchaseLinks = $uniquePurchases->map(function($purchase) {
                    return '<div style="margin: 5px 0;">
                                <a href="/admin/resources/purchases/' . $purchase->id . '"
                                   class="link-default"
                                   style="color: #3490dc; text-decoration: underline;"
                                   target="_blank">
                                    ' . ($purchase->reference ?? 'Purchase #' . substr($purchase->id, 0, 8)) . '
                                </a>
                            </div>';
                })->implode('');

                $count = $uniquePurchases->count();
                return '<div><strong>' . $count . ' Purchase(s):</strong></div>' . $purchaseLinks;
            })->asHtml()->onlyOnDetail(),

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
