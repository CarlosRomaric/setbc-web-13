<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  LE JOURNAL DES RETRAITS DE SCELLÉS (portail développeur)
 * ============================================================================
 *
 * Une ligne par opération de l'outil « Retrait de scellés » : qui, quand,
 * pourquoi, sur quel chargement, combien de sacs, et — surtout — la copie des
 * lignes telles qu'elles étaient AVANT (colonne « snapshot », en JSON).
 *
 * Ces opérations suppriment des lignes de chargement_items et, dans le mode
 * « achat », des lignes de purchase_items voire l'achat lui-même. Le snapshot
 * est ce qui permet de les reconstituer si la demande du support était fausse.
 *
 * Pas de clé étrangère : le journal doit survivre à la suppression du
 * chargement ou du compte qu'il mentionne.
 */
class CreateSealedRemovalsTable extends Migration
{
    public function up()
    {
        Schema::create('sealed_removals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id')->index();
            $table->string('mode', 20);                       // chargement | achat
            $table->uuid('chargement_id')->nullable()->index();
            $table->string('chargement_references', 500)->nullable();
            $table->text('reason');
            $table->integer('sealeds_count')->default(0);
            $table->decimal('weight', 12, 2)->default(0);
            $table->integer('purchases_deleted')->default(0);
            $table->boolean('redis_cleaned')->default(false);
            $table->boolean('mail_sent')->default(false);
            $table->longText('snapshot')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('sealed_removals');
    }
}
