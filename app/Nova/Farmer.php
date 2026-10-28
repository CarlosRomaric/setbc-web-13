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
             *  ⚠️ LA DÉLÉGATION DU PRODUCTEUR — MODIFIABLE, MAIS JAMAIS EFFACÉE PAR UN VIDE
             * ============================================================================
             *
             * CE CHAMP SERT TOUS LES JOURS. Le journal Nova de PROD (action_events,
             * au 28/10/2026) montre 541 fiches producteur auxquelles le support a
             * donné une délégation par ce champ, dont 172 depuis le 1er octobre —
             * typiquement « vide » → « ABIDJAN ». Il doit rester dans le formulaire.
             *
             * 🐞 MAIS IL EN A AUSSI EFFACÉ 9 (« AGBOVILLE » → null, « GAGNOA » →
             * null…), alors que l'agent ne touchait qu'au téléphone ou à la date de
             * naissance. C'est la COURSE décrite sur le champ « Agribusiness » de
             * App\Nova\User : enregistré avant la fin du chargement de la liste, le
             * champ part vide, et « nullable() » l'accepte. Les quatre délégations
             * effacées existent bien dans `delegations` : ce n'était pas un problème
             * de correspondance de nom.
             *
             * ⚠️ LA CLÉ, POUR QUI RELIRA. La relation relie `farmers.delegation` au
             * NOM de la délégation (`delegation_name`), pas à son identifiant. Nova
             * le gère correctement : la liste propose des identifiants, mais
             * l'enregistrement passe par `associate()` (BelongsTo::fillAttributeFromRequest),
             * qui écrit la clé DE LA RELATION — donc le nom. Le journal le confirme :
             * ce sont des noms qui sont écrits, jamais des identifiants.
             *
             * DEUX VERROUS :
             *
             *   1. « searchable() » : seule la délégation actuelle est chargée, la
             *      fenêtre où le champ est vide devient minuscule.
             *
             *   2. « fillUsing() » : un champ VIDE n'efface plus rien. On ne peut pas
             *      exiger la délégation (beaucoup de producteurs n'en ont pas encore),
             *      donc la règle est inverse de celle de la fiche utilisateur : un
             *      vide est accepté, mais IGNORÉ — la délégation enregistrée reste en
             *      place. Une valeur choisie, elle, est enregistrée exactement comme
             *      Nova le ferait : par `associate()`, qui écrit le nom.
             *
             * ⚠️ CONSÉQUENCE VOULUE : on ne peut plus RETIRER la délégation d'un
             * producteur depuis Nova. Le geste est rare (aucun cas dans le journal
             * hors effacements accidentels) ; il passe par la page développeur de
             * régularisation des délégations.
             */
            BelongsTo::make('DelegationRegional', 'delegationRegional')
                ->sortable()
                ->nullable()
                ->searchable()
                ->fillUsing(function ($request, $model, $attribute, $requestAttribute) {
                    // Champ absent de la requête : Nova n'y touche pas non plus.
                    if (! $request->exists($requestAttribute)) {
                        return;
                    }

                    $valeur = $request->input($requestAttribute);

                    // ⚠️ LE CŒUR DU VERROU : un vide est ignoré, jamais enregistré.
                    if ($valeur === null || $valeur === '') {
                        return;
                    }

                    // La même écriture que Nova : associate() pose le NOM de la
                    // délégation dans `farmers.delegation`. La règle « Relatable »
                    // de Nova a déjà vérifié que cette délégation existe.
                    $model->delegationRegional()->associate(
                        \App\Models\Delegation::query()->withoutGlobalScopes()->find($valeur)
                    );
                }),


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
