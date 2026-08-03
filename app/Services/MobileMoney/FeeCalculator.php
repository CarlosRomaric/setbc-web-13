<?php

namespace App\Services\MobileMoney;

use App\Models\MobileMoneyFee;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * ============================================================================
 *  CHOISIR LA BONNE RÈGLE TARIFAIRE, ET L'APPLIQUER
 * ============================================================================
 *
 * Le modèle MobileMoneyFee sait appliquer UNE règle à un montant. Ce service sait
 * CHOISIR laquelle, parmi toute la grille. C'est la seule et unique définition de
 * « quels frais pour ce montant chez cet opérateur » dans l'application :
 * l'endpoint mobile s'en sert, l'écran de gestion s'en sert, les tests s'en
 * servent. Une seule règle du jeu, donc aucune divergence possible.
 *
 * ----------------------------------------------------------------------------
 *  L'ORDRE DE PRIORITÉ (c'est le cœur du service)
 * ----------------------------------------------------------------------------
 *
 * Plusieurs règles peuvent correspondre à un même montant. On garde :
 *
 *   1. la règle de L'OPÉRATEUR concerné avant la règle générale (operator NULL) ;
 *      une grille générale sert de repli, elle ne doit jamais l'emporter sur le
 *      tarif nommé d'Orange ou de MTN ;
 *   2. à égalité, la tranche la PLUS HAUTE (min_amount le plus grand), donc la
 *      plus précise. Si quelqu'un saisit « 0 et au-delà → 100 F » puis, plus tard,
 *      « à partir de 500 000 F → 1 000 F », la seconde s'applique aux gros
 *      montants sans qu'il ait à retoucher la première.
 *
 * Sans cet ordre, le résultat dépendrait de l'ordre d'insertion en base — c'est-à-dire
 * de rien de compréhensible.
 */
class FeeCalculator
{
    /**
     * Les frais pour ce montant chez cet opérateur.
     *
     * Renvoie NULL si aucune règle ne correspond — et c'est volontaire : mieux
     * vaut que l'application mobile n'affiche rien plutôt qu'un « 0 F de frais »
     * inventé, que le producteur croirait sur parole.
     *
     * @param int $amount Le montant du transfert, en FCFA.
     * @param string|null $operator 'ORANGE', 'MTN', 'MOOV'… ou null (règles générales).
     */
    public function quote(int $amount, ?string $operator = null): ?FeeQuote
    {
        if ($amount < 0) {
            return null;
        }

        $rule = $this->resolve($amount, $operator);

        if ($rule === null) {
            return null;
        }

        return new FeeQuote($amount, $rule->computeFee($amount), $rule);
    }

    /**
     * La règle qui s'applique — voir l'ordre de priorité en tête de classe.
     */
    public function resolve(int $amount, ?string $operator = null): ?MobileMoneyFee
    {
        $candidates = $this->grid()
            ->filter(function (MobileMoneyFee $fee) use ($amount, $operator) {
                // Une règle nommée ne vaut que pour SON opérateur ; une règle
                // générale (operator null) vaut pour tous, y compris quand
                // l'opérateur est inconnu.
                if ($fee->operator !== null && $fee->operator !== $operator) {
                    return false;
                }

                return $fee->coversAmount($amount);
            });

        if ($candidates->isEmpty()) {
            return null;
        }

        return $candidates
            ->sortByDesc(function (MobileMoneyFee $fee) {
                // Clé de tri composite : d'abord l'opérateur nommé (1 avant 0),
                // puis la tranche la plus haute. On trie sur une paire, que PHP
                // compare élément par élément — donc l'opérateur prime toujours.
                return [$fee->operator !== null ? 1 : 0, $fee->min_amount];
            })
            ->first();
    }

    /**
     * Toute la grille active, mise en cache.
     *
     * Elle est relue à chaque synchronisation de chaque appareil, pour des données
     * qui changent quelques fois par an : la mettre en cache évite une requête SQL
     * par appareil. Le cache est vidé dès qu'une règle est enregistrée ou
     * supprimée (crochet dans le modèle MobileMoneyFee), la durée ci-dessous n'est
     * qu'un filet de sécurité.
     *
     * @return Collection<int, MobileMoneyFee>
     */
    public function grid(): Collection
    {
        $seconds = (int) config('mobile-money.fees_cache_seconds', 3600);

        return Cache::remember(MobileMoneyFee::CACHE_KEY, $seconds, function () {
            return MobileMoneyFee::query()->active()->ordered()->get();
        });
    }

    /**
     * Une empreinte de la grille, que l'application mobile conserve avec sa copie
     * locale.
     *
     * À la synchronisation suivante, elle compare : empreinte identique = rien n'a
     * bougé, inutile de retélécharger. C'est ce qui permet au délégué de travailler
     * hors ligne — en brousse, le réseau est l'exception, pas la règle — tout en
     * étant certain de repérer un changement de tarif dès qu'il retrouve du signal.
     *
     * On la calcule sur le contenu réel (id + date de modification de chaque
     * règle) et non sur un « max(updated_at) » : une règle SUPPRIMÉE ne change
     * aucune date, mais change bien la grille.
     */
    public function version(): string
    {
        $signature = $this->grid()
            ->map(function (MobileMoneyFee $fee) {
                return $fee->id . ':' . (string) $fee->updated_at;
            })
            ->implode('|');

        return md5($signature);
    }
}
