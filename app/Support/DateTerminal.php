<?php

namespace App\Support;

use App\Models\Year;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * LA DATE D'UN ACHAT FAIT HORS RÉSEAU, TELLE QUE LE TERMINAL L'ENVOIE.
 *
 * Hors réseau, l'achat est daté par le terminal et synchronisé plus tard : on
 * garde sa date plutôt que celle de la synchro. Mais cette date vient du client,
 * et un client en ligne peut se déclarer « OFFLINE » : sans borne, un délégué
 * pouvait antidater un achat (au 01/01/2020, ou « -2 years ») et le faire sortir
 * des tableaux de bord et des alertes POS de la période réelle.
 *
 * Règles :
 * - seuls des formats de date ABSOLUS sont lus (plus de Carbon::parse, qui
 *   accepte « @0 », « -2 years », « yesterday »…) ;
 * - une date illisible, dans le futur, antérieure au début de la campagne ou
 *   plus vieille que JOURS_MAX est remplacée par maintenant, et l'écart est
 *   journalisé (id terminal et délégué, aucune donnée personnelle).
 */
class DateTerminal
{
    /** Ancienneté maximale acceptée pour un achat synchronisé en retard. */
    public const JOURS_MAX = 30;

    private const FORMATS = [
        'd/m/Y H:i:s',
        'd/m/Y H:i',
        'd-m-Y H:i:s',
        'd-m-Y H:i',
        'Y-m-d H:i:s',
        'Y-m-d H:i',
        'Ymd H:i:s',
        'Ymd H:i',
    ];

    /**
     * @param  mixed  $valeur  La date envoyée par le terminal.
     * @param  Year|null  $campagne  La campagne de l'achat (borne basse).
     * @param  array  $contexte  Pour le journal : id terminal, user_id.
     */
    public static function lire($valeur, ?Year $campagne, array $contexte = []): Carbon
    {
        $maintenant = Carbon::now();
        $date = self::lireFormatAbsolu($valeur);

        if ($date === null) {
            self::journaliser('illisible', $contexte);

            return $maintenant;
        }

        if ($date->greaterThan($maintenant)) {
            self::journaliser('dans le futur', $contexte);

            return $maintenant;
        }

        if ($date->lessThan(self::borneBasse($campagne, $maintenant))) {
            self::journaliser('trop ancienne', $contexte);

            return $maintenant;
        }

        return $date;
    }

    /** La plus récente de : début de la campagne, maintenant − JOURS_MAX. */
    private static function borneBasse(?Year $campagne, Carbon $maintenant): Carbon
    {
        $borne = $maintenant->copy()->subDays(self::JOURS_MAX)->startOfDay();

        $debut = $campagne ? CampagnePeriode::pour($campagne)->debutCampagne() : null;
        if ($debut !== null) {
            $debutCampagne = Carbon::createFromFormat('Y-m-d', $debut)->startOfDay();
            if ($debutCampagne->greaterThan($borne)) {
                $borne = $debutCampagne;
            }
        }

        return $borne;
    }

    private static function lireFormatAbsolu($valeur): ?Carbon
    {
        if (! is_string($valeur) || trim($valeur) === '') {
            return null;
        }

        $valeur = trim($valeur);

        foreach (self::FORMATS as $format) {
            try {
                $date = Carbon::createFromFormat($format, $valeur);
            } catch (\Throwable $e) {
                continue;
            }

            // createFromFormat accepte des débordements (« 32/13/2026 ») : on
            // exige que la date relue redonne exactement la chaîne reçue.
            if ($date !== false && $date->format($format) === $valeur) {
                return $date;
            }
        }

        return null;
    }

    private static function journaliser(string $motif, array $contexte): void
    {
        Log::warning('Date du terminal ' . $motif . ', remplacée par la date de synchro.', [
            'id' => $contexte['id'] ?? null,
            'user_id' => $contexte['user_id'] ?? null,
        ]);
    }
}
