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
 * REMPLACEMENT ATOMIQUE — le zip est d'abord écrit sous un nom temporaire, puis
 * renommé d'un coup. Un TPE qui télécharge pendant la génération reçoit donc
 * l'ancien fichier complet, jamais un fichier à moitié écrit.
 */
final class BuildFarmerPhonesZip
{
    /** Emplacement du zip sur le disque « local » (storage/app). */
    public const ZIP_PATH = 'zip-files/farmer-phones/farmer-phones.zip';

    /** Nom du fichier JSON une fois le zip décompressé sur le TPE. */
    public const JSON_NAME = 'farmer-phones.json';

    /** Nombre de numéros lus par requête. */
    private const CHUNK = 5000;

    /**
     * @return int le nombre de numéros écrits dans le fichier
     */
    public function run(): int
    {
        $disk = Storage::disk('local');
        $disk->makeDirectory(dirname(self::ZIP_PATH));

        $zipPath = $disk->path(self::ZIP_PATH);
        // Même dossier que le zip final : le renommage final reste atomique
        // (un rename entre deux disques différents ne l'est pas).
        $tmpZipPath = $zipPath . '.tmp';
        $tmpJsonPath = tempnam(sys_get_temp_dir(), 'setbc_phones_');

        try {
            $count = $this->writeJson($tmpJsonPath);

            @unlink($tmpZipPath); // reste éventuel d'une génération interrompue
            $zip = new ZipArchive();
            if ($zip->open($tmpZipPath, ZipArchive::CREATE) !== true) {
                throw new RuntimeException("Impossible de créer le zip {$tmpZipPath}.");
            }
            $zip->addFile($tmpJsonPath, self::JSON_NAME);
            $zip->close(); // c'est ici que le zip est réellement écrit sur le disque

            if (!rename($tmpZipPath, $zipPath)) {
                throw new RuntimeException("Impossible de remplacer {$zipPath}.");
            }

            return $count;
        } finally {
            @unlink($tmpJsonPath);
            @unlink($tmpZipPath);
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
