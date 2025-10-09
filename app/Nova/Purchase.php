<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Fields\HasMany;
use Laravel\Nova\Fields\Badge;
use App\Nova\Filters\PurchaseDate;
use Laravel\Nova\Http\Requests\NovaRequest;
use Carbon\Carbon;
use App\Nova\Metrics\NewPurchases;
use App\Nova\Metrics\PurchaseSum;
use App\Nova\Filters\UnpaidPurchases;
use App\Nova\Filters\PurchasesWithoutItems;
use App\Nova\Actions\FailedPendingPaiement;
use Illuminate\Support\Facades\Redis;

class Purchase extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var string
     */
    public static $model = \App\Models\Purchase::class;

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
        'id', 'reference', 'amount_push'
    ];

    public static $group = 'Achats';

    /**
     * Get the fields displayed by the resource.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function fields(Request $request)
    {
        return [
            ID::make(__('ID'), 'id')->sortable(),

            Text::make('Request Data', function () {
                // Retrieve the JSON object from Redis
                $redisKey = 'achats:' . $this->id;
                $redis = app('redis');
                $jsonData = $redis->get($redisKey);

                // Decode JSON to an array (if you need to manipulate it)
                $data = json_decode($jsonData, true);

                // Format the JSON data as pretty-printed
                $formattedJson = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

                return $formattedJson;
            })->displayUsing(function ($value) {
                // Call jsonPrettyPrint using $this reference
                $formattedValue = '<pre style="background-color: #f6f8fa; padding: 10px; border-radius: 5px; font-family: monospace; color: #333;">' . 
                                  $this->jsonPrettyPrint($value) . 
                                  '</pre>';
                return $formattedValue;
            })->onlyOnDetail()->asHtml(),

            Text::make('Reference')->sortable(),

            BelongsTo::make('Farmer', 'farmer', 'App\Nova\Farmer')->searchable()->sortable(),

            BelongsTo::make('User', 'user', 'App\Nova\User')->searchable()->sortable(),

            Text::make('Amount Push')
                ->displayUsing(function ($value) {
                    return number_format($value, 2, ".", " ");
                })
                ->sortable(),

            Text::make('Cash Amount', 'cash_amount')
                ->displayUsing(function ($value) {
                    return number_format($value, 2, ".", " ");
                })
                ->sortable(),

            Text::make('Latitude')->nullable()->hideFromIndex(),

            Text::make('Longitude')->nullable()->hideFromIndex(),

            Text::make('Origin')->sortable()->default('ONLINE'),

            Text::make('Type')->nullable(),

            BelongsTo::make('Year', 'year', 'App\Nova\Year')->sortable()->nullable(),

            Text::make('Reference Synchro')->nullable()->hideFromIndex(),

            // PERFORMANCE NOTE: Commented out to avoid expensive JSON queries on monitoring_activities table
            // Even on detail pages, searching JSON fields with millions of records causes performance issues
            // To find related monitoring activity manually:
            // SELECT * FROM monitoring_activities
            // WHERE activity_type = 'GENERIC_API_REQUEST'
            // AND JSON_EXTRACT(activity_input, '$.path') LIKE '%api/v1/purchase%store%'
            // AND JSON_EXTRACT(activity_input, '$.parameters.id') = '<reference_synchro>';

            // Text::make('Monitoring Activity', function () {
            //     // Only fetch monitoring activity when viewing detail page
            //     // This prevents performance issues from loading activity for all purchases
            //     $monitoring = $this->findMonitoringActivity();
            //
            //     if (!$monitoring) {
            //         return '<span style="color: #999;">N/A</span>';
            //     }
            //
            //     $statusColors = [
            //         'success' => '#10b981',
            //         'failed' => '#ef4444',
            //         'pending' => '#f59e0b'
            //     ];
            //
            //     $color = $statusColors[$monitoring->status] ?? '#6b7280';
            //     $url = '/nova/resources/monitoring-activities/' . $monitoring->id;
            //
            //     return '<a href="' . $url . '" class="no-underline dim" style="color: ' . $color . '; font-weight: 500;">' .
            //            ucfirst($monitoring->activity_type) . ' - ' . ucfirst($monitoring->status) .
            //            '</a>';
            // })->asHtml()->onlyOnDetail(),

            Text::make('Status')->nullable(),

            Text::make('Certifications')->nullable(),

            Text::make('Created At', 'created_at')
                ->sortable()
                ->displayUsing(function ($createdAt) {
                    return Carbon::parse($createdAt)->format('d/m/Y H:i:s');
                }),

            Text::make('Updated At')->sortable()->hideFromIndex(),
            HasMany::make('PurchaseItems'),
            HasMany::make('PaiementFaileds'),
            HasMany::make('DepotVentes')

        ];
    }

    public function jsonPrettyPrint($json)
    {
        $json = json_encode(json_decode($json), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        $json = preg_replace('/([{}\[\],])/m', '<span style="color: #e67e22;">$1</span>', $json);
        $json = preg_replace('/"([^"]+)"\s*:\s*/', '<span style="color: #3498db;">"$1"</span>: ', $json);
        $json = preg_replace('/:\s*("(?:[^"\\\\]|\\\\.)*")/', ': <span style="color: #e74c3c;">$1</span>', $json);

        return $json;
    }

    /**
     * Get the cards available for the request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function cards(Request $request)
    {
        return [
            new NewPurchases(),
            new PurchaseSum()
        ];
    }

    /**
     * Get the filters available for the resource.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function filters(Request $request)
    {
        return [
            new PurchaseDate,
            new UnpaidPurchases,
            new PurchasesWithoutItems
        ];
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

        /*
        * Get the actions available for the resource.
        *
        * @param  \Illuminate\Http\Request  $request
        * @return array
        */
       public function actions(Request $request)
       {
           return [
               new FailedPendingPaiement
           ];
       }
   }