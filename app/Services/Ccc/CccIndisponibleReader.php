<?php

namespace App\Services\Ccc;

use Illuminate\Support\Facades\Log;

/**
 * ============================================================================
 *  LE RÉFÉRENTIEL DU CONSEIL N'EST PAS JOIGNABLE ICI
 * ============================================================================
 *
 * Cette implémentation ne lit rien et ne renvoie rien. C'est la valeur PAR
 * DÉFAUT, et c'est délibéré.
 *
 * Elle est injectée dans trois situations, qui sont en réalité la même :
 *
 *   - en développement, où la base est MySQL et où il n'y a ni VPN ni serveur
 *     lié ;
 *   - pendant les tests, où aucune connexion SQL Server ne doit jamais être
 *     tentée ;
 *   - en production tant que CCC_IMPORT_ENABLED n'a pas été mis à `true`.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI RENVOYER DU VIDE PLUTÔT QUE LEVER UNE EXCEPTION
 * ----------------------------------------------------------------------------
 *
 * Parce qu'une commande planifiée qui explose toutes les heures sur un poste de
 * développement finit par apprendre à tout le monde à ignorer ses erreurs — et
 * le jour où l'erreur est vraie, plus personne ne la lit.
 *
 * Ici, la commande s'exécute, ne trouve aucun agrément, l'écrit, et s'arrête
 * proprement. La distinction « je n'ai rien trouvé » / « je ne suis pas branché »
 * reste lisible grâce à la trace ci-dessous, sans faire de bruit.
 */
class CccIndisponibleReader implements CccReader
{
    public function agrementsCampagne(int $campagne): array
    {
        $this->tracer('agrementsCampagne', ['campagne' => $campagne]);

        return [];
    }

    public function operateurs(array $codesOp): array
    {
        $this->tracer('operateurs', ['codes' => count($codesOp)]);

        return [];
    }

    public function gerants(array $codesOp, int $campagne): array
    {
        $this->tracer('gerants', ['codes' => count($codesOp), 'campagne' => $campagne]);

        return [];
    }

    private function tracer(string $methode, array $contexte): void
    {
        Log::debug("CCC : référentiel non branché, {$methode}() renvoie du vide", $contexte);
    }
}
