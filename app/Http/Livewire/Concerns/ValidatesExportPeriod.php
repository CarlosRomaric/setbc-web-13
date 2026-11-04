<?php

namespace App\Http\Livewire\Concerns;

/**
 * ============================================================================
 *  UNE DATE DE PÉRIODE VRAISEMBLABLE, AVANT D'INTERROGER LA BASE
 * ============================================================================
 *
 * ⚠️ POURQUOI CE CONTRÔLE EXISTE — INCIDENT PROD (30/10 au 01/11/2026)
 *
 * La fenêtre d'extraction des achats compte les lignes dès que les deux dates
 * sont remplies. Or un champ date considère « 0002 » comme une année complète
 * pendant que l'utilisateur tape « 2025 » : le navigateur envoie « 0002-09-01 »,
 * la fenêtre lance son comptage, et SQL Server répond SQLSTATE[22007] — une
 * colonne `datetime` refuse toute date antérieure à 1753. Dix-neuf erreurs en
 * trois jours, une fenêtre d'erreur à chaque chiffre tapé.
 *
 * Le piège existe aussi dans l'autre sens : un champ date accepte jusqu'à six
 * chiffres d'année (« 20255 »), au-delà de 9999, la limite de SQL Server.
 *
 * ⚠️ POURQUOI 2000 ET 2100
 *
 * SQL Server accepterait 1753 à 9999, mais une année hors 2000-2100 n'est
 * jamais ce que l'agent voulait dire : c'est une saisie en cours ou une faute
 * de frappe. Refuser plus large que la base évite d'interroger pour rien.
 *
 * UTILISATION — sur une valeur venue d'un champ date (« Y-m-d ») :
 *
 *     if (! $this->dateDePeriodeValide($this->startDate)) { ... }
 */
trait ValidatesExportPeriod
{
    /** Le message affiché quand une date est refusée au moment de valider. */
    protected function messageDateInvalide(): string
    {
        return 'Veuillez saisir une date valide (année entre 2000 et 2100)';
    }

    /**
     * Vrai si la valeur est une date réelle au format Y-m-d, d'une année
     * comprise entre 2000 et 2100.
     *
     * - Le format strict écarte les années à cinq chiffres (« 20255-09-01 »).
     * - checkdate() écarte les dates qui n'existent pas (« 2025-02-30 »).
     */
    protected function dateDePeriodeValide($valeur): bool
    {
        if (! is_string($valeur) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $valeur, $m)) {
            return false;
        }

        [, $annee, $mois, $jour] = array_map('intval', $m);

        return $annee >= 2000 && $annee <= 2100 && checkdate($mois, $jour, $annee);
    }
}
