<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  LE PAIEMENT PRODUCTEUR EST-IL OUVERT ?
 * ============================================================================
 *
 * Une ligne par service de paiement Push (en pratique une seule : S0088,
 * « Transfert Push vers MoMo (Producteur) »).
 *
 * `is_open` est le reflet de l'interrupteur maître de l'écran Push
 * « Paramétrages > Gestion des services > Transfert Producteur ». Quand un
 * gestionnaire Panelys le bascule, Push nous envoie l'événement webhook
 * `producer_payout.availability_changed` et cette table est mise à jour.
 *
 * ----------------------------------------------------------------------------
 *  CETTE TABLE EST UNE COPIE, PAS UNE DÉCISION
 * ----------------------------------------------------------------------------
 *
 * La vérité appartient à Push. On la recopie ici pour deux raisons, et deux
 * seulement :
 *
 *   1. l'application mobile doit pouvoir la lire SANS que chaque téléphone
 *      n'aille interroger Push — le délégué travaille en brousse ;
 *   2. la livraison webhook de Push ne demande aucun accusé de réception
 *      (elle part en « fire-and-forget »), donc un message PEUT se perdre.
 *
 * ⚠️ NE JAMAIS MODIFIER `is_open` À LA MAIN. Le prochain instantané reçu de Push
 * écrasera la correction sans prévenir, et entre-temps l'application mobile aura
 * affiché l'inverse de la réalité. Pour se resynchroniser :
 * `php artisan push:sync-producer-payout-status`.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI generated_at
 * ----------------------------------------------------------------------------
 *
 * La file de messages de Push n'est pas ordonnée (SQS standard) et le client
 * webhook réessaie en cas d'échec : deux basculements rapprochés peuvent nous
 * arriver À L'ENVERS. `generated_at` est l'horodatage posé par Push au moment où
 * il a lu l'état ; le modèle refuse tout instantané plus ancien que celui déjà
 * enregistré. Sans ce garde-fou, une réémission d'une ouverture peut écraser une
 * fermeture plus récente — et rouvrir un paiement que Panelys venait de fermer.
 */
class CreateProducerPayoutStatusTable extends Migration
{
    public function up()
    {
        Schema::create('producer_payout_status', function (Blueprint $table) {
            $table->uuid('id')->primary();

            /** Le code de service Push. S0088 = Transfert Push vers MoMo (Producteur). */
            $table->string('service_code', 10)->unique();

            /** Le libellé tel que Push le donne, pour l'affichage et le support. */
            $table->string('service_label', 100)->nullable();

            /** Le paiement producteur est ouvert. Voir l'avertissement ci-dessus. */
            $table->boolean('is_open')->default(false);

            /** L'horodatage posé par PUSH, pas par nous : c'est le garde anti-désordre. */
            $table->timestamp('generated_at')->nullable();

            /** « webhook » (poussé par Push) ou « pull » (resynchronisation). Pour le support. */
            $table->string('source', 16)->default('webhook');

            /** Le dernier objet reçu, brut. Sert uniquement à diagnostiquer un écart. */
            $table->text('payload')->nullable();

            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('producer_payout_status');
    }
}
