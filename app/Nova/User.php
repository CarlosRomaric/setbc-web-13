<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Laravel\Nova\Fields\Gravatar;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Password;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Boolean;
use Laravel\Nova\Fields\DateTime;
use Laravel\Nova\Fields\HasMany;
use Laravel\Nova\Fields\BelongsToMany;

use App\Nova\Filters\UserType;

use Laravel\Nova\Fields\BelongsTo;
use Carbon\Carbon;

class User extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var string
     */
    public static $model = \App\Models\User::class;

    /**
     * The single value that should be used to represent the resource when being displayed.
     *
     * @var string
     */
    public static $title = 'username';

    /**
     * The columns that should be searched.
     *
     * @var array
     */
    public static $search = [
        'id',
        'firstname',
        'lastname',
        'reference',
        'email',
    ];

    public function title()
    {
        return $this->firstname . ' ' . $this->lastname;
    }

    /**
     * Get the fields displayed by the resource.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function fields(Request $request)
    {
        return [
            ID::make()->sortable(),

            Text::make('Reference')->sortable()->nullable(),

            Text::make('Lastname')->sortable(),

            Text::make('Firstname')->sortable(),

            Text::make('Username')->sortable()->nullable(),

            Text::make('Username Panelys')->sortable()->nullable(),

            Text::make('Phone')->sortable(),

            Text::make('Other Phone')->sortable()->nullable(),

            Text::make('Email')->sortable()->nullable(),

            /**
             * ============================================================================
             *  LE MOT DE PASSE — ET SA DATE DE CHANGEMENT
             * ============================================================================
             *
             * 🐞 Nova était le SEUL chemin de changement de mot de passe qui
             * n'enregistrait pas `last_password_change_date` (l'API mobile, elle,
             * le fait : voir API\Auth\ForgotPasswordController). Un mot de passe
             * remis par le support gardait donc une vieille date, souvent
             * « 2023-01-01 », que les comptes reçoivent exprès à leur création.
             *
             * Symptôme remonté : « la 1re connexion marche, la 2e dit mot de passe
             * incorrect ». L'application lit cette date dans la réponse de
             * connexion ; une date ancienne la pousse à faire changer le mot de
             * passe, et celui du support cesse alors de marcher.
             *
             * fillUsing() remplace le remplissage standard du champ : on refait
             * donc nous-mêmes ce que faisait Nova (hacher, et seulement si le
             * champ n'est pas vide — sinon rouvrir une fiche pour corriger un
             * téléphone effacerait le mot de passe), PUIS on date le changement.
             *
             * ⚠️ « first_activation » n'est PAS touché ici : la fiche a sa propre
             * case « First Activation », c'est au support de choisir s'il veut
             * imposer un changement à la prochaine connexion.
             */
            Password::make('Password')
                ->onlyOnForms()
                ->fillUsing(function ($request, $model, $attribute, $requestAttribute) {
                    if (! empty($request[$requestAttribute])) {
                        $model->{$attribute} = \Illuminate\Support\Facades\Hash::make($request[$requestAttribute]);
                        $model->last_password_change_date = now();
                    }
                }),

            Text::make('Type')->sortable(),

            Text::make('Remember Token')->hideFromIndex()->nullable(),

            /**
             * ============================================================================
             *  ⚠️ LA COOPÉRATIVE D'UN COMPTE — DEUX VERROUS, ET POURQUOI
             * ============================================================================
             *
             * 🐞 CE CHAMP EFFAÇAIT EN SILENCE LA COOPÉRATIVE DES COMPTES.
             *
             * Sans « searchable() », Nova affiche une liste déroulante qui charge
             * TOUTES les coopératives (2 776 en PROD) à l'ouverture de la fiche. Le
             * formulaire ne retient la coopérative actuelle qu'APRÈS ce chargement
             * (voir vendor/laravel/nova/resources/js/components/Form/BelongsToField.vue,
             * méthode fill() : `selectedResource ? selectedResource.value : ''`).
             *
             * Un agent qui change un mot de passe — ouvrir, taper, enregistrer — va
             * souvent plus vite que ce chargement : le champ part VIDE, « nullable() »
             * l'accepte, et `agribusiness_id` passe à NULL. Aucune erreur, aucun
             * message. Le journal Nova (table action_events) en compte 23 entre
             * juillet 2025 et octobre 2026 : des directeurs de coopérative qui
             * voyaient soudain des listes vides, des délégués détachés.
             *
             * VERROU 1 — « searchable() » : Nova ne charge plus que LA coopérative
             * actuelle (une ligne, paramètre « first »), pas la liste entière. La
             * fenêtre pendant laquelle le champ est vide devient minuscule.
             *
             * VERROU 2 — la règle côté serveur : minuscule n'est pas nul, et le
             * navigateur n'est jamais une garantie. Pour les profils qui
             * n'existent QUE rattachés à une coopérative, un champ vide est
             * désormais REFUSÉ avec un message, au lieu d'être enregistré. Le pire
             * cas devient « l'agent doit recliquer », plus « le compte est cassé ».
             *
             * ⚠️ « nullable() » RESTE : les profils nationaux ou régionaux
             * (CONSEIL, DELEGATION, AUTRES, PANELYS…) n'ont pas de coopérative,
             * et doivent pouvoir être enregistrés sans.
             *
             * ⚠️ LES CROCHETS AUTOUR DE LA RÈGLE NE SONT PAS DÉCORATIFS. Nova
             * (Field::rules) n'enveloppe dans un tableau QUE les chaînes et les
             * objets qui implémentent l'interface Rule. Or Rule::requiredIf()
             * renvoie un RequiredIf, qui ne l'implémente pas : passé seul, il
             * était stocké tel quel, et la règle n'était JAMAIS appliquée — sans
             * aucune erreur. C'est le test NovaLiensCooperativeTest qui l'a révélé.
             */
            BelongsTo::make('Agribusiness', 'agribusiness', 'App\Nova\Agribusiness')
                ->nullable()
                ->searchable()
                ->rules([
                    Rule::requiredIf(function () use ($request) {
                        /**
                         * Le type À JUGER : celui du formulaire, ou, s'il n'a pas été
                         * envoyé, celui DÉJÀ ENREGISTRÉ sur le compte.
                         *
                         * ⚠️ LE REPLI SUR LE MODÈLE. Sans lui, une requête qui omet
                         * « type » (champ rendu en lecture seule un jour, action Nova,
                         * outil qui n'envoie qu'une partie des champs) désactiverait le
                         * verrou EN SILENCE. `$this->resource` est le compte en cours
                         * de modification (un modèle vide à la création).
                         *
                         * ⚠️ LA NORMALISATION. « Type » est un champ TEXTE LIBRE :
                         * « Delegue » ou « DELEGUE  » ne doivent pas passer à travers
                         * une comparaison stricte avec les constantes en majuscules.
                         */
                        $type = $request->exists('type') ? $request->input('type') : $this->resource->type;
                        $type = strtoupper(trim((string) $type));

                        // La liste vit sur le modèle : c'est une règle métier,
                        // Nova ne fait que l'appliquer (voir App\Models\User).
                        return in_array($type, \App\Models\User::TYPES_RATTACHES_A_UNE_COOPERATIVE, true);
                    }),
                ]),

            BelongsTo::make('Delegation Regional', 'delegation', DelegationRegional::class)->nullable()->searchable(),

            Text::make('ID SETBC Delegue', 'idSetbcDelegue')
                ->sortable()
                ->rules('nullable', 'string', 'max:255')
                ->help('Unique identifier for SETBC delegate'),

            Text::make('Departement')->sortable()->nullable(),

            Boolean::make('Is Active'),

            Boolean::make('First Activation')->sortable(),

            Text::make('Created At', 'created_at')
                ->sortable()
                ->displayUsing(function ($createdAt) {
                    return Carbon::parse($createdAt)->format('d/m/Y H:i:s');
                }),

            // Text::make('created_at'),
            // Text::make('update_at'),
            HasMany::make('purchases'),
            HasMany::make('PaiementFailed','paiementFaileds','App\Nova\User'),
            HasMany::make('Activities', 'monitoringActivities', MonitoringActivity::class)
                ->sortable()
                ->showOnDetail(),
            BelongsToMany::make('Roles', 'roles', Role::class),
            BelongsToMany::make(Farmer::class, 'syncedFarmers', 'App\Nova\Farmer')
                ->searchable(),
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
        return [
            new UserType,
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
