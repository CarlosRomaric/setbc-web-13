<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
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
        // Ajouter des indexes sur la table purchases pour améliorer les performances
        Schema::table('purchases', function (Blueprint $table) {
            // Index sur les colonnes fréquemment utilisées dans les WHERE
            $table->index(['year_id'], 'purchases_year_id_index');
            $table->index(['user_id'], 'purchases_user_id_index');
            $table->index(['farmer_id'], 'purchases_farmer_id_index');
            $table->index(['status'], 'purchases_status_index');
            $table->index(['created_at'], 'purchases_created_at_index');
            $table->index(['reference'], 'purchases_reference_index');
            
            // Index composés pour les requêtes fréquentes
            $table->index(['year_id', 'user_id'], 'purchases_year_user_index');
            $table->index(['year_id', 'created_at'], 'purchases_year_created_at_index');
            $table->index(['user_id', 'created_at'], 'purchases_user_created_at_index');
            $table->index(['status', 'created_at'], 'purchases_status_created_at_index');
        });

        // Ajouter des indexes sur la table purchase_items
        Schema::table('purchase_items', function (Blueprint $table) {
            $table->index(['purchase_id'], 'purchase_items_purchase_id_index');
            $table->index(['code'], 'purchase_items_code_index');
        });

        // Ajouter des indexes sur la table users
        Schema::table('users', function (Blueprint $table) {
            $table->index(['agribusiness_id'], 'users_agribusiness_id_index');
            $table->index(['type'], 'users_type_index');
        });

        // Ajouter des indexes sur la table farmers
        Schema::table('farmers', function (Blueprint $table) {
            $table->index(['phone'], 'farmers_phone_index');
        });

        // Ajouter des indexes sur la table years
        Schema::table('years', function (Blueprint $table) {
            $table->index(['state'], 'years_state_index');
        });

        // Ajouter des indexes sur la table depotventes
        Schema::table('depotventes', function (Blueprint $table) {
            $table->index(['purchase_id'], 'depotventes_purchase_id_index');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        // Supprimer les indexes ajoutés
        Schema::table('purchases', function (Blueprint $table) {
            $table->dropIndex(['purchases_year_id_index']);
            $table->dropIndex(['purchases_user_id_index']);
            $table->dropIndex(['purchases_farmer_id_index']);
            $table->dropIndex(['purchases_status_index']);
            $table->dropIndex(['purchases_created_at_index']);
            $table->dropIndex(['purchases_reference_index']);
            $table->dropIndex(['purchases_year_user_index']);
            $table->dropIndex(['purchases_year_created_at_index']);
            $table->dropIndex(['purchases_user_created_at_index']);
            $table->dropIndex(['purchases_status_created_at_index']);
        });

        Schema::table('purchase_items', function (Blueprint $table) {
            $table->dropIndex(['purchase_items_purchase_id_index']);
            $table->dropIndex(['purchase_items_code_index']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['users_agribusiness_id_index']);
            $table->dropIndex(['users_type_index']);
        });

        Schema::table('farmers', function (Blueprint $table) {
            $table->dropIndex(['farmers_phone_index']);
        });

        Schema::table('years', function (Blueprint $table) {
            $table->dropIndex(['years_state_index']);
        });

        Schema::table('depotventes', function (Blueprint $table) {
            $table->dropIndex(['depotventes_purchase_id_index']);
        });
    }
};