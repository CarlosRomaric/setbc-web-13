<?php

namespace App\Services\Statistics;

use App\Models\Year;
use Carbon\Carbon;

/**
 * Début de la campagne principale en cours, pour l'écran « Statistiques KPI »
 * (onglet « Campagne Principale » et graphe d'évolution).
 *
 * Lu dans `years` au lieu d'une date écrite en dur : ouvrir une campagne dans
 * l'administration suffit à déplacer l'onglet.
 *
 * - On retient la campagne PRINCIPALE active (state = 1) déjà commencée ; si
 *   café et cacao en ont chacune une, la plus récente.
 * - Pendant la campagne intermédiaire, la principale est close (state = 2) :
 *   on garde alors la dernière principale commencée, sinon l'onglet
 *   « Campagne Principale » sauterait en mars sur le début de l'intermédiaire.
 * - `where('state', 1)` et non Year::enCours() : on est côté API, où la
 *   campagne en cours est la vraie (voir la note de Year::scopeEnCours()).
 *
 * `year_start_at` est une chaîne : seules les dates AAAA-MM-JJ sont retenues
 * (la fabrique de test y met une année seule, que Carbon lirait comme une heure).
 */
class CurrentCampaign
{
    /**
     * @return array{name: string, start: Carbon}|null
     */
    public static function main(): ?array
    {
        $today = Carbon::today();

        $started = Year::where('type', 'Campagne principale')
            ->get(['name', 'year_start_at', 'state'])
            ->map(function (Year $year) {
                $start = self::parseDate($year->year_start_at);

                return $start ? ['name' => $year->name, 'start' => $start, 'active' => (int) $year->state === 1] : null;
            })
            ->filter(fn ($campaign) => $campaign && $campaign['start']->lte($today));

        $active = $started->where('active', true);
        $campaign = ($active->isNotEmpty() ? $active : $started)->sortByDesc(fn ($c) => $c['start']->getTimestamp())->first();

        return $campaign ? ['name' => $campaign['name'], 'start' => $campaign['start']] : null;
    }

    /**
     * Début de la campagne principale en cours ; aujourd'hui si aucune
     * campagne principale n'est connue.
     */
    public static function startDate(): Carbon
    {
        $campaign = self::main();

        return $campaign ? $campaign['start']->copy() : Carbon::today();
    }

    private static function parseDate($value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}/', $value)) {
            return null;
        }

        return Carbon::createFromFormat('Y-m-d', substr($value, 0, 10))->startOfDay();
    }
}
