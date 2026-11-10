<?php

namespace App\Actions;

use App\Models\Farmer;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Fabrique le fichier zip des numéros de TOUS les producteurs de la plateforme,
 * que les TPE téléchargent (GET /api/v1/farmers/phones/archive) puis dézippent.
 *
 * CONTENU — le zip contient un seul fichier, « farmer-phones.json » : un tableau
 * JSON de numéros, sans doublon et triés, par exemple ["0101000001","0707000002"].
 * Uniquement les numéros (pas de nom, pas de matricule). Les fiches bloquées
 * (numéro préfixé « 99 », voir FarmerController::cards) et les fiches sans
 * numéro sont exclues.
 *
 * POURQUOI UN FICHIER PRÉPARÉ À L'AVANCE — des centaines de TPE se synchronisent.
 * Si chacun déclenchait la lecture de toute la table farmers, la base serait
 * sollicitée des centaines de fois pour produire le même fichier. On le fabrique
 * donc une fois (commande « zip:farmer-phones », planifiée), et l'API ne fait que
 * servir le fichier déjà prêt — comme les zips de producteurs par DR.
 *
 * MÉMOIRE CONSTANTE — les numéros sont lus par paquets (« WHERE phone > dernier
 * numéro lu ») et écrits au fil de l'eau dans un fichier temporaire : on ne garde
 * jamais toute la liste en mémoire, quel que soit le nombre de producteurs.
 *
 * FICHIERS VERSIONNÉS — chaque génération écrit un NOUVEAU fichier, nommé
 * d'après sa date (farmer-phones-20261110-150000-123-a1b2c3.zip), et l'API sert
 * le plus récent (latestPath). On n'écrase donc jamais un fichier existant :
 *  - sous Windows, remplacer un fichier qu'un TPE est en train de télécharger
 *    échoue (« Accès refusé ») — constaté en recette le 2026-11-10 ; écrire sous
 *    un nom neuf ne bute jamais sur un fichier ouvert ;
 *  - deux générations simultanées n'écrivent jamais dans le même fichier.
 * Le zip est d'abord écrit sous un nom « .tmp » (ignoré par l'API), puis renommé :
 * l'API ne voit jamais un fichier à moitié écrit.
 * Les anciennes versions sont supprimées ensuite, sauf l'avant-dernière (un TPE
 * a pu lire son nom juste avant la nouvelle génération). Sous Windows, un fichier
 * en cours de téléchargement n'est réellement effacé qu'à la fin de celui-ci :
 * voir versions() pour la façon dont on l'ignore d'ici là.
 */
final class BuildFarmerPhonesZip
{
    /** Dossier des zips sur le disque « local » (storage/app). */
    public const DIRECTORY = 'zip-files/farmer-phones';

    /** Nom du fichier JSON une fois le zip décompressé sur le TPE. */
    public const JSON_NAME = 'farmer-phones.json';

    /** Nombre de versions conservées : la nouvelle et la précédente. */
    private const KEEP = 2;

    /**
     * Forme exacte d'un nom de version. Le nom commence par la date (UTC, à la
     * milliseconde) : trier les noms par ordre alphabétique les trie par date.
     */
    private const VERSION_PATTERN = '/^farmer-phones-\d{8}-\d{6}-\d{3}-[0-9a-f]{6}\.zip$/';

    /** Nombre de numéros lus par requête. */
    private const CHUNK = 5000;

    /**
     * Chemin (relatif au disque « local ») de la version la plus récente,
     * ou null si aucune génération n'a encore eu lieu sur ce serveur.
     */
    public static function latestPath(): ?string
    {
        $versions = self::versions();

        return $versions === [] ? null : end($versions);
    }

    /**
     * @return int le nombre de numéros écrits dans le fichier
     */
    public function run(): int
    {
        $disk = Storage::disk('local');
        $disk->makeDirectory(self::DIRECTORY);

        $name = sprintf(
            'farmer-phones-%s-%s.zip',
            now()->utc()->format('Ymd-His-v'),
            bin2hex(random_bytes(3)) // départage deux générations de la même milliseconde
        );
        $zipPath = $disk->path(self::DIRECTORY . '/' . $name);
        // Même dossier que le zip final : le renommage reste atomique
        // (un rename entre deux disques différents ne l'est pas).
        $tmpZipPath = $zipPath . '.tmp';
        $tmpJsonPath = tempnam(sys_get_temp_dir(), 'setbc_phones_');

        try {
            $count = $this->writeJson($tmpJsonPath);

            $zip = new ZipArchive();
            if ($zip->open($tmpZipPath, ZipArchive::CREATE) !== true) {
                throw new RuntimeException("Impossible de créer le zip {$tmpZipPath}.");
            }
            $zip->addFile($tmpJsonPath, self::JSON_NAME);
            $zip->close(); // c'est ici que le zip est réellement écrit sur le disque

            // Le nom final n'existe pas encore : ce rename ne peut pas buter sur
            // un fichier ouvert par un téléchargement.
            if (!rename($tmpZipPath, $zipPath)) {
                throw new RuntimeException("Impossible de publier {$zipPath}.");
            }
        } finally {
            @unlink($tmpJsonPath);
            @unlink($tmpZipPath);
        }

        $this->deleteOldVersions();

        return $count;
    }

    /**
     * Noms de versions LISIBLES (chemins relatifs), du plus ancien au plus récent.
     *
     * ⚠️ scandir() et non Storage::files() — recette du 2026-11-10. Sous Windows,
     * un fichier supprimé pendant qu'un TPE le télécharge reste visible dans le
     * dossier jusqu'à la fin du téléchargement (« suppression en attente »), mais
     * on ne peut plus lire ses informations. Storage::files() les lit pour chaque
     * fichier et levait alors une exception : l'API répondait 500 à TOUS les TPE et
     * la régénération plantait, tant que ce téléchargement durait. scandir() ne
     * lit que les noms ; is_file() écarte ensuite les fichiers en cours de
     * suppression (il renvoie simplement false, sans exception).
     */
    private static function versions(): array
    {
        $dir = Storage::disk('local')->path(self::DIRECTORY);
        $names = is_dir($dir) ? (scandir($dir) ?: []) : [];

        $versions = [];
        foreach ($names as $name) {
            if (preg_match(self::VERSION_PATTERN, $name) === 1 && is_file($dir . '/' . $name)) {
                $versions[] = self::DIRECTORY . '/' . $name;
            }
        }
        sort($versions, SORT_STRING);

        return $versions;
    }

    private function deleteOldVersions(): void
    {
        $disk = Storage::disk('local');

        foreach (array_slice(self::versions(), 0, -self::KEEP) as $old) {
            // Sous Windows, un fichier en cours de téléchargement n'est réellement
            // effacé qu'à la fin du téléchargement ; versions() l'ignore d'ici là.
            @unlink($disk->path($old));
        }

        // Fichiers « .tmp » laissés par une génération interrompue (process tué,
        // serveur redémarré) : l'API les ignore, mais ils s'accumuleraient. Une
        // génération dure quelques secondes ; au-delà d'une heure, c'est un reste.
        $dir = $disk->path(self::DIRECTORY);
        foreach (glob($dir . '/farmer-phones-*.zip.tmp') ?: [] as $tmp) {
            $modifie = @filemtime($tmp); // false si le fichier vient de disparaître
            if ($modifie !== false && $modifie < time() - 3600) {
                @unlink($tmp);
            }
        }
    }

    /** Écrit le tableau JSON des numéros dans $path et renvoie leur nombre. */
    private function writeJson(string $path): int
    {
        $handle = fopen($path, 'w');
        fwrite($handle, '[');

        $count = 0;
        $last = '';
        do {
            $phones = Farmer::query()
                ->toBase() // une seule colonne : inutile de construire des modèles
                ->select('phone')
                ->distinct()
                // « > dernier numéro lu » exclut aussi les numéros vides ('' < tout numéro).
                ->where('phone', '>', $last)
                // NOT LIKE plutôt que substring() : utilise l'index sur phone, et
                // fonctionne pareil sur MySQL (local) et SQL Server (QA/PROD).
                ->where('phone', 'not like', '99%')
                ->orderBy('phone')
                ->limit(self::CHUNK)
                ->pluck('phone');

            foreach ($phones as $phone) {
                fwrite($handle, ($count > 0 ? ',' : '') . json_encode($phone));
                $count++;
            }
            $last = (string) $phones->last();
        } while ($phones->count() === self::CHUNK);

        fwrite($handle, ']');
        fclose($handle);

        return $count;
    }
}
