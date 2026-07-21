<?php

namespace Tests\Support;

use App\Models\Purchase;
use App\Models\PurchaseItem;
use Illuminate\Support\Facades\Event;

/**
 * ============================================================================
 *  DÉSAMORCER LE FATAL MASQUÉ DES OBSERVATEURS D'ACHAT
 * ============================================================================
 *
 * ⚠️ LE PIÈGE QUI REND store() INTESTABLE EN L'ÉTAT.
 *
 * DEUX observateurs — PurchaseObserver et PurchaseItemObserver — recalculent le
 * hash de l'achat via register_shutdown_function(). Cette fonction ne s'exécute
 * pas à la fin de la requête : elle s'exécute à l'EXTINCTION DE PHP, c'est-à-dire
 * après TOUS les tests, après le rollback de DatabaseTransactions, et après la
 * destruction du conteneur de Laravel.
 *
 * À ce moment-là, « Purchase::find() » n'a plus de conteneur pour résoudre sa
 * connexion : cela lève une \Error. Or le try/catch des observateurs ne rattrape
 * que \Exception — et leur « Log::error » échouerait de toute façon, pour la même
 * raison. Résultat : « Target [ExceptionHandler] is not instantiable », un fatal
 * APRÈS la fin de la suite, et un code de sortie 255 alors que PHPUnit vient
 * d'afficher « tests passed ».
 *
 * C'est le pire des deux mondes : du rouge invisible. TOUJOURS vérifier le vrai
 * code de sortie, jamais seulement l'affichage.
 *
 * ----------------------------------------------------------------------------
 *  CE QU'ON RETIRE, ET CE QU'ON GARDE PRÉCIEUSEMENT
 * ----------------------------------------------------------------------------
 *
 * On ne retire que les événements au PASSÉ (created, updated, saved…), sur
 * lesquels les observateurs sont accrochés.
 *
 * Surtout PAS withoutEvents() ni flushEventListeners() : le modèle de base
 * (App\Models\Model) génère l'UUID dans l'événement « creating » — au PRÉSENT.
 * Les tuer tous ferait échouer chaque insertion, avec un message qui ne
 * mentionnerait jamais les événements.
 *
 * ----------------------------------------------------------------------------
 *  UN DÉFAUT DE PRODUCTION, PAS SEULEMENT DE TEST
 * ----------------------------------------------------------------------------
 *
 * register_shutdown_function n'a rien à faire dans un observateur Eloquent. Dans
 * un worker de queue (Horizon), le processus vit des heures : la fonction ne se
 * déclenche donc PAS à la fin de chaque job, et le « static $scheduled » persiste
 * d'un job à l'autre — un même achat ne serait planifié qu'une seule fois pour
 * toute la vie du worker. Ces recalculs de hash sont vraisemblablement inopérants
 * côté queue. Ticket à ouvrir ; la bonne primitive est DB::afterCommit.
 *
 * Conséquence assumée : les tests qui utilisent ce trait ne couvrent pas le calcul
 * du hash, qui est la responsabilité des observateurs, pas de store().
 */
trait NeutralizesShutdownObservers
{
    protected function neutralizeShutdownObservers(): void
    {
        $pastEvents = ['created', 'updated', 'saved', 'deleted', 'restored', 'forceDeleted'];

        foreach ([Purchase::class, PurchaseItem::class] as $model) {
            foreach ($pastEvents as $event) {
                Event::forget("eloquent.{$event}: {$model}");
            }
        }
    }
}
