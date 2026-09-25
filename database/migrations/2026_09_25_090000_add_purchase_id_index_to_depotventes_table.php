<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  L'INDEX QUI MANQUAIT SUR depotventes.purchase_id
 * ============================================================================
 *
 * La table `depotventes` ne portait AUCUN index en dehors de sa clé primaire :
 * la migration de création déclare `purchase_id` sans contrainte de clé
 * étrangère, donc sans index implicite.
 *
 * ⚠️ TOUTES LES QUESTIONS POSÉES À CETTE TABLE PARTENT DE `purchase_id`. La
 * carte « Dépôt-vente (Non réglé) » du tableau de bord, la liste des
 * dépôts-vente à régler, la colonne d'échéance de l'écran des achats, la
 * relance par courriel : chacune demande « cet achat a-t-il un dépôt-vente ? ».
 * Sans index, chaque réponse coûte un balayage complet de la table.
 *
 * Cela devient déterminant maintenant que la carte du tableau de bord porte sur
 * TOUTES les campagnes et non plus sur la seule campagne en cours : son
 * EXISTS est le prédicat le plus sélectif de la requête, et c'est lui qui doit
 * être instantané.
 *
 * ⚠️ AUCUNE DONNÉE N'EST TOUCHÉE. Un index ne change aucun chiffre affiché : il
 * ne change que le temps mis à l'obtenir. Cette migration est donc sûre à
 * rejouer, et réversible sans perte.
 */
class AddPurchaseIdIndexToDepotventesTable extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('depotventes')) {
            return;
        }

        // ⚠️ Le garde n'est pas décoratif : la table existe déjà en QA et en
        // production, où un index homonyme a pu être posé à la main.
        if ($this->indexExiste('idx_depotventes_purchase_id')) {
            return;
        }

        Schema::table('depotventes', function (Blueprint $table) {
            $table->index('purchase_id', 'idx_depotventes_purchase_id');
        });
    }

    public function down()
    {
        if (! Schema::hasTable('depotventes')) {
            return;
        }

        if (! $this->indexExiste('idx_depotventes_purchase_id')) {
            return;
        }

        Schema::table('depotventes', function (Blueprint $table) {
            $table->dropIndex('idx_depotventes_purchase_id');
        });
    }

    /**
     * ⚠️ LE CATALOGUE DIFFÈRE ENTRE LES DEUX MOTEURS. Le poste de développement
     * tourne sur MySQL, QA et la production sur SQL Server : on interroge donc
     * la table d'information commune aux deux (information_schema), plutôt qu'un
     * « SHOW INDEX » qui n'existe pas côté SQL Server.
     */
    private function indexExiste(string $nom): bool
    {
        $connexion = Schema::getConnection();

        try {
            $lignes = $connexion->select(
                'SELECT 1 FROM information_schema.statistics
                 WHERE table_schema = DATABASE()
                   AND table_name = ?
                   AND index_name = ?',
                ['depotventes', $nom]
            );

            return ! empty($lignes);
        } catch (\Throwable $e) {
            // SQL Server n'expose pas les index dans information_schema.statistics.
            try {
                $lignes = $connexion->select(
                    'SELECT 1 FROM sys.indexes
                     WHERE name = ? AND object_id = OBJECT_ID(?)',
                    [$nom, 'depotventes']
                );

                return ! empty($lignes);
            } catch (\Throwable $e2) {
                // Aucun catalogue lisible : on laisse la création tenter sa chance
                // plutôt que de sauter l'index en silence.
                return false;
            }
        }
    }
}
