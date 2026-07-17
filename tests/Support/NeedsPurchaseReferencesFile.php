<?php

namespace Tests\Support;

/**
 * ============================================================================
 *  LE FICHIER SANS LEQUEL AUCUN ACHAT N'EXISTE
 * ============================================================================
 *
 * PurchaseController::generateRef() lit storage/app/references.json avec
 * file_get_contents(), pour vérifier que la référence tirée au hasard n'est pas
 * déjà prise par un partenaire.
 *
 * ⚠️ Ce fichier n'est PAS dans le dépôt : tout storage/app est gitignoré. S'il
 * manque, file_get_contents() renvoie false, json_decode(false) renvoie null, et
 * « in_array($code, null) » lève une TypeError en PHP 8. store() plante donc
 * intégralement — sur un clone frais comme sur un déploiement neuf, AUCUN achat ne
 * peut aboutir.
 *
 * C'est un vrai défaut, et il mérite son ticket : generateRef() devrait survivre à
 * l'absence du fichier (un simple « @file_get_contents() ?: '[]' » suffirait). On ne
 * le corrige pas au détour d'un autre ticket — mais tout test qui touche à store()
 * doit composer avec.
 *
 * Ce trait fabrique le fichier s'il manque, et le retire ensuite — mais UNIQUEMENT
 * si c'est nous qui l'avons créé. Un développeur qui a un vrai references.json (par
 * exemple copié depuis la production) ne doit pas le voir disparaître parce qu'il a
 * lancé les tests.
 */
trait NeedsPurchaseReferencesFile
{
    private bool $referencesFileCreated = false;

    protected function createReferencesFileIfMissing(): void
    {
        $path = storage_path('app/references.json');

        if (! file_exists($path)) {
            file_put_contents($path, json_encode([]));
            $this->referencesFileCreated = true;
        }
    }

    protected function removeReferencesFileIfCreated(): void
    {
        if ($this->referencesFileCreated && file_exists(storage_path('app/references.json'))) {
            unlink(storage_path('app/references.json'));
            $this->referencesFileCreated = false;
        }
    }
}
