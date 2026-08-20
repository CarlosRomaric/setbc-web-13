<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * ============================================================================
 *  LES GUIDES UTILISATEUR : UN DOSSIER, PAS UNE TABLE
 * ============================================================================
 *
 * Les manuels PDF sont simplement DÉPOSÉS DANS UN DOSSIER sur le serveur
 * (public/guides par défaut), par SFTP ou au déploiement. Il n'y a ni table, ni
 * formulaire d'envoi, ni base de données à tenir à jour : le dossier EST la
 * liste. Déposer un fichier le publie, le retirer le dépublie.
 *
 * POURQUOI CE CHOIX. Ces documents pèsent plusieurs mégaoctets. Les faire
 * passer par le navigateur imposait de relever les plafonds d'envoi de PHP et
 * du serveur web sur chaque environnement — une intervention technique, à
 * refaire à chaque nouveau serveur, pour un contenu qui change deux fois par an.
 * Le dépôt direct supprime le problème au lieu de le contourner.
 *
 * ⚠️ LE DOSSIER EST DANS LA RACINE WEB, DONC LES PDF SONT PUBLICS.
 *
 * C'est un choix assumé, pas un oubli. Le navigateur va droit au fichier sans
 * passer par l'application : quelqu'un qui connaît l'adresse le télécharge
 * SANS ÊTRE CONNECTÉ. La permission MANUEL UTILISATEUR CONSULTATION masque donc
 * le LIEN, pas le document.
 *
 * Conséquence concrète, à retenir avant d'y déposer quoi que ce soit : ce
 * dossier convient à de la documentation destinée à être largement diffusée. Il
 * ne convient PAS à un document qui ne devrait être lu que par certains rôles.
 * Un tel document demanderait un dossier privé (hors racine web) et une route
 * qui vérifie le droit à chaque appel.
 *
 * ----------------------------------------------------------------------------
 *  LE NOM DU FICHIER EST LE TITRE
 * ----------------------------------------------------------------------------
 *
 * Sans table, il n'y a pas de champ « titre » à saisir : c'est le nom du fichier
 * qui s'affiche à l'écran. « Manuel du délégué - v3.pdf » se lit très bien ;
 * « MAN_DEL_V3_FINAL2.pdf » beaucoup moins. Autant le savoir au moment de
 * nommer le fichier — c'est la seule chose que l'utilisateur verra.
 */
class UserManualLibrary
{
    /**
     * Les guides disponibles, du plus récent au plus ancien.
     *
     * @return Collection<int, array{name: string, file: string, url: string, size: int, readable_size: string, modified_at: \Illuminate\Support\Carbon}>
     */
    public function all(): Collection
    {
        $directory = $this->directoryPath();

        // Le dossier peut ne pas exister : au premier déploiement, ou si
        // personne n'a encore rien déposé. Ce n'est pas une erreur, c'est une
        // liste vide — et l'écran le dit à sa façon.
        if (! is_dir($directory)) {
            return collect();
        }

        // On ne liste QUE les PDF, insensible à la casse (« .PDF » arrive plus
        // souvent qu'on ne croit, selon l'outil qui a produit le fichier). Tout
        // le reste — un .DS_Store, un fichier temporaire, un dossier — est
        // ignoré plutôt que proposé au téléchargement.
        $files = glob($directory . DIRECTORY_SEPARATOR . '*.[pP][dD][fF]') ?: [];

        return collect($files)
            ->filter(fn (string $path) => is_file($path))
            ->map(fn (string $path) => $this->describe($path))
            // Le plus récent en tête : c'est presque toujours la dernière
            // version d'un manuel, celle qu'on cherche.
            ->sortByDesc('modified_at')
            ->values();
    }

    /**
     * Le chemin ABSOLU du dossier des guides.
     *
     * Le réglage est un chemin RELATIF à la racine publique (« guides »), pas un
     * chemin absolu : on ne veut pas qu'une faute de frappe dans un .env fasse
     * lister un dossier système.
     */
    public function directoryPath(): string
    {
        return public_path($this->directoryName());
    }

    /** Le nom du dossier, tel qu'il apparaît aussi dans les URL. */
    public function directoryName(): string
    {
        return trim((string) config('setbc.user_manuals.directory'), '/\\');
    }

    /** Y a-t-il au moins un guide ? */
    public function isEmpty(): bool
    {
        return $this->all()->isEmpty();
    }

    /** La fiche d'un fichier : ce que l'écran a besoin d'afficher. */
    private function describe(string $path): array
    {
        $file = basename($path);
        $size = (int) @filesize($path);

        return [
            // Le nom sans l'extension : c'est le titre affiché.
            'name' => pathinfo($file, PATHINFO_FILENAME),
            'file' => $file,

            /**
             * ⚠️ rawurlencode SUR LE NOM DE FICHIER, ET C'EST INDISPENSABLE.
             *
             * Les guides portent des noms lisibles, donc avec des espaces et des
             * accents : « Manuel du délégué - v3.pdf ». Tel quel dans un href,
             * l'espace coupe l'URL et le lien tombe en 404. Encodé, il passe.
             *
             * On encode le NOM seulement, pas le chemin : rawurlencode
             * transformerait aussi les « / », et l'URL ne pointerait plus nulle
             * part.
             */
            'url' => asset($this->directoryName() . '/' . rawurlencode($file)),

            'size' => $size,
            'readable_size' => $this->readableSize($size),
            'modified_at' => \Illuminate\Support\Carbon::createFromTimestamp((int) @filemtime($path)),
        ];
    }

    /** La taille en unités lisibles : « 1,4 Mo » plutôt que « 1468006 ». */
    private function readableSize(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1, ',', ' ') . ' Mo';
        }

        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 0, ',', ' ') . ' Ko';
        }

        return $bytes . ' o';
    }
}
