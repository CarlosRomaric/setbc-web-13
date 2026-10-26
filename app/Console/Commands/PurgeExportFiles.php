<?php

namespace App\Console\Commands;

use App\Models\ExportFile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Efface les exports non livrés dont le délai de conservation est passé : la
 * ligne de export_files ET le classeur sur le disque.
 *
 * ⚠️ LES DEUX, ET DANS CET ORDRE. Le fichier d'abord : si sa suppression
 * échoue, la ligne reste et la commande réessaiera demain. L'inverse laisserait
 * un classeur — avec des noms de producteurs — que plus rien ne référence, et
 * que plus personne ne nettoierait.
 *
 * Planifiée chaque jour dans App\Console\Kernel.
 */
class PurgeExportFiles extends Command
{
    protected $signature = 'export-files:purge';

    protected $description = 'Efface les exports non livrés dont le délai de conservation est dépassé';

    public function handle(): int
    {
        $effaces = 0;

        // lazyById : le parcours ne saute aucune ligne alors qu'on les
        // supprime au fur et à mesure (un parcours par décalage en sauterait).
        ExportFile::query()
            ->where('expires_at', '<=', now())
            ->lazyById(200)
            ->each(function (ExportFile $fichier) use (&$effaces) {
                Storage::disk('local')->delete($fichier->path);
                $fichier->delete();
                $effaces++;
            });

        $this->info("{$effaces} export(s) expiré(s) effacé(s).");

        return 0;
    }
}
