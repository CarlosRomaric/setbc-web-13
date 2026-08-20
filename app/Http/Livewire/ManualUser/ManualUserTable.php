<?php

namespace App\Http\Livewire\ManualUser;

use App\Support\UserManualLibrary;
use Illuminate\Support\Collection;
use Livewire\Component;

/**
 * ============================================================================
 *  LA LISTE DES GUIDES UTILISATEUR (PDF)
 * ============================================================================
 *
 * ⚠️ CE COMPOSANT N'EST PAS UN DataTableComponent, CONTRAIREMENT AUX AUTRES
 * LISTES DE L'APPLICATION (AdgTable, FeeTable…) — ET CE N'EST PAS UN OUBLI.
 *
 * Ce socle-là construit une requête Eloquent : il lui faut une table. Ici, il
 * n'y en a pas. Les guides sont des FICHIERS déposés dans un dossier
 * (UserManualLibrary), et la source de vérité est le dossier lui-même. Un
 * composant Livewire ordinaire, qui lit ce dossier, dit exactement ce qui se
 * passe ; forcer le socle habituel demanderait une table fantôme à tenir
 * synchronisée avec le disque — c'est-à-dire le problème qu'on vient d'enlever.
 *
 * L'ORDRE D'AFFICHAGE EST FIXE : du plus récemment déposé au plus ancien (voir
 * UserManualLibrary). C'est presque toujours la dernière version d'un manuel
 * qu'on vient chercher, et sur une liste de quelques dizaines de lignes
 * entièrement visible, proposer de la retrier apportait un réglage de plus pour
 * un bénéfice que personne n'aurait utilisé.
 *
 * ⚠️ La garde d'accès est ici ET dans le contrôleur : un composant Livewire
 * reçoit ses propres requêtes réseau SANS repasser par la route. Protéger
 * UserManualController ne protège que l'ouverture de la page.
 */
class ManualUserTable extends Component
{
    use AuthorizesManualUser;

    /** Le texte tapé dans la barre de recherche. */
    public string $search = '';

    public function mount(): void
    {
        $this->authorizeViewer();
    }

    /** Les guides à afficher, après recherche. */
    public function getGuidesProperty(): Collection
    {
        // all() rend déjà la liste triée du plus récent au plus ancien : filtrer
        // préserve cet ordre, il n'y a rien à retrier ici.
        $guides = app(UserManualLibrary::class)->all();

        $recherche = trim($this->search);

        if ($recherche === '') {
            return $guides;
        }

        // Insensible à la casse : on retrouve « Délégué » en tapant « délégué ».
        // Chercher sans accent du tout demanderait une translittération — pas
        // nécessaire ici, les noms sont courts et la liste est visible en entier.
        return $guides
            ->filter(fn (array $guide) => mb_stripos($guide['name'], $recherche) !== false)
            ->values();
    }

    public function render()
    {
        // La garde est reposée à CHAQUE rendu, pas seulement au montage : une
        // requête Livewire (une frappe dans la recherche) rappelle render()
        // sans repasser par mount().
        $this->authorizeViewer();

        return view('livewire.manual-user.manual-user-table', [
            'guides' => $this->guides,
        ]);
    }
}
