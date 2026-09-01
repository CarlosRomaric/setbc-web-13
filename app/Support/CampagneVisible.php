<?php

namespace App\Support;

use App\Models\Speculation;
use App\Models\Year;
use App\Services\Cooperative\CooperativeNonAgreee;

/**
 * ============================================================================
 *  QUELLE CAMPAGNE CE COMPTE A-T-IL LE DROIT DE VOIR ?
 * ============================================================================
 *
 * Pour presque tout le monde, la réponse est « la campagne en cours », et ce
 * fichier ne fait rien : Year::enCours() reste, au caractère près, le
 * « where('state', 1) » qu'il remplace.
 *
 * L'exception est la coopérative fermée faute d'agrément du Conseil. Ses
 * gérants ont de nouveau accès au site (voir CooperativeNonAgreee), mais leur
 * back-office ne doit PAS afficher la campagne en cours : ils n'y achètent
 * rien, et des tuiles à zéro sur une campagne à laquelle ils ne participent pas
 * ne racontent qu'une chose fausse — que leur activité s'est effondrée.
 *
 * On leur montre donc la campagne PRÉCÉDENTE : celle qu'ils viennent de vivre,
 * dont les chiffres sont les leurs, et qu'ils ont de bonnes raisons de venir
 * consulter (soldes, achats, planteurs, chargements de fin de campagne).
 *
 * ----------------------------------------------------------------------------
 *  « PRÉCÉDENTE » = LA PLUS RÉCENTE QUI N'EST PLUS EN COURS, PAR SPÉCULATION
 * ----------------------------------------------------------------------------
 *
 * Par spéculation, parce que cacao et café n'ouvrent ni ne ferment ensemble :
 * une seule « campagne précédente » globale afficherait des chiffres cacao sous
 * un sélecteur réglé sur café.
 *
 * ⚠️ Le tri porte sur `years.year_start_at`, qui est une COLONNE TEXTE. Il se
 * trouve que ses valeurs sont écrites en ISO (« 2025-09-01 »), format dans
 * lequel l'ordre alphabétique et l'ordre chronologique coïncident. C'est ce qui
 * rend ce tri correct — et ce qui le rendrait faux le jour où une ligne serait
 * saisie autrement. La colonne `years.year`, elle, est déjà dans ce cas :
 * certaines lignes portent « 2026 », d'autres « 2025-04-02 ». Ne pas trier
 * dessus.
 *
 * `id` en second critère : deux campagnes peuvent partager une date de début
 * (la principale et l'intermédiaire 2025-2026 en sont un cas), et sans ce
 * départage l'ordre serait celui du moteur — donc différent entre le MySQL du
 * poste de développement et le SQL Server de production.
 */
final class CampagneVisible
{
    /**
     * ⚠️ CETTE CLASSE EST UN SINGLETON DU CONTENEUR, ET NON UN PORTEUR D'ÉTAT
     *  STATIQUE. La distinction n'est pas académique.
     *
     * Le calcul mérite d'être mémorisé : le tableau de bord pose la question une
     * fois par tuile. Mais un « private static $memo » vivrait aussi longtemps
     * que le PROCESSUS. En web classique la nuance est invisible — un processus,
     * une requête — mais elle éclate partout ailleurs : dans un worker de file
     * d'attente, dans la suite de tests, un jour sous Octane. La liste calculée
     * pour un utilisateur servirait au suivant, et une ouverture de campagne ne
     * serait jamais vue.
     *
     * Rangée dans le conteneur, la mémoire est jetée en même temps que
     * l'application : à chaque requête, à chaque test. Les méthodes statiques
     * ci-dessous ne sont qu'une façade — elles vont chercher l'instance, elles
     * ne gardent rien.
     */
    /** @var array<int, string>|null */
    private $memo = null;

    /**
     * Faut-il, pour l'utilisateur courant, remplacer la campagne en cours par
     * la précédente ?
     */
    public static function replier(): bool
    {
        return app(CooperativeNonAgreee::class)->pourSessionWeb();
    }

    /**
     * Les identifiants des campagnes précédentes, une par spéculation.
     *
     * @return array<int, string>
     */
    public static function idsPrecedentes(): array
    {
        return app(self::class)->calculerIdsPrecedentes();
    }

    /**
     * Applique la règle à une requête qui a JOINT la table `years`.
     *
     * Year::enCours() ne sert que sur le modèle. Le tableau de bord, lui,
     * compte des sacs et des achats en passant par le constructeur de requêtes
     * brut (DB::table('purchases')->join('years', ...)), où la contrainte
     * s'écrit « years.state = 1 ». C'est la MÊME règle, et elle doit se replier
     * de la même façon : sans cela, les tuiles compteraient la campagne en
     * cours pendant que le reste de la page affiche la précédente.
     *
     * @param  \Illuminate\Database\Query\Builder|\Illuminate\Database\Eloquent\Builder  $query
     * @param  string  $table  L'alias sous lequel `years` a été jointe.
     * @return mixed  La même requête, pour rester chaînable.
     */
    public static function contraindre($query, string $table = 'years')
    {
        if (self::replier()) {
            return $query->whereIn($table . '.id', self::idsPrecedentes());
        }

        return $query->where($table . '.state', 1);
    }

    /**
     * Peut renvoyer un tableau vide sur une base neuve, sans campagne close.
     * Les appelants traversent alors un « whereIn('id', []) » : des chiffres à
     * zéro, ce qui est la lecture honnête de « aucune campagne à montrer ».
     *
     * @return array<int, string>
     */
    private function calculerIdsPrecedentes(): array
    {
        if ($this->memo !== null) {
            return $this->memo;
        }

        $ids = [];

        foreach (Speculation::query()->pluck('id') as $speculationId) {
            $id = Year::query()
                ->where('speculation_id', $speculationId)
                ->where('state', '!=', 1)
                ->orderByDesc('year_start_at')
                ->orderByDesc('id')
                ->value('id');

            if ($id !== null) {
                $ids[] = (string) $id;
            }
        }

        return $this->memo = $ids;
    }
}
