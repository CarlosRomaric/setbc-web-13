<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;

/**
 * ============================================================================
 *  UN NOM OU DES PRÉNOMS DE PERSONNE
 * ============================================================================
 *
 * Les noms ivoiriens portent des accents (Koné, Diabaté, Bédié), des
 * apostrophes (N'Guessan, N’Dri) et des traits d'union (Aya-Marie) : tout cela
 * est accepté. Les chiffres et les caractères spéciaux ($, @, %, #…) ne le sont
 * pas.
 *
 *      'name_pca' => ['required', 'string', 'max:100', new NomPersonne()]
 *
 * Ce qui est accepté :
 *   - les lettres de tout alphabet, accentuées ou non (\p{L}), y compris un
 *     accent saisi comme caractère combinant (\p{M}) ;
 *   - l'espace, l'apostrophe droite ' et l'apostrophe typographique ’ (celle
 *     que mettent les claviers de téléphone), le trait d'union.
 *
 * La valeur doit commencer par une lettre : « 'Kouassi » ou « - » sont refusés.
 * Les espaces en début et en fin sont déjà retirés par le middleware TrimStrings.
 */
class NomPersonne implements Rule
{
    public const PATTERN = "/^\\p{L}[\\p{L}\\p{M}' ’-]*$/u";

    public const MESSAGE = "Ce champ ne doit contenir que des lettres, des espaces, des apostrophes ou des tirets.";

    public function passes($attribute, $value)
    {
        return is_string($value) && preg_match(self::PATTERN, $value) === 1;
    }

    public function message()
    {
        return self::MESSAGE;
    }
}
