<?php

namespace App\Support;

/**
 * ============================================================================
 *  LA QUANTITÉ À CHARGER D'UN CHARGEMENT : DES KILOS ENTIERS, 1 KG MINIMUM
 * ============================================================================
 *
 * Une seule règle pour les trois écrans qui la saisissent : création
 * (CreateChargement), modification (EditChargement) et constitution depuis les
 * achats (ConstitutionDepuisAchats).
 *
 * Auparavant chaque écran acceptait « numeric|min:0.1 » : un gestionnaire
 * pouvait demander 0,8 kg (cas remonté le 14/12/2026, SC111101). Le minimum
 * reste bas exprès : les chargements d'un seul sac (10 à 90 kg) existent en
 * production et sont légitimes.
 *
 * Les chargements déjà en base avec une quantité décimale ne sont pas
 * modifiés ; ils devront être corrigés en kilos entiers s'ils sont rouverts en
 * modification.
 */
class QuantiteACharger
{
    public const REGLE = 'required|integer|min:1';

    public const MESSAGE_OBLIGATOIRE = 'Le champ quantité à charger est obligatoire.';

    public const MESSAGE_ENTIER = 'La quantité à charger doit être un nombre entier de kilos, sans décimale.';

    public const MESSAGE_MINIMUM = 'La quantité à charger doit être d\'au moins 1 kg.';

    /** Les messages de validation, pour le champ $champ. */
    public static function messages(string $champ): array
    {
        return [
            "{$champ}.required" => self::MESSAGE_OBLIGATOIRE,
            "{$champ}.integer" => self::MESSAGE_ENTIER,
            "{$champ}.numeric" => self::MESSAGE_ENTIER,
            "{$champ}.min" => self::MESSAGE_MINIMUM,
        ];
    }
}
