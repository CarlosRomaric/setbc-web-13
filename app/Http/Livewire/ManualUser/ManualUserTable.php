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
 * Le tri et la recherche se font donc en PHP, sur la liste des fichiers. C'est
 * assumé : on parle de quelques dizaines de manuels au plus, pas de dizaines de
 * milliers de lignes. Le jour où ce dossier en contiendrait des milliers, la
 * question à se poser ne serait pas « comment optimiser ce tri » mais « pourquoi
 * y a-t-il des milliers de manuels ».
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

    /** Le critère de tri : 'date' (par défaut) ou 'name'. */
    public string $sort = 'date';

    public function mount(): void
    {
        $this->authorizeViewer();
    }

    /**
     * Basculer le tri.
     *
     * Deux critères seulement, et une liste blanche : « sort » arrive du
     * navigateur, donc de l'extérieur. Sans ce filtre, une valeur fabriquée
     * traverserait jusqu'au tri.
     */
    public function sortBy(string $critere): void
    {
        $this->sort = in_array($critere, ['date', 'name'], true) ? $critere : 'date';
    }

    /** Les guides à afficher, après recherche et tri. */
    public function getGuidesProperty(): Collection
    {
        $guides = app(UserManualLibrary::class)->all();

        $recherche = trim($this->search);

        if ($recherche !== '') {
            // Insensible à la casse ET aux accents laissés de côté : on compare
            // en minuscules, ce qui suffit pour retrouver « délégué » en tapant
            // « délégué » ou « Délégué ». Chercher sans accent du tout
            // demanderait une translittération — pas nécessaire ici, les noms
            // de fichiers sont courts et la liste est visible en entier.
            $guides = $guides->filter(
                fn (array $guide) => mb_stripos($guide['name'], $recherche) !== false
            );
        }

        return $this->sort === 'name'
            ? $guides->sortBy(fn (array $g) => mb_strtolower($g['name']))->values()
            : $guides->sortByDesc('modified_at')->values();
    }

    public function render()
    {
        // La garde est reposée à CHAQUE rendu, pas seulement au montage : une
        // requête Livewire (frappe dans la recherche, clic sur un en-tête)
        // rappelle render() sans repasser par mount().
        $this->authorizeViewer();

        return view('livewire.manual-user.manual-user-table', [
            'guides' => $this->guides,
        ]);
    }
}
