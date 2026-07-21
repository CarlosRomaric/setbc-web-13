<?php

namespace App\Http\Requests\MobileMoney;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;

/**
 * ============================================================================
 *  CE QUI EST COMMUN AUX DEUX REQUÊTES OTP
 * ============================================================================
 *
 * Deux choses, et elles se ressemblent peu :
 *
 *   1. NETTOYER LE NUMÉRO avant de le valider (prepareForValidation) ;
 *   2. RÉPONDRE COMME LE RESTE DE L'API quand la validation échoue
 *      (failedValidation).
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI RÉÉCRIRE LA RÉPONSE D'ERREUR DE LARAVEL ?
 * ----------------------------------------------------------------------------
 *
 * Par défaut, une validation ratée renvoie « {"message": "...", "errors": {...}} ».
 * Nos autres erreurs, elles, renvoient « {"success": false, "error_code": "...",
 * "message": "..."} ». L'application mobile devrait donc gérer DEUX formats selon
 * l'erreur — et devinez lequel on oublie de gérer.
 *
 * Une seule forme pour toutes les erreurs, et « error_code » est le champ sur
 * lequel le mobile branche. Le « message » s'adresse à l'humain et peut être
 * réécrit sans rien casser ; changer un « error_code » casse le mobile.
 */
abstract class MobileMoneyRequest extends FormRequest
{
    public function authorize(): bool
    {
        // L'authentification est assurée par le middleware auth:api du contrôleur.
        // Ici, on ne filtre personne de plus.
        return true;
    }

    /**
     * Nettoie les numéros AVANT que les règles ne s'appliquent.
     *
     * Le mobile peut envoyer « +2250700000001 », « 07 00 00 00 01 » ou
     * « 0700000001 » : ce sont le même numéro, et refuser les deux premiers pour
     * un motif de mise en forme serait absurde — l'agent, lui, verrait un
     * « numéro invalide » incompréhensible sur un numéro parfaitement correct.
     *
     * DEUX numéros voyagent dans ces requêtes, et tous deux ont besoin du même
     * nettoyage :
     *
     *   • « phone »              : le numéro du producteur, qui l'IDENTIFIE ;
     *   • « mobile_money_phone » : le numéro saisi, CIBLE du SMS.
     *
     * Pour « phone », le nettoyage n'est pas cosmétique mais nécessaire : c'est la
     * clé de recherche du producteur. La colonne farmers.phone stocke des numéros à
     * 10 chiffres, donc un « +2250500000000 » non normalisé ne trouverait AUCUN
     * producteur et renverrait un FARMER_NOT_FOUND parfaitement incompréhensible
     * sur un numéro pourtant exact.
     *
     * ⚠️ On ne se sert PAS du helper maison remove_telephone_code() : il est cassé.
     * C'est une fonction globale dont le corps appelle « $this->str_replace_first() »,
     * or « $this » n'existe pas dans une fonction. Elle lève donc « Using $this when
     * not in object context » dès qu'un numéro commence par +225 — c'est-à-dire dès
     * qu'elle sert à quelque chose. (Vérifié ; à corriger dans un ticket dédié, elle
     * est appelée depuis FarmerKoCreate et FarmerKoUpdateExistPhone.)
     */
    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (['phone', 'mobile_money_phone'] as $field) {
            $phone = $this->input($field);

            if (! is_string($phone)) {
                continue;
            }

            // Espaces, points et tirets : de la mise en forme, jamais du sens.
            $phone = preg_replace('/[\s.\-]/', '', $phone);

            // Indicatif ivoirien, avec ou sans le +.
            $normalized[$field] = preg_replace('/^(\+225|00225|225)/', '', $phone);
        }

        $this->merge($normalized);
    }

    protected function failedValidation(Validator $validator)
    {
        // Le numéro Mobile Money a son propre code d'erreur : c'est le champ que
        // l'agent vient de taper, et le mobile doit pouvoir remettre le curseur
        // dessus.
        //
        // « phone » n'y a délibérément PAS droit : ce n'est pas une saisie de
        // l'agent mais le numéro du producteur déjà sélectionné, que le mobile
        // envoie depuis sa propre base. Une erreur dessus signale un défaut du
        // mobile, pas une faute de frappe — la traiter en INVALID_PHONE ferait
        // clignoter le mauvais champ à l'écran.
        $errorCode = $validator->errors()->has('mobile_money_phone')
            ? 'INVALID_PHONE'
            : 'VALIDATION_ERROR';

        throw new HttpResponseException(new JsonResponse([
            'success' => false,
            'error_code' => $errorCode,
            'message' => $validator->errors()->first(),
        ], 422));
    }
}
