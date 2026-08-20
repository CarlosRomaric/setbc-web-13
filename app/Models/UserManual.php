<?php

namespace App\Models;

use Illuminate\Support\Facades\Storage;

/**
 * ============================================================================
 *  UN GUIDE UTILISATEUR (PDF)
 * ============================================================================
 *
 * Le document lui-même vit sur un disque de stockage ; cette ligne n'en garde
 * que la fiche : titre, description, chemin, nom d'origine, taille, auteur du
 * dépôt. Voir la migration create_user_manuals_table pour le détail.
 *
 * Ce modèle porte les deux gestes qui touchent au FICHIER — le rendre au
 * téléchargement, l'effacer — parce qu'ils doivent rester cohérents avec la
 * ligne. Les laisser dans les composants Livewire les ferait diverger dès le
 * deuxième appelant.
 */
class UserManual extends Model
{
    protected $table = 'user_manuals';

    protected $casts = [
        'file_size' => 'integer',
    ];

    /** Le gestionnaire qui a déposé le document. */
    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** Mémoire du dernier fileExists() de CETTE instance — voir la méthode. */
    private ?bool $fileExistsCache = null;

    /**
     * Le fichier est-il réellement là ?
     *
     * Un PDF peut disparaître du disque sans que la ligne bouge : ménage manuel,
     * restauration partielle, bascule de disque mal préparée. On le vérifie donc
     * avant de proposer un téléchargement, plutôt que de laisser l'utilisateur
     * cliquer sur un lien qui produira une erreur 500.
     *
     * ⚠️ LA RÉPONSE EST RETENUE, ET CE N'EST PAS UNE OPTIMISATION GRATUITE.
     * L'affichage de la liste pose la question DEUX FOIS par ligne (la cellule
     * « Fichier » et les boutons d'action). Sur le disque local, deux appels
     * système de plus ne se voient pas ; le jour où le disque passe sur s3
     * (config/setbc.php), chacun devient une requête HTTP — 20 allers-retours
     * pour afficher une page de 10 lignes. On interroge donc le disque une fois
     * par instance et par affichage.
     *
     * La mémoire ne vit que le temps de l'OBJET PHP : la requête suivante repose
     * la question. Elle ne peut donc pas « figer » un état périmé au-delà d'un
     * affichage. ⚠️ En revanche refresh() ne la vide PAS — il recharge les
     * colonnes, pas les propriétés privées. Un code qui effacerait le fichier
     * par un autre chemin puis rappellerait fileExists() sur la MÊME instance
     * lirait la réponse d'avant ; deleteWithFile(), lui, la vide explicitement.
     */
    public function fileExists(): bool
    {
        if ($this->fileExistsCache === null) {
            $this->fileExistsCache = Storage::disk($this->disk)->exists($this->file_path);
        }

        return $this->fileExistsCache;
    }

    /**
     * Rend le PDF à l'utilisateur, sous son nom d'origine.
     *
     * ⚠️ On lit le disque ENREGISTRÉ SUR LA LIGNE ($this->disk), jamais celui
     * de la configuration du moment. Sinon, le jour où l'on bascule le réglage
     * vers s3, tous les documents déjà déposés deviendraient introuvables.
     */
    public function download()
    {
        return Storage::disk($this->disk)->download($this->file_path, $this->original_name);
    }

    /**
     * Efface la ligne ET le fichier.
     *
     * Dans cet ordre précis : le fichier d'abord, la ligne ensuite. Si l'effacement
     * du fichier échoue, la ligne reste — le document est encore listé, donc encore
     * visible, donc le problème se voit. L'ordre inverse laisserait un PDF orphelin
     * sur le disque, que plus rien ne référencerait et que personne ne retrouverait.
     */
    public function deleteWithFile(): void
    {
        Storage::disk($this->disk)->delete($this->file_path);

        $this->fileExistsCache = null;

        $this->delete();
    }

    /** La taille en unités lisibles : « 1,4 Mo » plutôt que « 1468006 ». */
    public function getReadableSizeAttribute(): string
    {
        $bytes = (int) $this->file_size;

        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1, ',', ' ') . ' Mo';
        }

        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 0, ',', ' ') . ' Ko';
        }

        return $bytes . ' o';
    }
}
