<?php

namespace Tests\Feature\Chargement;

use App\Http\Livewire\Chargement\ChargementTable;
use ReflectionClass;
use Tests\TestCase;

/**
 * ============================================================================
 *  L'ÉCRAN DES CHARGEMENTS N'EFFACE RIEN EN MASSE
 * ============================================================================
 *
 * Ce fichier garde une SUPPRESSION : celle de destroySelected(), et celle du
 * nom de table recopié qui l'accompagnait. Un test qui vérifie une absence a
 * mauvaise réputation — il paraît vide. Celui-ci ne l'est pas, parce que ce
 * qu'il empêche de revenir est arrivé pour de bon.
 *
 * ----------------------------------------------------------------------------
 *  CE QUI ÉTAIT LÀ
 * ----------------------------------------------------------------------------
 *
 * Le composant portait :
 *
 *      protected string $tableName = 'lots';
 *      ...
 *      DB::table($this->tableName)->whereIn('id', $this->selectedKeys())->delete();
 *
 * Deux erreurs superposées, et c'est leur superposition qui rend l'ensemble
 * dangereux :
 *
 * 1. « tableName » N'EST PAS UN NOM DE TABLE. Dans le socle rappasoft, cette
 *    propriété ne sert qu'à PRÉFIXER les préférences d'écran mises en session
 *    (lignes par page, colonnes affichées). Elle ne désigne rien en base. Le
 *    code la lisait pourtant comme une table.
 *
 * 2. LA VALEUR ÉTAIT CELLE D'UN AUTRE ÉCRAN. « lots », c'est la table des
 *    SCELLÉS — le composant entier avait été recopié depuis l'écran des lots.
 *    La suppression de masse de l'écran des chargements visait donc les
 *    scellés, avec des identifiants de chargements.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ « AUCUN BOUTON NE L'APPELLE » N'EST PAS UNE PROTECTION
 * ----------------------------------------------------------------------------
 *
 * La liste des actions groupées est vide, et aucune vue n'appelle cette
 * méthode : on pouvait croire le code inerte. Il ne l'était pas. Toute méthode
 * PUBLIQUE d'un composant Livewire est appelable depuis le navigateur, par une
 * requête forgée à la main — c'est le fonctionnement normal du framework, pas
 * une faille. Et il n'y avait ici AUCUN contrôle de permission.
 *
 * Le même défaut avait été retiré de l'écran des achats pour cette raison.
 */
class ChargementTableMassDeleteTest extends TestCase
{
    /**
     * Aucune suppression de masse n'est exposée par cet écran.
     *
     * Si quelqu'un recopie de nouveau un composant voisin — c'est exactement
     * ainsi que celui-ci est né — ce test le dit tout de suite, au lieu de
     * laisser une méthode de suppression sans garde revenir en silence.
     */
    public function test_l_ecran_n_expose_aucune_suppression_de_masse(): void
    {
        $this->assertFalse(
            method_exists(ChargementTable::class, 'destroySelected'),
            'destroySelected() est de retour sur ChargementTable. Toute méthode publique d’un '
            . 'composant Livewire est appelable depuis le navigateur : une suppression de masse '
            . 'sans contrôle de permission ne doit pas exister ici.'
        );
    }

    /**
     * Le préfixe des préférences d'écran désigne bien CET écran.
     *
     * Ce n'est pas de la cosmétique : tant que la valeur était « lots », trois
     * écrans de la famille chargement partageaient les mêmes préférences en
     * session (lignes par page, colonnes affichées) et se marchaient dessus.
     * Et surtout, c'est cette valeur empruntée qui rendait la suppression de
     * masse capable de viser une autre table que la sienne.
     */
    public function test_le_prefixe_des_preferences_ne_designe_plus_les_lots(): void
    {
        $propriete = (new ReflectionClass(ChargementTable::class))->getProperty('tableName');
        $propriete->setAccessible(true);

        $valeur = $propriete->getValue(new ChargementTable());

        $this->assertNotSame(
            'lots',
            $valeur,
            "Le préfixe des préférences vaut de nouveau « lots », celui de l'écran des SCELLÉS. "
            . "C'est la marque d'un composant recopié sans être relu."
        );

        $this->assertSame('chargements', $valeur);
    }
}
