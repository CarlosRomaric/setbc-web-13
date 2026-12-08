<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Un paiement Push dont le sort est INCONNU (délai dépassé, 5xx, référence déjà
 * utilisée) n'est plus rangé parmi les échecs : il est marqué « en vérification »
 * et relu chez Push par push:reconcile-unknown-payments jusqu'à ce que Push dise
 * SUCCESS ou FAILED. Tant qu'il l'est, la relance est refusée.
 *
 * Migration purement additive : un retour arrière du code laisse les colonnes
 * inutilisées, rien ne casse.
 */
class AddVerificationColumnsToPaiementFailedTable extends Migration
{
    public function up()
    {
        Schema::table('paiement_failed', function (Blueprint $table) {
            $table->boolean('pending_verification')->default(false);
            $table->unsignedInteger('verification_attempts')->default(0);
            $table->timestamp('verification_checked_at')->nullable();
            $table->timestamp('verification_alerted_at')->nullable();

            $table->index(['pending_verification', 'status'], 'paiement_failed_verification_idx');
        });
    }

    public function down()
    {
        Schema::table('paiement_failed', function (Blueprint $table) {
            $table->dropIndex('paiement_failed_verification_idx');
            $table->dropColumn(['pending_verification', 'verification_attempts', 'verification_checked_at', 'verification_alerted_at']);
        });
    }
}
