<?php

namespace App\Http\Livewire\Tables;

use DateTime;

/**
 * ============================================================================
 *  ⚠️ LES FILTRES DE DATE DES TABLEAUX PLANTENT À PARTIR DE PHP 8.2
 * ============================================================================
 *
 * Le socle rappasoft valide une date saisie ainsi
 * (Traits\WithFilters::cleanFilters) :
 *
 *      $dt = DateTime::createFromFormat("Y-m-d", $filterValue);
 *
 *      return $dt !== false && ! array_sum($dt::getLastErrors());
 *
 * **À partir de PHP 8.2, `DateTime::getLastErrors()` renvoie `false` — et non
 * plus un tableau — lorsqu'il n'y a AUCUNE erreur.** `array_sum(false)` lève
 * alors une TypeError, et c'est la page entière qui tombe.
 *
 * Le symptôme est déroutant, parce qu'il frappe le cas NORMAL : une date
 * parfaitement valide fait planter l'écran, tandis qu'une date invalide passe
 * (getLastErrors() rend bien un tableau dans ce cas). Impossible à deviner en
 * lisant le message d'erreur, qui ne parle que d'array_sum.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI CE CORRECTIF ICI, ET PAS DANS LE VENDOR
 * ----------------------------------------------------------------------------
 *
 * On ne modifie pas un paquet installé : la prochaine « composer install »
 * l'écrase, en silence et au pire moment. Le socle est figé en v1 et n'a pas
 * reçu ce correctif.
 *
 * ⚠️ **CE N'EST PAS UNE PRÉCAUTION THÉORIQUE.** La production tourne aujourd'hui
 * sur une version antérieure à 8.2, où le code d'origine fonctionne : le défaut
 * ne s'y voit donc pas encore. Mais il est bien réel en local (PHP 8.4), où il
 * rendait intestables TOUS les filtres de date du back-office — et le jour d'une
 * montée de version de PHP, il tomberait d'un coup sur chacun d'eux, sans
 * rapport apparent avec la mise à jour.
 *
 * ----------------------------------------------------------------------------
 *  COMMENT
 * ----------------------------------------------------------------------------
 *
 * On met les filtres de date DE CÔTÉ, on laisse le socle faire son travail sur
 * les autres, puis on les remet après les avoir validés nous-mêmes. C'est
 * volontairement plus modeste qu'une réécriture complète de cleanFilters() :
 * recopier une méthode de vendor, c'est s'engager à la resuivre à chaque mise à
 * jour. Ici, seule la ligne fautive est remplacée.
 */
trait FiltresDeDate
{
    public function cleanFilters(): void
    {
        $definitions = $this->filters();
        $dates = [];

        foreach ($this->filters as $nom => $valeur) {
            $definition = $definitions[$nom] ?? null;

            if ($definition && ($definition->isDate() || $definition->isDatetime())) {
                $dates[$nom] = $valeur;
                unset($this->filters[$nom]);
            }
        }

        parent::cleanFilters();

        foreach ($dates as $nom => $valeur) {
            // Une valeur nulle est conservée telle quelle : c'est ainsi que le
            // socle représente « filtre présent mais vide », et checkFilters()
            // la repose de toute façon.
            if (is_null($valeur) || $this->dateValide($valeur, $definitions[$nom]->isDatetime())) {
                $this->filters[$nom] = $valeur;
            }
        }
    }

    /**
     * La date est-elle exactement celle qui a été écrite ?
     *
     * ⚠️ La comparaison de la chaîne reformatée n'est pas un raffinement : c'est
     * elle qui attrape le « décalage de mois » que le socle cherchait à éviter
     * avec son array_sum. `createFromFormat('Y-m-d', '2025-02-31')` ne rend PAS
     * false — il rend le 3 mars. Sans ce contrôle, une date impossible serait
     * acceptée et filtrerait sur un autre jour que celui demandé.
     */
    private function dateValide($valeur, bool $avecHeure): bool
    {
        if (! is_string($valeur) || $valeur === '') {
            return false;
        }

        $format = $avecHeure ? 'Y-m-d\TH:i' : 'Y-m-d';

        $date = DateTime::createFromFormat($format, $valeur);

        return $date !== false && $date->format($format) === $valeur;
    }
}
