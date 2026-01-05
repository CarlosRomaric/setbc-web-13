<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

return new class extends Migration
{
    public function up()
    {
        // Ajouter des index supplémentaires pour améliorer les performances
        // Vérifier si les index existent déjà avant de les créer
        
        $indexesToCreate = [
            ['table' => 'purchases', 'columns' => ['reference', 'created_at'], 'name' => 'purchases_reference_created_at_index'],
            ['table' => 'purchases', 'columns' => ['status', 'created_at'], 'name' => 'purchases_status_created_at_index'],
            ['table' => 'farmers', 'columns' => ['lastname', 'firstname'], 'name' => 'farmers_lastname_firstname_index'],
            ['table' => 'farmers', 'columns' => ['identifier'], 'name' => 'farmers_identifier_index'],
            ['table' => 'farmers', 'columns' => ['phone', 'lastname'], 'name' => 'farmers_phone_lastname_index'],
            ['table' => 'users', 'columns' => ['lastname', 'firstname'], 'name' => 'users_lastname_firstname_index'],
            ['table' => 'users', 'columns' => ['phone', 'lastname'], 'name' => 'users_phone_lastname_index'],
        ];

        foreach ($indexesToCreate as $index) {
            $table = $index['table'];
            $columns = $index['columns'];
            $name = $index['name'];
            
            // Vérifier si l'index existe déjà
            $indexes = Schema::getConnection()->getDoctrineSchemaManager()->listTableIndexes($table);
            
            if (!array_key_exists($name, $indexes)) {
                Schema::table($table, function (Blueprint $table) use ($columns, $name) {
                    $table->index($columns, $name);
                });
            }
        }
    }

    public function down()
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->dropIndexIfExists('purchases_reference_created_at_index');
            $table->dropIndexIfExists('purchases_status_created_at_index');
        });

        Schema::table('farmers', function (Blueprint $table) {
            $table->dropIndexIfExists('farmers_lastname_firstname_index');
            $table->dropIndexIfExists('farmers_identifier_index');
            $table->dropIndexIfExists('farmers_phone_lastname_index');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndexIfExists('users_lastname_firstname_index');
            $table->dropIndexIfExists('users_phone_lastname_index');
        });
    }
};