<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  depotventes.push_incertain_at — UN VIREMENT AU RÉSULTAT INCONNU
 * ============================================================================
 *
 * Quand l'appel à Push échoue sans réponse (délai dépassé, coupure réseau), on
 * ne sait pas si le virement est parti. Le dépôt-vente restait alors « à payer »
 * et l'agent pouvait relancer : double paiement possible.
 *
 * Cette colonne date le dernier virement au résultat inconnu. Tant qu'elle est
 * renseignée, l'écran de paiement refuse toute nouvelle tentative et renvoie au
 * support, qui vérifie chez Push puis :
 *  - virement arrivé  → règle le dépôt-vente (status = 1, achat PAYE) ;
 *  - virement absent  → remet la colonne à NULL pour autoriser un nouveau paiement.
 *
 * Colonne nullable, sans valeur par défaut : aucune ligne existante n'est
 * modifiée. Portable MySQL / SQL Server.
 */
class AddPushIncertainAtToDepotventesTable extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('depotventes') || Schema::hasColumn('depotventes', 'push_incertain_at')) {
            return;
        }

        Schema::table('depotventes', function (Blueprint $table) {
            $table->dateTime('push_incertain_at')->nullable();
        });
    }

    public function down()
    {
        if (! Schema::hasTable('depotventes') || ! Schema::hasColumn('depotventes', 'push_incertain_at')) {
            return;
        }

        Schema::table('depotventes', function (Blueprint $table) {
            $table->dropColumn('push_incertain_at');
        });
    }
}
