<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // Créer un index fulltext pour les colonnes les plus utilisées dans les recherches
        try {
            DB::statement('ALTER TABLE purchases ADD FULLTEXT(reference, type, origin, status, certifications)');
        } catch (Exception $e) {
            // L'index fulltext n'est pas supporté par tous les moteurs de stockage
            // On continue sans erreur critique
            echo "Fulltext index not supported: " . $e->getMessage() . "\n";
        }
        
        // Pour MySQL avec InnoDB, on peut utiliser des index composés pour améliorer les performances
        // Les index ont déjà été créés dans la migration précédente
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        try {
            DB::statement('ALTER TABLE purchases DROP INDEX IF EXISTS reference');
        } catch (Exception $e) {
            // L'index fulltext n'est pas supporté par tous les moteurs de stockage
            // On continue sans erreur critique
            echo "Fulltext index removal not supported: " . $e->getMessage() . "\n";
        }
    }
};