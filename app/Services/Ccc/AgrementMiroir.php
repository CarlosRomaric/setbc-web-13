<?php

namespace App\Services\Ccc;

use App\Models\CccAgrementState;

/**
 * ============================================================================
 *  « CETTE COOPÉRATIVE EST-ELLE AGRÉÉE ? » — UNE SEULE DÉFINITION
 * ============================================================================
 *
 * La question se pose désormais à trois endroits qui n'ont rien à voir entre
 * eux : la commande d'alignement horaire, la règle de connexion au site, et le
 * choix de la campagne affichée au tableau de bord. Trois copies d'un critère
 * subtil finissent toujours par diverger, et c'est celle qu'on oublie de mettre
 * à jour qui ment — ici, en ouvrant ou en fermant l'accès à tort.
 *
 * ----------------------------------------------------------------------------
 *  LE CRITÈRE : `date_agrement` RENSEIGNÉE, ET RIEN D'AUTRE
 * ----------------------------------------------------------------------------
 *
 * Surtout PAS `validation_agrement` malgré son nom : il vaut 1 dès le DÉPÔT de
 * la demande, et vaudrait donc « agréée » pour les 1 971 coopératives qui
 * attendent encore une décision.
 *
 * Et surtout pas non plus estUnAgrementAccorde(), qu'emploie l'import : ce
 * dernier ajoute un plancher de date pour repérer les agréments NOUVELLEMENT
 * accordés. La question posée ici est différente — « est-elle agréée ? » — et un
 * agrément accordé avant le plancher reste un agrément.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ LE MIROIR PEUT ÊTRE VIDE, ET CE N'EST PAS « AUCUNE AGRÉÉE »
 * ----------------------------------------------------------------------------
 *
 * Un miroir vide veut dire « l'import n'a pas tourné », jamais « le Conseil n'a
 * agréé personne ». La distinction est vitale : sans elle, une panne d'import
 * déclarerait d'un coup les 2 700 coopératives non agréées.
 *
 * D'où renseigne() : tout appelant DOIT s'en servir avant de tirer la moindre
 * conséquence d'un estAgree() négatif. La commande d'alignement fait déjà ce
 * contrôle et refuse de tourner ; les nouveaux appelants font de même, et
 * retombent sur le comportement d'avant.
 */
final class AgrementMiroir
{
    /**
     * Le résultat par campagne, mémorisé pour la durée de la requête.
     *
     * Le prédicat est interrogé à chaque page (le choix de la campagne visible
     * en dépend) et le miroir compte près de 10 000 lignes : le relire à chaque
     * appel coûterait une requête par tuile du tableau de bord.
     *
     * Une mémorisation à la REQUÊTE, et non un cache partagé : un agrément
     * accordé pendant qu'un utilisateur consulte doit prendre effet à sa page
     * suivante, pas cinq minutes plus tard.
     *
     * @var array<int, array<string, true>>
     */
    private $memo = [];

    /**
     * Les références agréées pour la campagne, en majuscules.
     *
     * @return array<string, true> indexé pour un test en O(1)
     */
    public function references(int $campagne): array
    {
        if (isset($this->memo[$campagne])) {
            return $this->memo[$campagne];
        }

        $out = [];

        $refs = CccAgrementState::query()
            ->where('cam_code', $campagne)
            ->whereNotNull('date_agrement')
            ->pluck('code_op')
            ->all();

        foreach ($refs as $ref) {
            $cle = strtoupper(trim((string) $ref));

            if ($cle !== '') {
                $out[$cle] = true;
            }
        }

        return $this->memo[$campagne] = $out;
    }

    /**
     * Le miroir dit-il quelque chose d'exploitable pour cette campagne ?
     *
     * `false` = on ne sait pas. Voir l'en-tête : ce n'est PAS « personne n'est
     * agréé », et aucune décision ne doit en découler.
     */
    public function renseigne(?int $campagne = null): bool
    {
        $campagne = $this->campagne($campagne);

        return $campagne > 0 && $this->references($campagne) !== [];
    }

    /**
     * Cette référence est-elle agréée pour la campagne ?
     *
     * ⚠️ Un `false` ne vaut « non agréée » que si renseigne() dit `true`.
     */
    public function estAgree(?string $reference, ?int $campagne = null): bool
    {
        $campagne = $this->campagne($campagne);

        if ($campagne <= 0) {
            return false;
        }

        $cle = strtoupper(trim((string) $reference));

        return $cle !== '' && isset($this->references($campagne)[$cle]);
    }

    /** La campagne demandée, ou celle de la configuration. */
    private function campagne(?int $campagne): int
    {
        return (int) ($campagne ?: config('ccc.campagne'));
    }
}
