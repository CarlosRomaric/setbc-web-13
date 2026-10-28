<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\HasMany;
use Laravel\Nova\Fields\HasOne;
use Laravel\Nova\Fields\BelongsToMany;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Fields\Text;
use Carbon\Carbon;
use Laravel\Nova\Http\Requests\NovaRequest;
use Setbc\QrCode\QrCode;

class Farmer extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var string
     */
    public static $model = \App\Models\Farmer::class;

    /**
     * The single value that should be used to represent the resource when being displayed.
     *
     * @var string
     */
    public static $title = 'fullName';

    /**
     * The columns that should be searched.
     *
     * @var array
     */
    public static $search = [
        'identifier',
        'firstname',
        'lastname',
        'phone',
    ];

    public static function label()
    {
        return 'Producteurs'; // Set your custom display name here
    }

    /**
     * Get the fields displayed by the resource.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */

    public function title()
    {
        return $this->firstname . ' ' . $this->lastname;
    }
    public function fields(Request $request)
    {
        return [
            ID::make(__('ID'), 'id')->sortable(),
            Text::make('Identifier')->sortable(),
            QrCode::make('QR')->value($this->identifier)->exceptOnForms(),
            Text::make('kyc')->displayUsing(function ($kyc) {
                switch ($kyc) {
                    case 1:
                        return "<span style='color: green;'>&#10004;</span>"; // Green check mark
                    case -1:
                        return "<span style='color: red;'>&#10008;</span>"; // Red X mark
                    case 0:
                        return "<span style='color: grey;'>&#11044;</span>"; // Grey filled circle
                    default:
                        return $kyc; // Default case to display the raw value
                }
            })->asHtml()->sortable(),
            Text::make('Matricule Fixed')->nullable(),
            Text::make('Lastname')->sortable(),

            Text::make('Firstname')->sortable(),

            Text::make('Civility')->nullable(),

            Text::make('Phone')
                ->displayUsing(function ($phoneNumber) {
                    // Check if the phone number starts with "99"
                    $color = (strpos($phoneNumber, '99') === 0) ? 'grey' : 'black';
                    return "<span style='color: {$color};'>{$phoneNumber}</span>";
                })->asHtml(),

            Text::make('Other Phone')->sortable()->nullable(),

            Text::make('Older Phone')->sortable()->nullable(),

            /**
             * ================================================================
             *  LE NUMÉRO VERS LEQUEL L'ARGENT PART AUJOURD'HUI
             * ================================================================
             *
             * ⚠️ CE N'EST PAS « Phone ». Le numéro de la fiche sert à JOINDRE le
             * producteur ; celui-ci sert à le PAYER, et les deux diffèrent souvent
             * (compte Mobile Money ouvert au nom d'un proche, second téléphone…).
             * Les confondre, c'est envoyer l'argent au mauvais endroit.
             *
             * Un seul numéro est actif à la fois, et il ne l'est devenu qu'APRÈS
             * confirmation par un code SMS envoyé au producteur. L'historique
             * complet — anciens numéros compris — est dans la relation
             * « Numéros Mobile Money » plus bas.
             *
             * La relation est préchargée par indexQuery() : sans cela, cette colonne
             * ferait une requête par ligne de la liste des producteurs.
             */
            Text::make('Mobile Money actif', function () {
                $number = $this->activeMobileMoneyNumber;

                if (! $number) {
                    return '<span style="color: #999;">Aucun numéro confirmé</span>';
                }

                $operator = \App\Nova\FarmerMobileMoneyNumber::operatorFor($number->phone);

                return '<span style="font-weight: 600;">' . e($number->phone) . '</span>'
                    . ($operator ? ' <span style="color: #666;">(' . e($operator) . ')</span>' : '');
            })->asHtml(),

            // Le même producteur peut avoir une fiche pré-enregistrée (kyc '-2')
            // ET une fiche carte (kyc '0'/'1') au même numéro. Les compteurs sont
            // préchargés par indexQuery() / detailQuery().
            Text::make('Pré-enregistrement', function () {
                if ($this->hasCard()) {
                    return $this->pre_registration_count
                        ? "<span style='color: #d97706; font-weight: 600;'>Oui</span>"
                        : "<span style='color: #999;'>Non</span>";
                }
                if ($this->isPreRegistered()) {
                    return $this->card_farmer_count
                        ? "<span style='color: green; font-weight: 600;'>Carte trouvée</span>"
                        : "<span style='color: #999;'>Sans carte</span>";
                }

                return null;
            })->asHtml()->exceptOnForms(),

            Text::make('Sub Prefecture')->sortable()->nullable(),

            Text::make('Birthday')
                ->displayUsing(function ($createdAt) {
                    return Carbon::parse($createdAt)->format('d/m/Y');
                })
                ->sortable()->nullable(),

            Text::make('Birth Place')->sortable()->nullable(),

            Text::make('Residence')->sortable()->nullable(),

            /**
             * ============================================================================
             *  ⚠️ LA DÉLÉGATION DU PRODUCTEUR N'EST PLUS MODIFIABLE DANS NOVA
             * ============================================================================
             *
             * 🐞 CONSTATÉ EN PROD : le journal Nova (action_events, au 28/10/2026)
             * montre 9 modifications de fiches producteur qui ont vidé
             * `farmers.delegation` (« AGBOVILLE » → null, « GAGNOA » → null…),
             * alors que l'agent ne touchait qu'au téléphone ou à la date de naissance.
             *
             * Deux défauts se cumulent sur ce champ, et « searchable() » n'en
             * corrigerait qu'un :
             *
             *   1. LA COURSE, comme sur la fiche utilisateur (voir le champ
             *      « Agribusiness » de App\Nova\User) : enregistré avant la fin du
             *      chargement de la liste, le champ part vide et « nullable() »
             *      l'accepte.
             *
             *   2. LA CLÉ N'EST PAS LA BONNE. La relation relie `farmers.delegation`
             *      au NOM de la délégation (`delegation_name`), mais Nova raisonne en
             *      clé primaire : la liste propose des identifiants (`delegations.id`),
             *      et c'est un identifiant qu'il écrirait dans une colonne qui attend
             *      un nom. Et pour un producteur dont la délégation est un texte libre
             *      sans correspondance exacte, Nova ne retrouve rien à présélectionner :
             *      le champ part vide à chaque enregistrement.
             *
             * Le champ reste donc AFFICHÉ (index, détail), mais n'est plus envoyé
             * par le formulaire : Nova ne touche alors plus du tout à la colonne
             * (il ne remplit que les champs présents dans la requête). La
             * délégation d'un producteur se corrige par la page développeur de
             * régularisation des délégations, qui écrit bien le NOM.
             */
            BelongsTo::make('DelegationRegional', 'delegationRegional')->sortable()->nullable()->exceptOnForms(),


            BelongsTo::make('Departement', 'departementRelation'),
            BelongsToMany::make('User', 'syncUsers', 'App\Nova\User')
                ->searchable(),
            Text::make('Created At', 'created_at')
                ->sortable()
                ->displayUsing(function ($createdAt) {
                    return Carbon::parse($createdAt)->format('d/m/Y H:i:s');
                }),

            Text::make('Updated At')
                ->hideFromIndex()
                ->sortable(),
            HasMany::make('Purchase'),

            HasOne::make('Fiche pré-enregistrée', 'preRegistration', Farmer::class),
            HasOne::make('Fiche carte', 'cardFarmer', Farmer::class),

            // Le parcours de paiement Mobile Money, de bout en bout : les numéros
            // qu'il a désignés, la preuve qu'il les a confirmés, et l'argent qui en
            // est parti.
            HasMany::make('Numéros Mobile Money', 'mobileMoneyNumbers', 'App\Nova\FarmerMobileMoneyNumber'),

            HasMany::make('Confirmations de numéro', 'otpVerifications', 'App\Nova\OtpVerification'),

            HasMany::make('Paiements Mobile Money', 'farmerPayouts', 'App\Nova\FarmerPayout'),
        ];
    }

    /**
     * Le numéro Mobile Money actif est PRÉCHARGÉ : la colonne « Mobile Money actif »
     * le lit sur chaque ligne, et sans ce with() la liste des producteurs ferait une
     * requête supplémentaire par ligne affichée.
     */
    public static function indexQuery(NovaRequest $request, $query)
    {
        return $query->with('activeMobileMoneyNumber')
            ->withCount(['preRegistration', 'cardFarmer']);
    }

    public static function detailQuery(NovaRequest $request, $query)
    {
        return $query->withCount(['preRegistration', 'cardFarmer']);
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
        return [
            new Filters\FarmerPreRegistrationLink,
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
