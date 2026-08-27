<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  QUELS OPÉRATEURS MOBILE MONEY SONT UTILISABLES ?
 * ============================================================================
 *
 * Une ligne par opérateur et par service : MOOV (P004), MTN (P005),
 * ORANGE (P006), WAVE (P0012) pour le service S0088.
 *
 * Reflet des interrupteurs par opérateur de l'écran Push
 * « Paramétrages > Gestion des services > Transfert Producteur », reçus par le
 * même événement webhook que l'interrupteur maître.
 *
 * ----------------------------------------------------------------------------
 *  is_available N'EST PAS LA DISPONIBILITÉ RÉELLE, À LUI SEUL
 * ----------------------------------------------------------------------------
 *
 * Un opérateur n'est réellement utilisable que si :
 *
 *     producer_payout_status.is_open  ET  producer_payout_operators.is_available
 *
 * L'interrupteur maître ferme TOUT, quels que soient les interrupteurs par
 * opérateur — c'est déjà ainsi que l'écran Push les affiche (un opérateur actif
 * apparaît « Inactif » quand le service est fermé). Le contrôleur d'API replie ce
 * ET avant de répondre à l'application mobile, pour qu'aucun client n'ait à le
 * refaire — ni l'occasion de l'oublier.
 *
 * ⚠️ Table alimentée par Push. Ne pas modifier à la main (voir
 * producer_payout_status pour le détail).
 */
class CreateProducerPayoutOperatorsTable extends Migration
{
    public function up()
    {
        Schema::create('producer_payout_operators', function (Blueprint $table) {
            $table->uuid('id')->primary();

            /** Le service concerné. S0088 = Transfert Push vers MoMo (Producteur). */
            $table->string('service_code', 10);

            /** Le code partenaire Push de l'opérateur : P004, P005, P006, P0012. */
            $table->string('operator_code', 10);

            /** Le nom affichable : MOOV, MTN, ORANGE, WAVE. */
            $table->string('operator_label', 60)->nullable();

            /** L'URL du logo fournie par Push, directement affichable par le mobile. */
            $table->string('logo')->nullable();

            /** L'interrupteur de CET opérateur. À croiser avec is_open, voir ci-dessus. */
            $table->boolean('is_available')->default(true);

            /** L'horodatage posé par Push. Garde anti-désordre, voir producer_payout_status. */
            $table->timestamp('generated_at')->nullable();

            /** « webhook » ou « pull ». Pour le support. */
            $table->string('source', 16)->default('webhook');

            $table->timestamps();

            /**
             * Un opérateur n'apparaît qu'une fois par service : c'est ce qui rend
             * l'application d'un instantané idempotente (updateOrCreate sur ce couple).
             * Index unique simple, donc valable aussi bien sur MySQL que sur SQL Server.
             */
            $table->unique(['service_code', 'operator_code'], 'ppo_service_operator_unique');
        });
    }

    public function down()
    {
        Schema::dropIfExists('producer_payout_operators');
    }
}
