<?php

namespace App\Rules;

use App\Services\Auth\PasswordPolicy;
use Illuminate\Contracts\Validation\Rule;

/**
 * ============================================================================
 *  LA POLITIQUE DE MOT DE PASSE, UTILISABLE DANS UNE VALIDATION LARAVEL
 * ============================================================================
 *
 * Laravel valide les formulaires avec des règles écrites sous forme de texte :
 *
 *      'password' => 'required|min:8|confirmed'
 *
 * Mais « au moins une majuscule, une minuscule et un chiffre » ne fait partie
 * d'AUCUNE règle intégrée de Laravel 8. Cette classe comble le manque : elle
 * emballe notre PasswordPolicy dans le format que le validateur sait utiliser.
 *
 *      'password' => ['required', new StrongPassword()]
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI NE PAS RECOPIER LES preg_match ICI ?
 * ----------------------------------------------------------------------------
 *
 * Parce que ce serait retomber dans le problème qu'on vient de corriger ! La
 * règle serait alors écrite à DEUX endroits, et le jour où on la durcit, on en
 * oublierait un.
 *
 * Cette classe ne DÉCIDE rien : elle DÉLÈGUE à PasswordPolicy. On appelle ça un
 * « adaptateur » — un objet dont le seul rôle est de traduire, ici entre notre
 * politique métier et le vocabulaire du validateur de Laravel.
 *
 * Il n'y a donc toujours qu'UN SEUL endroit au monde où la règle est écrite.
 */
class StrongPassword implements Rule
{
    /** @var PasswordPolicy */
    private $policy;

    public function __construct(?PasswordPolicy $policy = null)
    {
        // On accepte qu'on nous injecte une politique (pratique pour les tests),
        // et à défaut on prend celle de l'application. Le « ?? » signifie :
        // « si c'est null, utilise ce qui suit ».
        $this->policy = $policy ?? new PasswordPolicy();
    }

    /**
     * Le validateur appelle cette méthode. Elle doit répondre vrai (valide) ou
     * faux (invalide).
     *
     * @param string $attribute Le nom du champ (« password »). Inutile ici.
     * @param mixed  $value     Ce que l'utilisateur a saisi.
     */
    public function passes($attribute, $value)
    {
        return $this->policy->isValid(is_string($value) ? $value : null);
    }

    /** Le message affiché quand passes() a répondu faux. */
    public function message()
    {
        return PasswordPolicy::MESSAGE;
    }
}
