<?php

namespace App\Support;

use App\Models\Speculation;
use App\Models\Year;
use Illuminate\Database\Eloquent\Collection;

/**
 * ============================================================================
 *  LE FILTRE « SÉLECTIONNER LE PRODUIT » — UNE SEULE DÉFINITION
 * ============================================================================
 *
 * Le tableau de bord porte un sélecteur de SPÉCULATION (cacao, café, ou
 * « tout »). Son choix est rangé en session sous « speculation_id », et chaque
 * chiffre affiché doit s'y conformer — sinon deux blocs de la même page
 * répondent à des questions différentes sans que rien ne le signale.
 *
 * ----------------------------------------------------------------------------
 *  TROIS VALEURS POSSIBLES, ET ELLES NE SE TRAITENT PAS PAREIL
 * ----------------------------------------------------------------------------
 *
 *   un identifiant  -> filtrer sur cette spéculation
 *   « tout »        -> NE PAS filtrer (toutes les spéculations)
 *   null            -> personne n'a encore touché au sélecteur
 *
 * ⚠️ LE CAS null EST LE PLUS PIÉGEUX. On pourrait croire qu'« aucun choix »
 * signifie « tout ». C'est faux : le sélecteur du menu affiche la PREMIÈRE
 * spéculation comme sélectionnée tant que la session est vide (voir
 * backend/layouts/app.blade.php, la condition « !session()->has(...) &&
 * $loop->first »). Répondre « tout » afficherait donc des chiffres qui ne
 * correspondent pas au produit affiché juste au-dessus d'eux. null vaut donc
 * « la première spéculation », pas « toutes ».
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI CETTE CLASSE EXISTE
 * ----------------------------------------------------------------------------
 *
 * Cette règle était écrite en privé dans StatsService, qui alimente les tuiles
 * du tableau de bord. Le graphe « Évolution des types d'Achats », lui, ne la
 * connaissait pas : il additionnait TOUTES les campagnes actives quel que soit
 * le produit sélectionné. La page affichait donc « Cacao » en tête et un graphe
 * cacao + café en dessous.
 *
 * Recopier les dix lignes dans le graphe aurait réglé le symptôme et préparé le
 * suivant : deux copies d'une règle subtile finissent toujours par diverger, et
 * c'est celle qu'on oublie de mettre à jour qui ment. D'où cette classe, dont
 * StatsService et le graphe se servent tous les deux.
 */
class SpeculationScope
{
    /** La valeur que porte l'option « TOUT » du sélecteur. */
    public const ALL = 'tout';

    /** La clé sous laquelle le choix est rangé en session. */
    public const SESSION_KEY = 'speculation_id';

    /** Le choix courant, tel qu'il est en session (identifiant, 'tout', ou null). */
    public static function fromSession()
    {
        return session()->get(self::SESSION_KEY);
    }

    /**
     * La spéculation EFFECTIVE : « null » devient la première spéculation.
     *
     * Voir l'en-tête pour le pourquoi. « tout » traverse tel quel : c'est une
     * valeur légitime, pas une absence de valeur.
     */
    public static function resolve($speculationId)
    {
        return is_null($speculationId) ? Speculation::first()->id : $speculationId;
    }

    /**
     * Les campagnes en cours (state = 1) dans le périmètre demandé.
     *
     * ⚠️ ORDONNÉES, ET CE N'EST PAS COSMÉTIQUE. Sans « orderBy », l'ordre est
     * celui que renvoie le moteur, et il n'est garanti par rien. Le projet
     * tourne sur MySQL en local et SQL Server en QA/PROD : un appelant qui
     * prendrait la première campagne de cette liste pour l'afficher pourrait
     * donc voir une campagne différente d'un environnement à l'autre, sans
     * qu'aucune donnée n'ait changé.
     */
    public static function activeYears($speculationId): Collection
    {
        $speculationId = self::resolve($speculationId);

        return Year::where('state', 1)
            ->when($speculationId !== self::ALL, function ($query) use ($speculationId) {
                $query->where('speculation_id', $speculationId);
            })
            ->orderBy('year_start_at')
            ->orderBy('id')
            ->get();
    }

    /** Les identifiants de ces campagnes. */
    public static function activeYearIds($speculationId): array
    {
        return self::activeYears($speculationId)->pluck('id')->all();
    }
}
